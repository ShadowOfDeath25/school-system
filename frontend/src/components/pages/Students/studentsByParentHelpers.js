import { ClassroomHelper } from "@helpers/ClassroomHelper.js";
import { toEnglishNumerals } from "@helpers/numberHelper.js";

export const PARENT_LOOKUP_STORAGE_KEY = "students_by_parent_lookup";

export const normalizeNidInput = (value) =>
    toEnglishNumerals(String(value ?? "")).replace(/[\s\u200E\u200F-]+/g, "");

export const getStudentStatusLabel = (student) => {
    if (student?.withdrawn === "نعم" || student?.withdrawn === true) return "تم سحب ملفه";
    if (student?.transferred_out) return "محول";
    return student?.status || "غير محدد";
};

export const getParentRoleLabel = (parent) => {
    if (!parent) return "-";
    if (parent.relationship) return parent.relationship;
    return parent.gender === "female" ? "الأم" : "الأب";
};

export const getGradeStageLabel = (student) => {
    const level = student?.classroom?.level && student.classroom.level !== "غير مقيد"
        ? student.classroom.level
        : student?.level;
    const gradeNum = student?.classroom?.grade && student.classroom.grade !== "غير مقيد"
        ? student.classroom.grade
        : student?.grade;

    if (!level && (gradeNum === undefined || gradeNum === null || gradeNum === "")) {
        return "-";
    }

    return ClassroomHelper.getGradeLabel(gradeNum, level);
};

export const readStoredLookup = () => {
    try {
        const raw = sessionStorage.getItem(PARENT_LOOKUP_STORAGE_KEY);
        if (!raw) return null;
        const parsed = JSON.parse(raw);
        if (parsed && typeof parsed.nid === "string") {
            return {
                nid: normalizeNidInput(parsed.nid),
                includeInactive: Boolean(parsed.includeInactive),
            };
        }
    } catch {
        // Ignore malformed sessionStorage values
    }
    return null;
};
