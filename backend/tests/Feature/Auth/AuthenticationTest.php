<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Configure the frontend domain for Sanctum SPA testing.
     */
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

    /**
     * Helper to create a test user.
     */
    private function createUser(array $attributes = []): User
    {
        return User::create(array_merge([
            'name' => 'Rap Test',
            'email' => 'rap@example.com',
            'password' => 'StrongPassword2026!',
        ], $attributes));
    }

    /**
     * Send request from the trusted Vue SPA origin.
     */
    private function postSpaJson(
        string $uri,
        array $data = []
    ) {
        return $this->withHeader(
            'Origin',
            'http://localhost:5173'
        )->postJson($uri, $data);
    }

    // =========================================================
    // REGISTRATION TESTS
    // =========================================================

    public function test_user_can_register_using_email(): void
    {
        $response = $this->postJson('/api/auth/register', [
            'name' => 'Rap Test',
            'email' => 'RAP@example.com',
            'password' => 'StrongPassword2026!',
            'password_confirmation' => 'StrongPassword2026!',
            'terms' => true,

            // Untrusted verification fields must be ignored.
            'email_verified_at' => now()->toDateTimeString(),
            'phone_verified_at' => now()->toDateTimeString(),
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('data.email', 'rap@example.com')
            ->assertJsonPath('data.email_verified', false)
            ->assertJsonMissingPath('data.password')
            ->assertJsonMissingPath('data.email_verified_at');

        $this->assertDatabaseHas('users', [
            'name' => 'Rap Test',
            'email' => 'rap@example.com',
            'phone' => null,
            'email_verified_at' => null,
            'phone_verified_at' => null,
        ]);

        $user = User::where('email', 'rap@example.com')->firstOrFail();

        $this->assertTrue(
            Hash::check('StrongPassword2026!', $user->password)
        );
    }

    public function test_user_can_register_using_phone(): void
    {
        $response = $this->postJson('/api/auth/register', [
            'name' => 'Rap Phone',
            'phone' => '0812-3456-7890',
            'password' => 'StrongPassword2026!',
            'password_confirmation' => 'StrongPassword2026!',
            'terms' => true,
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('data.email', null)
            ->assertJsonPath('data.phone', '+6281234567890')
            ->assertJsonPath('data.phone_verified', false);

        $this->assertDatabaseHas('users', [
            'name' => 'Rap Phone',
            'email' => null,
            'phone' => '+6281234567890',
        ]);
    }

    public function test_registration_rejects_duplicate_email(): void
    {
        $this->createUser();

        $response = $this->postJson('/api/auth/register', [
            'name' => 'Another User',
            'email' => 'RAP@example.com',
            'password' => 'StrongPassword2026!',
            'password_confirmation' => 'StrongPassword2026!',
            'terms' => true,
        ]);

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->assertDatabaseCount('users', 1);
    }

    public function test_registration_rejects_duplicate_normalized_phone(): void
    {
        $this->createUser([
            'email' => null,
            'phone' => '+6281234567890',
        ]);

        $response = $this->postJson('/api/auth/register', [
            'name' => 'Another Phone User',
            'phone' => '0812 3456 7890',
            'password' => 'StrongPassword2026!',
            'password_confirmation' => 'StrongPassword2026!',
            'terms' => true,
        ]);

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors('phone');

        $this->assertDatabaseCount('users', 1);
    }

    public function test_registration_rejects_missing_contact_method(): void
    {
        $response = $this->postJson('/api/auth/register', [
            'name' => 'No Contact',
            'password' => 'StrongPassword2026!',
            'password_confirmation' => 'StrongPassword2026!',
            'terms' => true,
        ]);

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'email',
                'phone',
            ]);

        $this->assertDatabaseCount('users', 0);
    }

    public function test_registration_rejects_short_password(): void
    {
        $response = $this->postJson('/api/auth/register', [
            'name' => 'Weak Password',
            'email' => 'weak@example.com',
            'password' => 'short',
            'password_confirmation' => 'short',
            'terms' => true,
        ]);

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');
    }

    public function test_registration_rejects_password_mismatch(): void
    {
        $response = $this->postJson('/api/auth/register', [
            'name' => 'Mismatch User',
            'email' => 'mismatch@example.com',
            'password' => 'StrongPassword2026!',
            'password_confirmation' => 'DifferentPassword2026!',
            'terms' => true,
        ]);

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');
    }

    public function test_registration_requires_terms_acceptance(): void
    {
        $response = $this->postJson('/api/auth/register', [
            'name' => 'Terms User',
            'email' => 'terms@example.com',
            'password' => 'StrongPassword2026!',
            'password_confirmation' => 'StrongPassword2026!',
        ]);

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors('terms');
    }

    public function test_registration_rejects_eleven_character_password(): void
    {
        $password = str_repeat('a', 11);

        $response = $this->postJson('/api/auth/register', [
            'name' => 'Eleven Chars',
            'email' => 'eleven@example.com',
            'password' => $password,
            'password_confirmation' => $password,
            'terms' => true,
        ]);

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');

        $this->assertDatabaseCount('users', 0);
    }

    public function test_registration_accepts_twelve_character_password(): void
    {
        // No character-class rule is required; length is the only rule.
        $password = 'qzrtmbvxkpwl';

        $this->postJson('/api/auth/register', [
            'name' => 'Twelve Chars',
            'email' => 'twelve@example.com',
            'password' => $password,
            'password_confirmation' => $password,
            'terms' => true,
        ])->assertCreated();

        $this->assertDatabaseHas('users', ['email' => 'twelve@example.com']);
    }

    public function test_128_character_password_is_hashed_and_can_login(): void
    {
        $password = str_repeat('Aa1!', 32);

        $this->postJson('/api/auth/register', [
            'name' => 'Long Password',
            'email' => 'long@example.com',
            'password' => $password,
            'password_confirmation' => $password,
            'terms' => true,
        ])->assertCreated();

        $user = User::where('email', 'long@example.com')->firstOrFail();

        $this->assertTrue(Hash::check($password, $user->password));

        $this->postSpaJson('/api/auth/login', [
            'identifier' => 'long@example.com',
            'password' => $password,
        ])->assertOk();

        $this->assertAuthenticatedAs($user, 'web');
    }

    // =========================================================
    // PASSWORD HASHING TESTS
    // =========================================================

    public function test_registration_hashes_password_with_argon2id(): void
    {
        $password = 'StrongPassword2026!';

        $this->postJson('/api/auth/register', [
            'name' => 'Argon User',
            'email' => 'argon@example.com',
            'password' => $password,
            'password_confirmation' => $password,
            'terms' => true,
        ])->assertCreated();

        $user = User::where('email', 'argon@example.com')->firstOrFail();

        $this->assertStringStartsWith('$argon2id$', $user->password);
        $this->assertNotSame($password, $user->password);
        $this->assertDatabaseMissing('users', ['password' => $password]);
        $this->assertTrue(Hash::check($password, $user->password));
    }

    public function test_legacy_bcrypt_hash_still_logs_in_and_is_rehashed_to_argon2id(): void
    {
        $password = 'StrongPassword2026!';

        $user = $this->createUser(['email' => 'legacy@example.com']);

        // Simulate a row written before the switch to Argon2id. The model's
        // hashed cast rejects a bcrypt value under the new driver, so go raw.
        DB::table('users')->where('id', $user->id)->update([
            'password' => Hash::driver('bcrypt')->make($password),
        ]);

        $user->refresh();

        $this->assertStringStartsWith('$2y$', $user->password);

        $this->postSpaJson('/api/auth/login', [
            'identifier' => 'legacy@example.com',
            'password' => $password,
        ])->assertOk();

        $user->refresh();

        $this->assertStringStartsWith('$argon2id$', $user->password);
        $this->assertTrue(Hash::check($password, $user->password));
    }

    public function test_passwords_differing_after_72_bytes_are_different(): void
    {
        // bcrypt only reads 72 bytes, so both passwords would match it.
        $shared = str_repeat('A', 72);
        $original = $shared . 'X';
        $other = $shared . 'Y';

        $this->postJson('/api/auth/register', [
            'name' => 'Byte User',
            'email' => 'bytes@example.com',
            'password' => $original,
            'password_confirmation' => $original,
            'terms' => true,
        ])->assertCreated();

        $this->postSpaJson('/api/auth/login', [
            'identifier' => 'bytes@example.com',
            'password' => $other,
        ])->assertUnprocessable();

        $this->postSpaJson('/api/auth/login', [
            'identifier' => 'bytes@example.com',
            'password' => $original,
        ])->assertOk();
    }

    public function test_registration_rejects_a_common_password(): void
    {
        $this->postJson('/api/auth/register', [
            'name' => 'Common User',
            'email' => 'common@example.com',
            'password' => 'qwerty123456',
            'password_confirmation' => 'qwerty123456',
            'terms' => true,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password')
            ->assertJsonPath(
                'errors.password.0',
                'Password terlalu umum dan mudah ditebak. Pilih password lain.'
            );

        $this->assertDatabaseCount('users', 0);
    }

    public function test_blocklist_ignores_password_case(): void
    {
        $this->postJson('/api/auth/register', [
            'name' => 'Case User',
            'email' => 'case@example.com',
            'password' => 'QWERTY123456',
            'password_confirmation' => 'QWERTY123456',
            'terms' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    // =========================================================
    // LOGIN TESTS
    // =========================================================

    public function test_user_can_login_using_email(): void
    {
        $user = $this->createUser();

        $response = $this->postSpaJson('/api/auth/login', [
            'identifier' => 'RAP@example.com',
            'password' => 'StrongPassword2026!',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('message', 'Login berhasil.')
            ->assertJsonPath('data.email', 'rap@example.com');

        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_user_can_login_using_phone(): void
    {
        $user = $this->createUser([
            'email' => null,
            'phone' => '+6281234567890',
        ]);

        $response = $this->postSpaJson('/api/auth/login', [
            'identifier' => '0812-3456-7890',
            'password' => 'StrongPassword2026!',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('data.phone', '+6281234567890');

        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_login_rejects_incorrect_password(): void
    {
        $this->createUser();

        $response = $this->postSpaJson('/api/auth/login', [
            'identifier' => 'rap@example.com',
            'password' => 'WrongPassword2026!',
        ]);

        $response
            ->assertStatus(422)
            ->assertJsonPath(
                'message',
                'Email/nomor HP atau password tidak sesuai.'
            );

        $this->assertGuest('web');
    }

    public function test_login_is_rate_limited_after_five_failed_attempts(): void
    {
        $this->createUser();

        for ($i = 0; $i < 5; $i++) {
            $this->postSpaJson('/api/auth/login', [
                'identifier' => 'rap@example.com',
                'password' => 'WrongPassword2026!',
            ])->assertStatus(422);
        }

        $response = $this->postSpaJson('/api/auth/login', [
            'identifier' => 'rap@example.com',
            'password' => 'WrongPassword2026!',
        ]);

        $response
            ->assertStatus(429)
            ->assertJsonStructure([
                'message',
                'retry_after',
            ]);
    }

    // =========================================================
    // AUTHORIZATION TESTS
    // =========================================================

    public function test_guest_cannot_access_user_profile(): void
    {
        $response = $this->getJson('/api/auth/me');

        $response->assertUnauthorized();
    }

    public function test_authenticated_user_can_access_profile(): void
    {
        $user = $this->createUser();

        $response = $this->actingAs($user, 'web')
            ->getJson('/api/auth/me');

        $response
            ->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.email', 'rap@example.com')
            ->assertJsonMissingPath('data.password');
    }


public function test_user_can_logout(): void
{
    $user = $this->createUser();

    // Login through the actual API endpoint.
    $loginResponse = $this->postSpaJson('/api/auth/login', [
        'identifier' => 'rap@example.com',
        'password' => 'StrongPassword2026!',
    ]);

    $loginResponse->assertOk();

    $this->assertAuthenticatedAs($user, 'web');

    // Confirm profile is accessible before logout.
    $this->getJson('/api/auth/me')
        ->assertOk();

    // Perform logout through the API.
    $logoutResponse = $this->postSpaJson('/api/auth/logout');

    $logoutResponse
        ->assertOk()
        ->assertJsonPath('message', 'Logout berhasil.');

    // Clear cached guards to simulate a fresh HTTP request.
    $this->app['auth']->forgetGuards();

    // Verify the user is no longer authenticated.
    $this->getJson('/api/auth/me')
        ->assertUnauthorized();
}

}
