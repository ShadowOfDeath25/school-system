import styles from './styles.module.css'
import { toArabicNumerals, toArabicNumeralsIfNumeric } from "@helpers/numberHelper.js";

export default function StatCard({stat, label, icon, backgroundColor}) {
    return (
        <>
            <div className={styles.container}>
                <div className={styles.texts}>
                    <h4>{toArabicNumeralsIfNumeric(label)}</h4>
                    <span>{toArabicNumerals(stat)}</span>
                </div>
                <div className={styles.icon} style={{backgroundColor: backgroundColor}}>
                    {icon}
                </div>
            </div>
        </>
    );
}
