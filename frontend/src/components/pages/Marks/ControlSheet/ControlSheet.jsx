import { useEffect, useMemo, useRef, useState } from "react";
import {
    Button,
    Checkbox,
    FormControlLabel,
    Radio,
    RadioGroup,
} from "@mui/material";
import CheckCircleOutlineIcon from "@mui/icons-material/CheckCircleOutline";
import ErrorOutlineIcon from "@mui/icons-material/ErrorOutline";
import WarningAmberIcon from "@mui/icons-material/WarningAmber";
import PeopleOutlineIcon from "@mui/icons-material/PeopleOutline";
import CompareArrowsIcon from "@mui/icons-material/CompareArrows";
import CloudUploadOutlinedIcon from "@mui/icons-material/CloudUploadOutlined";
import Page from "@ui/Page/Page.jsx";
import SelectField from "@ui/SelectField/SelectField.jsx";
import StatCard from "@ui/StatCard/StatCard.jsx";
import axiosClient from "../../../../axiosClient.js";
import { useGetAll } from "@hooks/api/useCrud.js";
import { useSnackbar } from "@contexts/SnackbarContext.jsx";
import { ClassroomHelper } from "@helpers/ClassroomHelper.js";
import { toArabicNumerals } from "@helpers/numberHelper.js";
import styles from "./styles.module.css";

const SEMESTER_OPTIONS = [
    { value: "both", label: "الفصلين (مجمع)" },
    { value: "الأول", label: "الفصل الدراسي الأول" },
    { value: "الثاني", label: "الفصل الدراسي الثاني" },
];

const ROUND_OPTIONS = [
    { value: "first", label: "الدور الأول" },
    { value: "second", label: "الدور الثاني" },
];

const INITIAL_EXPORT_FORM = {
    academic_year: "",
    language: "",
    level: "",
    grade: "",
    classroom_id: "all",
    semester: "both",
    grade_subject_ids: [],
    component_name: "all",
    round: "first",
};

