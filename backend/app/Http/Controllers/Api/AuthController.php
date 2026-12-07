<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Http\Requests\Auth\UpdateProfileRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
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
        $throttleKey = 'auth-login:'.hash(
            'sha256',
            mb_strtolower($identifier).'|'.$request->ip()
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
     * Update the authenticated user's profile (name only).
     */
    public function updateProfile(UpdateProfileRequest $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validated();

        $user->name = $data['name'];
        $user->save();

        return response()->json([
            'message' => 'Profil berhasil diperbarui.',
            'data' => $this->userPayload($user),
        ]);
    }

    /**
     * Change the authenticated user's password.
     */
    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validated();

        if (! Hash::check($data['current_password'], $user->password)) {
            return response()->json([
                'message' => 'Password saat ini tidak sesuai.',
            ], 422);
        }

        // Get current session ID before password change
        $currentSessionId = $request->session()->getId();

        $user->password = $data['password'];
        $user->save();

        // Invalidate other sessions (other devices) but keep current session.
        // Delete all sessions for this user except the current one.
        DB::table('sessions')
            ->where('user_id', $user->id)
            ->where('id', '!=', $currentSessionId)
            ->delete();

        return response()->json([
            'message' => 'Password berhasil diubah.',
        ]);
    }

    /**
     * Send a password reset link.
     *
     * The response is always the same, so it never reveals whether an email
     * is registered. Phone-only accounts simply receive no email.
     */
    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        Password::sendResetLink($request->only('email'));

        return response()->json([
            'message' => 'Jika email tersebut terdaftar, instruksi reset password telah dikirim.',
        ]);
    }

    /**
     * Reset the password using a valid, unused broker token.
     */
    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password): void {
                $user->forceFill(['password' => $password])->save();

                // Invalidate all sessions for this user after password reset.
                DB::table('sessions')
                    ->where('user_id', $user->id)
                    ->delete();
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            return response()->json([
                'message' => 'Tautan reset password tidak valid atau sudah kedaluwarsa.',
            ], 422);
        }

        return response()->json([
            'message' => 'Password berhasil direset. Silakan login.',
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
            'has_profile_photo' => $user->profile_photo_path !== null,
        ];
    }
}
