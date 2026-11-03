<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthenticationController extends Controller
{
    public function login(Request $request, ActivityLogger $activityLogger): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::with('role.permissions')->where('email', $credentials['email'])->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password) || $user->user_status !== 'Active') {
            return response()->json(['message' => 'Invalid credentials or inactive account.'], 401);
        }

        $token = $user->createToken('flutter-mobile')->plainTextToken;
        $user->update(['last_login_at' => now()]);
        $activityLogger->record('auth.mobile_login', $user, [], $user);

        return response()->json([
            'token' => $token,
            'user' => $this->mobileUser($user),
        ]);
    }

    /** @return array<string, mixed> */
    public function user(Request $request): array
    {
        return $this->mobileUser($request->user());
    }

    /** @return array<string, mixed> */
    public function updateProfile(Request $request, ActivityLogger $activityLogger): array
    {
        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:255'],
            'phone_number' => ['nullable', 'string', 'max:30'],
            'staff_id' => ['nullable', 'string', 'max:50', 'unique:users,staff_id,'.$request->user()->id],
            'department' => ['nullable', 'string', 'max:120'],
            'job_title' => ['nullable', 'string', 'max:120'],
            'emergency_contact_name' => ['nullable', 'string', 'max:255'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:30'],
        ]);

        $user = $request->user();
        $user->update([
            'name' => $data['full_name'],
            'full_name' => $data['full_name'],
            'phone_number' => $data['phone_number'] ?? null,
            'staff_id' => $data['staff_id'] ?? null,
            'department' => $data['department'] ?? null,
            'job_title' => $data['job_title'] ?? null,
            'emergency_contact_name' => $data['emergency_contact_name'] ?? null,
            'emergency_contact_phone' => $data['emergency_contact_phone'] ?? null,
        ]);
        $activityLogger->record('profile.updated', $user, [
            'fields' => array_keys($data),
        ], $user);

        return $this->mobileUser($user);
    }

    public function updatePassword(Request $request, ActivityLogger $activityLogger): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        if (! Hash::check($data['current_password'], $request->user()->password)) {
            throw ValidationException::withMessages([
                'current_password' => 'The current password is incorrect.',
            ]);
        }

        $request->user()->update(['password' => Hash::make($data['password'])]);
        // Like the web profile: a new password signs out every other phone, so a lost one stops working.
        $request->user()->tokens()->whereKeyNot($request->user()->currentAccessToken()->getKey())->delete();
        $activityLogger->record('password.changed', $request->user(), [], $request->user());

        return response()->json(null, 204);
    }

    public function logout(Request $request, ActivityLogger $activityLogger): JsonResponse
    {
        $activityLogger->record('auth.mobile_logout', $request->user(), [], $request->user());
        $request->user()->currentAccessToken()->delete();

        return response()->json(null, 204);
    }

    /** @return array<string, mixed> */
    private function mobileUser(User $user): array
    {
        $user->loadMissing('role.permissions');

        return [...$user->toArray(), 'permissions' => $user->permissionNames()];
    }
}
