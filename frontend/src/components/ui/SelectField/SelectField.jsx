import styles from './styles.module.css';
import { FormHelperText, MenuItem, Select } from '@mui/material';
import { toArabicNumeralsIfNumeric } from "@helpers/numberHelper.js";

export default function SelectField({
    name,
    label,
    id,
    value,
    handleChange,
    handleBlur,
    isValid,
    error,
    placeholder,
    options = [],
    multiple = false,
    disabled = false,
    isModal = false,
}) {
    const isInvalid = isValid === false;

    const selectValue = multiple ? (Array.isArray(value) ? value : []) : value ?? '';
    const renderMultipleValue = (selected) => {
        if (selected.length === 0) {
            return placeholder ? <em>{placeholder}</em> : null;
        }

        return selected.map((val) => toArabicNumeralsIfNumeric(options.find((opt) => opt.value === val)?.label || val)).join(' ، ');
    };

    return (
        <div className={`${styles.inputWrapper} ${label ? '' : styles.noLabel} ${isModal ? styles.modalInputWrapper : ''}`}>
            {label && <label htmlFor={id}>{label}</label>}
            <div className={styles.selectContainer}>
                <Select
                    sx={{
                        borderRadius: "10px",
                        minHeight: "44px",
                        backgroundColor: "var(--surface-input) !important",
                        color: "var(--primary-text-color) !important",
                        border: "1px solid var(--border-input)",
                        transition: "border-color 0.2s ease, box-shadow 0.2s ease, background-color 0.2s ease",
                        "&:before": { borderBottom: "none" },
                        "&:after": { borderBottom: "none" },
                        "&:hover:not(.Mui-disabled)": {
                            borderColor: "var(--secondary-color)",
                            backgroundColor: "#161f3d !important",
                        },
                        "&:hover:not(.Mui-disabled):before": { borderBottom: "none" },
                        "&.Mui-focused": {
                            borderColor: "var(--secondary-color)",
                            boxShadow: "0 0 0 3px rgba(191, 161, 92, 0.2)",
                            outline: "none !important",
                        },
                        "&.Mui-error": {
                            borderColor: "var(--color-danger)",
                            boxShadow: "0 0 0 3px rgba(190, 67, 74, 0.22)",
                        },
                        "&.Mui-disabled": {
                            opacity: 0.6,
                            backgroundColor: "rgba(255, 255, 255, 0.04) !important",
                            borderColor: "rgba(255, 255, 255, 0.12)",
                            WebkitTextFillColor: "rgba(254, 255, 254, 0.65)",
                        },
                        "& .MuiSelect-select": {
                            padding: "10px 14px 10px 36px !important",
                            color: "var(--primary-text-color)",
                            fontSize: "14.5px",
                            lineHeight: 1.4,
                        },
                        "& .MuiSelect-select.Mui-disabled": {
                            WebkitTextFillColor: "rgba(254, 255, 254, 0.65)",
                        },
                        "& .MuiSelect-select em": {
                            fontStyle: "normal",
                            color: "rgba(254, 255, 254, 0.48)",
                        },
                        "& .MuiSelect-icon": {
                            left: "10px",
                            right: "auto",
                            color: "var(--ternary-text-color)",
                        },
                    }}
                    className={styles.selectField}
                    id={id}
                    name={name}
                    value={selectValue}
                    onChange={handleChange}
                    onBlur={handleBlur}
                    multiple={multiple}
                    error={isInvalid}
                    disabled={disabled}
                    displayEmpty={Boolean(placeholder) || options.some((opt) => (opt?.value ?? opt) === '')}
                    variant={"filled"}
                    dir={"rtl"}
                    renderValue={multiple ? renderMultipleValue : undefined}
                >
                    {placeholder && !multiple && (
                        <MenuItem value="" disabled>
                            <em>{placeholder}</em>
                        </MenuItem>
                    )}
                    {options.map((option) => (
                        <MenuItem
                            key={option.value === undefined ? option : option.value}
                            value={option.value === undefined ? option : option.value}
                            disabled={option.disabled ?? false}>
                            {toArabicNumeralsIfNumeric(option.label ?? option)}
                        </MenuItem>
                    ))}
                </Select>
                {isInvalid && <FormHelperText error>{error}</FormHelperText>}
            </div>

        </div>
    );
}
