import { describe, it, expect } from 'vitest';
import {
    SCHEDULE_TYPES,
    GENERATION_MODES,
    STATUS_META,
    COLLECTION_BUCKETS,
    sumRows,
    hasRowSumMismatch,
    canEditRow,
    minRowAmount,
    formatInstallmentDate,
    formatMoney,
    todayLocalIso,
} from './installmentHelpers.js';

describe('installmentHelpers', () => {
    it('sums rows cent-exact even with string amounts', () => {
        const total = sumRows([
            { amount: '333.33' },
            { amount: '333.33' },
            { amount: '333.34' },
        ]);
        expect(total).toBe(1000);
    });

    it('detects row sum mismatches outside 0.01 tolerance', () => {
        const rows = [{ amount: 500 }, { amount: 500 }];
        expect(hasRowSumMismatch(rows, 1000)).toBe(false);
        expect(hasRowSumMismatch(rows, 1000.01)).toBe(false);
        expect(hasRowSumMismatch(rows, 1000.05)).toBe(true);
    });

    it('controls editability and minimum amount for installment rows', () => {
        expect(canEditRow({ amount: 500, paid_amount: 0 })).toBe(true);
        expect(canEditRow({ amount: 500, paid_amount: 200 })).toBe(true);
        expect(canEditRow({ amount: 500, paid_amount: 500 })).toBe(false);

        expect(minRowAmount({ paid_amount: 0 })).toBe(0);
        expect(minRowAmount({ paid_amount: '250.5' })).toBe(250.5);
    });

    it('exposes Arabic metadata for all schedules, modes, buckets, and statuses including within_grace', () => {
        expect(Object.keys(SCHEDULE_TYPES)).toEqual(['weekly', 'monthly', 'per_semester']);
        expect(Object.keys(GENERATION_MODES)).toEqual(['count', 'fixed_amount']);
        expect(COLLECTION_BUCKETS.map((b) => b.value)).toEqual([
            'overdue',
            'due_today',
            'due_this_week',
            'due_this_month',
            'all_unpaid',
        ]);
        expect(Object.keys(STATUS_META)).toEqual([
            'paid',
            'overdue',
            'due_today',
            'within_grace',
            'partial',
            'upcoming',
        ]);
        expect(STATUS_META.within_grace.label).toBe('ضمن فترة السماح');
        expect(formatInstallmentDate('2026-10-05')).toContain('/');
        expect(formatInstallmentDate(null)).toBe('—');
        expect(formatInstallmentDate('')).toBe('—');
    });

    it('formats todayLocalIso as YYYY-MM-DD and handles formatMoney and float edit boundaries', () => {
        expect(todayLocalIso()).toMatch(/^\d{4}-\d{2}-\d{2}$/);
        expect(formatMoney(1234.5)).toBeTruthy();
        expect(formatMoney(NaN)).toBe('—');
        expect(canEditRow({ amount: 500, paid_amount: 499.9995 })).toBe(false);
        expect(canEditRow(null)).toBe(false);
    });
});
