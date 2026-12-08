<?php

namespace App\Enums;

enum Semester: string
{
    case First = 'الأول';
    case Second = 'الثاني';
    case YearLong = 'طوال العام';

    public static function normalize(?string $semester): self
    {
        if ($semester === null || $semester === '' || $semester === 'طوال العام') {
            return self::YearLong;
        }

        // Normalize legacy spelling "الاول" to "الأول"
        $normalized = trim($semester);
        if ($normalized === 'الاول' || $normalized === 'الأول') {
            return self::First;
        }

        if ($normalized === 'الثاني') {
            return self::Second;
        }

        // If it's already a valid value, return it
        return match ($normalized) {
            'الأول' => self::First,
            'الثاني' => self::Second,
            'طوال العام' => self::YearLong,
            default => self::YearLong,
        };
    }

    /**
     * Returns the conflicting scopes for a given semester.
     * For a semester, returns [self, YearLong].
     * For YearLong, returns all three values.
     */
    public function conflictingScopes(): array
    {
        return match ($this) {
            self::First, self::Second => [$this, self::YearLong],
            self::YearLong => [self::First, self::Second, self::YearLong],
        };
    }
}
