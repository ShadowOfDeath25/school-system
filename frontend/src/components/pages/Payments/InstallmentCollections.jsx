import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { Button, Checkbox, Chip, FormControlLabel, Pagination } from '@mui/material';
import Page from '@ui/Page/Page.jsx';
import InputField from '@ui/InputField/InputField.jsx';
import SelectField from '@ui/SelectField/SelectField.jsx';
import LoadingScreen from '@ui/LoadingScreen/LoadingScreen.jsx';
import CollectInstallmentModal from '@ui/CollectInstallmentModal/CollectInstallmentModal.jsx';
import { useGetAll } from '@hooks/api/useCrud.js';
import { useCurrentUser } from '@hooks/api/auth.js';
import { usePDFPreview } from '@contexts/PDFPreviewContext.jsx';
import { useSnackbar } from '@contexts/SnackbarContext.jsx';
import { useExport } from '@hooks/useExport.js';
import { ClassroomHelper } from '@helpers/ClassroomHelper.js';
import {
    COLLECTION_BUCKETS,
    STATUS_META,
    formatInstallmentDate,
    formatMoney,
} from '@helpers/installmentHelpers.js';
import axiosClient from '../../../axiosClient.js';
import styles from './InstallmentCollections.module.css';

const KPI_BUCKETS = COLLECTION_BUCKETS.slice(0, 4);

