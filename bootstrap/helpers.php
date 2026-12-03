<?php

if (! function_exists('getGradeNumber')) {
    function getGradeNumber(int $grade): int
    {
        return match (true) {
            $grade < 1, $grade > 11 => throw new Error('Invalid Grade Number'),
            $grade <= 2 => $grade,
            $grade <= 8 => $grade - 2,
            $grade <= 11 => $grade - 8,
        };
    }

}
if (! function_exists('getLevel')) {
    function getLevel(int $grade): string
    {
        return match ($grade) {
            1, 2 => 'رياض أطفال',
            3, 4, 5, 6 => 'ابتدائي',
            7, 8, 9, 10, 11 => 'اعدادي',
            default => throw new Error('Invalid Grade Number')
        };
    }
}
if (! function_exists('fileDataUri')) {
    /**
     * Encode a local file as a data URI so PDF rendering never has to read it from disk.
     * Browsershot 5.5+ blocks file:// requests when rendering HTML.
     */
    function fileDataUri(?string $path, ?string $basePath = null): ?string
    {
        if (! $path) {
            return null;
        }

        $realPath = realpath($path);
        if (! $realPath || ! is_file($realPath)) {
            return null;
        }

        $allowedBases = array_filter([
            realpath(public_path()),
            realpath(storage_path('app')),
            $basePath ? realpath($basePath) : null,
        ]);

        $isAllowed = false;
        foreach ($allowedBases as $base) {
            if (str_starts_with($realPath, $base . DIRECTORY_SEPARATOR)) {
                $isAllowed = true;
                break;
            }
        }

        if (! $isAllowed) {
            return null;
        }

        $mime = match (strtolower(pathinfo($realPath, PATHINFO_EXTENSION))) {
            'ttf' => 'font/ttf',
            'otf' => 'font/otf',
            'woff' => 'font/woff',
            'woff2' => 'font/woff2',
            'svg' => 'image/svg+xml',
            default => mime_content_type($realPath) ?: 'application/octet-stream',
        };

        return 'data:'.$mime.';base64,'.base64_encode(file_get_contents($realPath));
    }
}
if (! function_exists('pdfInlineCss')) {
    /**
     * Report stylesheets with every local url() replaced by a data URI.
     */
    function pdfInlineCss(): string
    {
        $dir = public_path('css');
        $css = '';

        foreach (['pdf.css', 'pdf-fonts.css'] as $file) {
            $filePath = "$dir/$file";
            if (! is_file($filePath)) {
                continue;
            }

            $content = file_get_contents($filePath);

            $css .= preg_replace_callback(
                '/url\(\s*([\'"]?)([^\'")]+)\1\s*\)/',
                function (array $match) use ($dir) {
                    if (preg_match('#^(data:|https?://)#', $match[2])) {
                        return $match[0];
                    }

                    $uri = fileDataUri(realpath("$dir/{$match[2]}") ?: null);

                    return $uri ? "url('$uri')" : $match[0];
                },
                $content
            )."\n";
        }

        return $css;
    }
}
if (! function_exists('generateReportUUID')) {
    function generateReportUUID(): array
    {
        $uuid = Str::uuid()->toString();
        $filePath = "reports/$uuid.pdf";
        $dir = storage_path('app/reports');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        return ['uuid' => $uuid, 'filePath' => $filePath];
    }
}
if (! function_exists('chunkReportSubjects')) {
    /**
     * Partition subjects into sub-table groups without splitting a subject,
     * keeping each group's unit count within $maxUnits when possible.
     *
     * @param  iterable<int, mixed>  $subjects
     * @param  callable(mixed): int  $unitsPerSubject
     * @return array<int, array{subjects: array<int, mixed>, offset: int, length: int}>
     */
    function chunkReportSubjects(iterable $subjects, callable $unitsPerSubject, int $maxUnits = 10): array
    {
        $items = [];
        foreach ($subjects as $subject) {
            $items[] = $subject;
        }

        if ($items === []) {
            return [[
                'subjects' => [],
                'offset' => 0,
                'length' => 0,
            ]];
        }

        $chunks = [];
        $currentSubjects = [];
        $currentOffset = 0;
        $currentLength = 0;
        $runningOffset = 0;

        foreach ($items as $subject) {
            $units = max(1, (int) $unitsPerSubject($subject));
            if ($currentSubjects !== [] && ($currentLength + $units) > $maxUnits) {
                $chunks[] = [
                    'subjects' => $currentSubjects,
                    'offset' => $currentOffset,
                    'length' => $currentLength,
                ];
                $currentSubjects = [];
                $currentOffset = $runningOffset;
                $currentLength = 0;
            }

            $currentSubjects[] = $subject;
            $currentLength += $units;
            $runningOffset += $units;
        }

        if ($currentSubjects !== []) {
            $chunks[] = [
                'subjects' => $currentSubjects,
                'offset' => $currentOffset,
                'length' => $currentLength,
            ];
        }

        return $chunks;
    }
}
if (! function_exists('formatPdfDateRtl')) {
    /**
     * Format a date as Y/m/d so Unicode BiDi in RTL PDF templates renders
     * day-month-year from right to left (e.g. ٢٠٢٤/٠٩/٠١).
     */
    function formatPdfDateRtl(mixed $value, string $fallback = '—'): string
    {
        if ($value === null || $value === '' || $value === '—') {
            return $fallback;
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y/m/d');
        }

        $raw = trim((string) $value);
        foreach (['Y/m/d', 'Y-m-d', 'd/m/Y', 'd-m-Y'] as $format) {
            try {
                $parsed = \Carbon\Carbon::createFromFormat($format, $raw);
                if ($parsed !== false && $parsed->format($format) === $raw) {
                    return $parsed->format('Y/m/d');
                }
            } catch (\Throwable) {
            }
        }

        try {
            return \Carbon\Carbon::parse($raw)->format('Y/m/d');
        } catch (\Throwable) {
            return $raw;
        }
    }
}
if (! function_exists('academicYearStartYear')) {
    function academicYearStartYear(string $academicYear): int
    {
        $parts = explode('-', str_replace(' ', '', $academicYear));

        return (int) ($parts[0] ?: date('Y'));
    }
}
