import { useEffect, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import { Button, Chip, Tab, Tabs } from '@mui/material';
import Page from '@ui/Page/Page.jsx';
import InputField from '@ui/InputField/InputField.jsx';
import SelectField from '@ui/SelectField/SelectField.jsx';
import LoadingScreen from '@ui/LoadingScreen/LoadingScreen.jsx';
import CollectInstallmentModal from '@ui/CollectInstallmentModal/CollectInstallmentModal.jsx';
import { useGetAll } from '@hooks/api/useCrud.js';
import { useCurrentUser } from '@hooks/api/auth.js';
import { useSnackbar } from '@contexts/SnackbarContext.jsx';
import { usePDFPreview } from '@contexts/PDFPreviewContext.jsx';
import { useExport } from '@hooks/useExport.js';
import { toEnglishNumerals } from '@helpers/numberHelper.js';
import {
    STATUS_META,
    formatInstallmentDate,
    formatMoney,
} from '@helpers/installmentHelpers.js';
import axiosClient from '../../../axiosClient.js';
import styles from './GuardianInstallments.module.css';

const STATUS_FILTER_OPTIONS = [
    { value: 'all', label: 'الكل' },
    { value: 'unpaid', label: 'غير مسدد' },
    { value: 'overdue', label: 'متأخر' },
    { value: 'upcoming', label: 'قادم' },
    { value: 'paid', label: 'مسدد' },
];

export default function GuardianInstallments() {
    const { data: currentUser } = useCurrentUser();
    const { showSnackbar } = useSnackbar();
    const { showPDFPreview } = usePDFPreview();
    const { exportAsExcel } = useExport();

    const canCollect = Boolean(
        currentUser?.role?.includes('Super Admin') || currentUser?.permissions?.includes('update payments')
    );

    const { data: academicYearsRes } = useGetAll('academic-years', {});
    const academicYearsList = academicYearsRes?.data ?? [];

    const [query, setQuery] = useState('');
    const [academicYear, setAcademicYear] = useState('');
    const [matches, setMatches] = useState(null);
    const [selectedGuardianId, setSelectedGuardianId] = useState(null);
    const [statusFilter, setStatusFilter] = useState('all');
    const [viewMode, setViewMode] = useState('timeline');
    const [result, setResult] = useState(null);
    const [isLoading, setIsLoading] = useState(false);
    const [collectTarget, setCollectTarget] = useState(null);
    const requestIdRef = useRef(0);

    useEffect(() => {
        if (!academicYear && academicYearsList.length > 0) {
            const active = academicYearsList.find((y) => y.active) ?? academicYearsList[0];
            setAcademicYear(active.name);
        }
    }, [academicYear, academicYearsList]);

    const fetchInstallments = async (guardianId, year = academicYear, filter = statusFilter, exportFormat = null) => {
        if (!guardianId || !year) return;

        const params = {
            guardian_id: guardianId,
            academic_year: year,
            status: filter,
            ...(exportFormat ? { export: exportFormat } : {}),
        };

        if (exportFormat === 'pdf') {
            try {
                const res = await axiosClient.get('/reports/payments/guardian-installments', { params });
                showPDFPreview({ url: res.data.preview_url });
            } catch (error) {
                showSnackbar(error?.response?.data?.message || 'تعذر إنشاء التقرير', 'error');
            }
            return;
        }

        const reqId = ++requestIdRef.current;
        setIsLoading(true);
        try {
            const res = await axiosClient.get('/reports/payments/guardian-installments', { params });
            if (reqId !== requestIdRef.current) return;
            setSelectedGuardianId(guardianId);
            setResult(res.data);
        } catch (error) {
            if (reqId !== requestIdRef.current) return;
            showSnackbar(error?.response?.data?.message || 'حدث خطأ أثناء تحميل الأقساط', 'error');
        } finally {
            if (reqId === requestIdRef.current) {
                setIsLoading(false);
            }
        }
    };

    const handleSearch = async (event) => {
        event.preventDefault();
        if (!query.trim()) {
            showSnackbar('يرجى إدخال رقم الهاتف أو الرقم القومي', 'error');
            return;
        }
        if (!academicYear) {
            showSnackbar('يرجى اختيار العام الدراسي', 'error');
            return;
        }

        setIsLoading(true);
        setResult(null);
        setSelectedGuardianId(null);
        try {
            const response = await axiosClient.get('/reports/payments/guardian-dues/search', {
                params: { query: query.trim() },
            });
            const found = response.data.matches ?? [];
            setMatches(found);

            if (found.length === 1) {
                await fetchInstallments(found[0].id, academicYear, statusFilter);
            }
        } catch (error) {
            setMatches([]);
            showSnackbar(error?.response?.data?.message || 'لم يتم العثور على ولي أمر بهذه البيانات', 'error');
        } finally {
            setIsLoading(false);
        }
    };

    const handleStatusChange = (nextStatus) => {
        setStatusFilter(nextStatus);
        if (selectedGuardianId) {
            fetchInstallments(selectedGuardianId, academicYear, nextStatus);
        }
    };

    const handleYearChange = (nextYear) => {
        setAcademicYear(nextYear);
        setResult(null);
        if (selectedGuardianId) {
            fetchInstallments(selectedGuardianId, nextYear, statusFilter);
        }
    };

    const summary = result?.summary;
    const installments = result?.installments ?? [];
    const children = result?.children ?? [];

    return (
        <Page title="أقساط ولي الأمر">
            <div className={styles.wrapper}>
                <div className={styles.card}>
                    <form onSubmit={handleSearch} className={styles.searchGrid}>
                        <InputField
                            id="guardian-inst-query"
                            label="رقم الهاتف أو الرقم القومي"
                            value={query}
                            handleChange={(e) => setQuery(toEnglishNumerals(e.target.value))}
                            placeholder="أدخل رقم الهاتف أو الرقم القومي"
                        />
                        <SelectField
                            id="guardian-inst-year"
                            label="العام الدراسي"
                            value={academicYear}
                            handleChange={(e) => handleYearChange(e.target.value)}
                            placeholder="اختر العام الدراسي"
                            options={academicYearsList.map((y) => ({ value: y.name, label: y.name }))}
                        />
                        <div className={styles.searchActions}>
                            <button type="submit" className={styles.primaryBtn} disabled={isLoading}>
                                بحث
                            </button>
                            <Button
                                type="button"
                                variant="outlined"
                                disabled={!result || isLoading}
                                onClick={() => fetchInstallments(result.parent.id, result?.academic_year || academicYear, statusFilter, 'pdf')}
                            >
                                طباعة PDF
                            </Button>
                            <Button
                                type="button"
                                variant="outlined"
                                disabled={!result || isLoading}
                                onClick={() => exportAsExcel('reports/payments/guardian-installments', () => ({
                                    guardian_id: result.parent.id,
                                    academic_year: result?.academic_year || academicYear,
                                    status: statusFilter,
                                }))}
                            >
                                تصدير Excel
                            </Button>
                        </div>
                    </form>
                </div>

                {matches && matches.length > 1 && (
                    <div className={styles.card}>
                        <div className={styles.matchList}>
                            {matches.map((guardian) => (
                                <button
                                    key={guardian.id}
                                    type="button"
                                    className={`${styles.matchItem} ${selectedGuardianId === guardian.id ? styles.matchActive : ''}`}
                                    onClick={() => fetchInstallments(guardian.id, academicYear, statusFilter)}
                                >
                                    <span>{guardian.name}</span>
                                    <span>{guardian.nid} {guardian.phone_number ? `— ${guardian.phone_number}` : ''}</span>
                                </button>
                            ))}
                        </div>
                    </div>
                )}

                {isLoading && (
                    <div className={styles.card}><LoadingScreen /></div>
                )}

                {!isLoading && result && (
                    <>
                        <div className={styles.card}>
                            <div className={styles.parentInfo}>
                                <span><strong>ولي الأمر: </strong>{result.parent.name}</span>
                                <span><strong>الرقم القومي: </strong>{result.parent.nid}</span>
                                <span><strong>الهاتف: </strong>{result.parent.phone_number ?? '—'}</span>
                                <span><strong>العام الدراسي: </strong>{result.academic_year}</span>
                                {summary?.next_due_date && (
                                    <span><strong>أقرب استحقاق: </strong>{formatInstallmentDate(summary.next_due_date)}</span>
                                )}
                            </div>

                            <div className={styles.kpiGrid}>
                                <div className={styles.kpiCard}>
                                    <span className={styles.kpiLabel}>إجمالي الأقساط</span>
                                    <strong className={styles.kpiValue}>{formatMoney(summary?.total_scheduled)} ج.م</strong>
                                    <span className={styles.kpiMeta}>
                                        {summary?.children_with_plan_count ?? 0} أبناء لديهم خطة
                                    </span>
                                </div>
                                <div className={styles.kpiCard}>
                                    <span className={styles.kpiLabel}>إجمالي المدفوع</span>
                                    <strong className={styles.kpiValue}>{formatMoney(summary?.total_paid)} ج.م</strong>
                                </div>
                                <div className={styles.kpiCard}>
                                    <span className={styles.kpiLabel}>إجمالي المتبقي</span>
                                    <strong className={styles.kpiValue}>{formatMoney(summary?.total_remaining)} ج.م</strong>
                                    <span className={styles.kpiMeta}>
                                        {summary?.upcoming_count ?? 0} قسط قادم/مستحق
                                    </span>
                                </div>
                                <div className={`${styles.kpiCard} ${(summary?.overdue_count ?? 0) > 0 ? styles.kpiDanger : ''}`}>
                                    <span className={styles.kpiLabel}>الأقساط المتأخرة</span>
                                    <strong className={styles.kpiValue}>{formatMoney(summary?.overdue_amount)} ج.م</strong>
                                    <span className={styles.kpiMeta}>
                                        {summary?.overdue_count ?? 0} قسط متأخر
                                    </span>
                                </div>
                            </div>
                        </div>

                        <div className={styles.card}>
                            <div className={styles.tabsRow}>
                                <Tabs
                                    value={viewMode}
                                    onChange={(_, val) => setViewMode(val)}
                                    textColor="inherit"
                                    indicatorColor="primary"
                                >
                                    <Tab value="timeline" label="جدول الأقساط الموحد" />
                                    <Tab value="by_child" label={`حسب الأبناء (${children.length})`} />
                                </Tabs>

                                {viewMode === 'timeline' && (
                                    <div className={styles.statusChips}>
                                        {STATUS_FILTER_OPTIONS.map((opt) => (
                                            <Chip
                                                key={opt.value}
                                                label={opt.label}
                                                clickable
                                                color={statusFilter === opt.value ? 'primary' : 'default'}
                                                variant={statusFilter === opt.value ? 'filled' : 'outlined'}
                                                onClick={() => handleStatusChange(opt.value)}
                                            />
                                        ))}
                                    </div>
                                )}
                            </div>

                            {viewMode === 'timeline' ? (
                                installments.length === 0 ? (
                                    <div className={styles.empty}>لا توجد أقساط مطابقة للتصفية الحالية.</div>
                                ) : (
                                    <div className={styles.tableWrapper}>
                                        <table className={styles.table}>
                                            <thead>
                                                <tr>
                                                    <th>الطالب</th>
                                                    <th>الفصل</th>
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
                                                {installments.map((row) => {
                                                    const statusMeta = STATUS_META[row.status] ?? STATUS_META.upcoming;
                                                    return (
                                                        <tr key={row.id}>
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
                                                                    {canCollect && row.remaining > 0 && (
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
                                )
                            ) : (
                                <div className={styles.childrenList}>
                                    {children.map((child) => (
                                        <div key={child.id} className={styles.childCard}>
                                            <div className={styles.childHeader}>
                                                <div className={styles.childTitleGroup}>
                                                    <strong>{child.name}</strong>
                                                    <span className={styles.childSub}>
                                                        الفصل: {child.classroom_display ?? ([child.classroom, child.level].filter(Boolean).join(' ') || '—')}
                                                    </span>
                                                    {child.is_paused && (
                                                        <Chip
                                                            size="small"
                                                            color="error"
                                                            label={child.withdrawn ? 'منسحب' : 'محول'}
                                                        />
                                                    )}
                                                    {child.has_plan && Math.abs(Number(child.drift ?? 0)) > 0.01 && (
                                                        <Chip
                                                            size="small"
                                                            color="warning"
                                                            label={`فرق تسوية: ${formatMoney(child.drift)} ج.م`}
                                                        />
                                                    )}
                                                </div>
                                                <Button
                                                    size="small"
                                                    variant="outlined"
                                                    component={Link}
                                                    to={`/payments/${child.id}/installments`}
                                                >
                                                    {child.has_plan ? 'إدارة الخطة' : 'إنشاء خطة تقسيط'}
                                                </Button>
                                            </div>

                                            {!child.has_plan ? (
                                                <div className={styles.noPlanNote}>
                                                    لا توجد خطة تقسيط نشطة لهذا الطالب. إجمالي المتبقي الفعلي:{' '}
                                                    <strong>{formatMoney(child.actual_remaining)} ج.م</strong>
                                                </div>
                                            ) : (
                                                <div className={styles.tableWrapper}>
                                                    <table className={styles.table}>
                                                        <thead>
                                                            <tr>
                                                                <th>رقم القسط</th>
                                                                <th>تاريخ الاستحقاق</th>
                                                                <th>القيمة</th>
                                                                <th>المدفوع</th>
                                                                <th>المتبقي</th>
                                                                <th>الحالة</th>
                                                                <th>تحصيل</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            {child.installments.map((inst) => {
                                                                const statusMeta = STATUS_META[inst.status] ?? STATUS_META.upcoming;
                                                                return (
                                                                    <tr key={inst.id}>
                                                                        <td>{inst.sequence}</td>
                                                                        <td>{formatInstallmentDate(inst.due_date)}</td>
                                                                        <td>{formatMoney(inst.amount)}</td>
                                                                        <td>{formatMoney(inst.paid_amount)}</td>
                                                                        <td><strong>{formatMoney(inst.remaining)}</strong></td>
                                                                        <td>
                                                                            <Chip
                                                                                size="small"
                                                                                color={statusMeta.tone === 'default' ? undefined : statusMeta.tone}
                                                                                label={inst.is_partially_paid && !['paid', 'partial'].includes(inst.status)
                                                                                    ? `${statusMeta.label} (جزئي)`
                                                                                    : statusMeta.label}
                                                                            />
                                                                        </td>
                                                                        <td>
                                                                            {canCollect && inst.remaining > 0 ? (
                                                                                <Button
                                                                                    size="small"
                                                                                    variant="contained"
                                                                                    onClick={() => setCollectTarget(inst)}
                                                                                >
                                                                                    تحصيل
                                                                                </Button>
                                                                            ) : '—'}
                                                                        </td>
                                                                    </tr>
                                                                );
                                                            })}
                                                        </tbody>
                                                    </table>
                                                </div>
                                            )}
                                        </div>
                                    ))}
                                </div>
                            )}
                        </div>
                    </>
                )}
            </div>

            <CollectInstallmentModal
                open={Boolean(collectTarget)}
                onClose={() => setCollectTarget(null)}
                planId={collectTarget?.installment_plan_id}
                studentId={collectTarget?.student_id}
                academicYear={result?.academic_year || academicYear}
                defaultAmount={collectTarget?.remaining ?? ''}
                maxAmount={collectTarget?.remaining}
                onSuccess={() => {
                    if (selectedGuardianId) {
                        fetchInstallments(selectedGuardianId, result?.academic_year || academicYear, statusFilter);
                    }
                }}
            />
        </Page>
    );
}
