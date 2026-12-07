<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Profile\UploadProfilePhotoRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ProfilePhotoController extends Controller
{
    /**
     * Upload or replace the authenticated user's profile photo.
     */
    public function store(UploadProfilePhotoRequest $request): JsonResponse
    {
        $user = $request->user();
        $disk = Storage::disk('local');

        $directory = "profile-photos/users/{$user->id}";

        $oldPath = $user->profile_photo_path;

        $newPath = $request->file('photo')->store(
            $directory,
            'local'
        );

        if (! is_string($newPath) || $newPath === '') {
            return $this->privateJson([
                'message' => 'Foto profil gagal disimpan. Silakan coba kembali.',
            ], 500);
        }

        try {
            // Explicit assignment: profile_photo_path is not fillable.
            $user->profile_photo_path = $newPath;
            $user->save();
        } catch (Throwable $exception) {
            // Remove the new file if the database update fails.
            $disk->delete($newPath);

            throw $exception;
        }

        // Delete the previous photo only after the new photo is saved.
        if ($this->isOwnedPath($oldPath, $user->id)) {
            $disk->delete($oldPath);
        }

        return $this->privateJson([
            'message' => 'Foto profil berhasil diperbarui.',
            'data' => [
                'has_profile_photo' => true,
            ],
        ]);
    }

    /**
     * Stream the authenticated user's private profile photo.
     */

    /**
     * Stream the authenticated user's private profile photo.
     */
    public function show(Request $request)
    {
        $user = $request->user();
        $disk = Storage::disk('local');

        $path = $user->profile_photo_path;

        if (
            ! $this->isOwnedPath($path, $user->id) ||
            ! $disk->exists($path)
        ) {
            return $this->privateJson([
                'message' => 'Foto profil belum tersedia.',
            ], 404);
        }

        $mime = $disk->mimeType($path);

        $extensions = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        ];

        if (! isset($extensions[$mime])) {
            return $this->privateJson([
                'message' => 'File foto profil tidak valid.',
            ], 404);
        }

        $absolutePath = $disk->path($path);

        if (! is_file($absolutePath) || ! is_readable($absolutePath)) {
            return $this->privateJson([
                'message' => 'Foto profil tidak dapat dibaca.',
            ], 404);
        }

        $extension = $extensions[$mime];

        $headers = [
            ...$this->privateHeaders(),
            'Content-Type' => $mime,
            'Content-Disposition' => "inline; filename=\"profile-photo.{$extension}\"",
        ];

        $response = response()->file($absolutePath, $headers);

        // response()->file() menimpa Cache-Control menjadi public; paksa tetap private.
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    /**
     * Remove the authenticated user's profile photo.
     */
    public function destroy(Request $request): JsonResponse
    {
        $user = $request->user();
        $disk = Storage::disk('local');

        $oldPath = $user->profile_photo_path;

        $user->profile_photo_path = null;
        $user->save();

        if ($this->isOwnedPath($oldPath, $user->id)) {
            $disk->delete($oldPath);
        }

        return $this->privateJson([
            'message' => 'Foto profil berhasil dihapus.',
            'data' => [
                'has_profile_photo' => false,
            ],
        ]);
    }

    /**
     * Ensure a file path belongs to the authenticated user.
     */
    private function isOwnedPath(?string $path, int $userId): bool
    {
        if (! is_string($path) || $path === '') {
            return false;
        }

        $prefix = "profile-photos/users/{$userId}/";

        return str_starts_with($path, $prefix);
    }

    /**
     * Private cache headers for profile photo responses.
     */
    private function privateHeaders(): array
    {
        return [
            'Cache-Control' => 'no-store, private',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ];
    }

    /**
     * Return a private JSON response.
     */
    private function privateJson(
        array $data,
        int $status = 200
    ): JsonResponse {
        return response()
            ->json($data, $status)
            ->withHeaders($this->privateHeaders());
    }
}
