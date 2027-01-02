<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class TakaInput
{
    /** @param list<string> $fields */
    public static function normalize(Request $request, array $fields): void
    {
        $amounts = $request->input('taka', []);
        if (! is_array($amounts)) {
            throw ValidationException::withMessages(['taka' => __('interface.invalid_taka')]);
        }

        foreach ($fields as $field) {
            if (! array_key_exists($field, $amounts)) {
                continue;
            }

            $value = $amounts[$field];
            $paisa = $value === null ? null : Money::parseTaka($value);
            if ($request->has($field) || ($value !== null && $paisa === null)) {
                throw ValidationException::withMessages([$field => __('interface.invalid_taka')]);
            }

            $request->merge([$field => $paisa]);
        }
    }
}
