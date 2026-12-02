<?php

namespace App\Services;

use App\Models\Medicine;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Throwable;

class MedicineImageService
{
    private const DAILYMED_BASE_URL = 'https://dailymed.nlm.nih.gov/dailymed/services/v2';

    public function syncMissingImages(?int $limit = 100): int
    {
        return $this->syncCatalog(onlyMissing: true, limit: $limit);
    }

    public function replaceAllImages(?int $limit = null): int
    {
        return $this->syncCatalog(onlyMissing: false, limit: $limit);
    }

    public function sync(Medicine $medicine, bool $replaceExisting = false): bool
    {
        if (! Schema::hasColumn('medicines', 'image_path')) {
            return false;
        }

        if ($medicine->image_path !== null && ! $replaceExisting) {
            return false;
        }

        $media = $this->findImage($medicine->name);
        if ($media === null) {
            return false;
        }

        try {
            $response = Http::accept('image/jpeg, image/png')
                ->connectTimeout(5)
                ->timeout(20)
                ->withoutRedirecting()
                ->retry([250, 750], 2, fn (Throwable $exception): bool => $this->isRetryable($exception))
                ->get($media['url']);
        } catch (ConnectionException|RequestException $exception) {
            Log::warning('Không thể tải ảnh thuốc từ DailyMed.', [
                'medicine' => $medicine->name,
                'exception' => $exception::class,
            ]);

            return false;
        }

        if (! $response->successful()) {
            Log::warning('DailyMed trả về lỗi khi tải ảnh thuốc.', [
                'medicine' => $medicine->name,
                'status' => $response->status(),
            ]);

            return false;
        }

        $contentType = strtolower(trim(explode(';', (string) $response->header('Content-Type'))[0]));
        $extension = match ($contentType) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            default => null,
        };
        $imageContents = $response->body();

        if ($extension === null || $imageContents === '' || strlen($imageContents) > 10_000_000) {
            Log::warning('DailyMed trả về định dạng hoặc dung lượng ảnh không hợp lệ.', [
                'medicine' => $medicine->name,
                'content_type' => $contentType,
            ]);

            return false;
        }

        $fileName = 'medicines/dailymed-'.sha1(mb_strtolower(trim($medicine->name)).'|'.$media['setid']).'.'.$extension;
        if (! Storage::disk('public')->put($fileName, $imageContents)) {
            Log::warning('Không thể lưu ảnh thuốc từ DailyMed.', [
                'medicine' => $medicine->name,
                'path' => $fileName,
            ]);

            return false;
        }

        $oldImagePath = $medicine->image_path;
        if (! $medicine->update(['image_path' => $fileName])) {
            Storage::disk('public')->delete($fileName);

            Log::warning('Không thể cập nhật đường dẫn ảnh thuốc từ DailyMed.', [
                'medicine' => $medicine->name,
                'path' => $fileName,
            ]);

            return false;
        }

        if ($oldImagePath !== null && $oldImagePath !== $fileName && str_starts_with($oldImagePath, 'medicines/')) {
            Storage::disk('public')->delete($oldImagePath);
        }

