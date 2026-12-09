<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\LoginRequest;
use App\Http\Requests\Api\RegisterRequest;
use App\Http\Resources\Api\UserResource;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function register(RegisterRequest $request): JsonResponse
    {
        $user = DB::transaction(function () use ($request): User {
            $user = User::query()->create([
                ...$request->safe()->only(['name', 'email']),
                'password' => Hash::make($request->validated('password')),
            ]);
            $user->assignRole('Patient');
            Patient::query()->create(['user_id' => $user->getKey()]);

            return $user;
        });

        $token = auth('api')->login($user);

        return response()->json([
            'user' => new UserResource($user->load('patient')),
            'access_token' => $token,
            'token_type' => 'Bearer',
            'expires_in' => auth('api')->factory()->getTTL() * 60,
        ], 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $credentials = $request->safe()->only(['email', 'password']);
        $token = auth('api')->attempt($credentials);

        if ($token === false || ! auth('api')->user()?->is_active) {
            return response()->json(['message' => 'Invalid credentials.'], 401);
        }

        return $this->tokenResponse($token);
    }

    public function logout(Request $request): JsonResponse
    {
        auth('api')->logout();

        return response()->json(['message' => 'Logged out successfully.']);
    }

    public function me(): UserResource
    {
        return new UserResource(auth('api')->user()->load(['patient', 'dentist']));
    }

    private function tokenResponse(string $token): JsonResponse
    {
        $user = auth('api')->user()->load(['patient', 'dentist']);

        return response()->json([
            'user' => new UserResource($user),
            'access_token' => $token,
            'token_type' => 'Bearer',
            'expires_in' => auth('api')->factory()->getTTL() * 60,
        ]);
    }
}
