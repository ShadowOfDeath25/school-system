import { useEffect, useState } from 'react';
import { Button, Dialog, DialogActions, DialogContent, DialogTitle } from '@mui/material';
import { useQueryClient } from '@tanstack/react-query';
import InputField from '@ui/InputField/InputField.jsx';
import InvoicePDF from '@reports/Invoice/InvoicePDF.jsx';
import { useSnackbar } from '@contexts/SnackbarContext.jsx';
import { useInvoiceModal } from '@contexts/InvoiceModalContext.jsx';
import { useCurrentUser } from '@hooks/api/auth.js';
import axiosClient from '../../../axiosClient.js';
import { toEnglishNumerals } from '@helpers/numberHelper.js';
import { formatMoney, todayLocalIso } from '@helpers/installmentHelpers.js';
import styles from './styles.module.css';

export default function CollectInstallmentModal({
    open,
    onClose,
    planId,
    student,
    studentId,
    academicYear,
    defaultAmount = '',
    maxAmount,
    onSuccess,
}) {
    const [value, setValue] = useState(defaultAmount ? String(defaultAmount) : '');
    const [date, setDate] = useState(todayLocalIso());
    const [notes, setNotes] = useState('');
    const [isSubmitting, setIsSubmitting] = useState(false);

    const queryClient = useQueryClient();
    const { showSnackbar } = useSnackbar();
    const { showInvoiceModal } = useInvoiceModal();
    const { data: currentUser } = useCurrentUser();

    const effectiveStudentId = studentId ?? student?.id;

    useEffect(() => {
        if (open) {
            setValue(defaultAmount ? String(defaultAmount) : '');
            setDate(todayLocalIso());
            setNotes('');
        }
    }, [open, defaultAmount]);

    const handleSubmit = async (e) => {
        e.preventDefault();
        if (!planId) return;

        setIsSubmitting(true);
        try {
            const response = await axiosClient.post(`/installment-plans/${planId}/payments`, {
                value: Number(value),
                date,
                notes: notes.trim() || null,
            });
            const batch = response.data;

            let summaryData = null;
            let resolvedStudent = student ?? batch?.student ?? null;
            try {
                if (effectiveStudentId && academicYear) {
                    const payRes = await axiosClient.get(`/students/${effectiveStudentId}/payments`, {
                        params: { academic_year: academicYear },
                    });
                    summaryData = payRes.data;
                }
            } catch {
                // Non-blocking: receipt still prints batch breakdown
            }

            queryClient.invalidateQueries({ queryKey: ['payments'] });
            queryClient.invalidateQueries({ queryKey: [`students/${effectiveStudentId}/payments`] });
            queryClient.invalidateQueries({ queryKey: ['installment-plan', effectiveStudentId, academicYear] });
            queryClient.invalidateQueries({ queryKey: ['installment-collections'] });

            showSnackbar('تم تحصيل الدفعة وتوزيعها بنجاح');
            onClose?.();
            onSuccess?.(batch);

            if (resolvedStudent) {
                showInvoiceModal({
                    title: 'إيصال سداد أقساط',
                    children: (
                        <InvoicePDF
                            batch={batch}
                            student={resolvedStudent}
                            academicYear={academicYear}
                            summaryData={summaryData}
                            recipientName={currentUser?.name}
                        />
                    ),
                });
            }
        } catch (error) {
            const errors = error?.response?.data?.errors;
            const firstErr = errors ? Object.values(errors).flat()[0] : null;
            const msg = firstErr
                || error?.response?.data?.message
                || 'حدث خطأ أثناء تحصيل الدفعة';
            showSnackbar(msg, 'error');
        } finally {
            setIsSubmitting(false);
        }
    };

    return (
        <Dialog
            open={open}
            onClose={() => { if (!isSubmitting) onClose?.(); }}
            maxWidth="xs"
            fullWidth
            dir="rtl"
            PaperProps={{ className: styles.paper }}
        >
            <DialogTitle className={styles.title}>تحصيل دفعة قسط</DialogTitle>
            <form onSubmit={handleSubmit}>
                <DialogContent className={styles.content}>
                    {maxAmount !== undefined && (
                        <div className={styles.hint}>
                            الحد الأقصى للتحصيل: <strong>{formatMoney(maxAmount)} ج.م</strong>
                        </div>
                    )}
                    <InputField
                        id="collect-amount"
                        label="المبلغ المدفوع"
                        type="number"
                        step="0.01"
                        min="0.01"
                        value={value}
                        handleChange={(e) => setValue(toEnglishNumerals(e.target.value))}
                        placeholder="أدخل المبلغ"
                        required
                    />
                    <InputField
                        id="collect-date"
                        label="تاريخ الدفع"
                        type="date"
                        value={date}
                        handleChange={(e) => setDate(e.target.value)}
                        required
                    />
                    <InputField
                        id="collect-notes"
                        label="ملاحظات (اختياري)"
                        type="text"
                        value={notes}
                        handleChange={(e) => setNotes(e.target.value)}
                        placeholder="ملاحظة على الإيصال"
                    />
                </DialogContent>
                <DialogActions className={styles.actions}>
                    <Button onClick={onClose} color="inherit" disabled={isSubmitting}>إلغاء</Button>
                    <Button type="submit" variant="contained" color="primary" disabled={isSubmitting || !(Number(value) > 0)}>
                        تأكيد التحصيل
                    </Button>
                </DialogActions>
            </form>
        </Dialog>
    );
}
