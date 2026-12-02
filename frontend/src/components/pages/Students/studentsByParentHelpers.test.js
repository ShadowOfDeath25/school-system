import { describe, it, expect } from 'vitest';
import { validator } from '@utils/validator.js';
import {
    getGradeStageLabel,
    getParentRoleLabel,
    getStudentStatusLabel,
    normalizeNidInput,
} from './studentsByParentHelpers.js';

describe('studentsByParentHelpers', () => {
    it('normalizes Arabic-Indic digits and strips whitespace, dashes, and directional marks', () => {
        expect(normalizeNidInput(' ٢٩٠٠١٠١ ١٢٣٤٥٦٧ ')).toBe('29001011234567');
        expect(normalizeNidInput('\u200F2900-1011-234567\u200E')).toBe('29001011234567');
    });

    it('validates 14-digit parent national IDs strictly', () => {
        expect(validator.parents.nid('29001011234567')).toBe(true);
        expect(validator.parents.nid('٢٩٠٠١٠١١٢٣٤٥٦٧')).toBe(true);
        expect(validator.parents.nid('2900-1011-234567')).toBe(true);
        expect(validator.parents.nid('SEED12345678')).toBe(false);
        expect(validator.parents.nid('12345')).toBe(false);
        expect(validator.parents.nid('')).toBe(false);
    });

    it('derives consistent student status labels even when flags and status diverge', () => {
        expect(getStudentStatusLabel({ withdrawn: 'نعم', status: 'مستجد' })).toBe('تم سحب ملفه');
        expect(getStudentStatusLabel({ withdrawn: 'لا', transferred_out: true, status: 'مقيد' })).toBe('محول');
        expect(getStudentStatusLabel({ withdrawn: 'لا', transferred_out: false, status: 'متخرج' })).toBe('متخرج');
        expect(getStudentStatusLabel({ withdrawn: 'لا', transferred_out: false, status: 'مستجد' })).toBe('مستجد');
    });

    it('formats parent role labels for father, mother, and other guardians', () => {
        expect(getParentRoleLabel({ gender: 'male' })).toBe('الأب');
        expect(getParentRoleLabel({ gender: 'female' })).toBe('الأم');
        expect(getParentRoleLabel({ gender: 'male', relationship: 'العم' })).toBe('العم');
    });

    it('formats predefined grade labels for placed and unplaced students', () => {
        expect(getGradeStageLabel({
            level: 'ابتدائي',
            grade: 6,
            classroom: { name: '4/1', level: 'ابتدائي', grade: 6 },
        })).toBe('الرابع الابتدائي');

        expect(getGradeStageLabel({
            level: 'اعدادي',
            grade: 8,
            classroom: { name: 'غير مقيد', level: 'غير مقيد', grade: 'غير مقيد' },
        })).toBe('السادس الابتدائي');

        expect(getGradeStageLabel({
            level: 'اعدادي',
            grade: 9,
            classroom: { name: 'غير مقيد', level: 'غير مقيد', grade: 'غير مقيد' },
        })).toBe('الاول الاعدادي');

        expect(getGradeStageLabel({
            level: 'رياض أطفال',
            grade: 1,
            classroom: { name: '1/1 رياض أطفال', level: 'رياض أطفال', grade: 1 },
        })).toBe('الاول رياض أطفال');
    });
});