export default function InstallmentCollections() {
    const { data: currentUser } = useCurrentUser();
    const { showPDFPreview } = usePDFPreview();
    const { showSnackbar } = useSnackbar();
    const { exportAsExcel } = useExport();

    const canCollect = Boolean(
        currentUser?.role?.includes('Super Admin') || currentUser?.permissions?.includes('update payments')
    );

    const { data: academicYearsRes } = useGetAll('academic-years', {});
    const academicYearsList = academicYearsRes?.data ?? [];

    const [academicYear, setAcademicYear] = useState('');
    const [bucket, setBucket] = useState('overdue');
    const [language, setLanguage] = useState('');
    const [level, setLevel] = useState('');
    const [grade, setGrade] = useState('');
    const [classroom, setClassroom] = useState('');
    const [search, setSearch] = useState('');
    const [debouncedSearch, setDebouncedSearch] = useState('');
    const [includeInactive, setIncludeInactive] = useState(false);
    const [page, setPage] = useState(1);
    const [collectTarget, setCollectTarget] = useState(null);

    useEffect(() => {
        const timer = setTimeout(() => {
            setDebouncedSearch(search);
        }, 300);
        return () => clearTimeout(timer);
    }, [search]);

    useEffect(() => {
        if (!academicYear && academicYearsList.length > 0) {
            const active = academicYearsList.find((y) => y.active) ?? academicYearsList[0];
            setAcademicYear(active.name);
        }
    }, [academicYear, academicYearsList]);

    const { data: classroomsRes } = useGetAll(
        'classrooms',
        {
            all: 'true',
            academic_year: academicYear || undefined,
            language: language || undefined,
            level: level || undefined,
            grade: grade || undefined,
        },
        { enabled: Boolean(academicYear) }
    );

    const buildParams = () => ({
        academic_year: academicYear,
        bucket,
        ...(language ? { language } : {}),
        ...(level ? { level } : {}),
        ...(grade ? { grade } : {}),
        ...(classroom ? { classroom } : {}),
        ...(debouncedSearch.trim() ? { search: debouncedSearch.trim() } : {}),
        ...(includeInactive ? { include_inactive: true } : {}),
        page,
        per_page: 25,
    });

    const { data, isLoading } = useQuery({
        queryKey: ['installment-collections', academicYear, bucket, language, level, grade, classroom, debouncedSearch, includeInactive, page],
        queryFn: () => axiosClient.get('/reports/payments/installments/collections', {
            params: buildParams(),
        }).then((r) => r.data),
        enabled: Boolean(academicYear),
    });

    const rows = data?.data ?? [];
    const meta = data?.meta ?? { current_page: 1, last_page: 1, total: 0 };
    const summary = data?.summary ?? {};

    const resetPageAnd = (setter) => (value) => {
        setter(value);
        setPage(1);
    };

    const handleExportPdf = async () => {
        if (!academicYear) return;
        try {
            const res = await axiosClient.get('/reports/payments/installments/collections', {
                params: { ...buildParams(), export: 'pdf' },
            });
            showPDFPreview({ url: res.data.preview_url });
        } catch (err) {
            showSnackbar(err?.response?.data?.message || 'تعذر إنشاء التقرير', 'error');
        }
    };

    return (
        <Page title="متابعة الأقساط">
            <div className={styles.wrapper}>
                <div className={styles.kpiGrid}>
                    {KPI_BUCKETS.map((item) => {
                        const info = summary[item.value] ?? { count: 0, amount: 0 };
                        const isActive = bucket === item.value;
                        return (
                            <button
                                key={item.value}
                                type="button"
                                className={`${styles.kpiCard} ${isActive ? styles.kpiActive : ''}`}
                                onClick={() => resetPageAnd(setBucket)(item.value)}
                            >
                                <span className={styles.kpiLabel}>{item.label}</span>
                                <strong className={styles.kpiAmount}>{formatMoney(info.amount)} ج.م</strong>
                                <span className={styles.kpiCount}>{info.count} قسط</span>
                            </button>
                        );
                    })}
                </div>

                <div className={styles.card}>
                    <div className={styles.filterGrid}>
                        <SelectField
                            id="col-year"
                            label="العام الدراسي"
                            value={academicYear}
                            handleChange={(e) => {
                                resetPageAnd(setAcademicYear)(e.target.value);
                                setClassroom('');
                            }}
                            options={academicYearsList.map((y) => ({ value: y.name, label: y.name }))}
                            placeholder="اختر العام الدراسي"
                        />
                        <SelectField
                            id="col-bucket"
                            label="فئة الاستحقاق"
                            value={bucket}
                            handleChange={(e) => resetPageAnd(setBucket)(e.target.value)}
                            options={COLLECTION_BUCKETS}
                        />
                        <SelectField
                            id="col-language"
                            label="اللغة"
                            value={language}
                            handleChange={(e) => {
                                resetPageAnd(setLanguage)(e.target.value);
                                setClassroom('');
                            }}
                            options={[
                                { value: '', label: 'الكل' },
                                { value: 'عربي', label: 'عربي' },
                                { value: 'لغات', label: 'لغات' },
                            ]}
                        />
                        <SelectField
                            id="col-level"
                            label="المرحلة"
                            value={level}
                            handleChange={(e) => {
                                resetPageAnd(setLevel)(e.target.value);
                                setGrade('');
                                setClassroom('');
                            }}
                            options={[
                                { value: '', label: 'الكل' },
                                ...((ClassroomHelper.FIELDS.LEVEL.options ?? []).map((opt) =>
                                    typeof opt === 'string' ? { value: opt, label: opt } : opt
                                )),
                            ]}
                        />
                        <SelectField
                            id="col-grade"
                            label="الصف"
                            value={grade}
                            disabled={!level}
                            handleChange={(e) => {
                                resetPageAnd(setGrade)(e.target.value);
                                setClassroom('');
                            }}
                            options={[
                                { value: '', label: 'الكل' },
                                ...ClassroomHelper.getGradeOptionsByLevel(level),
                            ]}
                        />
                        <SelectField
                            id="col-classroom"
                            label="الفصل"
                            value={classroom}
                            handleChange={(e) => resetPageAnd(setClassroom)(e.target.value)}
                            options={[
                                { value: '', label: 'الكل' },
                                ...(classroomsRes?.data ?? []).map((c) => ({ value: c.id, label: c.name })),
                            ]}
                        />
                        <InputField
                            id="col-search"
                            label="بحث بالطالب"
                            value={search}
                            handleChange={(e) => resetPageAnd(setSearch)(e.target.value)}
                            placeholder="الاسم / رقم القيد / الرقم القومي"
                        />
                    </div>

                    <div className={styles.toolbar}>
                        <FormControlLabel
                            control={
                                <Checkbox
                                    checked={includeInactive}
                                    onChange={(e) => resetPageAnd(setIncludeInactive)(e.target.checked)}
                                    sx={{ color: 'var(--primary-text-color)', paddingBlock: '4px', paddingInlineStart: 0, paddingInlineEnd: '8px' }}
                                />
                            }
                            label="تضمين المسحوب ملفاتهم والمحولين"
                            sx={{ margin: 0, color: 'var(--primary-text-color)' }}
                        />
                        <div className={styles.toolbarActions}>
                            <Button variant="contained" onClick={handleExportPdf} disabled={!academicYear}>
                                طباعة PDF
                            </Button>
                            <Button
                                variant="outlined"
                                disabled={!academicYear}
                                onClick={() => exportAsExcel('reports/payments/installments/collections', buildParams)}
                            >
                                تصدير Excel
                            </Button>
                        </div>
                    </div>
                </div>

                <div className={styles.card}>
                    {isLoading ? (
                        <LoadingScreen />
                    ) : rows.length === 0 ? (
                        <div className={styles.empty}>لا توجد أقساط مطابقة للبحث الحالي.</div>
                    ) : (
                        <>
                            <div className={styles.tableWrapper}>
                                <table className={styles.table}>
                                    <thead>
                                        <tr>
                                            <th>رقم القيد</th>
                                            <th>الطالب</th>
                                            <th>الفصل</th>
                                            <th>تليفون ولي الأمر</th>
                                            <th>رقم القسط</th>
                                            <th>تاريخ الاستحقاق</th>
                                            <th>القيمة</th>
                                            <th>المدفوع</th>
                                            <th>المتبقي</th>
                                            <th>الحالة</th>
                                            <th>إجراءات</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {rows.map((row) => {
                                            const statusMeta = STATUS_META[row.status] ?? STATUS_META.upcoming;
                                            return (
                                                <tr key={row.id}>
                                                    <td>{row.reg_number ?? '—'}</td>
                                                    <td>
                                                        {row.student_name}
                                                        {row.is_paused && (
                                                            <Chip
                                                                size="small"
                                                                color="error"
                                                                label={row.withdrawn ? 'منسحب' : 'محول'}
                                                                sx={{ mr: 1 }}
                                                            />
                                                        )}
                                                    </td>
                                                    <td>{row.classroom_display ?? ([row.classroom, row.level].filter(Boolean).join(' ') || '—')}</td>
                                                    <td>{row.parent_phones}</td>
                                                    <td>{row.sequence}</td>
                                                    <td>{formatInstallmentDate(row.due_date)}</td>
                                                    <td>{formatMoney(row.amount)}</td>
                                                    <td>{formatMoney(row.paid_amount)}</td>
                                                    <td><strong>{formatMoney(row.remaining)}</strong></td>
                                                    <td>
                                                        <Chip
                                                            size="small"
                                                            color={statusMeta.tone === 'default' ? undefined : statusMeta.tone}
                                                            label={row.is_partially_paid && !['paid', 'partial'].includes(row.status)
                                                                ? `${statusMeta.label} (جزئي)`
                                                                : statusMeta.label}
                                                        />
                                                    </td>
                                                    <td>
                                                        <div className={styles.rowActions}>
                                                            {canCollect && (
                                                                <Button
                                                                    size="small"
                                                                    variant="contained"
                                                                    onClick={() => setCollectTarget(row)}
                                                                >
                                                                    تحصيل
                                                                </Button>
                                                            )}
                                                            <Button
                                                                size="small"
                                                                variant="outlined"
                                                                component={Link}
                                                                to={`/payments/${row.student_id}/installments`}
                                                            >
                                                                فتح الخطة
                                                            </Button>
                                                        </div>
                                                    </td>
                                                </tr>
                                            );
                                        })}
                                    </tbody>
                                </table>
                            </div>
                            {meta.last_page > 1 && (
                                <div className={styles.pagination}>
                                    <Pagination
                                        count={meta.last_page}
                                        page={meta.current_page}
                                        onChange={(_, p) => setPage(p)}
                                        color="primary"
                                    />
                                </div>
                            )}
                        </>
                    )}
                </div>
            </div>

            <CollectInstallmentModal
                open={Boolean(collectTarget)}
                onClose={() => setCollectTarget(null)}
                planId={collectTarget?.installment_plan_id}
                studentId={collectTarget?.student_id}
                academicYear={academicYear}
                defaultAmount={collectTarget?.remaining ?? ''}
                maxAmount={collectTarget?.remaining}
            />
        </Page>
    );
}
