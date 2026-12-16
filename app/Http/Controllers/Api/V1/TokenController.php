<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TokenController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => 'required|email|max:255',
            'password' => 'required|string',
            'device_name' => 'nullable|string|max:100',
        ]);

        $user = User::query()
            ->whereIn('role', ['student', 'teacher', 'admin'])
            ->where('email', $data['email'])
            ->first();

        if (!$user || !$user->is_active || !password_verify($data['password'], $user->password_hash)) {
            return response()->json(['message' => 'Invalid email or password.'], 401);
        }

        $token = $user->createToken($data['device_name'] ?? 'api-client');

        return response()->json([
            'token_type' => 'Bearer',
            'access_token' => $token->plainTextToken,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'student_number' => $user->student_number,
            ],
        ], 201);
    }

    public function destroy(Request $request): JsonResponse
    {
        $token = $request->user()?->currentAccessToken();
        if ($token) {
            $token->delete();
        }

        return response()->json(['message' => 'Token revoked.']);
    }
}
