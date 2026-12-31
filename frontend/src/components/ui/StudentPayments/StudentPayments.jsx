import styles from './styles.module.css'
import LoadingScreen from "@ui/LoadingScreen/LoadingScreen.jsx";
import {PaymentHelper} from "@helpers/PaymentHelper.js";
import {useGetAll} from "@hooks/api/useCrud.js";
import {useCurrentUser} from "@hooks/api/auth.js";
import {Link} from "react-router-dom";
import {Button} from "@mui/material";

export default function StudentPayments({student, academicYear}) {
    const {data: currentUser} = useCurrentUser();
    const {data: fees, isLoading} = useGetAll(`students/${student?.id}/payments`, {academic_year: academicYear}, {
        queryKey: ['payments', student.id, academicYear]
    });
    const canManageInstallments = Boolean(
        currentUser?.role?.includes("Super Admin") || currentUser?.permissions?.includes("update payments")
    );
    if (isLoading) {
        return (<div className={styles.container}>
            <LoadingScreen/>
        </div>)
    }

    return (

        <div className={styles.container}>
            <div style={{display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: 10}}>
                <h3 className={styles.title} style={{marginBottom: 0, borderBottom: 'none', paddingBottom: 0}}>مدفوعات التلميذ</h3>
                {canManageInstallments && student?.id && (
                    <Button
                        component={Link}
                        to={`/payments/${student.id}/installments`}
                        variant="outlined"
                        size="small"
                    >
                        إدارة الأقساط
                    </Button>
                )}
            </div>
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>المطلوب</th>
                        <th>المدفوع</th>
                        <th>اعفائات</th>
                        <th>المتبقي</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td className={styles.label}>المصروفات الادارية</td>
                        <td>
                            {PaymentHelper.formatCurrency(fees?.required[PaymentHelper.PAYMENT_TYPES.ADMINISTRATIVE]+fees?.required[PaymentHelper.PAYMENT_TYPES.WITHDRAWAL])}
                        </td>
                        <td>
                            {PaymentHelper.formatCurrency(fees?.paid[PaymentHelper.PAYMENT_TYPES.ADMINISTRATIVE])}
                        </td>
                        <td>-</td>
                        <td>
                            {PaymentHelper.formatCurrency(fees?.remaining[PaymentHelper.PAYMENT_TYPES.ADMINISTRATIVE] + fees?.remaining[PaymentHelper.PAYMENT_TYPES.WITHDRAWAL])}
                        </td>
                    </tr>
                    <tr>
                        <td className={styles.label}>المصروفات الدراسية</td>
                        <td>
                            {PaymentHelper.formatCurrency(fees?.required[PaymentHelper.PAYMENT_TYPES.TUITION])}
                        </td>
                        <td>
                            {PaymentHelper.formatCurrency(fees?.paid?.[PaymentHelper.PAYMENT_TYPES.TUITION])}
                        </td>
                        <td>{fees?.exemptions?.exemptions}</td>
                        <td>
                            {PaymentHelper.formatCurrency(fees?.remaining[PaymentHelper.PAYMENT_TYPES.TUITION])}
                        </td>

                    </tr>
                    <tr>
                        <td className={styles.label}>مصروفات الكتب</td>
                        <td>
                            {PaymentHelper.formatCurrency(fees?.required[PaymentHelper.PAYMENT_TYPES.BOOKS])}
                        </td>
                        <td>{PaymentHelper.formatCurrency(fees?.paid?.[PaymentHelper.PAYMENT_TYPES.BOOKS]) ?? "-"}</td>
                        <td>-</td>
                        <td>{PaymentHelper.formatCurrency(fees?.remaining[PaymentHelper.PAYMENT_TYPES.BOOKS])}</td>
                    </tr>
                    <tr>
                        <td className={styles.label}>مصروفات الزي</td>
                        <td>
                            {PaymentHelper.formatCurrency(fees?.required[PaymentHelper.PAYMENT_TYPES.UNIFORM])}
                        </td>
                        <td>{PaymentHelper.formatCurrency(fees?.paid?.[PaymentHelper.PAYMENT_TYPES.UNIFORM])}</td>
                        <td>-</td>
                        <td>{PaymentHelper.formatCurrency(fees?.remaining[PaymentHelper.PAYMENT_TYPES.UNIFORM])}</td>
                    </tr>
                    <tr>
                        <td className={styles.label}>مستحقات اضافية</td>
                        <td>
                            {PaymentHelper.formatCurrency(fees?.required[PaymentHelper.PAYMENT_TYPES.EXTRA_DUES])}
                        </td>
                        <td>{PaymentHelper.formatCurrency(fees?.paid?.[PaymentHelper.PAYMENT_TYPES.EXTRA_DUES])}</td>
                        <td>-</td>
                        <td>{PaymentHelper.formatCurrency(fees?.remaining[PaymentHelper.PAYMENT_TYPES.EXTRA_DUES])}</td>
                    </tr>
                    <tr>
                        <td className={styles.label}>الإجمالي</td>
                        <td>
                            {PaymentHelper.formatCurrency(fees?.total?.required)}
                        </td>
                        <td>
                            {PaymentHelper.formatCurrency(fees?.total?.paid)}
                        </td>
                        <td>{PaymentHelper.formatCurrency(fees?.total?.exemptions ?? fees?.total?.exemption)}</td>
                        <td>
                            {PaymentHelper.formatCurrency(fees?.total?.remaining)}
                        </td>
                    </tr>
                </tbody>

            </table>
        </div>);
}

