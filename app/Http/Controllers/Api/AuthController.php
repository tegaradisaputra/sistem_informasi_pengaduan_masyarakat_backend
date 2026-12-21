<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    //
    public function register(Request $request): JsonResponse {
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:8|confirmed'
        ]);

        $defaultRole = Role::where('name', Role::WARGA)->firstOrFail();

        $user = User::create([
            'role_id' => $defaultRole->id,
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password']
        ]);

        $token = auth('api')->login($user);

        return $this->respondWithToken($token, $user->load('role'), 201);
    }

    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        if (! $token = auth('api')->attempt($credentials)) {
            return response()->json([
                'message' => 'Invalid email or password',
            ], 401);
        }

        $user = auth('api')->user()->load('role');

        if (! $user->is_active) {
            auth('api')->logout();

            return response()->json([
                'message' => 'Account is inactive.',
            ], 403);
        }

        return $this->respondWithToken($token, $user);
    }

    public function me(): JsonResponse
    {
        $user = auth('api')->user()->load('role');

        return response()->json([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => [
                    'id' => $user->role?->id,
                    'name' => $user->role?->name,
                ],
            ],
        ]);
    }

    public function refresh(Request $request): JsonResponse {
        $token = auth('api')->refresh();
        $user = auth('api')->user()->load('role');

        return $this->respondWithToken($token, $user);
    }

    public function logout(): JsonResponse {
        auth('api')->logout();

        return response()->json([
            'message' => 'Logged out.'
        ]);
    }

    protected function respondWithToken(string $token, User $user, int $status = 200): JsonResponse
    {
        return response()->json([
            'access_token' => $token,
            'token_type' => 'Bearer',
            'expires_in' => auth('api')->factory()->getTTL() * 60,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => [
                    'id' => $user->role?->id,
                    'name' => $user->role?->name,
                ],
            ],
        ], $status);
    }
}