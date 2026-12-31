import { useEffect, useState } from 'react';
import { useOutletContext } from 'react-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import {
    Accordion,
    AccordionDetails,
    AccordionSummary,
    Alert,
    Button,
    Chip,
    Dialog,
    DialogActions,
    DialogContent,
    DialogTitle,
    IconButton,
} from '@mui/material';
import DeleteIcon from '@mui/icons-material/Delete';
import AddIcon from '@mui/icons-material/Add';
import ExpandMoreIcon from '@mui/icons-material/ExpandMore';
import LoadingScreen from '@ui/LoadingScreen/LoadingScreen.jsx';
import InputField from '@ui/InputField/InputField.jsx';
import SelectField from '@ui/SelectField/SelectField.jsx';
import ConfirmModal from '@ui/ConfirmModal/ConfirmModal.jsx';
import CollectInstallmentModal from '@ui/CollectInstallmentModal/CollectInstallmentModal.jsx';
import InvoicePDF from '@reports/Invoice/InvoicePDF.jsx';
import { useSnackbar } from '@contexts/SnackbarContext.jsx';
import { usePDFPreview } from '@contexts/PDFPreviewContext.jsx';
import { useInvoiceModal } from '@contexts/InvoiceModalContext.jsx';
import axiosClient from '../../../axiosClient.js';
import { toEnglishNumerals } from '@helpers/numberHelper.js';
import {
    SCHEDULE_TYPES,
    GENERATION_MODES,
    STATUS_META,
    sumRows,
    hasRowSumMismatch,
    canEditRow,
    minRowAmount,
    formatInstallmentDate,
    formatMoney,
    todayLocalIso,
} from '@helpers/installmentHelpers.js';
import styles from './StudentInstallments.module.css';

const defaultBuilderState = () => ({
    schedule_type: 'monthly',
    generation_mode: 'count',
    first_payment_date: todayLocalIso(),
    second_semester_date: '',
    count: '4',
    fixed_amount: '',
    down_payment_amount: '0',
    down_payment_date: todayLocalIso(),
    grace_days: '0',
    notes: '',
});

