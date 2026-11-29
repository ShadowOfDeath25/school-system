<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\TransformsRequest;

/**
 * Converts Arabic-Indic digits in query/body input to Western digits.
 *
 * Extends TransformsRequest (like TrimStrings) so only the query and
 * request/JSON parameter bags are touched. Uploaded files live in a
 * separate bag and are never re-merged into input.
 */
class NormalizeArabicNumbers extends TransformsRequest
{
    private const SKIP_KEYS = [
        'password',
        'password_confirmation',
        'confirmPassword',
        'current_password',
        'new_password',
    ];

    protected function transform($key, $value)
    {
        $lastSegment = str_contains((string) $key, '.')
            ? substr((string) $key, strrpos((string) $key, '.') + 1)
            : (string) $key;

        if (in_array($lastSegment, self::SKIP_KEYS, true)) {
            return $value;
        }

        return is_string($value) ? self::toEnglishNumerals($value) : $value;
    }

    public static function toEnglishNumerals(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return $value;
        }

        $eastern = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
        $western = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];

        return str_replace($eastern, $western, $value);
    }

    public static function toArabicNumerals(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        $western = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
        $eastern = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];

        return str_replace($western, $eastern, (string) $value);
    }
}
