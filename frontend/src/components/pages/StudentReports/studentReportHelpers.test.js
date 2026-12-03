import { describe, it, expect } from 'vitest';
import {
    REPORT_TYPES,
    CLASSROOM_ROSTER_TEMPLATES,
    REPORT_ENDPOINTS,
    normalizeStudentReportParams,
} from './studentReportHelpers.js';

describe('studentReportHelpers', () => {
    it('exposes all five classroom roster templates and coordination roster report type', () => {
        expect(CLASSROOM_ROSTER_TEMPLATES.map((t) => t.value)).toEqual([
            'official',
            'official_phone',
            'split_gender',
            'two_column',
            'simple',
        ]);

        expect(REPORT_TYPES.some((r) => r.value === 'coordination_roster')).toBe(true);
        expect(REPORT_ENDPOINTS.coordination_roster).toBe('/reports/students/coordination-roster');
    });

    it('includes template and sorting for classroom_roster and strips "الكل" language', () => {
        const params = normalizeStudentReportParams('classroom_roster', {
            academic_year: '2026-2027',
            language: 'الكل',
            sorting: 'maleFirst',
            template: 'split_gender',
            layout: 'grid',
            status: '',
            religion: '',
            gender: '',
            note_filter: '',
            month: '',
        });

        expect(params).toEqual({
            academic_year: '2026-2027',
            sorting: 'maleFirst',
            template: 'split_gender',
        });
    });

    it('normalizes coordination_roster without leaking classroom_roster template or id_cards layout', () => {
        const params = normalizeStudentReportParams('coordination_roster', {
            academic_year: '2026-2027',
            language: 'عربي',
            level: 'رياض أطفال',
            grade: 1,
            sorting: 'femaleFirst',
            template: 'official_phone',
            layout: 'grid',
        });

        expect(params).toEqual({
            academic_year: '2026-2027',
            language: 'عربي',
            level: 'رياض أطفال',
            grade: 1,
            sorting: 'femaleFirst',
        });
    });

    it('returns null when academic_year is missing', () => {
        expect(normalizeStudentReportParams('classroom_roster', { template: 'official' })).toBeNull();
    });
});
