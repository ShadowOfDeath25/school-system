import { useState } from "react";
import Page from "@ui/Page/Page.jsx";
import SelectField from "@ui/SelectField/SelectField.jsx";
import InputField from "@ui/InputField/InputField.jsx";import axiosClient from "../../../axiosClient.js";
import { useGetAll } from "@hooks/api/useCrud.js";
import { useSnackbar } from "@contexts/SnackbarContext.jsx";
import { usePDFPreview } from "@contexts/PDFPreviewContext.jsx";
import { toEnglishNumerals } from "@helpers/numberHelper.js";
import { STATUS_META, formatInstallmentDate } from "@helpers/installmentHelpers.js";
import styles from "./GuardianDues.module.css";

const formatAmount = (value) => Intl.NumberFormat("ar-EG", {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
}).format(Number(value ?? 0));

export default function GuardianDues() {
    const [query, setQuery] = useState("");
    const [academicYear, setAcademicYear] = useState("");
    const [matches, setMatches] = useState(null);
    const [result, setResult] = useState(null);
    const [isLoading, setIsLoading] = useState(false);
    const { showSnackbar } = useSnackbar();
    const { showPDFPreview } = usePDFPreview();

    const { data: academicYears = [] } = useGetAll('academic-years', {}, {
        select: (data) => data?.data?.map((y) => y.name),
    });

    const search = async (event) => {
        event.preventDefault();
        setIsLoading(true);
        setResult(null);
        try {
            const response = await axiosClient.get("/reports/payments/guardian-dues/search", {
                params: { query },
            });
            setMatches(response.data.matches ?? []);
        } catch (error) {
            setMatches([]);
            showSnackbar(error?.response?.data?.message || "حدث خطأ", "error");
        } finally {
            setIsLoading(false);
        }
    };

    const pick = async (guardianId, exportFormat) => {
        try {
            const response = await axiosClient.get("/reports/payments/guardian-dues", {
                params: {
                    guardian_id: guardianId,
                    academic_year: academicYear,
                    ...(exportFormat ? { export: exportFormat } : {}),
                },
            });
            if (exportFormat === "pdf") {
                showPDFPreview({ url: response.data.preview_url });
                return;
            }
            setResult(response.data);
        } catch (error) {
            showSnackbar(error?.response?.data?.message || "حدث خطأ", "error");
        }
    };

    return (
        <Page>
            <div className={styles.searchCard}>
                <form onSubmit={search} className={styles.searchRow}>
                    <div className={styles.inputGroup}>
                        <InputField
                            id="guardian-dues-query"
                            label="رقم الهاتف أو الرقم القومي"
                            value={query}
                            handleChange={(e) => setQuery(toEnglishNumerals(e.target.value))}
                            placeholder="أدخل رقم الهاتف أو الرقم القومي"
                        />
                    </div>
                    <div className={styles.inputGroup}>
                        <SelectField
                            id="guardian-dues-academic-year"
                            label="العام الدراسي"
                            value={academicYear}
                            handleChange={(e) => setAcademicYear(e.target.value)}
                            placeholder="اختر العام"
                            options={academicYears.map((year) => ({ value: year, label: year }))}
                        />
                    </div>
                    <button type="submit" className={styles.primaryBtn} disabled={isLoading}>بحث</button>
                    <button
                        type="button"
                        className={styles.primaryBtn}
                        disabled={!result || isLoading}
                        onClick={() => pick(result.parent.id, "pdf")}
                    >
                        طباعة
                    </button>
                </form>
            </div>

            {matches && matches.length > 0 && (
                <div className={styles.matchList}>
                    {matches.map((guardian) => (
                        <button
                            key={guardian.id}
                            type="button"
                            className={styles.matchItem}
                            onClick={() => pick(guardian.id)}
                        >
                            {guardian.name} — {guardian.nid}
                        </button>
                    ))}
                </div>
            )}

            {result && (
                <div className={styles.parentCard}>
                    <div className={styles.parentInfo}>
                        <span><strong>الاسم: </strong>{result.parent.name}</span>
                        <span><strong>الرقم القومي: </strong>{result.parent.nid}</span>
                        <span><strong>الهاتف: </strong>{result.parent.phone_number ?? "—"}</span>
                    </div>
                    {result.children.map((child) => (
                        <div key={child.id} className={styles.childCard}>
                            <div className={styles.childHeader}>
                                <strong>{child.name}</strong>
                                <span>{child.grade ?? "—"} — {child.classroom ?? "—"}</span>
                                {child.withdrawn && <span className={styles.withdrawnBadge}>منسحب</span>}
                            </div>
                            <table className={styles.table}>
                                <thead>
                                    <tr>
                                        <th>نوع المصروف</th>
                                        <th>المطلوب</th>
                                        <th>المدفوع</th>
                                        <th>اعفائات</th>
                                        <th>المتبقي</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {child.lines.map((line) => (
                                        <tr key={line.type}>
                                            <td>{line.type}</td>
                                            <td>{formatAmount(line.required)}</td>
                                            <td>{formatAmount(line.paid)}</td>
                                            <td>{formatAmount(line.exemptions)}</td>
                                            <td>{formatAmount(line.remaining)}</td>
                                        </tr>
                                    ))}
                                    <tr className={styles.totalRow}>
                                        <td>إجمالي الطالب</td>
                                        <td>{formatAmount(child.total.required)}</td>
                                        <td>{formatAmount(child.total.paid)}</td>
                                        <td>{formatAmount(child.total.exemptions)}</td>
                                        <td>{formatAmount(child.total.remaining)}</td>
                                    </tr>
                                </tbody>
                            </table>
                            {child.installment_plan && (
                                <div className={styles.installmentsSection}>
                                    <div className={styles.installmentsHeader}>
                                        <strong>
                                            جدول الأقساط ({child.installment_plan.schedule_type_label})
                                        </strong>
                                        <div className={styles.installmentBadges}>
                                            {child.installment_plan.is_paused && (
                                                <span className={styles.withdrawnBadge}>خطة متوقفة</span>
                                            )}
                                            {Math.abs(Number(child.installment_plan.drift ?? 0)) > 0.01 && (
                                                <span className={styles.driftBadge}>
                                                    فرق تسوية: {formatAmount(child.installment_plan.drift)} ج.م
                                                </span>
                                            )}
                                        </div>
                                    </div>
                                    <table className={styles.table}>
                                        <thead>
                                            <tr>
                                                <th>رقم القسط</th>
                                                <th>تاريخ الاستحقاق</th>
                                                <th>المطلوب</th>
                                                <th>المدفوع</th>
                                                <th>المتبقي</th>
                                                <th>الحالة</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {child.installment_plan.installments.map((inst) => (
                                                <tr key={`${child.id}-inst-${inst.sequence}`}>
                                                    <td>{inst.sequence}</td>
                                                    <td>{formatInstallmentDate(inst.due_date)}</td>
                                                    <td>{formatAmount(inst.amount)}</td>
                                                    <td>{formatAmount(inst.paid)}</td>
                                                    <td>{formatAmount(inst.remaining)}</td>
                                                    <td>{inst.status_label || STATUS_META[inst.status]?.label || inst.status}</td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </div>
                    ))}
                    <div className={styles.grandTotal}>
                        <span>الإجمالي المطلوب: {formatAmount(result.total.required)}</span>
                        <span>المدفوع: {formatAmount(result.total.paid)}</span>
                        <span>الاعفائات: {formatAmount(result.total.exemptions)}</span>
                        <span>المتبقي: {formatAmount(result.total.remaining)}</span>
                    </div>
                </div>
            )}
        </Page>
    );
}
