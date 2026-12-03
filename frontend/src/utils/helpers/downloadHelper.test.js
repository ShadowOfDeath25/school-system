import { describe, it, expect } from 'vitest';
import { extractDownloadFilename } from './downloadHelper.js';

describe('extractDownloadFilename', () => {
    it('prefers and decodes RFC 5987 UTF-8 Arabic filenames', () => {
        const header =
            'attachment; filename="kshf tnsyk altlamyth - 01-12-2026.xlsx"; ' +
            "filename*=utf-8''%D9%83%D8%B4%D9%81%20%D8%AA%D9%86%D8%B3%D9%8A%D9%82%20%D8%A7%D9%84%D8%AA%D9%84%D8%A7%D9%85%D9%8A%D8%B0%20-%2001-12-2026.xlsx";

        expect(extractDownloadFilename(header, 'fallback.xlsx')).toBe(
            'كشف تنسيق التلاميذ - 01-12-2026.xlsx'
        );
    });

    it('falls back to quoted or unquoted ASCII filename when filename* is absent', () => {
        expect(extractDownloadFilename('attachment; filename="classroom_roster.xlsx"', 'fallback.xlsx')).toBe(
            'classroom_roster.xlsx'
        );
        expect(extractDownloadFilename('attachment; filename=arrears.xlsx', 'fallback.xlsx')).toBe(
            'arrears.xlsx'
        );
    });

    it('returns fallback when content-disposition header is missing', () => {
        expect(extractDownloadFilename(undefined, 'fallback.xlsx')).toBe('fallback.xlsx');
    });
});