export default function StudentInstallments() {
    const { student, academicYear, user } = useOutletContext();
    const queryClient = useQueryClient();
    const { showSnackbar } = useSnackbar();
    const { showPDFPreview } = usePDFPreview();
    const { showInvoiceModal } = useInvoiceModal();

    const [builder, setBuilder] = useState(defaultBuilderState);
    const [previewRows, setPreviewRows] = useState([]);
    const [editRows, setEditRows] = useState([]);
    const [editGraceDays, setEditGraceDays] = useState('0');
    const [editNotes, setEditNotes] = useState('');
    const [appendDueDate, setAppendDueDate] = useState('');
    const [isBusy, setIsBusy] = useState(false);

    const [collectOpen, setCollectOpen] = useState(false);
    const [cancelOpen, setCancelOpen] = useState(false);
    const [regenOpen, setRegenOpen] = useState(false);
    const [loadedPlanKey, setLoadedPlanKey] = useState(null);
    const [regenForm, setRegenForm] = useState({
        schedule_type: 'monthly',
        generation_mode: 'count',
        first_payment_date: todayLocalIso(),
        second_semester_date: '',
        count: '3',
        fixed_amount: '',
        grace_days: '0',
        notes: '',
    });

    const { data, isLoading } = useQuery({
        queryKey: ['installment-plan', student?.id, academicYear],
        queryFn: () => axiosClient.get(`/students/${student.id}/installment-plan`, {
            params: { academic_year: academicYear },
        }).then((r) => r.data),
        enabled: Boolean(student?.id && academicYear),
    });

    const activePlan = data?.active_plan ?? null;
    const actualRemaining = Number(data?.actual_remaining ?? 0);
    const batches = data?.payment_batches ?? [];
    const cancelledPlans = data?.cancelled_plans ?? [];

    useEffect(() => {
        setPreviewRows([]);
        setLoadedPlanKey(null);
        setBuilder(defaultBuilderState());
        setAppendDueDate('');
    }, [student?.id, academicYear]);

    useEffect(() => {
        if (!activePlan) {
            setLoadedPlanKey(null);
            return;
        }
        const planKey = `${activePlan.id}:${activePlan.updated_marker ?? activePlan.total_scheduled_amount}:${activePlan.installments.length}`;
        if (loadedPlanKey === planKey) {
            return;
        }
        setLoadedPlanKey(planKey);
        setEditRows(activePlan.installments.map((row) => ({ ...row })));
        setEditGraceDays(String(activePlan.grace_days ?? 0));
        setEditNotes(activePlan.notes ?? '');
        setRegenForm({
            schedule_type: activePlan.schedule_type,
            generation_mode: activePlan.generation_mode,
            first_payment_date: todayLocalIso(),
            second_semester_date: '',
            count: '3',
            fixed_amount: '',
            grace_days: String(activePlan.grace_days ?? 0),
            notes: activePlan.notes ?? '',
        });
    }, [activePlan, loadedPlanKey]);

    const invalidateAll = () => {
        queryClient.invalidateQueries({ queryKey: ['payments'] });
        queryClient.invalidateQueries({ queryKey: [`students/${student.id}/payments`] });
        queryClient.invalidateQueries({ queryKey: ['installment-plan', student.id, academicYear] });
        queryClient.invalidateQueries({ queryKey: ['installment-collections'] });
    };

    const syncActivePlanCache = (updatedPlan) => {
        if (!updatedPlan) return;
        queryClient.setQueryData(['installment-plan', student.id, academicYear], (old) => (
            old ? { ...old, active_plan: updatedPlan } : old
        ));
    };

    const showApiError = (error, fallback = 'حدث خطأ أثناء تنفيذ العملية') => {
        const errors = error?.response?.data?.errors;
        const firstErr = errors ? Object.values(errors).flat()[0] : null;
        showSnackbar(firstErr || error?.response?.data?.message || fallback, 'error');
    };

    const handlePreview = async () => {
        setIsBusy(true);
        try {
            const payload = {
                academic_year: academicYear,
                schedule_type: builder.schedule_type,
                generation_mode: builder.generation_mode,
                first_payment_date: builder.first_payment_date,
                down_payment_amount: Number(builder.down_payment_amount || 0),
                ...(builder.generation_mode === 'count'
                    ? { count: builder.count ? Number(builder.count) : undefined }
                    : { fixed_amount: Number(builder.fixed_amount) }),
                ...(builder.schedule_type === 'per_semester' && builder.second_semester_date
                    ? { second_semester_date: builder.second_semester_date }
                    : {}),
            };
            const res = await axiosClient.post(`/students/${student.id}/installment-plan/preview`, payload);
            setPreviewRows(res.data.installments.map((r) => ({ ...r, notes: '' })));
        } catch (err) {
            showApiError(err);
        } finally {
            setIsBusy(false);
        }
    };

    const handleCreatePlan = async () => {
        setIsBusy(true);
        try {
            const res = await axiosClient.post(`/students/${student.id}/installment-plan`, {
                academic_year: academicYear,
                schedule_type: builder.schedule_type,
                generation_mode: builder.generation_mode,
                first_payment_date: builder.first_payment_date,
                down_payment_amount: Number(builder.down_payment_amount || 0),
                down_payment_date: builder.down_payment_date || builder.first_payment_date,
                grace_days: Number(builder.grace_days || 0),
                notes: builder.notes || null,
                installments: previewRows.map((r) => ({
                    due_date: r.due_date,
                    amount: Number(r.amount),
                    notes: r.notes || null,
                })),
            });
            setPreviewRows([]);
            invalidateAll();
            showSnackbar('تم إنشاء خطة التقسيط بنجاح');

            if (res.data?.down_payment_batch) {
                let freshSummary = data?.student_payments;
                try {
                    const payRes = await axiosClient.get(`/students/${student.id}/payments`, {
                        params: { academic_year: academicYear },
                    });
                    freshSummary = payRes.data;
                } catch {
                    // Fallback to cached summary
                }
                showInvoiceModal({
                    title: 'إيصال الدفعة المقدمة',
                    children: (
                        <InvoicePDF
                            batch={res.data.down_payment_batch}
                            student={student}
                            academicYear={academicYear}
                            summaryData={freshSummary}
                            recipientName={user?.name}
                        />
                    ),
                });
            }
        } catch (err) {
            showApiError(err);
        } finally {
            setIsBusy(false);
        }
    };

    const handleSaveEdits = async () => {
        if (!activePlan) return;
        setIsBusy(true);
        try {
            const res = await axiosClient.put(`/installment-plans/${activePlan.id}/installments`, {
                grace_days: Number(editGraceDays || 0),
                notes: editNotes || null,
                installments: editRows.map((r) => ({
                    ...(r.id ? { id: r.id } : {}),
                    due_date: r.due_date,
                    amount: Number(r.amount),
                    notes: r.notes || null,
                })),
            });
            syncActivePlanCache(res.data);
            invalidateAll();
            showSnackbar('تم حفظ تعديلات الأقساط بنجاح');
        } catch (err) {
            showApiError(err);
        } finally {
            setIsBusy(false);
        }
    };

    const handleRebalance = async (strategy) => {
        if (!activePlan) return;
        setIsBusy(true);
        try {
            const res = await axiosClient.post(`/installment-plans/${activePlan.id}/rebalance`, {
                strategy,
                ...(strategy === 'append' && appendDueDate ? { append_due_date: appendDueDate } : {}),
            });
            setAppendDueDate('');
            syncActivePlanCache(res.data);
            invalidateAll();
            showSnackbar('تمت إعادة توازن الأقساط بنجاح');
        } catch (err) {
            showApiError(err);
        } finally {
            setIsBusy(false);
        }
    };

    const handleRegenerate = async () => {
        if (!activePlan) return;
        setIsBusy(true);
        try {
            const res = await axiosClient.post(`/installment-plans/${activePlan.id}/regenerate`, {
                schedule_type: regenForm.schedule_type,
                generation_mode: regenForm.generation_mode,
                first_payment_date: regenForm.first_payment_date,
                grace_days: Number(regenForm.grace_days || 0),
                notes: regenForm.notes || null,
                ...(regenForm.generation_mode === 'count'
                    ? { count: Number(regenForm.count || 2) }
                    : { fixed_amount: Number(regenForm.fixed_amount) }),
                ...(regenForm.schedule_type === 'per_semester' && regenForm.second_semester_date
                    ? { second_semester_date: regenForm.second_semester_date }
                    : {}),
            });
            setRegenOpen(false);
            syncActivePlanCache(res.data);
            invalidateAll();
            showSnackbar('تمت إعادة جدولة الرصيد المتبقي بنجاح');
        } catch (err) {
            showApiError(err);
        } finally {
            setIsBusy(false);
        }
    };

    const handleCancelPlan = async () => {
        if (!activePlan) return;
        setIsBusy(true);
        try {
            await axiosClient.post(`/installment-plans/${activePlan.id}/cancel`);
            setCancelOpen(false);
            invalidateAll();
            showSnackbar('تم إلغاء خطة التقسيط مع الاحتفاظ بسجل المدفوعات');
        } catch (err) {
            showApiError(err);
        } finally {
            setIsBusy(false);
        }
    };

    const handlePrintAgreement = async () => {
        if (!activePlan) return;
        try {
            const res = await axiosClient.get(`/installment-plans/${activePlan.id}/pdf`);
            showPDFPreview({ url: res.data.preview_url });
        } catch (err) {
            showApiError(err, 'تعذر تحميل اتفاقية التقسيط');
        }
    };

    const handleShowBatchReceipt = (batch) => {
        showInvoiceModal({
            title: 'إيصال سداد أقساط',
            children: (
                <InvoicePDF
                    batch={batch}
                    student={student}
                    academicYear={academicYear}
                    summaryData={data?.student_payments}
                    recipientName={batch?.recipient?.name || user?.name}
                />
            ),
        });
    };

    if (isLoading) {
        return <div className={`${styles.card} ${styles.fullWidth}`}><LoadingScreen /></div>;
    }

    const netExpectedForBuilder = Math.max(0, actualRemaining - Number(builder.down_payment_amount || 0));
    const builderMismatch = previewRows.length > 0 && hasRowSumMismatch(previewRows, netExpectedForBuilder);

    return (
        <>
            {!activePlan ? (
                <div className={`${styles.card} ${styles.fullWidth}`}>
                    <h3 className={styles.title}>إنشاء خطة تقسيط للطالب</h3>
                    <div className={styles.statsRow}>
                        <div className={styles.statBox}>
                            <span>إجمالي المتبقي الحالي</span>
                            <strong>{formatMoney(actualRemaining)} ج.م</strong>
                        </div>
                        <div className={styles.statBox}>
                            <span>المتبقي للجدولة بعد المقدم</span>
                            <strong>{formatMoney(netExpectedForBuilder)} ج.م</strong>
                        </div>
                    </div>

                    {actualRemaining <= 0 ? (
                        <Alert severity="info">لا توجد مستحقات متبقية على الطالب لجدولتها في هذا العام الدراسي.</Alert>
                    ) : (
                        <>
                            <div className={styles.formGrid}>
                                <SelectField
                                    id="inst-schedule-type"
                                    label="نظام السداد"
                                    value={builder.schedule_type}
                                    handleChange={(e) => setBuilder((p) => ({
                                        ...p,
                                        schedule_type: e.target.value,
                                        count: e.target.value === 'per_semester' ? '2' : p.count,
                                    }))}
                                    options={Object.entries(SCHEDULE_TYPES).map(([value, label]) => ({ value, label }))}
                                />
                                <SelectField
                                    id="inst-gen-mode"
                                    label="طريقة الحساب"
                                    value={builder.generation_mode}
                                    handleChange={(e) => setBuilder((p) => ({ ...p, generation_mode: e.target.value }))}
                                    options={Object.entries(GENERATION_MODES).map(([value, label]) => ({ value, label }))}
                                />
                                <InputField
                                    id="inst-first-date"
                                    label="تاريخ أول قسط"
                                    type="date"
                                    value={builder.first_payment_date}
                                    handleChange={(e) => setBuilder((p) => ({ ...p, first_payment_date: e.target.value }))}
                                />
                                {builder.schedule_type === 'per_semester' && (
                                    <InputField
                                        id="inst-second-sem-date"
                                        label="تاريخ قسط الترم الثاني (اختياري)"
                                        type="date"
                                        value={builder.second_semester_date}
                                        handleChange={(e) => setBuilder((p) => ({ ...p, second_semester_date: e.target.value }))}
                                    />
                                )}
                                {builder.generation_mode === 'count' ? (
                                    <InputField
                                        id="inst-count"
                                        label="عدد الأقساط"
                                        type="number"
                                        min="1"
                                        max="120"
                                        value={builder.count}
                                        handleChange={(e) => setBuilder((p) => ({ ...p, count: toEnglishNumerals(e.target.value) }))}
                                    />
                                ) : (
                                    <InputField
                                        id="inst-fixed-amount"
                                        label="قيمة القسط الثابتة"
                                        type="number"
                                        step="0.01"
                                        min="1"
                                        value={builder.fixed_amount}
                                        handleChange={(e) => setBuilder((p) => ({ ...p, fixed_amount: toEnglishNumerals(e.target.value) }))}
                                    />
                                )}
                                <InputField
                                    id="inst-down-payment"
                                    label="مقدم فوري (اختياري)"
                                    type="number"
                                    step="0.01"
                                    min="0"
                                    value={builder.down_payment_amount}
                                    handleChange={(e) => setBuilder((p) => ({ ...p, down_payment_amount: toEnglishNumerals(e.target.value) }))}
                                />
                                {Number(builder.down_payment_amount || 0) > 0 && (
                                    <InputField
                                        id="inst-down-payment-date"
                                        label="تاريخ دفع المقدم"
                                        type="date"
                                        value={builder.down_payment_date}
                                        handleChange={(e) => setBuilder((p) => ({ ...p, down_payment_date: e.target.value }))}
                                    />
                                )}
                                <InputField
                                    id="inst-grace-days"
                                    label="فترة السماح (أيام)"
                                    type="number"
                                    min="0"
                                    max="365"
                                    value={builder.grace_days}
                                    handleChange={(e) => setBuilder((p) => ({ ...p, grace_days: toEnglishNumerals(e.target.value) }))}
                                />
                                <InputField
                                    id="inst-notes"
                                    label="ملاحظات الخطة (اختياري)"
                                    type="text"
                                    value={builder.notes}
                                    handleChange={(e) => setBuilder((p) => ({ ...p, notes: e.target.value }))}
                                />
                            </div>

                            <div className={styles.actionsBar}>
                                <Button variant="contained" onClick={handlePreview} disabled={isBusy}>
                                    معاينة الجدول
                                </Button>
                            </div>

                            {previewRows.length > 0 && (
                                <div className={styles.previewSection}>
                                    <div className={styles.sectionHeader}>
                                        <h4>معاينة وتعديل الأقساط قبل الاعتماد</h4>
                                        <Button
                                            size="small"
                                            startIcon={<AddIcon />}
                                            onClick={() => setPreviewRows((prev) => [
                                                ...prev,
                                                { due_date: todayLocalIso(), amount: 0, notes: '' },
                                            ])}
                                        >
                                            إضافة قسط
                                        </Button>
                                    </div>

                                    <div className={styles.tableWrapper}>
                                        <table className={styles.table}>
                                            <thead>
                                                <tr>
                                                    <th>م</th>
                                                    <th>تاريخ الاستحقاق</th>
                                                    <th>قيمة القسط</th>
                                                    <th>ملاحظات</th>
                                                    <th>حذف</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {previewRows.map((row, idx) => (
                                                    <tr key={`prev-${idx}`}>
                                                        <td>{idx + 1}</td>
                                                        <td>
                                                            <input
                                                                type="date"
                                                                className={styles.inlineInput}
                                                                value={row.due_date}
                                                                onChange={(e) => setPreviewRows((prev) => prev.map((r, i) => i === idx ? { ...r, due_date: e.target.value } : r))}
                                                            />
                                                        </td>
                                                        <td>
                                                            <input
                                                                type="number"
                                                                step="0.01"
                                                                min="0.01"
                                                                className={styles.inlineInput}
                                                                value={row.amount}
                                                                onChange={(e) => setPreviewRows((prev) => prev.map((r, i) => i === idx ? { ...r, amount: toEnglishNumerals(e.target.value) } : r))}
                                                            />
                                                        </td>
                                                        <td>
                                                            <input
                                                                type="text"
                                                                className={styles.inlineInput}
                                                                value={row.notes ?? ''}
                                                                onChange={(e) => setPreviewRows((prev) => prev.map((r, i) => i === idx ? { ...r, notes: e.target.value } : r))}
                                                            />
                                                        </td>
                                                        <td>
                                                            <IconButton
                                                                size="small"
                                                                color="error"
                                                                disabled={previewRows.length <= 1}
                                                                onClick={() => setPreviewRows((prev) => prev.filter((_, i) => i !== idx))}
                                                            >
                                                                <DeleteIcon fontSize="small" />
                                                            </IconButton>
                                                        </td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>

                                    <div className={styles.sumBar}>
                                        <span>مجموع الأقساط: <strong>{formatMoney(sumRows(previewRows))} ج.م</strong></span>
                                        <span>المطلوب جدولته: <strong>{formatMoney(netExpectedForBuilder)} ج.م</strong></span>
                                    </div>

                                    {builderMismatch && (
                                        <Alert severity="warning" sx={{ mb: 2 }}>
                                            مجموع الأقساط لا يطابق المبلغ المتبقي بعد المقدم.
                                        </Alert>
                                    )}

                                    <div className={styles.actionsBar}>
                                        <Button
                                            variant="contained"
                                            color="success"
                                            disabled={isBusy || builderMismatch}
                                            onClick={handleCreatePlan}
                                        >
                                            اعتماد خطة التقسيط
                                        </Button>
                                    </div>
                                </div>
                            )}
                        </>
                    )}
                </div>
            ) : (
                <>
                    <div className={styles.card}>
                        <div className={styles.sectionHeader}>
                            <h3 className={styles.title} style={{ margin: 0, border: 'none', padding: 0 }}>
                                خطة التقسيط النشطة ({activePlan.schedule_type_label})
                            </h3>
                            <div className={styles.badges}>
                                {activePlan.is_paused && (
                                    <Chip
                                        color="error"
                                        size="small"
                                        label={student.withdrawn === true || student.withdrawn === 'نعم' ? 'متوقفة — مسحوب ملفه' : 'متوقفة — محول'}
                                    />
                                )}
                                <Chip size="small" label={`فترة السماح: ${activePlan.grace_days} يوم`} />
                            </div>
                        </div>

                        <div className={styles.statsRow}>
                            <div className={styles.statBox}>
                                <span>المتبقي الفعلي</span>
                                <strong>{formatMoney(actualRemaining)} ج.م</strong>
                            </div>
                            <div className={styles.statBox}>
                                <span>المتبقي المجدول</span>
                                <strong>{formatMoney(activePlan.scheduled_unpaid)} ج.م</strong>
                            </div>
                            <div className={styles.statBox}>
                                <span>المتأخر ({activePlan.overdue_count})</span>
                                <strong>{formatMoney(activePlan.overdue_amount)} ج.م</strong>
                            </div>
                            <div className={styles.statBox}>
                                <span>المقدم المدفوع</span>
                                <strong>{formatMoney(activePlan.down_payment_amount)} ج.م</strong>
                            </div>
                        </div>

                        {Math.abs(Number(activePlan.drift)) > 0.01 && (
                            <Alert severity="warning" sx={{ mb: 2 }}>
                                <div className={styles.driftBanner}>
                                    <span>
                                        يوجد فرق بين الرصيد الفعلي والمبلغ المجدول قدره{' '}
                                        <strong>{formatMoney(activePlan.drift)} ج.م</strong>.
                                    </span>
                                    <div className={styles.driftActions}>
                                        <Button
                                            size="small"
                                            variant="contained"
                                            disabled={isBusy}
                                            onClick={() => handleRebalance('spread')}
                                        >
                                            توزيع على الأقساط
                                        </Button>
                                        {Number(activePlan.drift) > 0 && (
                                            <>
                                                <input
                                                    type="date"
                                                    className={styles.inlineInput}
                                                    value={appendDueDate}
                                                    onChange={(e) => setAppendDueDate(e.target.value)}
                                                    title="تاريخ استحقاق القسط المضاف"
                                                />
                                                <Button
                                                    size="small"
                                                    variant="outlined"
                                                    disabled={isBusy}
                                                    onClick={() => handleRebalance('append')}
                                                >
                                                    إضافة قسط بالفرق
                                                </Button>
                                            </>
                                        )}
                                    </div>
                                </div>
                            </Alert>
                        )}

                        <div className={styles.actionsBar} style={{ marginBottom: 16 }}>
                            <Button
                                variant="contained"
                                color="primary"
                                disabled={actualRemaining <= 0 || isBusy}
                                onClick={() => setCollectOpen(true)}
                            >
                                تحصيل دفعة
                            </Button>
                            <Button variant="outlined" onClick={() => setRegenOpen(true)} disabled={actualRemaining <= 0 || isBusy}>
                                إعادة جدولة المتبقي
                            </Button>
                            <Button variant="outlined" onClick={handlePrintAgreement}>
                                طباعة اتفاقية التقسيط
                            </Button>
                            <Button variant="outlined" color="error" onClick={() => setCancelOpen(true)} disabled={isBusy}>
                                إلغاء الخطة
                            </Button>
                        </div>

                        <div className={styles.metaGrid}>
                            <InputField
                                id="edit-grace-days"
                                label="فترة السماح (أيام)"
                                type="number"
                                min="0"
                                max="365"
                                value={editGraceDays}
                                handleChange={(e) => setEditGraceDays(toEnglishNumerals(e.target.value))}
                            />
                            <InputField
                                id="edit-plan-notes"
                                label="ملاحظات الخطة"
                                type="text"
                                value={editNotes}
                                handleChange={(e) => setEditNotes(e.target.value)}
                            />
                        </div>

                        <div className={styles.sectionHeader} style={{ marginTop: 12 }}>
                            <h4>جدول الأقساط</h4>
                            <Button
                                size="small"
                                startIcon={<AddIcon />}
                                onClick={() => setEditRows((prev) => [
                                    ...prev,
                                    { sequence: prev.length + 1, due_date: todayLocalIso(), amount: 0, paid_amount: 0, remaining: 0, status: 'upcoming', notes: '' },
                                ])}
                            >
                                إضافة قسط
                            </Button>
                        </div>

                        <div className={styles.tableWrapper}>
                            <table className={styles.table}>
                                <thead>
                                    <tr>
                                        <th>م</th>
                                        <th>تاريخ الاستحقاق</th>
                                        <th>قيمة القسط</th>
                                        <th>المدفوع</th>
                                        <th>المتبقي</th>
                                        <th>الحالة</th>
                                        <th>ملاحظات</th>
                                        <th>حذف</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {editRows.map((row, idx) => {
                                        const editable = row.id ? canEditRow(row) : true;
                                        const meta = STATUS_META[row.status] ?? STATUS_META.upcoming;
                                        return (
                                            <tr key={row.id ?? `new-${idx}`}>
                                                <td>{idx + 1}</td>
                                                <td>
                                                    {editable ? (
                                                        <input
                                                            type="date"
                                                            className={styles.inlineInput}
                                                            value={row.due_date}
                                                            onChange={(e) => setEditRows((prev) => prev.map((r, i) => i === idx ? { ...r, due_date: e.target.value } : r))}
                                                        />
                                                    ) : formatInstallmentDate(row.due_date)}
                                                </td>
                                                <td>
                                                    {editable ? (
                                                        <input
                                                            type="number"
                                                            step="0.01"
                                                            min={minRowAmount(row)}
                                                            className={styles.inlineInput}
                                                            value={row.amount}
                                                            onChange={(e) => setEditRows((prev) => prev.map((r, i) => i === idx ? { ...r, amount: toEnglishNumerals(e.target.value) } : r))}
                                                        />
                                                    ) : formatMoney(row.amount)}
                                                </td>
                                                <td>{formatMoney(row.paid_amount)}</td>
                                                <td>{formatMoney(Math.max(0, Number(row.amount || 0) - Number(row.paid_amount || 0)))}</td>
                                                <td>
                                                    <Chip
                                                        size="small"
                                                        color={meta.tone === 'default' ? undefined : meta.tone}
                                                        label={row.is_partially_paid && !['paid', 'partial'].includes(row.status)
                                                            ? `${meta.label} (جزئي)`
                                                            : meta.label}
                                                    />
                                                </td>
                                                <td>
                                                    {editable ? (
                                                        <input
                                                            type="text"
                                                            className={styles.inlineInput}
                                                            value={row.notes ?? ''}
                                                            onChange={(e) => setEditRows((prev) => prev.map((r, i) => i === idx ? { ...r, notes: e.target.value } : r))}
                                                        />
                                                    ) : (row.notes || '—')}
                                                </td>
                                                <td>
                                                    <IconButton
                                                        size="small"
                                                        color="error"
                                                        disabled={Number(row.paid_amount || 0) > 0 || editRows.length <= 1}
                                                        onClick={() => setEditRows((prev) => prev.filter((_, i) => i !== idx))}
                                                    >
                                                        <DeleteIcon fontSize="small" />
                                                    </IconButton>
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>

                        <div className={styles.actionsBar}>
                            <Button variant="contained" color="success" onClick={handleSaveEdits} disabled={isBusy}>
                                حفظ تعديلات الأقساط
                            </Button>
                        </div>
                    </div>

                    <div className={styles.card}>
                        <h4 className={styles.title}>سجل دفعات الأقساط (الإيصالات الموحدة)</h4>
                        {batches.length === 0 ? (
                            <div className={styles.empty}>لا توجد دفعات مسجلة عبر شاشة الأقساط بعد.</div>
                        ) : (
                            <div className={styles.tableWrapper}>
                                <table className={styles.table}>
                                    <thead>
                                        <tr>
                                            <th>رقم الدفعة</th>
                                            <th>التاريخ</th>
                                            <th>القيمة</th>
                                            <th>النوع</th>
                                            <th>المستلم</th>
                                            <th>الإيصال</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {batches.map((batch) => (
                                            <tr key={batch.id}>
                                                <td>{batch.id}</td>
                                                <td>{formatInstallmentDate(batch.payment_date)}</td>
                                                <td>{formatMoney(batch.total_amount)} ج.م</td>
                                                <td>{batch.is_down_payment ? 'دفعة مقدمة' : 'سداد قسط'}</td>
                                                <td>{batch.recipient?.name ?? '—'}</td>
                                                <td>
                                                    <Button size="small" variant="contained" onClick={() => handleShowBatchReceipt(batch)}>
                                                        عرض الإيصال
                                                    </Button>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </div>
                </>
            )}

            {cancelledPlans.length > 0 && (
                <Accordion className={`${styles.accordion} ${styles.fullWidth}`}>
                    <AccordionSummary expandIcon={<ExpandMoreIcon sx={{ color: 'var(--ternary-text-color)' }} />}>
                        <strong>الخطط الملغاة السابقة ({cancelledPlans.length})</strong>
                    </AccordionSummary>
                    <AccordionDetails>
                        <div className={styles.tableWrapper}>
                            <table className={styles.table}>
                                <thead>
                                    <tr>
                                        <th>#</th>
                                        <th>النظام</th>
                                        <th>تاريخ البدء</th>
                                        <th>إجمالي المجدول</th>
                                        <th>عدد الأقساط</th>
                                        <th>ألغيت بواسطة</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {cancelledPlans.map((cp) => (
                                        <tr key={cp.id}>
                                            <td>{cp.id}</td>
                                            <td>{cp.schedule_type_label}</td>
                                            <td>{formatInstallmentDate(cp.first_payment_date)}</td>
                                            <td>{formatMoney(cp.total_scheduled_amount)} ج.م</td>
                                            <td>{cp.installments_count}</td>
                                            <td>{cp.cancelled_by ?? '—'}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </AccordionDetails>
                </Accordion>
            )}

            <CollectInstallmentModal
                open={collectOpen}
                onClose={() => setCollectOpen(false)}
                planId={activePlan?.id}
                student={student}
                academicYear={academicYear}
                defaultAmount={activePlan?.next_installment?.remaining ?? ''}
                maxAmount={actualRemaining}
                onSuccess={invalidateAll}
            />

            <ConfirmModal
                open={cancelOpen}
                onCancel={() => setCancelOpen(false)}
                onConfirm={handleCancelPlan}
                message="هل أنت متأكد من إلغاء خطة التقسيط النشطة؟"
                warning="سيتم إلغاء جدول الأقساط فقط مع الاحتفاظ بجميع المدفوعات المسجلة مسبقاً."
            />

            <Dialog open={regenOpen} onClose={() => setRegenOpen(false)} maxWidth="sm" fullWidth dir="rtl">
                <DialogTitle>إعادة جدولة الرصيد المتبقي ({formatMoney(actualRemaining)} ج.م)</DialogTitle>
                <DialogContent className={styles.dialogContent}>
                    <SelectField
                        id="regen-schedule-type"
                        label="نظام السداد"
                        value={regenForm.schedule_type}
                        handleChange={(e) => setRegenForm((p) => ({ ...p, schedule_type: e.target.value }))}
                        options={Object.entries(SCHEDULE_TYPES).map(([value, label]) => ({ value, label }))}
                    />
                    <SelectField
                        id="regen-gen-mode"
                        label="طريقة الحساب"
                        value={regenForm.generation_mode}
                        handleChange={(e) => setRegenForm((p) => ({ ...p, generation_mode: e.target.value }))}
                        options={Object.entries(GENERATION_MODES).map(([value, label]) => ({ value, label }))}
                    />
                    <InputField
                        id="regen-first-date"
                        label="تاريخ أول قسط جديد"
                        type="date"
                        value={regenForm.first_payment_date}
                        handleChange={(e) => setRegenForm((p) => ({ ...p, first_payment_date: e.target.value }))}
                    />
                    {regenForm.schedule_type === 'per_semester' && (
                        <InputField
                            id="regen-second-sem"
                            label="تاريخ الترم الثاني (اختياري)"
                            type="date"
                            value={regenForm.second_semester_date}
                            handleChange={(e) => setRegenForm((p) => ({ ...p, second_semester_date: e.target.value }))}
                        />
                    )}
                    {regenForm.generation_mode === 'count' ? (
                        <InputField
                            id="regen-count"
                            label="عدد الأقساط الجديدة"
                            type="number"
                            min="1"
                            max="120"
                            value={regenForm.count}
                            handleChange={(e) => setRegenForm((p) => ({ ...p, count: toEnglishNumerals(e.target.value) }))}
                        />
                    ) : (
                        <InputField
                            id="regen-fixed"
                            label="قيمة القسط الثابتة"
                            type="number"
                            step="0.01"
                            min="1"
                            value={regenForm.fixed_amount}
                            handleChange={(e) => setRegenForm((p) => ({ ...p, fixed_amount: toEnglishNumerals(e.target.value) }))}
                        />
                    )}
                    <InputField
                        id="regen-grace"
                        label="فترة السماح (أيام)"
                        type="number"
                        min="0"
                        max="365"
                        value={regenForm.grace_days}
                        handleChange={(e) => setRegenForm((p) => ({ ...p, grace_days: toEnglishNumerals(e.target.value) }))}
                    />
                </DialogContent>
                <DialogActions sx={{ gap: 1, p: 2 }}>
                    <Button onClick={() => setRegenOpen(false)}>إلغاء</Button>
                    <Button variant="contained" onClick={handleRegenerate} disabled={isBusy}>تأكيد إعادة الجدولة</Button>
                </DialogActions>
            </Dialog>
        </>
    );
}
