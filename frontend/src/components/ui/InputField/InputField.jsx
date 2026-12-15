import {useState} from "react";
import styles from './styles.module.css'
import {IconButton} from "@mui/material";
import {Visibility, VisibilityOff} from "@mui/icons-material";
import {createNormalizedInputEvent, toArabicNumerals, toEnglishNumerals} from "@helpers/numberHelper.js";

export default function InputField({
                                       type,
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
                                       min,
                                       max,
                                       helperText = "",
                                       disabled = false,
                                       readOnly = false,
                                       props = {},
                                       ...rest

                                   }) {
    const [showPassword, setShowPassword] = useState(false);

    const handleClickShowPassword = () => {
        setShowPassword((show) => !show);
    }

    const isInvalid = isValid === false;
    const isCheckbox = type === "checkbox";
    const isNumberType = type === "number";

    const shouldConvert = !isCheckbox &&
        type !== "password" &&
        type !== "email" &&
        type !== "date" &&
        type !== "datetime-local" &&
        type !== "file" &&
        type !== "radio" &&
        !name?.toLowerCase().includes("email") &&
        !name?.toLowerCase().includes("password");

    const onInputChange = (e) => {
        if (!handleChange) return;

        let nextValue = e.target.value;

        if (shouldConvert && typeof nextValue === 'string') {
            // Normalize to English first
            const englishValue = toEnglishNumerals(nextValue);

            // For number-type inputs, validate
            if (isNumberType && englishValue !== '') {
                // Allow partial input while typing ("-", "1.", etc.), reject anything else
                if (!/^-?\d*\.?\d*$/.test(englishValue)) {
                    return;
                }

                const numValue = Number(englishValue);

                // Only clamp to max while typing; min is enforced on blur,
                // otherwise the first digit of a multi-digit value would be overwritten.
                if (max !== undefined && max !== null && !isNaN(numValue) && numValue > max) {
                    nextValue = String(max);
                } else {
                    nextValue = englishValue;
                }
            } else {
                nextValue = englishValue;
            }

            // Store English numerals in state without mutating the synthetic event
            handleChange(createNormalizedInputEvent(e, nextValue, name));
            return;
        }

        handleChange(e);
    };

    const onInputBlur = (e) => {
        const currentValue = e?.target?.value;

        if (shouldConvert && typeof currentValue === 'string') {
            let englishValue = toEnglishNumerals(currentValue);

            if (isNumberType && englishValue !== '' && min !== undefined && min !== null) {
                const numValue = Number(englishValue);
                if (!isNaN(numValue) && numValue < Number(min)) {
                    englishValue = String(min);
                    handleChange?.(createNormalizedInputEvent(e, englishValue, name));
                }
            }

            handleBlur?.(createNormalizedInputEvent(e, englishValue, name));
            return;
        }

        handleBlur?.(e);
    };

    const displayValue = isCheckbox
        ? undefined
        : (shouldConvert && value !== undefined && value !== null
            ? toArabicNumerals(value)
            : (value ?? ""));

    return (
        <>
            <div className={`${styles.inputWrapper} ${isModal ? styles.modalInputWrapper : ""} ${isCheckbox ? styles.checkboxWrapper : ""}`}>
                <label htmlFor={id} className={isCheckbox ? styles.checkboxLabel : ""}>{label}</label>
                <div className={isCheckbox ? styles.checkboxContainer : ""}>
                    <input
                        className={`${isInvalid ? styles.error : ""} ${type === "password" ? styles.password : ""} ${isCheckbox ? styles.checkbox : ""}`}
                        id={id}
                        type={type === "password" ? (showPassword ? "text" : "password") : (isNumberType ? "text" : type)}
                        inputMode={isNumberType ? "numeric" : undefined}
                        name={name}
                        placeholder={placeholder ? (shouldConvert ? toArabicNumerals(placeholder) : placeholder) : ""}
                        value={displayValue}
                        checked={isCheckbox ? !!value : undefined}
                        onChange={onInputChange}
                        dir={placeholder && /[؀-ۿ]/.test(placeholder) ? "rtl" : "auto"}
                        onBlur={onInputBlur}
                        {...(min !== undefined && min !== null ? { min } : {})}
                        {...(max !== undefined && max !== null ? { max } : {})}
                        {...props}
                        {...rest}
                        disabled={disabled}
                        readOnly={readOnly}
                    />
                    {helperText && <span className={styles.helperText}>{helperText}</span>}
                    {type === "password" &&
                        <IconButton
                            aria-label="toggle password visibility"
                            onClick={handleClickShowPassword}
                            edge="end"
                            className={styles.showPasswordButton}
                        >
                            {showPassword ? <VisibilityOff /> : <Visibility />}
                        </IconButton>
                    }
                    {isInvalid && <span>{error}</span>}
                </div>
            </div>
        </>
    );
}
