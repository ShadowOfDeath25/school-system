import { describe, it, expect } from 'vitest';
import sidebarItems from './sidebarItems.js';

describe('sidebarItems', () => {
    it('groups الدرجات, اللجان, ارقام الجلوس, الرقم السري, المواد الدراسية, and الاختبارات under الكونترول in order', () => {
        const topHeaders = sidebarItems.map(item => item.header);
        expect(topHeaders).toContain('الكونترول');
        expect(topHeaders).not.toContain('الدرجات');
        expect(topHeaders).not.toContain('اللجان');
        expect(topHeaders).not.toContain('ارقام الجلوس');
        expect(topHeaders).not.toContain('الرقم السري');
        expect(topHeaders).not.toContain('المواد الدراسية');
        expect(topHeaders).not.toContain('الاختبارات');

        const controlGroup = sidebarItems.find(item => item.header === 'الكونترول');
        expect(controlGroup.children.map(c => c.header)).toEqual([
            'الدرجات',
            'اللجان',
            'ارقام الجلوس',
            'الرقم السري',
            'المواد الدراسية',
            'الاختبارات',
        ]);
        expect(controlGroup.children.every(c => Array.isArray(c.links) && c.links.length > 0)).toBe(true);
    });

    it('includes بحث بولي الأمر under التلاميذ pointing to /students/by-parent with view students permission', () => {
        const studentsPanel = sidebarItems.find(item => item.header === 'التلاميذ');
        expect(studentsPanel).toBeDefined();
        expect(studentsPanel.links).toContainEqual({
            title: 'بحث بولي الأمر',
            to: '/students/by-parent',
            action: 'view students',
        });
    });
});
