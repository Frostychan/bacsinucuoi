<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Carbon;

class DoctorWeeklySchedule
{
    /**
     * @var array<int, array<int, array{start: string, end: string}>>
     */
    private const WEEKLY_INTERVALS = [
        1 => [
            ['start' => '08:00', 'end' => '12:00'],
            ['start' => '13:00', 'end' => '17:00'],
        ],
        2 => [
            ['start' => '08:00', 'end' => '12:00'],
            ['start' => '13:00', 'end' => '17:00'],
        ],
        3 => [
            ['start' => '08:00', 'end' => '12:00'],
            ['start' => '13:00', 'end' => '17:00'],
        ],
        4 => [
            ['start' => '08:00', 'end' => '12:00'],
            ['start' => '13:00', 'end' => '17:00'],
        ],
        5 => [
            ['start' => '08:00', 'end' => '12:00'],
            ['start' => '13:00', 'end' => '17:00'],
        ],
        6 => [
            ['start' => '08:00', 'end' => '12:00'],
        ],
        7 => [],
    ];

    /**
     * @return array<int, string>
     */
    public static function sampleDoctorEmails(): array
    {
        return array_map(
            fn (int $number): string => sprintf('doctor%03d@medcare.test', $number),
            range(1, 8),
        );
    }

    public static function appliesTo(User $doctor): bool
    {
        return in_array($doctor->email, self::sampleDoctorEmails(), true);
    }

    /**
     * @return array<int, array{start: string, end: string}>|null
     */
    public static function intervalsFor(User $doctor, Carbon $date): ?array
    {
        if (! self::appliesTo($doctor)) {
            return null;
        }

        return self::WEEKLY_INTERVALS[$date->dayOfWeekIso] ?? [];
    }
}
