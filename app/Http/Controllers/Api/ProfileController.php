<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Profile\ChangePasswordRequest;
use App\Http\Requests\Profile\UpdateProfileRequest;
use App\Http\Requests\Profile\UploadAvatarRequest;
use App\Http\Resources\UserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class ProfileController extends Controller
{
    public function update(UpdateProfileRequest $request): UserResource
    {
        $user = $request->user();
        $data = $request->validated();
        $emailChanged = $user->email !== $data['email'];

        $user->forceFill([
            'name' => trim($data['first_name'].' '.$data['last_name']),
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            ...($emailChanged ? ['email_verified_at' => null] : []),
        ])->save();

        return new UserResource($user->fresh());
    }

    public function uploadAvatar(UploadAvatarRequest $request): UserResource
    {
        $user = $request->user();
        $oldPath = $user->avatar_path;
        $newPath = $request->file('avatar')->store('avatars', 'public');

        $user->forceFill(['avatar_path' => $newPath])->save();
        if ($oldPath) {
            Storage::disk('public')->delete($oldPath);
        }

        return new UserResource($user->fresh());
    }

    public function deleteAvatar(Request $request): JsonResponse
    {
        $user = $request->user();
        $oldPath = $user->avatar_path;
        $user->forceFill(['avatar_path' => null])->save();

        if ($oldPath) {
            Storage::disk('public')->delete($oldPath);
        }

        $freshUser = $user->fresh();
        $userResource = new UserResource($freshUser);
        $avatarResource = $userResource->toArray($request);

        return response()->json([
            'data' => $avatarResource,
        ]);
    }

    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        $user = $request->user();
        $currentPassword = $request->validated('current_password');

        Auth::guard('web')->logoutOtherDevices($currentPassword);
        $user->forceFill(['password' => Hash::make($request->validated('password'))])->save();

        if ($request->hasSession()) {
            DB::table('sessions')
                ->where('user_id', $user->id)
                ->where('id', '!=', $request->session()->getId())
                ->delete();
        }

        return response()->json(['message' => 'Password updated. Other sessions have been signed out.']);
    }
}
