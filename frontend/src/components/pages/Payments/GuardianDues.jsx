import { useState } from "react";
import Page from "@ui/Page/Page.jsx";
import SelectField from "@ui/SelectField/SelectField.jsx";
import axiosClient from "../../../axiosClient.js";
import { useGetAll } from "@hooks/api/useCrud.js";
import { useSnackbar } from "@contexts/SnackbarContext.jsx";
import { toEnglishNumerals } from "@helpers/numberHelper.js";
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

    const pick = async (guardianId) => {
        try {
            const response = await axiosClient.get("/reports/payments/guardian-dues", {
                params: { guardian_id: guardianId, academic_year: academicYear },
            });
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
                        <label className={styles.inputLabel}>رقم الهاتف أو الرقم القومي</label>
                        <input
                            className={styles.searchInput}
                            value={query}
                            onChange={(e) => setQuery(toEnglishNumerals(e.target.value))}
                            placeholder="أدخل رقم الهاتف أو الرقم القومي"
                        />
                    </div>
                    <div className={styles.inputGroup}>
                        <label className={styles.inputLabel}>العام الدراسي</label>
                        <select
                            className={styles.searchInput}
                            value={academicYear}
                            onChange={(e) => setAcademicYear(e.target.value)}
                        >
                            <option value="">اختر العام</option>
                            {academicYears.map((year) => (
                                <option key={year} value={year}>{year}</option>
                            ))}
                        </select>
                    </div>
                    <button type="submit" disabled={isLoading}>بحث</button>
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
                                </tbody>
                            </table>
                        </div>
                    ))}
                </div>
            )}
        </Page>
    );
}
