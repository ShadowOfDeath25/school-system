import styles from './styles.module.css';
import { FormControlLabel, FormHelperText, Radio, RadioGroup } from '@mui/material';
import { Activity } from "react";

export default function RadioField({
    name, label, id, value, handleChange, handleBlur, isValid, error, options = [],
}) {
    const isInvalid = isValid === false;

    return (<div className={styles.inputWrapper}>
        <Activity mode={label ? "visible" : "hidden"}>
            <label id={`${id}-label`}>{label}</label>
        </Activity>
        <div className={`${styles.radioContainer} ${label ? "" : styles.fullWidth}`}>
            <RadioGroup
                row
                aria-labelledby={`${id}-label`}
                name={name}
                value={value ?? ''}
                onChange={handleChange}
                onBlur={handleBlur}
                id={id}
                className={styles.radioGroup}
            >
                {options.map((option) => (<FormControlLabel
                    key={option.value === undefined ? option : option.value}
                    value={option.value === undefined ? option : option.value}
                    control={<Radio />}
                    className={styles.radioOption}
                    label={option.label || option}
                    disabled={option.disabled === true}
                />))}
            </RadioGroup>
            {isInvalid && <FormHelperText error>{error}</FormHelperText>}
        </div>
    </div>);
}
