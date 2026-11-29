/**
 * Utility functions for Arabic-Indic numerals conversion (٠-٩).
 */

export const toArabicNumerals = (val) => {
    if (val === null || val === undefined) return val;
    return String(val).replace(/[0-9]/g, (d) => String.fromCharCode(0x0660 + Number(d)));
};

/**
 * Converts digits only when the value is "number-like" (digits plus separators
 * such as spaces, / - . , : % ( ) and Arabic letters/words). Values containing
 * Latin letters or @ (emails, usernames, codes, URLs) are returned untouched.
 */
export const toArabicNumeralsIfNumeric = (val) => {
    if (val === null || val === undefined) return val;
    if (typeof val === 'number') return toArabicNumerals(val);
    if (typeof val !== 'string') return val;
    if (/[A-Za-z@_]/.test(val)) return val;
    return toArabicNumerals(val);
};

export const toEnglishNumerals = (val) => {
    if (val === null || val === undefined) return val;
    return String(val).replace(/[٠-٩]/g, (d) => String.fromCharCode(0x0030 + (d.charCodeAt(0) - 0x0660)));
};

/**
 * Returns a synthetic change/blur event clone with a normalized `target.value`
 * without mutating the original DOM event target.
 */
export const createNormalizedInputEvent = (e, normalizedValue, fallbackName) => ({
    ...e,
    target: {
        name: e?.target?.name ?? fallbackName,
        value: normalizedValue,
        type: e?.target?.type,
        checked: e?.target?.checked,
    },
    currentTarget: e?.currentTarget,
    preventDefault: () => e?.preventDefault?.(),
    stopPropagation: () => e?.stopPropagation?.(),
});
