import styles from './styles.module.css';
import { useGetAll } from "@hooks/api/useCrud.js";
import LoadingScreen from "../LoadingScreen/LoadingScreen.jsx";
import { toArabicNumerals } from "@helpers/numberHelper.js";

export default function IncomeSummary({ startDate, endDate }) {
    const { data, isLoading, isError } = useGetAll('reports/financial/summary', { start_date: startDate, end_date: endDate }, {
        enabled: !!startDate && !!endDate
    });

    if (isLoading) return <LoadingScreen />;
    if (isError) return <div className={styles.error}>حدث خطأ أثناء تحميل بيانات الملخص</div>;
    if (!data) return null;

    const { incomes, expenses } = data;

    const formatValue = (val) => toArabicNumerals(val);

    const totalIncomes = Object.values(incomes || {}).reduce((acc, val) => acc + parseFloat(val || 0), 0);

    const booksExpense = parseFloat(expenses?.books || 0);
    const uniformsExpense = parseFloat(expenses?.uniforms || 0);
    const subExpenses = expenses?.expenses || {};
    const totalSubExpenses = Object.values(subExpenses).reduce((acc, val) => acc + parseFloat(val || 0), 0);

    const totalExpenses = booksExpense + uniformsExpense + totalSubExpenses;
    const netIncome = totalIncomes - totalExpenses;

    return (
        <div className={styles.container}>

            <div className={styles.section}>
                <h3 className={styles.title}>الإيرادات</h3>
                <div className={styles.grid}>
                    {Object.entries(incomes || {}).map(([key, value]) => (
                        <div key={key} className={styles.item}>
                            <span className={styles.label}>{key}</span>
                            <span className={styles.value}>{formatValue(value)}</span>
                        </div>
                    ))}
                    <div className={styles.item} style={{ borderTop: '1px solid gray' }}>
                        <span className={styles.label}>الاجمالي</span>
                        <span className={styles.value}>{formatValue(totalIncomes.toFixed(2))}</span>
                    </div>
                </div>
            </div>

            <div className={styles.section}>
                <h3 className={styles.title}>المصروفات </h3>
                <div className={styles.grid}>
                   
                    <div className={styles.item}>
                        <span className={styles.label}>واردات الكتب</span>
                        <span className={styles.value}>{formatValue(booksExpense)}</span>
                    </div>

                    
                    <div className={styles.item}>
                        <span className={styles.label}>واردات الزي</span>
                        <span className={styles.value}>{formatValue(uniformsExpense)}</span>
                    </div>

                    {Object.entries(subExpenses).map(([key, value]) => (
                        <div key={key} className={styles.item}>
                            <span className={styles.label}>{key}</span>
                            <span className={styles.value}>{formatValue(value)}</span>
                        </div>
                    ))}

                    <div className={styles.item} style={{ borderTop: '1px solid gray' }}>
                        <span className={styles.label}>الاجمالي</span>
                        <span className={styles.value}>{formatValue(totalExpenses.toFixed(2))}</span>
                    </div>
                </div>
            </div>

            <div className={styles.section}>
                <h3 className={styles.title}>صافي الدخل</h3>
                <div className={styles.grid}>
                    <div className={styles.item}>
                        <span className={styles.label}>الصافي</span>
                        <span className={styles.value} style={{ color: netIncome >= 0 ? 'green' : 'red' }}>
                            {formatValue(netIncome.toFixed(2))}
                        </span>
                    </div>
                </div>
            </div>
        </div>
    );
}
