<?php

namespace App\Support;

final class Money
{
    public const MAX_PAISA = 1_000_000_000_000;

    private const BENGALI_DIGITS = ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9'];

    /**
     * Converts a taka amount such as "১,২৫০.৫" or "1250.50" to integer paisa without floating point.
     * Returns null for anything that is not a nonnegative amount with at most two decimals.
     */
    public static function parseTaka(mixed $value): ?int
    {
        if (is_int($value)) {
            $value = (string) $value;
        }
        if (! is_string($value)) {
            return null;
        }
        $value = str_replace([',', '٬', ' '], '', strtr(trim($value), self::BENGALI_DIGITS));
        if (! preg_match('/\A(\d{1,11})(?:\.(\d{1,2}))?\z/', $value, $parts)) {
            return null;
        }
        $paisa = (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '0', 2, '0');

        return $paisa <= self::MAX_PAISA ? $paisa : null;
    }
}
