<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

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

    private function createUser(array $attributes = []): User
    {
        return User::create(array_merge([
            'name' => 'Rap Test',
            'email' => 'rap@example.com',
            'password' => 'StrongPassword2026!',
        ], $attributes));
    }

    private function postSpaJson(string $uri, array $data = [])
    {
        return $this->withHeader('Origin', 'http://localhost:5173')->postJson($uri, $data);
    }

    private function patchSpaJson(string $uri, array $data = [])
    {
        return $this->withHeader('Origin', 'http://localhost:5173')->patchJson($uri, $data);
    }

    private function putSpaJson(string $uri, array $data = [])
    {
        return $this->withHeader('Origin', 'http://localhost:5173')->putJson($uri, $data);
    }

    // =========================================================
    // UPDATE PROFILE TESTS
    // =========================================================

    public function test_authenticated_user_can_update_name(): void
    {
        $user = $this->createUser();

        $response = $this->actingAs($user, 'web')
            ->patchSpaJson('/api/profile', [
                'name' => 'Updated Name',
            ]);

        $response
            ->assertOk()
            ->assertJsonPath('message', 'Profil berhasil diperbarui.')
            ->assertJsonPath('data.name', 'Updated Name')
            ->assertJsonMissingPath('data.password');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'Updated Name',
        ]);
    }

    public function test_update_profile_rejects_empty_name(): void
    {
        $user = $this->createUser();

        $response = $this->actingAs($user, 'web')
            ->patchSpaJson('/api/profile', [
                'name' => '',
            ]);

        $response->assertUnprocessable()->assertJsonValidationErrors('name');
    }

    public function test_update_profile_rejects_name_too_short(): void
    {
        $user = $this->createUser();

        $response = $this->actingAs($user, 'web')
            ->patchSpaJson('/api/profile', [
                'name' => 'A',
            ]);

        $response->assertUnprocessable()->assertJsonValidationErrors('name');
    }

    public function test_update_profile_rejects_name_too_long(): void
    {
        $user = $this->createUser();

        $response = $this->actingAs($user, 'web')
            ->patchSpaJson('/api/profile', [
                'name' => str_repeat('A', 101),
            ]);

        $response->assertUnprocessable()->assertJsonValidationErrors('name');
    }

    public function test_update_profile_ignores_email_and_phone(): void
    {
        $user = $this->createUser();

        $response = $this->actingAs($user, 'web')
            ->patchSpaJson('/api/profile', [
                'name' => 'Updated Name',
                'email' => 'hacked@example.com',
                'phone' => '+6281234567890',
            ]);

        $response->assertOk();

        $user->refresh();
        $this->assertSame('rap@example.com', $user->email);
        $this->assertNull($user->phone);
    }

    public function test_guest_cannot_update_profile(): void
    {
        $response = $this->patchJson('/api/profile', [
            'name' => 'Hacked Name',
        ]);

        $response->assertUnauthorized();
    }

    // =========================================================
    // CHANGE PASSWORD TESTS
    // =========================================================

    public function test_authenticated_user_can_change_password(): void
    {
        $user = $this->createUser();

        $response = $this->actingAs($user, 'web')
            ->putSpaJson('/api/auth/password', [
                'current_password' => 'StrongPassword2026!',
                'password' => 'NewStrongPassword2026!',
                'password_confirmation' => 'NewStrongPassword2026!',
            ]);

        $response
            ->assertOk()
            ->assertJsonPath('message', 'Password berhasil diubah.');

        $user->refresh();

        $this->assertTrue(Hash::check('NewStrongPassword2026!', $user->password));
        $this->assertFalse(Hash::check('StrongPassword2026!', $user->password));
    }

    public function test_change_password_rejects_wrong_current_password(): void
    {
        $user = $this->createUser();

        $response = $this->actingAs($user, 'web')
            ->putSpaJson('/api/auth/password', [
                'current_password' => 'WrongPassword2026!',
                'password' => 'NewStrongPassword2026!',
                'password_confirmation' => 'NewStrongPassword2026!',
            ]);

        $response
            ->assertStatus(422)
            ->assertJsonPath('message', 'Password saat ini tidak sesuai.');

        $user->refresh();
        $this->assertTrue(Hash::check('StrongPassword2026!', $user->password));
    }

    public function test_change_password_rejects_short_new_password(): void
    {
        $user = $this->createUser();

        $response = $this->actingAs($user, 'web')
            ->putSpaJson('/api/auth/password', [
                'current_password' => 'StrongPassword2026!',
                'password' => 'short',
                'password_confirmation' => 'short',
            ]);

        $response->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    public function test_change_password_rejects_long_new_password(): void
    {
        $user = $this->createUser();

        $response = $this->actingAs($user, 'web')
            ->putSpaJson('/api/auth/password', [
                'current_password' => 'StrongPassword2026!',
                'password' => str_repeat('A', 129),
                'password_confirmation' => str_repeat('A', 129),
            ]);

        $response->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    public function test_change_password_rejects_mismatched_confirmation(): void
    {
        $user = $this->createUser();

        $response = $this->actingAs($user, 'web')
            ->putSpaJson('/api/auth/password', [
                'current_password' => 'StrongPassword2026!',
                'password' => 'NewStrongPassword2026!',
                'password_confirmation' => 'DifferentPassword2026!',
            ]);

        $response->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    public function test_change_password_rejects_common_password(): void
    {
        $user = $this->createUser();

        $response = $this->actingAs($user, 'web')
            ->putSpaJson('/api/auth/password', [
                'current_password' => 'StrongPassword2026!',
                'password' => 'qwerty123456',
                'password_confirmation' => 'qwerty123456',
            ]);

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password')
            ->assertJsonPath(
                'errors.password.0',
                'Password terlalu umum dan mudah ditebak. Pilih password lain.'
            );
    }

    public function test_change_password_does_not_return_hash(): void
    {
        $user = $this->createUser();

        $response = $this->actingAs($user, 'web')
            ->putSpaJson('/api/auth/password', [
                'current_password' => 'StrongPassword2026!',
                'password' => 'NewStrongPassword2026!',
                'password_confirmation' => 'NewStrongPassword2026!',
            ]);

        $response
            ->assertOk()
            ->assertJsonMissingPath('data')
            ->assertJsonMissingPath('password');
    }

    public function test_change_password_keeps_session_alive(): void
    {
        $user = $this->createUser();

        // Login through API
        $this->postSpaJson('/api/auth/login', [
            'identifier' => 'rap@example.com',
            'password' => 'StrongPassword2026!',
        ])->assertOk();

        $this->assertAuthenticatedAs($user, 'web');

        // Change password
        $this->actingAs($user, 'web')->putSpaJson('/api/auth/password', [
            'current_password' => 'StrongPassword2026!',
            'password' => 'NewStrongPassword2026!',
            'password_confirmation' => 'NewStrongPassword2026!',
        ])->assertOk();

        // Session should still be valid
        $this->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'rap@example.com');

        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_guest_cannot_change_password(): void
    {
        $response = $this->putJson('/api/auth/password', [
            'current_password' => 'StrongPassword2026!',
            'password' => 'NewStrongPassword2026!',
            'password_confirmation' => 'NewStrongPassword2026!',
        ]);

        $response->assertUnauthorized();
    }

    public function test_new_password_can_be_used_for_login(): void
    {
        $user = $this->createUser();

        $this->actingAs($user, 'web');
        $this->putSpaJson('/api/auth/password', [
            'current_password' => 'StrongPassword2026!',
            'password' => 'NewStrongPassword2026!',
            'password_confirmation' => 'NewStrongPassword2026!',
        ])->assertOk();

        // Login with new password
        $this->postSpaJson('/api/auth/login', [
            'identifier' => 'rap@example.com',
            'password' => 'NewStrongPassword2026!',
        ])->assertOk();

        // Old password should not work
        $this->postSpaJson('/api/auth/login', [
            'identifier' => 'rap@example.com',
            'password' => 'StrongPassword2026!',
        ])->assertStatus(422);
    }
}
