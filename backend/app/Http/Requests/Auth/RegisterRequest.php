<?php

namespace App\Http\Requests\Auth;

use App\Rules\NotCommonPassword;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegisterRequest extends FormRequest
{
    /**
     * Allow registration requests.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Normalize user input before validation.
     *
     * Indonesian local numbers starting with 08
     * are converted to international +62 format.
     */
    protected function prepareForValidation(): void
    {
        $name = $this->input('name');
        $email = $this->input('email');
        $phone = $this->input('phone');

        $this->merge([
            'name' => is_string($name)
                ? preg_replace('/\s+/u', ' ', trim($name))
                : $name,

            'email' => is_string($email)
                ? strtolower(trim($email))
                : $email,

            'phone' => $this->normalizePhone($phone),
        ]);
    }

    /**
     * Normalize Indonesian and international phone numbers.
     */
    private function normalizePhone(mixed $phone): mixed
    {
        if (! is_string($phone)) {
            return $phone;
        }

        $phone = preg_replace('/[\s().-]+/', '', trim($phone));

        if ($phone === '') {
            return null;
        }

        if (str_starts_with($phone, '00')) {
            $phone = '+' . substr($phone, 2);
        } elseif (str_starts_with($phone, '0')) {
            $phone = '+62' . substr($phone, 1);
        } elseif (str_starts_with($phone, '62')) {
            $phone = '+' . $phone;
        }

        return $phone;
    }

    /**
     * Registration validation rules.
     */
    public function rules(): array
    {
        return [
            'name' => [
                'bail',
                'required',
                'string',
                'min:2',
                'max:100',
            ],

            'email' => [
                'bail',
                'nullable',
                'required_without:phone',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email'),
            ],

            'phone' => [
                'bail',
                'nullable',
                'required_without:email',
                'string',
                'regex:/^\+[1-9][0-9]{7,14}$/',
                'max:20',
                Rule::unique('users', 'phone'),
            ],

            'password' => [
                'required',
                'string',
                'min:12',
                'max:128',
                'confirmed',
                new NotCommonPassword,
            ],

            'terms' => [
                'accepted',
            ],
        ];
    }

    /**
     * Custom validation messages.
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama lengkap wajib diisi.',
            'name.min' => 'Nama minimal 2 karakter.',
            'name.max' => 'Nama maksimal 100 karakter.',

            'email.required_without' => 'Email atau nomor HP wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email sudah digunakan.',

            'phone.required_without' => 'Email atau nomor HP wajib diisi.',
            'phone.regex' => 'Format nomor HP tidak valid.',
            'phone.unique' => 'Nomor HP sudah digunakan.',

            'password.required' => 'Password wajib diisi.',
            'password.min' => 'Password minimal 12 karakter.',
            'password.max' => 'Password maksimal 128 karakter.',
            'password.confirmed' => 'Konfirmasi password tidak cocok.',

            'terms.accepted' => 'Kamu harus menyetujui syarat dan ketentuan.',
        ];
    }
}
