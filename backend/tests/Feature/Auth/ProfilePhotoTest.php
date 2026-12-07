<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfilePhotoTest extends TestCase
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

        Storage::fake('local');
        Storage::fake('public');
    }

    private function createUser(array $attributes = []): User
    {
        return User::create(array_merge([
            'name' => 'Rap Test',
            'email' => 'rap@example.com',
            'password' => 'StrongPassword2026!',
        ], $attributes));
    }

    private function uploadPhoto(
        User $user,
        UploadedFile $photo,
        array $extra = []
    ) {
        return $this->actingAs($user, 'web')
            ->withHeader('Origin', 'http://localhost:5173')
            ->withHeader('Accept', 'application/json')
            ->post('/api/profile/photo', array_merge(
                $extra,
                ['photo' => $photo]
            ));
    }

    public function test_authenticated_user_can_upload_profile_photo(): void
    {
        $user = $this->createUser();

        $response = $this->uploadPhoto(
            $user,
            UploadedFile::fake()->image('avatar.png', 400, 400)
        );

        $response
            ->assertOk()
            ->assertJsonPath('data.has_profile_photo', true)
            ->assertHeader('Cache-Control', 'no-store, private');

        $user->refresh();

        $path = $user->profile_photo_path;

        $this->assertNotNull($path);

        $this->assertStringStartsWith(
            "profile-photos/users/{$user->id}/",
            $path
        );

        Storage::disk('local')->assertExists($path);
        Storage::disk('public')->assertMissing($path);

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'profile_photo_path' => $path,
        ]);
    }

    public function test_profile_photo_upload_rejects_files_larger_than_2mb(): void
    {
        $user = $this->createUser();

        $response = $this->uploadPhoto(
            $user,
            UploadedFile::fake()
                ->image('large.png')
                ->size(2049)
        );

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors('photo');

        $this->assertNull($user->fresh()->profile_photo_path);
    }

    public function test_profile_photo_upload_rejects_non_image_files(): void
    {
        $user = $this->createUser();

        $response = $this->uploadPhoto(
            $user,
            UploadedFile::fake()->create(
                'document.txt',
                100,
                'text/plain'
            )
        );

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors('photo');

        $this->assertNull($user->fresh()->profile_photo_path);
    }

    public function test_profile_photo_upload_rejects_oversized_dimensions(): void
    {
        $user = $this->createUser();

        $response = $this->uploadPhoto(
            $user,
            UploadedFile::fake()->image(
                'oversized.png',
                4097,
                100
            )
        );

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors('photo');

        $this->assertNull($user->fresh()->profile_photo_path);
    }

    public function test_authenticated_user_can_replace_existing_photo(): void
    {
        $user = $this->createUser();

        $this->uploadPhoto(
            $user,
            UploadedFile::fake()->image('first.png')
        )->assertOk();

        $oldPath = $user->fresh()->profile_photo_path;

        Storage::disk('local')->assertExists($oldPath);

        $this->uploadPhoto(
            $user,
            UploadedFile::fake()->image('second.png')
        )->assertOk();

        $newPath = $user->fresh()->profile_photo_path;

        $this->assertNotNull($newPath);
        $this->assertNotSame($oldPath, $newPath);

        Storage::disk('local')->assertMissing($oldPath);
        Storage::disk('local')->assertExists($newPath);
    }

    public function test_authenticated_user_can_view_own_photo(): void
    {
        $user = $this->createUser();

        $this->uploadPhoto(
            $user,
            UploadedFile::fake()->image('avatar.png')
        )->assertOk();

        $response = $this->actingAs($user, 'web')
            ->withHeader('Accept', 'image/*')
            ->get('/api/profile/photo');

        $response
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_user_without_photo_receives_not_found(): void
    {
        $user = $this->createUser();

        $response = $this->actingAs($user, 'web')
            ->getJson('/api/profile/photo');

        $response
            ->assertNotFound()
            ->assertJsonPath(
                'message',
                'Foto profil belum tersedia.'
            );

        $response->assertHeader(
            'Cache-Control',
            'no-store, private'
        );
    }

    public function test_authenticated_user_can_delete_own_photo(): void
    {
        $user = $this->createUser();

        $this->uploadPhoto(
            $user,
            UploadedFile::fake()->image('avatar.png')
        )->assertOk();

        $oldPath = $user->fresh()->profile_photo_path;

        Storage::disk('local')->assertExists($oldPath);

        $response = $this->actingAs($user, 'web')
            ->deleteJson('/api/profile/photo');

        $response
            ->assertOk()
            ->assertJsonPath('data.has_profile_photo', false);

        $this->assertNull(
            $user->fresh()->profile_photo_path
        );

        Storage::disk('local')->assertMissing($oldPath);
    }

    public function test_user_cannot_view_another_users_photo(): void
    {
        $owner = $this->createUser();

        // Simpan foto milik pengguna pertama.
        $photo = UploadedFile::fake()->image('owner.png');

        $ownerPath = $photo->store(
            "profile-photos/users/{$owner->id}",
            'local'
        );

        $owner->forceFill([
            'profile_photo_path' => $ownerPath,
        ])->save();

        Storage::disk('local')->assertExists($ownerPath);

        // Buat pengguna kedua.
        $anotherUser = $this->createUser([
            'name' => 'Another User',
            'email' => 'another@example.com',
        ]);

        // Gunakan session guard, bukan Sanctum personal access token.
        $response = $this->actingAs($anotherUser, 'web')
            ->withHeader('Origin', 'http://localhost:5173')
            ->withHeader('Accept', 'application/json')
            ->getJson('/api/profile/photo?user_id='.$owner->id);

        // Pengguna kedua tidak mempunyai foto.
        $response->assertNotFound();

        // Foto pengguna pertama tetap aman.
        Storage::disk('local')->assertExists($ownerPath);

        $this->assertNull(
            $anotherUser->fresh()->profile_photo_path
        );
    }

    public function test_upload_ignores_user_id_and_path_from_request(): void
    {
        $user = $this->createUser();

        $anotherUser = $this->createUser([
            'name' => 'Another User',
            'email' => 'another@example.com',
        ]);

        $response = $this->uploadPhoto(
            $user,
            UploadedFile::fake()->image('avatar.png'),
            [
                'user_id' => $anotherUser->id,
                'profile_photo_path' => "profile-photos/users/{$anotherUser->id}/fake.png",
            ]
        );

        $response->assertOk();

        $path = $user->fresh()->profile_photo_path;

        $this->assertStringStartsWith(
            "profile-photos/users/{$user->id}/",
            $path
        );

        $this->assertNull(
            $anotherUser->fresh()->profile_photo_path
        );
    }

    public function test_profile_payload_does_not_expose_internal_photo_path(): void
    {
        $user = $this->createUser();

        $this->uploadPhoto(
            $user,
            UploadedFile::fake()->image('avatar.png')
        )->assertOk();

        $response = $this->actingAs($user, 'web')
            ->getJson('/api/auth/me');

        $response
            ->assertOk()
            ->assertJsonPath('data.has_profile_photo', true)
            ->assertJsonMissingPath('data.profile_photo_path');
    }

    public function test_guest_cannot_manage_profile_photo(): void
    {
        $this->withHeader('Accept', 'application/json')
            ->post('/api/profile/photo', [
                'photo' => UploadedFile::fake()->image('avatar.png'),
            ])
            ->assertUnauthorized();

        $this->getJson('/api/profile/photo')
            ->assertUnauthorized();

        $this->deleteJson('/api/profile/photo')
            ->assertUnauthorized();
    }
}
