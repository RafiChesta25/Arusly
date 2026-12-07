<?php

namespace App\Http\Requests\Profile;

use Illuminate\Foundation\Http\FormRequest;

class UploadProfilePhotoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'photo' => [
                'required',
                'file',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:2048',
                'dimensions:max_width=4096,max_height=4096',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'photo.required' => 'Foto profil wajib dipilih.',
            'photo.image' => 'File harus berupa gambar yang valid.',
            'photo.mimes' => 'Format foto harus JPG, PNG, atau WebP.',
            'photo.max' => 'Ukuran foto maksimal 2 MB.',
            'photo.dimensions' => 'Dimensi foto terlalu besar.',
        ];
    }

    public function attributes(): array
    {
        return [
            'photo' => 'foto profil',
        ];
    }
}
