<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use RuntimeException;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user(),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $avatar = $data['avatar'] ?? null;
        $removeAvatar = $request->boolean('remove_avatar');
        unset($data['avatar'], $data['remove_avatar']);

        $user = $request->user();
        $user->fill($data);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $newAvatarPath = $avatar?->store('avatars', 'public');
        if ($newAvatarPath === false) {
            throw new RuntimeException('Không thể lưu ảnh đại diện.');
        }
        $oldAvatarPath = $user->avatar_path;
        if ($newAvatarPath !== null) {
            $user->avatar_path = $newAvatarPath;
        } elseif ($removeAvatar) {
            $user->avatar_path = null;
        }
        $user->save();

        if (($newAvatarPath !== null || $removeAvatar) && $oldAvatarPath !== null && str_starts_with($oldAvatarPath, 'avatars/')) {
            Storage::disk('public')->delete($oldAvatarPath);
        }

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        Auth::logout();

        $user->delete();
        if ($user->avatar_path !== null && str_starts_with($user->avatar_path, 'avatars/')) {
            Storage::disk('public')->delete($user->avatar_path);
        }

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
