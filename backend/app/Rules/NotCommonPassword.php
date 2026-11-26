<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class NotCommonPassword implements ValidationRule
{
    /**
     * Word list, loaded once per process.
     */
    private static ?array $common = null;

    /**
     * Reject passwords from a small local list of the most common ones.
     *
     * shortcut: the list holds 484 common passwords of 12-20 characters, taken
     * from the top 100k leaked-password lists. It is not a breach database and
     * does not cover longer or uncommon-but-leaked passwords; regenerate it
     * from a bigger ranked list when that gap matters.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        self::$common ??= array_flip(array_map(
            'trim',
            file(resource_path('security/common-passwords.txt'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES)
        ));

        if (isset(self::$common[mb_strtolower($value)])) {
            $fail('Password terlalu umum dan mudah ditebak. Pilih password lain.');
        }
    }
}
