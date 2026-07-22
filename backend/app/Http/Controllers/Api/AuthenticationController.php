<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthenticationController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::with('role')->where('email', $credentials['email'])->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password) || $user->user_status !== 'Active') {
            return response()->json(['message' => 'Invalid credentials or inactive account.'], 401);
        }

        return response()->json([
            'token' => $user->createToken('flutter-mobile')->plainTextToken,
            'user' => $user,
        ]);
    }

    public function user(Request $request): User
    {
        return $request->user()->load('role');
    }

    public function updateProfile(Request $request): User
    {
        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:255'],
            'phone_number' => ['nullable', 'string', 'max:30'],
        ]);

        $user = $request->user();
        $user->update([
            'name' => $data['full_name'],
            'full_name' => $data['full_name'],
            'phone_number' => $data['phone_number'] ?? null,
        ]);

        return $user->load('role');
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(null, 204);
    }
}
