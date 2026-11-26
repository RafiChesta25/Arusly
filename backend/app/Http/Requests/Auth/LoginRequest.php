<?php

namespace App\Http\Requests\Auth;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    /**
     * Allow login requests.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Normalize the login identifier.
     */
    protected function prepareForValidation(): void
    {
        $identifier = $this->input('identifier');

        if (! is_string($identifier)) {
            return;
        }

        $identifier = trim($identifier);

        // Normalize email.
        if (str_contains($identifier, '@')) {
            $identifier = strtolower($identifier);
        } else {
            // Normalize phone number.
            $identifier = $this->normalizePhone($identifier);
        }

        $this->merge([
            'identifier' => $identifier,
        ]);
    }

    /**
     * Normalize Indonesian phone numbers.
     */
    private function normalizePhone(string $phone): string
    {
        $phone = preg_replace('/[\s().-]+/', '', $phone);

        if ($phone === '') {
            return '';
        }

        if (str_starts_with($phone, '00')) {
            return '+' . substr($phone, 2);
        }

        if (str_starts_with($phone, '0')) {
            return '+62' . substr($phone, 1);
        }

        if (str_starts_with($phone, '62')) {
            return '+' . $phone;
        }

        return $phone;
    }

    /**
     * Login validation rules.
     */
    public function rules(): array
    {
        return [
            'identifier' => [
                'bail',
                'required',
                'string',
                'max:255',

                function (
                    string $attribute,
                    mixed $value,
                    Closure $fail
                ): void {
                    if (str_contains($value, '@')) {
                        if (! filter_var($value, FILTER_VALIDATE_EMAIL)) {
                            $fail('Format email tidak valid.');
                        }

                        return;
                    }

                    if (! preg_match('/^\+[1-9][0-9]{7,14}$/', $value)) {
                        $fail('Format nomor HP tidak valid.');
                    }
                },
            ],

            'password' => [
                'bail',
                'required',
                'string',
                'max:128',
            ],

            'remember' => [
                'sometimes',
                'boolean',
            ],
        ];
    }

    /**
     * Custom validation messages.
     */
    public function messages(): array
    {
        return [
            'identifier.required' => 'Email atau nomor HP wajib diisi.',
            'identifier.max' => 'Email atau nomor HP terlalu panjang.',

            'password.required' => 'Password wajib diisi.',
            'password.max' => 'Password maksimal 128 karakter.',

            'remember.boolean' => 'Pilihan ingat saya tidak valid.',
        ];
    }
}
