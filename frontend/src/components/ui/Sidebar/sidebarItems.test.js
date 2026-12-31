import { describe, it, expect } from 'vitest';
import sidebarItems from './sidebarItems.js';

describe('sidebarItems', () => {
    it('renders five merged groups and no standalone member headers', () => {
        const topHeaders = sidebarItems.map(item => item.header);
        expect(topHeaders).toEqual([
            'لوحة التحكم',
            'الكونترول',
            'شؤون الطلاب',
            'الحسابات',
            'المباني والأصول',
        ]);
    });

    it('groups الدرجات, اللجان, ارقام الجلوس, الرقم السري, المواد الدراسية, and الاختبارات under الكونترول in order', () => {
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

    it('groups admin routes under لوحة التحكم and moves net-income to الحسابات', () => {
        const dashboardGroup = sidebarItems.find(item => item.header === 'لوحة التحكم');
        expect(dashboardGroup.children.map(c => c.header)).toEqual([
            'لوحة التحكم',
            'المستخدمين',
            'الصلاحيات و الرتب',
            'الإعدادات',
        ]);
        // academic-years & activity-logs are links inside the لوحة التحكم panel
        const dashboardPanel = dashboardGroup.children.find(c => c.header === 'لوحة التحكم');
        expect(dashboardPanel.links.map(l => l.title)).toEqual(
            expect.arrayContaining(['الاعوام الدراسية', 'سجل الاحداث'])
        );

        const financeGroup = sidebarItems.find(item => item.header === 'الحسابات');
        expect(financeGroup.children.map(c => c.header)).toEqual([
            'صافي الدخل',
            'الايرادات',
            'المصروفات',
            'مدفوعات التلاميذ',
            'الحسابات البنكية',
        ]);
    });

    it('groups uniforms, books, and buses correctly', () => {
        const studentsGroup = sidebarItems.find(item => item.header === 'شؤون الطلاب');
        expect(studentsGroup.children.map(c => c.header)).toEqual([
            'التلاميذ',
            'مخزن الزي',
            'مخزن الكتب',
        ]);

        const buildingsGroup = sidebarItems.find(item => item.header === 'المباني والأصول');
        expect(buildingsGroup.children.map(c => c.header)).toEqual([
            'المباني و الأدوار',
            'الفصول',
            'السيارات',
        ]);
    });

    it('includes بحث بولي الأمر under شؤون الطلاب → التلاميذ pointing to /students/by-parent with view students permission', () => {
        const studentsGroup = sidebarItems.find(item => item.header === 'شؤون الطلاب');
        const studentsPanel = studentsGroup.children.find(child => child.header === 'التلاميذ');
        expect(studentsPanel).toBeDefined();
        expect(studentsPanel.links).toContainEqual({
            title: 'بحث بولي الأمر',
            to: '/students/by-parent',
            action: 'view students',
        });
    });

    it('includes الأقساط and متابعة الأقساط under الحسابات → مدفوعات التلاميذ with correct permissions', () => {
        const financeGroup = sidebarItems.find(item => item.header === 'الحسابات');
        const paymentsPanel = financeGroup.children.find(child => child.header === 'مدفوعات التلاميذ');
        expect(paymentsPanel).toBeDefined();
        expect(paymentsPanel.links).toContainEqual({
            title: 'الأقساط',
            to: '/payments/installments',
            action: 'update payments',
        });
        expect(paymentsPanel.links).toContainEqual({
            title: 'متابعة الأقساط',
            to: '/payments/installment-collections',
            action: 'view payment-reports',
        });
        expect(paymentsPanel.links).toContainEqual({
            title: 'أقساط ولي الأمر',
            to: '/payments/guardian-installments',
            action: 'view payment-reports',
        });
    });
});
