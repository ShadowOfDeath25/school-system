import styles from './styles.module.css';
import { toArabicNumerals } from "@helpers/numberHelper.js";

const formatPaginationLabel = (label) => {
    if (typeof label !== 'string') return toArabicNumerals(label);

    return toArabicNumerals(
        label
            .replace(/&laquo;/g, '«')
            .replace(/&raquo;/g, '»')
            .replace(/&hellip;/g, '…')
            .replace(/&amp;/g, '&')
    );
};

export default function TablePagination({ links, onPageChange }) {

    if (!links || links.length <= 3) {
        return null;
    }

    return (
        <div className={styles.pagination}>
            {links.map((link, index) => {
                const isDisabled = !link.url || link.active;
                return (
                    <button
                        key={`${link.label}-${index}`}
                        disabled={isDisabled}
                        onClick={() => onPageChange(link)}
                        className={link.active ? styles.active : ""}
                    >
                        {formatPaginationLabel(link.label)}
                    </button>
                );
            })}
        </div>
    );
}
