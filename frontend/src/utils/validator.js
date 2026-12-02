import { toEnglishNumerals } from "@helpers/numberHelper.js";

export const validator = {
    users: {
        email: (email) => {
            return /^[^\s@]+@[^\s@]+\.[^\s@]+$/ig.test(email)
        },
        password: (password) => {
            return /^(?=.*[a-z])(?=.*[A-Z])(?=.*[^A-Za-z0-9]).{8,}$/.test(password)
        },
        confirmPassword: (password, confirmation) => {
            return password === confirmation
        },
    },
    students: {
        nid: (nid) => {
            const normalized = toEnglishNumerals(nid);
            return /^([0-9]{14}|SEED[0-9]{8})$/.test(normalized)
        }
    },
    parents: {
        nid: (nid) => {
            const normalized = toEnglishNumerals(String(nid ?? "")).replace(/[\s\u200E\u200F-]+/g, "");
            return /^[0-9]{14}$/.test(normalized);
        },
        phoneNumber: (phone_number) => {
            const normalized = toEnglishNumerals(phone_number);
            return !phone_number || /^(?:\+20|0)?1[0125][0-9]{8}$/.test(normalized)
        }

    },
    seatNumbers: {
        ends_at: (ends_at, starts_at) => {
            return Number(toEnglishNumerals(ends_at)) > Number(toEnglishNumerals(starts_at))
        }

    }
}