export default function ControlSheet() {
    const { showSnackbar } = useSnackbar();
    const fileInputRef = useRef(null);
    const dragCounterRef = useRef(0);

    const [exportForm, setExportForm] = useState(INITIAL_EXPORT_FORM);
    const [subjectOptions, setSubjectOptions] = useState([]);
    const [componentOptions, setComponentOptions] = useState([]);
    const [exporting, setExporting] = useState(false);

    const [selectedFile, setSelectedFile] = useState(null);
    const [isDragging, setIsDragging] = useState(false);
    const [previewing, setPreviewing] = useState(false);
    const [confirming, setConfirming] = useState(false);
    const [previewData, setPreviewData] = useState(null);
    const [rejectError, setRejectError] = useState(null);
    const [allowBlanks, setAllowBlanks] = useState(false);
    const [conflictResolutions, setConflictResolutions] = useState({});

    const { data: academicYears = [] } = useGetAll("academic-years", {}, {
        select: (data) => data?.data?.map((ay) => ay.name) ?? [],
    });

    const { data: classrooms } = useGetAll("classrooms", {
        all: "true",
        academic_year: exportForm.academic_year,
        language: exportForm.language,
        level: exportForm.level,
        grade: exportForm.grade,
    }, {
        disabled: !(exportForm.academic_year && exportForm.language && exportForm.level && exportForm.grade),
    });

    useEffect(() => {
        if (!exportForm.grade) {
            setSubjectOptions([]);
            setComponentOptions([]);
            return;
        }
        const params = {
            grade: exportForm.grade,
            semester: exportForm.semester,
        };
        if (exportForm.language) {
            params.language = exportForm.language;
        }
        if (exportForm.grade_subject_ids?.length > 0) {
            params.grade_subject_ids = exportForm.grade_subject_ids;
        }
        axiosClient.get("/marks/control-sheet/options", { params })
            .then((res) => {
                const subjects = res.data?.subjects || [];
                const components = res.data?.components || [];
                setSubjectOptions(subjects);
                setComponentOptions(components);

                setExportForm((prev) => {
                    const validSubjectIds = new Set(subjects.map((s) => s.id));
                    const nextSubjectIds = (prev.grade_subject_ids || []).filter((id) => validSubjectIds.has(id));
                    const nextComponent = prev.component_name !== "all" && !components.includes(prev.component_name)
                        ? "all"
                        : prev.component_name;

                    if (
                        nextSubjectIds.length === (prev.grade_subject_ids || []).length
                        && nextComponent === prev.component_name
                    ) {
                        return prev;
                    }
                    return {
                        ...prev,
                        grade_subject_ids: nextSubjectIds,
                        component_name: nextComponent,
                    };
                });
            })
            .catch(() => {
                setSubjectOptions([]);
                setComponentOptions([]);
            });
    }, [exportForm.grade, exportForm.language, exportForm.semester, exportForm.grade_subject_ids]);

    const handleFormChange = (e) => {
        const { name, value } = e.target;

        if (name === "grade_subject_ids") {
            const arr = Array.isArray(value) ? value : [];
            const nextIds = arr.includes("__all__") ? [] : arr;
            setExportForm((prev) => ({ ...prev, grade_subject_ids: nextIds }));
            return;
        }

        setExportForm((prev) => {
            const next = { ...prev, [name]: value };
            if (name === "level") {
                next.grade = "";
                next.classroom_id = "all";
                next.grade_subject_ids = [];
                next.component_name = "all";
            } else if (name === "grade" || name === "language") {
                next.classroom_id = "all";
                next.grade_subject_ids = [];
                if (name === "grade") {
                    next.component_name = "all";
                }
            }
            return next;
        });
    };

    const handleResetExport = () => {
        setExportForm(INITIAL_EXPORT_FORM);
    };

    const classroomOptions = useMemo(() => {
        return [
            { value: "all", label: "كل الفصول" },
            ...(classrooms?.data?.map((c) => ({ value: c.id, label: c.name })) ?? []),
        ];
    }, [classrooms]);

    const subjectSelectOptions = useMemo(() => {
        return [
            { value: "__all__", label: "الكل (جميع المواد)" },
            ...subjectOptions.map((s) => ({ value: s.id, label: s.name })),
        ];
    }, [subjectOptions]);

    const componentSelectOptions = useMemo(() => {
        return [
            { value: "all", label: "الكل (مجمع)" },
            ...componentOptions.map((c) => ({ value: c, label: c })),
        ];
    }, [componentOptions]);

    const handleExport = async () => {
        if (!exportForm.academic_year || !exportForm.language || !exportForm.grade) {
            showSnackbar("يرجى اختيار العام الدراسي واللغة والصف", "error");
            return;
        }

        const params = {
            academic_year: exportForm.academic_year,
            language: exportForm.language,
            grade: exportForm.grade,
            semester: exportForm.semester,
            round: exportForm.round,
        };
        if (exportForm.classroom_id && exportForm.classroom_id !== "all") {
            params.classroom_id = exportForm.classroom_id;
        }
        if (exportForm.grade_subject_ids?.length > 0) {
            params.grade_subject_ids = exportForm.grade_subject_ids;
        }
        if (exportForm.component_name && exportForm.component_name !== "all") {
            params.component_name = exportForm.component_name;
        }

        setExporting(true);
        try {
            const response = await axiosClient.get("/marks/control-sheet/export", {
                params,
                responseType: "blob",
            });

            let filename = `control_sheet_${exportForm.grade}.xlsx`;
            if (response.headers["content-disposition"]) {
                const match = response.headers["content-disposition"].match(/filename="?(.+?)"?$/);
                if (match) filename = match[1];
            }

            const blob = new Blob([response.data], {
                type: "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
            });
            const urlBlob = window.URL.createObjectURL(blob);
            const link = document.createElement("a");
            link.href = urlBlob;
            link.setAttribute("download", filename);
            document.body.appendChild(link);
            link.click();
            link.remove();
            window.URL.revokeObjectURL(urlBlob);
            showSnackbar("تم تصدير الشيت بنجاح", "success");
        } catch (error) {
            let message = "تعذر تصدير الشيت";
            if (error?.response?.data instanceof Blob) {
                try {
                    const text = await error.response.data.text();
                    const parsed = JSON.parse(text);
                    if (parsed?.message) message = parsed.message;
                } catch {
                    // ignore JSON parse failure
                }
            } else if (error?.response?.data?.message) {
                message = error.response.data.message;
            }
            showSnackbar(message, "error");
        } finally {
            setExporting(false);
        }
    };

    const applySelectedFile = (file) => {
        if (!file) return;

        if (!file.name.toLowerCase().endsWith(".xlsx")) {
            showSnackbar("يرجى اختيار ملف Excel بصيغة .xlsx فقط", "error");
            if (fileInputRef.current) fileInputRef.current.value = "";
            return;
        }

        setSelectedFile(file);
        setPreviewData(null);
        setRejectError(null);
        setAllowBlanks(false);
        setConflictResolutions({});
    };

    const handleFileSelect = (e) => {
        const file = e.target.files?.[0] ?? null;
        applySelectedFile(file);
    };

    const handleDragEnter = (e) => {
        e.preventDefault();
        e.stopPropagation();
        dragCounterRef.current += 1;
        setIsDragging(true);
    };

    const handleDragOver = (e) => {
        e.preventDefault();
        e.stopPropagation();
        if (e.dataTransfer) {
            e.dataTransfer.dropEffect = "copy";
        }
    };

    const handleDragLeave = (e) => {
        e.preventDefault();
        e.stopPropagation();
        dragCounterRef.current -= 1;
        if (dragCounterRef.current <= 0) {
            dragCounterRef.current = 0;
            setIsDragging(false);
        }
    };

    const handleDrop = (e) => {
        e.preventDefault();
        e.stopPropagation();
        dragCounterRef.current = 0;
        setIsDragging(false);

        const file = e.dataTransfer?.files?.[0] ?? null;
        applySelectedFile(file);
    };

    const handlePreview = async () => {
        if (!selectedFile) {
            showSnackbar("يرجى اختيار ملف Excel أولاً", "error");
            return;
        }

        const formData = new FormData();
        formData.append("file", selectedFile);

        setPreviewing(true);
        setRejectError(null);
        setPreviewData(null);
        setAllowBlanks(false);
        setConflictResolutions({});

        try {
            const res = await axiosClient.post("/marks/control-sheet/preview", formData, {
                headers: { "Content-Type": "multipart/form-data" },
            });
            setPreviewData(res.data);

            if (res.data.conflicts?.length) {
                const defaults = {};
                for (const conflict of res.data.conflicts) {
                    defaults[conflict.key] = "sheet";
                }
                setConflictResolutions(defaults);
            }
        } catch (error) {
            const data = error?.response?.data;
            setRejectError({
                message: data?.message || "تم رفض الملف",
                missing_rows: data?.errors?.missing_rows ?? [],
                tampered_rows: data?.errors?.tampered_rows ?? [],
            });
            showSnackbar(data?.message || "تم رفض الملف", "error");
        } finally {
            setPreviewing(false);
        }
    };

    const setAllConflicts = (choice) => {
        if (!previewData?.conflicts) return;
        const next = {};
        for (const conflict of previewData.conflicts) {
            next[conflict.key] = choice;
        }
        setConflictResolutions(next);
    };

    const canSubmitConfirm = useMemo(() => {
        if (!previewData || !previewData.can_confirm) return false;
        if (previewData.summary?.blanks_count > 0 && !allowBlanks) return false;
        if (previewData.conflicts?.length > 0) {
            return previewData.conflicts.every(
                (c) => conflictResolutions[c.key] === "system" || conflictResolutions[c.key] === "sheet"
            );
        }
        return true;
    }, [previewData, allowBlanks, conflictResolutions]);

    const handleConfirm = async () => {
        if (!previewData?.import_token) return;
        setConfirming(true);
        try {
            const res = await axiosClient.post("/marks/control-sheet/confirm", {
                import_token: previewData.import_token,
                allow_blanks: allowBlanks,
                conflict_resolutions: conflictResolutions,
            });
            showSnackbar(
                `${res.data.message} (تم حفظ ${toArabicNumerals(res.data.saved_count)} درجة)`,
                "success"
            );
            setPreviewData(null);
            setSelectedFile(null);
            if (fileInputRef.current) fileInputRef.current.value = "";
            setAllowBlanks(false);
            setConflictResolutions({});
        } catch (error) {
            showSnackbar(error?.response?.data?.message || "حدث خطأ أثناء حفظ الدرجات", "error");
        } finally {
            setConfirming(false);
        }
    };

    const handleResetImport = () => {
        setSelectedFile(null);
        setPreviewData(null);
        setRejectError(null);
        setAllowBlanks(false);
        setConflictResolutions({});
        if (fileInputRef.current) fileInputRef.current.value = "";
    };

    return (
        <Page>
            <div className={styles.wrapper}>
                {/* Export Section */}
                <div className={styles.container}>
                    <h4 className={styles.title}>تصدير شيت رصد الدرجات (Excel)</h4>
                    <div className={styles.body}>
                        <SelectField
                            label="العام الدراسي"
                            name="academic_year"
                            options={academicYears}
                            value={exportForm.academic_year}
                            handleChange={handleFormChange}
                            placeholder="اختر العام الدراسي"
                        />
                        <SelectField
                            label="اللغة"
                            name="language"
                            options={["عربي", "لغات"]}
                            value={exportForm.language}
                            handleChange={handleFormChange}
                            placeholder="اختر اللغة"
                        />
                        <SelectField
                            {...ClassroomHelper.FIELDS.LEVEL}
                            value={exportForm.level}
                            handleChange={handleFormChange}
                            name="level"
                        />
                        <SelectField
                            {...ClassroomHelper.FIELDS.GRADE}
                            options={ClassroomHelper.getGradeOptionsByLevel(exportForm.level)}
                            disabled={!exportForm.level}
                            value={exportForm.grade}
                            handleChange={handleFormChange}
                            name="grade"
                        />
                        <SelectField
                            label="الفصل"
                            name="classroom_id"
                            options={classroomOptions}
                            disabled={!exportForm.grade}
                            value={exportForm.classroom_id}
                            handleChange={handleFormChange}
                        />
                        <SelectField
                            label="الفصل الدراسي"
                            name="semester"
                            options={SEMESTER_OPTIONS}
                            value={exportForm.semester}
                            handleChange={handleFormChange}
                        />
                        <SelectField
                            label="المواد"
                            name="grade_subject_ids"
                            multiple
                            placeholder="الكل (جميع المواد)"
                            options={subjectSelectOptions}
                            disabled={!exportForm.grade}
                            value={exportForm.grade_subject_ids}
                            handleChange={handleFormChange}
                        />
                        <SelectField
                            label="المكون"
                            name="component_name"
                            options={componentSelectOptions}
                            disabled={!exportForm.grade}
                            value={exportForm.component_name}
                            handleChange={handleFormChange}
                        />
                        <SelectField
                            label="الدور"
                            name="round"
                            options={ROUND_OPTIONS}
                            value={exportForm.round}
                            handleChange={handleFormChange}
                        />
                    </div>
                    <div className={styles.actions}>
                        <Button
                            variant="contained"
                            color="primary"
                            onClick={handleExport}
                            disabled={exporting}
                        >
                            {exporting ? "جاري التصدير..." : "تصدير شيت Excel فارغ"}
                        </Button>
                        <Button
                            variant="contained"
                            color="error"
                            onClick={handleResetExport}
                        >
                            اعادة تعيين
                        </Button>
                    </div>
                </div>

                {/* Import Section */}
                <div className={styles.container}>
                    <h4 className={styles.title}>استيراد ومراجعة شيت الدرجات</h4>

                    <div
                        className={`${styles.uploadArea} ${isDragging ? styles.uploadAreaDragging : ""}`}
                        onDragEnter={handleDragEnter}
                        onDragOver={handleDragOver}
                        onDragLeave={handleDragLeave}
                        onDrop={handleDrop}
                    >
                        <div className={styles.fileInfo}>
                            <input
                                ref={fileInputRef}
                                type="file"
                                accept=".xlsx"
                                className={styles.hiddenFileInput}
                                onChange={handleFileSelect}
                            />
                            <CloudUploadOutlinedIcon className={styles.uploadIcon} />
                            <Button
                                variant="outlined"
                                color="primary"
                                onClick={() => fileInputRef.current?.click()}
                            >
                                اختيار ملف Excel
                            </Button>
                            <span className={styles.fileName}>
                                {isDragging
                                    ? "أفلت ملف Excel (.xlsx) هنا..."
                                    : selectedFile
                                        ? selectedFile.name
                                        : "اسحب ملف Excel (.xlsx) وأفلته هنا، أو اختره من جهازك"}
                            </span>
                        </div>

                        <div className={styles.actions} style={{ marginTop: 0 }}>
                            <Button
                                variant="contained"
                                color="primary"
                                onClick={handlePreview}
                                disabled={!selectedFile || previewing}
                            >
                                {previewing ? "جاري الفحص..." : "فحص ومراجعة الشيت"}
                            </Button>
                            {(selectedFile || previewData || rejectError) && (
                                <Button variant="contained" color="error" onClick={handleResetImport}>
                                    اعادة تعيين
                                </Button>
                            )}
                        </div>
                    </div>

                    {rejectError && (
                        <div className={`${styles.sectionBox} ${styles.sectionError}`}>
                            <div className={`${styles.sectionHeading} ${styles.sectionHeadingError}`}>
                                <ErrorOutlineIcon />
                                <span>{rejectError.message}</span>
                            </div>
                            {rejectError.missing_rows?.length > 0 && (
                                <div className={styles.tableWrapper}>
                                    <table className={styles.table}>
                                        <thead>
                                            <tr>
                                                <th className={styles.th}>رقم الصف</th>
                                                <th className={styles.th}>اسم الطالب</th>
                                                <th className={styles.th}>رقم الجلوس / القيد</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {rejectError.missing_rows.map((r) => (
                                                <tr key={`${r.row}-${r.student_id}`} className={styles.issueRow}>
                                                    <td className={styles.td}>{toArabicNumerals(r.row)}</td>
                                                    <td className={styles.td}>{r.name}</td>
                                                    <td className={styles.td}>{r.identifier}</td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </div>
                    )}

                    {previewData && (
                        <div>
                            <p className={styles.metaSummary}>
                                {previewData.meta?.grade_name} — {previewData.meta?.language} — العام الدراسي:{" "}
                                {previewData.meta?.academic_year}
                                {previewData.meta?.component_name ? ` — المكون: ${previewData.meta.component_name}` : ""}
                            </p>

                            <div className={styles.summaryGrid}>
                                <StatCard
                                    label="إجمالي الطلاب"
                                    stat={previewData.summary.total_students}
                                    backgroundColor="#2c3e50"
                                    icon={<PeopleOutlineIcon sx={{ color: "#fefffe" }} />}
                                />
                                <StatCard
                                    label="درجات جاهزة للحفظ"
                                    stat={previewData.summary.ready_count}
                                    backgroundColor="#2e7d32"
                                    icon={<CheckCircleOutlineIcon sx={{ color: "#fefffe" }} />}
                                />
                                <StatCard
                                    label="أخطاء"
                                    stat={previewData.summary.issues_count}
                                    backgroundColor="#be434a"
                                    icon={<ErrorOutlineIcon sx={{ color: "#fefffe" }} />}
                                />
                                <StatCard
                                    label="خانات فارغة"
                                    stat={previewData.summary.blanks_count}
                                    backgroundColor="#bfa15c"
                                    icon={<WarningAmberIcon sx={{ color: "#1b223c" }} />}
                                />
                                <StatCard
                                    label="تعارضات مع النظام"
                                    stat={previewData.summary.conflicts_count}
                                    backgroundColor="#8d6e63"
                                    icon={<CompareArrowsIcon sx={{ color: "#fefffe" }} />}
                                />
                            </div>

                            {/* Only rows with issues are highlighted */}
                            {previewData.issue_rows?.length > 0 && (
                                <div className={`${styles.sectionBox} ${styles.sectionError}`}>
                                    <div className={`${styles.sectionHeading} ${styles.sectionHeadingError}`}>
                                        <ErrorOutlineIcon />
                                        <span>الصفوف التي تحتوي على أخطاء (يجب تصحيحها في ملف Excel وإعادة الرفع)</span>
                                    </div>
                                    <div className={styles.tableWrapper}>
                                        <table className={styles.table}>
                                            <thead>
                                                <tr>
                                                    <th className={styles.th}>الصف</th>
                                                    <th className={styles.th}>الطالب</th>
                                                    <th className={styles.th}>المعرف</th>
                                                    <th className={styles.th}>المادة</th>
                                                    <th className={styles.th}>المكون</th>
                                                    <th className={styles.th}>القيمة المدخلة</th>
                                                    <th className={styles.th}>الحد الأقصى</th>
                                                    <th className={styles.th}>السبب</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {previewData.issue_rows.flatMap((rowGroup) =>
                                                    rowGroup.issues.map((issue, idx) => (
                                                        <tr key={`${rowGroup.row}-${issue.cell}-${idx}`} className={styles.issueRow}>
                                                            <td className={styles.td}>{toArabicNumerals(issue.row)}</td>
                                                            <td className={styles.td}>{issue.student_name}</td>
                                                            <td className={styles.td}>{issue.identifier}</td>
                                                            <td className={styles.td}>{issue.subject_name}</td>
                                                            <td className={styles.td}>{issue.component_name}</td>
                                                            <td className={styles.td}>{issue.value}</td>
                                                            <td className={styles.td}>{toArabicNumerals(issue.max_marks)}</td>
                                                            <td className={styles.td}>
                                                                <span className={styles.issueBadge}>{issue.error}</span>
                                                            </td>
                                                        </tr>
                                                    ))
                                                )}
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            )}

                            {/* Blank cells confirmation */}
                            {previewData.blanks?.length > 0 && (
                                <div className={`${styles.sectionBox} ${styles.sectionWarn}`}>
                                    <div className={styles.sectionHeader}>
                                        <div className={`${styles.sectionHeading} ${styles.sectionHeadingWarn}`}>
                                            <WarningAmberIcon />
                                            <span>
                                                تنبيه: توجد {toArabicNumerals(previewData.blanks.length)} خانة فارغة
                                            </span>
                                        </div>
                                    </div>
                                    <div className={styles.tableWrapper}>
                                        <table className={styles.table}>
                                            <thead>
                                                <tr>
                                                    <th className={styles.th}>الطالب</th>
                                                    <th className={styles.th}>المادة</th>
                                                    <th className={styles.th}>المكون</th>
                                                    <th className={styles.th}>الفصل الدراسي</th>
                                                    <th className={styles.th}>الدرجة الحالية بالنظام</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {previewData.blanks.map((b, idx) => (
                                                    <tr
                                                        key={`${b.row}-${b.cell}`}
                                                        className={idx % 2 === 0 ? styles.trEven : styles.trOdd}
                                                    >
                                                        <td className={styles.td}>{b.student_name}</td>
                                                        <td className={styles.td}>{b.subject_name}</td>
                                                        <td className={styles.td}>{b.component_name}</td>
                                                        <td className={styles.td}>{b.semester}</td>
                                                        <td className={styles.td}>
                                                            {b.existing_marks !== null
                                                                ? toArabicNumerals(b.existing_marks)
                                                                : "غير مسجل"}
                                                        </td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                    <div className={styles.confirmRow}>
                                        <FormControlLabel
                                            control={
                                                <Checkbox
                                                    checked={allowBlanks}
                                                    onChange={(e) => setAllowBlanks(e.target.checked)}
                                                    sx={{
                                                        color: "var(--secondary-color)",
                                                        "&.Mui-checked": { color: "var(--secondary-color)" },
                                                    }}
                                                />
                                            }
                                            label="أؤكد المتابعة مع ترك الصفوف/الخانات الفارغة كما هي دون تعديل"
                                        />
                                    </div>
                                </div>
                            )}

                            {/* Existing marks conflicts */}
                            {previewData.conflicts?.length > 0 && (
                                <div className={`${styles.sectionBox} ${styles.sectionWarn}`}>
                                    <div className={styles.sectionHeader}>
                                        <div className={`${styles.sectionHeading} ${styles.sectionHeadingWarn}`}>
                                            <CompareArrowsIcon />
                                            <span>تعارض مع درجات مسجلة مسبقاً — اختر القيمة المراد الاحتفاظ بها</span>
                                        </div>
                                        <div className={styles.actions} style={{ marginTop: 0 }}>
                                            <Button
                                                size="small"
                                                variant="outlined"
                                                color="primary"
                                                onClick={() => setAllConflicts("system")}
                                            >
                                                الاحتفاظ بكل قيم النظام
                                            </Button>
                                            <Button
                                                size="small"
                                                variant="outlined"
                                                color="primary"
                                                onClick={() => setAllConflicts("sheet")}
                                            >
                                                اعتماد كل قيم الشيت
                                            </Button>
                                        </div>
                                    </div>
                                    <div className={styles.tableWrapper}>
                                        <table className={styles.table}>
                                            <thead>
                                                <tr>
                                                    <th className={styles.th}>الطالب</th>
                                                    <th className={styles.th}>المادة</th>
                                                    <th className={styles.th}>المكون</th>
                                                    <th className={styles.th}>الفصل الدراسي</th>
                                                    <th className={styles.th}>الدرجة بالنظام</th>
                                                    <th className={styles.th}>الدرجة بالشيت</th>
                                                    <th className={styles.th}>الاختيار</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {previewData.conflicts.map((c, idx) => (
                                                    <tr
                                                        key={c.key}
                                                        className={idx % 2 === 0 ? styles.trEven : styles.trOdd}
                                                    >
                                                        <td className={styles.td}>{c.student_name}</td>
                                                        <td className={styles.td}>{c.subject_name}</td>
                                                        <td className={styles.td}>{c.component_name}</td>
                                                        <td className={styles.td}>{c.semester}</td>
                                                        <td className={styles.td}>{toArabicNumerals(c.existing_marks)}</td>
                                                        <td className={styles.td}>{toArabicNumerals(c.uploaded_marks)}</td>
                                                        <td className={styles.td}>
                                                            <RadioGroup
                                                                row
                                                                value={conflictResolutions[c.key] ?? ""}
                                                                onChange={(e) =>
                                                                    setConflictResolutions((prev) => ({
                                                                        ...prev,
                                                                        [c.key]: e.target.value,
                                                                    }))
                                                                }
                                                                sx={{ justifyContent: "center" }}
                                                            >
                                                                <FormControlLabel
                                                                    value="system"
                                                                    control={
                                                                        <Radio
                                                                            size="small"
                                                                            sx={{
                                                                                color: "var(--secondary-color)",
                                                                                "&.Mui-checked": { color: "var(--secondary-color)" },
                                                                            }}
                                                                        />
                                                                    }
                                                                    label="النظام"
                                                                />
                                                                <FormControlLabel
                                                                    value="sheet"
                                                                    control={
                                                                        <Radio
                                                                            size="small"
                                                                            sx={{
                                                                                color: "var(--secondary-color)",
                                                                                "&.Mui-checked": { color: "var(--secondary-color)" },
                                                                            }}
                                                                        />
                                                                    }
                                                                    label="الشيت"
                                                                />
                                                            </RadioGroup>
                                                        </td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            )}

                            <div className={styles.actions}>
                                <Button
                                    variant="contained"
                                    color="primary"
                                    disabled={!canSubmitConfirm || confirming}
                                    onClick={handleConfirm}
                                >
                                    {confirming ? "جاري الحفظ..." : "تأكيد وحفظ الدرجات"}
                                </Button>
                            </div>
                        </div>
                    )}
                </div>
            </div>
        </Page>
    );
}
