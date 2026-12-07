<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private const GENERIC_MESSAGE = 'Jika email tersebut terdaftar, instruksi reset password telah dikirim.';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'sanctum.stateful' => [
                'localhost:5173',
                '127.0.0.1:5173',
            ],
        ]);
    }

    private function postSpaJson(string $uri, array $data = [])
    {
        return $this->withHeader('Origin', 'http://localhost:5173')
            ->postJson($uri, $data);
    }

    private function createUser(array $attributes = []): User
    {
        return User::create(array_merge([
            'name' => 'Rap Test',
            'email' => 'rap@example.com',
            'password' => 'StrongPassword2026!',
        ], $attributes));
    }

    public function test_registered_email_receives_generic_response_and_notification(): void
    {
        Notification::fake();

        $user = $this->createUser();

        $response = $this->postJson('/api/auth/forgot-password', [
            'email' => 'RAP@example.com',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('message', self::GENERIC_MESSAGE)
            ->assertJsonMissingPath('token');

        Notification::assertSentTo(
            $user,
            ResetPasswordNotification::class,
            function (ResetPasswordNotification $notification) use ($user) {
                $url = $notification->toMail($user)->actionUrl;

                return str_contains($url, '/reset-password/'.$notification->token)
                    && str_contains($url, 'email='.urlencode('rap@example.com'));
            }
        );
    }

    public function test_unknown_email_gets_the_same_generic_response_without_email(): void
    {
        Notification::fake();

        $response = $this->postJson('/api/auth/forgot-password', [
            'email' => 'nobody@example.com',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('message', self::GENERIC_MESSAGE);

        Notification::assertNothingSent();
    }

    public function test_invalid_email_format_is_rejected(): void
    {
        $response = $this->postJson('/api/auth/forgot-password', [
            'email' => 'not-an-email',
        ]);

        $response->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_phone_only_account_gets_generic_response(): void
    {
        Notification::fake();

        $this->createUser([
            'email' => null,
            'phone' => '+6281234567890',
        ]);

        $response = $this->postJson('/api/auth/forgot-password', [
            'email' => 'rap@example.com',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('message', self::GENERIC_MESSAGE);

        Notification::assertNothingSent();
    }

    public function test_valid_token_resets_the_password(): void
    {
        $user = $this->createUser();
        $token = Password::broker()->createToken($user);

        $response = $this->postJson('/api/auth/reset-password', [
            'email' => 'rap@example.com',
            'token' => $token,
            'password' => 'NewStrongPassword2026!',
            'password_confirmation' => 'NewStrongPassword2026!',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('message', 'Password berhasil direset. Silakan login.');

        $this->assertTrue(
            Hash::check('NewStrongPassword2026!', $user->refresh()->password)
        );
    }

    public function test_invalid_token_is_rejected(): void
    {
        $this->createUser();

        $response = $this->postJson('/api/auth/reset-password', [
            'email' => 'rap@example.com',
            'token' => 'invalid-token',
            'password' => 'NewStrongPassword2026!',
            'password_confirmation' => 'NewStrongPassword2026!',
        ]);

        $response
            ->assertStatus(422)
            ->assertJsonPath(
                'message',
                'Tautan reset password tidak valid atau sudah kedaluwarsa.'
            );
    }

    public function test_expired_token_is_rejected(): void
    {
        $user = $this->createUser();
        $token = Password::broker()->createToken($user);

        $this->travel(61)->minutes();

        $response = $this->postJson('/api/auth/reset-password', [
            'email' => 'rap@example.com',
            'token' => $token,
            'password' => 'NewStrongPassword2026!',
            'password_confirmation' => 'NewStrongPassword2026!',
        ]);

        $response->assertStatus(422);
    }

    public function test_used_token_cannot_be_reused(): void
    {
        $user = $this->createUser();
        $token = Password::broker()->createToken($user);

        $payload = [
            'email' => 'rap@example.com',
            'token' => $token,
            'password' => 'NewStrongPassword2026!',
            'password_confirmation' => 'NewStrongPassword2026!',
        ];

        $this->postJson('/api/auth/reset-password', $payload)->assertOk();
        $this->postJson('/api/auth/reset-password', $payload)->assertStatus(422);
    }

    public function test_short_new_password_is_rejected(): void
    {
        $user = $this->createUser();
        $token = Password::broker()->createToken($user);

        $response = $this->postJson('/api/auth/reset-password', [
            'email' => 'rap@example.com',
            'token' => $token,
            'password' => 'short',
            'password_confirmation' => 'short',
        ]);

        $response->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    public function test_mismatched_confirmation_is_rejected(): void
    {
        $user = $this->createUser();
        $token = Password::broker()->createToken($user);

        $response = $this->postJson('/api/auth/reset-password', [
            'email' => 'rap@example.com',
            'token' => $token,
            'password' => 'NewStrongPassword2026!',
            'password_confirmation' => 'DifferentPassword2026!',
        ]);

        $response->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    public function test_old_password_no_longer_works_after_reset(): void
    {
        $user = $this->createUser();
        $token = Password::broker()->createToken($user);

        $this->postJson('/api/auth/reset-password', [
            'email' => 'rap@example.com',
            'token' => $token,
            'password' => 'NewStrongPassword2026!',
            'password_confirmation' => 'NewStrongPassword2026!',
        ])->assertOk();

        $this->postSpaJson('/api/auth/login', [
            'identifier' => 'rap@example.com',
            'password' => 'StrongPassword2026!',
        ])->assertStatus(422);

        $this->postSpaJson('/api/auth/login', [
            'identifier' => 'rap@example.com',
            'password' => 'NewStrongPassword2026!',
        ])->assertOk();
    }

    public function test_forgot_password_is_rate_limited(): void
    {
        Notification::fake();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/auth/forgot-password', [
                'email' => "user{$attempt}@example.com",
            ])->assertOk();
        }

        $this->postJson('/api/auth/forgot-password', [
            'email' => 'user5@example.com',
        ])->assertStatus(429);
    }
}