        return true;
    }

    private function syncCatalog(bool $onlyMissing, ?int $limit): int
    {
        if (! Schema::hasColumn('medicines', 'image_path')) {
            return 0;
        }

        $query = Medicine::query()->orderBy('id');
        if ($onlyMissing) {
            $query->whereNull('image_path');
        }
        if ($limit !== null) {
            $query->limit($limit);
        }

        $synced = 0;
        foreach ($query->get() as $medicine) {
            if ($this->sync($medicine, replaceExisting: ! $onlyMissing)) {
                $synced++;
            }
        }

        return $synced;
    }

    /**
     * @return array{url: string, setid: string}|null
     */
    private function findImage(string $medicineName): ?array
    {
        $searchNames = $this->searchNames($medicineName);

        foreach ($searchNames as $searchName) {
            $splPayload = $this->getJson(self::DAILYMED_BASE_URL.'/spls.json', [
                'drug_name' => $searchName,
                'pagesize' => 10,
            ]);
            $spls = is_array($splPayload) ? ($splPayload['data'] ?? null) : null;

            if (! is_array($spls)) {
                if ($splPayload !== null) {
                    Log::warning('DailyMed trả về danh sách nhãn thuốc không hợp lệ.', [
                        'medicine' => $medicineName,
                    ]);
                }

                continue;
            }

            $matchingSpls = array_values(array_filter(
                $spls,
                fn (mixed $spl): bool => is_array($spl)
                    && is_string($spl['title'] ?? null)
                    && $this->titleMatches($searchName, $spl['title'])
                    && $this->isSetId($spl['setid'] ?? null),
            ));

            foreach (array_slice($matchingSpls, 0, 3) as $spl) {
                $setId = $spl['setid'];
                $mediaPayload = $this->getJson(self::DAILYMED_BASE_URL.'/spls/'.$setId.'/media.json');
                $files = is_array($mediaPayload) ? ($mediaPayload['data']['media'] ?? null) : null;

                if (! is_array($files)) {
                    if ($mediaPayload !== null) {
                        Log::warning('DailyMed trả về danh sách ảnh thuốc không hợp lệ.', [
                            'medicine' => $medicineName,
                            'setid' => $setId,
                        ]);
                    }

                    continue;
                }

                foreach ($this->rankMedia($files) as $file) {
                    if (! $this->isDailyMedImage($file)) {
                        continue;
                    }

                    return [
                        'url' => $file['url'],
                        'setid' => $setId,
                    ];
                }
            }
        }

        return null;
    }

    /**
     * @return array<int, string>
     */
    private function searchNames(string $medicineName): array
    {
        $name = trim($medicineName);
        if ($name === '') {
            return [];
        }

        $aliases = [
            'paracetamol' => 'acetaminophen',
            'vitamin c' => 'ascorbic acid',
            'bacitracin' => 'bacitracin zinc',
            'salbutamol' => 'albuterol',
            'low dose aspirin' => 'aspirin enteric coated low dose',
            'ibuprofen dye free' => 'dye free ibuprofen',
        ];
        $alias = $aliases[mb_strtolower($name)] ?? null;

        return array_values(array_unique(array_filter([$name, $alias])));
    }

    private function titleMatches(string $medicineName, string $title): bool
    {
        $name = $this->normalizeName($medicineName);
        $normalizedTitle = $this->normalizeName($title);

        if ($name === '') {
            return false;
        }

        if (str_starts_with($normalizedTitle, $name)) {
            $remainingTitle = trim(substr($normalizedTitle, strlen($name)));

            if ($remainingTitle === '' || ! preg_match('/^(?:and|with)\b/', $remainingTitle)) {
                return true;
            }
        }

        preg_match_all('/\(([^)]*)\)/u', $title, $ingredientGroups);

        foreach ($ingredientGroups[1] ?? [] as $ingredientGroup) {
            if ($this->normalizeName($ingredientGroup) === $name) {
                return true;
            }
        }

        return false;
    }

    private function normalizeName(string $value): string
    {
        return trim(preg_replace('/[^\pL\pN]+/u', ' ', mb_strtolower($value)) ?? '');
    }

    private function isSetId(mixed $setId): bool
    {
        return is_string($setId)
            && preg_match('/\A[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}\z/i', $setId) === 1;
    }

    /**
     * @param  array<int, mixed>  $files
     * @return array<int, array<string, mixed>>
     */
    private function rankMedia(array $files): array
    {
        $files = array_values(array_filter($files, 'is_array'));

        usort($files, function (array $first, array $second): int {
            return $this->mediaRank($second) <=> $this->mediaRank($first);
        });

        return $files;
    }

    /**
     * @param  array<string, mixed>  $file
     */
    private function mediaRank(array $file): int
    {
        $name = strtolower((string) ($file['name'] ?? ''));
        $packagingTerms = ['bottle', 'carton', 'package', 'pack', 'label', 'box'];
        $illustrationTerms = ['diagram', 'graph', 'table', 'structure', 'logo'];

        $rank = 0;
        foreach ($packagingTerms as $term) {
            if (str_contains($name, $term)) {
                $rank += 10;
            }
        }
        foreach ($illustrationTerms as $term) {
            if (str_contains($name, $term)) {
                $rank -= 20;
            }
        }

        return $rank;
    }

    /**
     * @param  array<string, mixed>  $file
     */
    private function isDailyMedImage(array $file): bool
    {
        $mimeType = $file['mime_type'] ?? null;
        $url = $file['url'] ?? null;
        $urlParts = is_string($url) ? parse_url($url) : false;

        return in_array($mimeType, ['image/jpeg', 'image/png'], true)
            && is_array($urlParts)
            && strtolower($urlParts['scheme'] ?? '') === 'https'
            && strtolower($urlParts['host'] ?? '') === 'dailymed.nlm.nih.gov';
    }

    /**
     * @param  array<string, scalar>  $query
     * @return array<string, mixed>|null
     */
    private function getJson(string $url, array $query = []): ?array
    {
        try {
            $response = Http::acceptJson()
                ->connectTimeout(5)
                ->timeout(15)
                ->withoutRedirecting()
                ->retry([250, 750], 2, fn (Throwable $exception): bool => $this->isRetryable($exception))
                ->get($url, $query);
        } catch (ConnectionException|RequestException $exception) {
            Log::warning('Không thể kết nối tới DailyMed.', [
                'url' => $url,
                'exception' => $exception::class,
            ]);

            return null;
        }

        if (! $response->successful()) {
            if (! $response->notFound()) {
                Log::warning('DailyMed trả về lỗi khi tra cứu ảnh thuốc.', [
                    'url' => $url,
                    'status' => $response->status(),
                ]);
            }

            return null;
        }

        $payload = $response->json();
        if (! is_array($payload)) {
            Log::warning('DailyMed trả về dữ liệu JSON không hợp lệ.', ['url' => $url]);

            return null;
        }

        return $payload;
    }

    private function isRetryable(Throwable $exception): bool
    {
        return $exception instanceof ConnectionException
            || ($exception instanceof RequestException
                && ($exception->response->serverError() || $exception->response->status() === 429));
    }
}
