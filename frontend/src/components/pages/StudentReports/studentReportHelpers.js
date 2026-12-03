export const REPORT_TYPES = [
    { label: "إحصائيات الطلاب", value: "demographics" },
    { label: "إحصاءات الفصول", value: "student_stats" },
    { label: "كشف الطلاب", value: "roster" },
    { label: "قوائم الفصول", value: "classroom_roster" },
    { label: "كشف تنسيق التلاميذ", value: "coordination_roster" },
    { label: "دفتر 5 سلوك", value: "behavior_register" },
    { label: "بطاقات الهوية", value: "id_cards" },
];

export const CLASSROOM_ROSTER_TEMPLATES = [
    { label: "القائمة الأساسية الرسمية (برقم القيد وحالة القيد)", value: "official" },
    { label: "قائمة الفصل بتليفون ولي الأمر", value: "official_phone" },
    { label: "قائمة الفصل مقسمة (بنين / بنات)", value: "split_gender" },
    { label: "قائمة الفصل المختصرة (بعمودين)", value: "two_column" },
    { label: "القائمة البسيطة الحالية", value: "simple" },
];

export const REPORT_ENDPOINTS = {
    roster: "/reports/students/roster",
    classroom_roster: "/reports/students/classroom-roster",
    coordination_roster: "/reports/students/coordination-roster",
    student_stats: "/reports/students/stats",
    behavior_register: "/reports/students/behavior-register",
    id_cards: "/reports/students/id-cards",
    demographics: "/reports/students/demographics",
};

export function normalizeStudentReportParams(reportType, formData) {
    const { language, sorting, layout, template, ...rest } = formData;
    const result = { ...rest };

    if (language && language !== "الكل") {
        result.language = language;
    }

    if (!result.academic_year) {
        return null;
    }

    if (!result.note_filter) delete result.note_filter;
    if (!result.month) delete result.month;
    if (!result.status) delete result.status;
    if (!result.religion) delete result.religion;
    if (!result.gender) delete result.gender;

    if (sorting) {
        if (reportType === "roster") {
            result.sort_by = "gender";
            result.sort_dir = sorting === "maleFirst" ? "asc" : "desc";
        } else if (["behavior_register", "classroom_roster", "coordination_roster"].includes(reportType)) {
            result.sorting = sorting;
        }
    }

    if (reportType === "id_cards" && layout) {
        result.layout = layout;
    }

    if (reportType === "classroom_roster" && template) {
        result.template = template;
    }

    return result;
}
