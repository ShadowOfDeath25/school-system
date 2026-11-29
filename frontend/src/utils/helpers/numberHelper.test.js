import { describe, it, expect } from 'vitest';
import {
    createNormalizedInputEvent,
    toArabicNumerals,
    toArabicNumeralsIfNumeric,
    toEnglishNumerals,
} from './numberHelper';

describe('numberHelper', () => {
    describe('toArabicNumerals', () => {
        it('converts western arabic digits 0-9 to eastern arabic numerals', () => {
            expect(toArabicNumerals('0123456789')).toBe('٠١٢٣٤٥٦٧٨٩');
            expect(toArabicNumerals(12345)).toBe('١٢٣٤٥');
        });

        it('handles mixed strings containing text and numbers', () => {
            expect(toArabicNumerals('العام 2025/2026')).toBe('العام ٢٠٢٥/٢٠٢٦');
            expect(toArabicNumerals('الصف 1 فصل 2')).toBe('الصف ١ فصل ٢');
            expect(toArabicNumerals('15.5 جنيه')).toBe('١٥.٥ جنيه');
        });

        it('returns null or undefined as is', () => {
            expect(toArabicNumerals(null)).toBe(null);
            expect(toArabicNumerals(undefined)).toBe(undefined);
            expect(toArabicNumerals('')).toBe('');
        });
    });

    describe('toEnglishNumerals', () => {
        it('converts eastern arabic numerals ٠-٩ to western arabic digits 0-9', () => {
            expect(toEnglishNumerals('٠١٢٣٤٥٦٧٨٩')).toBe('0123456789');
            expect(toEnglishNumerals('٢٩٩٠١٠١')).toBe('2990101');
        });

        it('handles mixed strings', () => {
            expect(toEnglishNumerals('العام ٢٠٢٥/٢٠٢٦')).toBe('العام 2025/2026');
            expect(toEnglishNumerals('١٥.٥ جنيه')).toBe('15.5 جنيه');
        });

        it('returns null or undefined as is', () => {
            expect(toEnglishNumerals(null)).toBe(null);
            expect(toEnglishNumerals(undefined)).toBe(undefined);
            expect(toEnglishNumerals('')).toBe('');
        });
    });

    describe('toArabicNumeralsIfNumeric', () => {
        it('converts numbers and pure numeric strings', () => {
            expect(toArabicNumeralsIfNumeric(42)).toBe('٤٢');
            expect(toArabicNumeralsIfNumeric('123.45')).toBe('١٢٣.٤٥');
            expect(toArabicNumeralsIfNumeric('2025/2026')).toBe('٢٠٢٥/٢٠٢٦');
        });

        it('converts digits mixed with Arabic text', () => {
            expect(toArabicNumeralsIfNumeric('الصف 3')).toBe('الصف ٣');
            expect(toArabicNumeralsIfNumeric('150 جنيه')).toBe('١٥٠ جنيه');
        });

        it('preserves strings containing Latin letters, @, or underscores', () => {
            expect(toArabicNumeralsIfNumeric('Room 3/A')).toBe('Room 3/A');
            expect(toArabicNumeralsIfNumeric('user123@example.com')).toBe('user123@example.com');
            expect(toArabicNumeralsIfNumeric('CODE_01')).toBe('CODE_01');
            expect(toArabicNumeralsIfNumeric('SEED00001234')).toBe('SEED00001234');
        });

        it('returns null, undefined, or non-string/non-number values unchanged', () => {
            expect(toArabicNumeralsIfNumeric(null)).toBe(null);
            expect(toArabicNumeralsIfNumeric(undefined)).toBe(undefined);
            expect(toArabicNumeralsIfNumeric('')).toBe('');
            const obj = { a: 1 };
            expect(toArabicNumeralsIfNumeric(obj)).toBe(obj);
        });
    });

    describe('createNormalizedInputEvent', () => {
        it('clones event target with normalized value without mutating original event', () => {
            const originalEvent = {
                target: { name: 'amount', value: '٥٠٠', type: 'text', checked: false },
                currentTarget: null,
            };

            const cloned = createNormalizedInputEvent(originalEvent, '500', 'fallback');

            expect(cloned.target.value).toBe('500');
            expect(cloned.target.name).toBe('amount');
            expect(originalEvent.target.value).toBe('٥٠٠');
        });
    });
});
