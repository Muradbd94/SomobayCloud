<?php

namespace App\Auth;

use Illuminate\Support\Str;

final class LoginIdentifier
{
    /** @return array{column: 'email'|'mobile'|'member_number', value: string}|null */
    public static function parse(string $identifier): ?array
    {
        $identifier = trim($identifier);

        if ($identifier === '' || strlen($identifier) > 255) {
            return null;
        }

        if (str_contains($identifier, '@')) {
            return ['column' => 'email', 'value' => Str::lower($identifier)];
        }

        $identifier = strtr($identifier, [
            '০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4',
            '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9',
        ]);

        if (preg_match('/^(?:\+?88)?(01[0-9]{9})$/D', $identifier, $matches) === 1) {
            return ['column' => 'mobile', 'value' => $matches[1]];
        }

        if (preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_-]{0,63}$/D', $identifier) === 1) {
            return ['column' => 'member_number', 'value' => Str::upper($identifier)];
        }

        return null;
    }
}
