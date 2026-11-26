<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;

class AuthController extends Controller
{
    /**
     * Register a new account.
     */
    public function register(RegisterRequest $request): JsonResponse
    {
        $data = $request->validated();

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'password' => $data['password'],
        ]);

        return response()->json([
            'message' => 'Registrasi berhasil. Silakan masuk.',
            'data' => $this->userPayload($user),
            'verification' => [
                'email_verified' => false,
                'phone_verified' => false,
                'status' => 'pending',
            ],
        ], 201);
    }

    /**
     * Authenticate using email or phone number.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $data = $request->validated();

        $identifier = $data['identifier'];

        $column = str_contains($identifier, '@')
            ? 'email'
            : 'phone';

        // Hash the identifier in the cache key.
        // This avoids storing raw email / phone in the rate-limit key.
        $throttleKey = 'auth-login:' . hash(
            'sha256',
            mb_strtolower($identifier) . '|' . $request->ip()
        );

        $maxAttempts = 5;
        $decaySeconds = 60;

        if (RateLimiter::tooManyAttempts($throttleKey, $maxAttempts)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return response()->json([
                'message' => 'Terlalu banyak percobaan login. Silakan coba kembali.',
                'retry_after' => $seconds,
            ], 429)->header('Retry-After', (string) $seconds);
        }

        $credentials = [
            $column => $identifier,
            'password' => $data['password'],
        ];

        if (! Auth::guard('web')->attempt(
            $credentials,
            $request->boolean('remember')
        )) {
            RateLimiter::hit($throttleKey, $decaySeconds);

            return response()->json([
                'message' => 'Email/nomor HP atau password tidak sesuai.',
            ], 422);
        }

        // Clear failed attempts after successful authentication.
        RateLimiter::clear($throttleKey);

        // Prevent session fixation.
        $request->session()->regenerate();

        $user = Auth::guard('web')->user();

        return response()->json([
            'message' => 'Login berhasil.',
            'data' => $this->userPayload($user),
        ]);
    }

    /**
     * Logout the current user.
     */
    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();

        // Invalidate the current session.
        $request->session()->invalidate();

        // Generate a new CSRF token.
        $request->session()->regenerateToken();

        return response()->json([
            'message' => 'Logout berhasil.',
        ]);
    }

    /**
     * Return the authenticated user's profile.
     */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'data' => $this->userPayload($user),
        ]);
    }

    /**
     * Only return safe user attributes.
     */
    private function userPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'email_verified' => $user->email_verified_at !== null,
            'phone_verified' => $user->phone_verified_at !== null,
            'created_at' => $user->created_at,
        ];
    }
}
