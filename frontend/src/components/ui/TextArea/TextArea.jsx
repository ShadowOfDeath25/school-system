import styles from './styles.module.css'
import {createNormalizedInputEvent, toArabicNumerals, toEnglishNumerals} from "@helpers/numberHelper.js";

export default function TextArea({
                                     name,
                                     placeholder,
                                     label,
                                     error,
                                     id,
                                     value,
                                     handleChange,
                                     handleBlur,
                                     isValid,
                                     isModal = false,
                                     rows = 4,
                                     helperText = "",
                                     props = {}

                                 }) {

    const isInvalid = isValid === false;

    const onTextChange = (e) => {
        if (!handleChange) return;
        const rawValue = e?.target?.value;
        if (typeof rawValue === 'string') {
            handleChange(createNormalizedInputEvent(e, toEnglishNumerals(rawValue), name));
            return;
        }
        handleChange(e);
    };

    const onTextBlur = (e) => {
        if (!handleBlur) return;
        const rawValue = e?.target?.value;
        if (typeof rawValue === 'string') {
            handleBlur(createNormalizedInputEvent(e, toEnglishNumerals(rawValue), name));
            return;
        }
        handleBlur(e);
    };

    const displayValue = value !== undefined && value !== null ? toArabicNumerals(value) : "";

    return (
        <>
            <div className={`${styles.inputWrapper} ${isModal ? styles.modalInputWrapper : ""} `}>
                <label htmlFor={id}>{label}</label>
                <div>
                    <textarea
                        className={`${isInvalid ? styles.error : ""}`}
                        id={id}
                        name={name}
                        placeholder={placeholder ? toArabicNumerals(placeholder) : ""}
                        value={displayValue}
                        onChange={onTextChange}
                        dir="auto"
                        onBlur={onTextBlur}
                        rows={rows}
                        {...{...props}}
                    />
                    {helperText && <span className={styles.helperText}>{helperText}</span>}
                    {isInvalid && <span>{error}</span>}
                </div>
            </div>
        </>
    );
}
