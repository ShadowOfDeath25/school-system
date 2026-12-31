import { toArabicNumerals } from '@helpers/numberHelper.js';

export const SCHEDULE_TYPES = {
    weekly: 'أسبوعي',
    monthly: 'شهري',
    per_semester: 'فصلي (كل ترم)',
};

export const GENERATION_MODES = {
    count: 'حسب عدد الأقساط',
    fixed_amount: 'حسب قيمة القسط الثابتة',
};

export const STATUS_META = {
    paid: { label: 'مسدد', tone: 'success' },
    overdue: { label: 'متأخر', tone: 'error' },
    due_today: { label: 'مستحق اليوم', tone: 'warning' },
    within_grace: { label: 'ضمن فترة السماح', tone: 'info' },
    partial: { label: 'مسدد جزئياً', tone: 'info' },
    upcoming: { label: 'قادم', tone: 'default' },
};

export const COLLECTION_BUCKETS = [
    { value: 'overdue', label: 'متأخر' },
    { value: 'due_today', label: 'مستحق اليوم' },
    { value: 'due_this_week', label: 'مستحق هذا الأسبوع' },
    { value: 'due_this_month', label: 'مستحق هذا الشهر' },
    { value: 'all_unpaid', label: 'كل الأقساط غير المسددة' },
];

export function sumRows(rows = []) {
    const cents = rows.reduce((acc, row) => {
        const value = Number(row?.amount ?? 0);
        return acc + (Number.isFinite(value) ? Math.round(value * 100) : 0);
    }, 0);
    return cents / 100;
}

export function hasRowSumMismatch(rows = [], expectedTotal = 0) {
    const diff = Math.abs(sumRows(rows) - Number(expectedTotal ?? 0));
    return diff > 0.010001;
}

export function canEditRow(row) {
    if (!row) return false;
    const paid = Number(row.paid_amount ?? 0);
    const amount = Number(row.amount ?? 0);
    return paid + 0.001 < amount;
}

export function minRowAmount(row) {
    const paid = Number(row?.paid_amount ?? 0);
    return Number.isFinite(paid) ? paid : 0;
}

export function formatInstallmentDate(isoDate) {
    if (!isoDate) return '—';
    return toArabicNumerals(String(isoDate).slice(0, 10).replaceAll('-', '/'));
}

export function todayLocalIso() {
    try {
        return new Intl.DateTimeFormat('en-CA', {
            timeZone: 'Africa/Cairo',
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
        }).format(new Date());
    } catch {
        const now = new Date();
        const year = now.getFullYear();
        const month = String(now.getMonth() + 1).padStart(2, '0');
        const day = String(now.getDate()).padStart(2, '0');
        return `${year}-${month}-${day}`;
    }
}

export function formatMoney(value) {
    const num = Number(value ?? 0);
    if (!Number.isFinite(num)) return '—';
    return Intl.NumberFormat('ar-EG', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    }).format(num);
}
