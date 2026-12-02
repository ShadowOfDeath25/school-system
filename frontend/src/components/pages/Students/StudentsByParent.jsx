import { useEffect, useRef, useState } from "react";
import { useNavigate } from "react-router-dom";
import { CircularProgress, FormControlLabel, Switch } from "@mui/material";
import SearchIcon from "@mui/icons-material/Search";
import ChevronLeftIcon from "@mui/icons-material/ChevronLeft";
import ErrorOutlineIcon from "@mui/icons-material/ErrorOutline";
import Page from "@ui/Page/Page.jsx";
import axiosClient from "../../../axiosClient.js";
import { validator } from "@utils/validator.js";
import { StudentHelper } from "@utils/helpers/StudentHelper.js";
import { toArabicNumerals, toArabicNumeralsIfNumeric, toEnglishNumerals } from "@helpers/numberHelper.js";
import {
    PARENT_LOOKUP_STORAGE_KEY,
    getGradeStageLabel,
    getParentRoleLabel,
    getStudentStatusLabel,
    normalizeNidInput,
    readStoredLookup,
} from "./studentsByParentHelpers.js";
import styles from "./StudentsByParent.module.css";

export default function StudentsByParent() {
    const navigate = useNavigate();
    const initialStored = readStoredLookup();

    const [nidInput, setNidInput] = useState(initialStored?.nid ?? "");
    const [lastSearchedNid, setLastSearchedNid] = useState(
        initialStored?.nid && validator.parents.nid(initialStored.nid) ? initialStored.nid : ""
    );
    const [includeInactive, setIncludeInactive] = useState(initialStored?.includeInactive ?? false);
    const [clientError, setClientError] = useState("");
    const [serverError, setServerError] = useState("");
    const [isLoading, setIsLoading] = useState(false);
    const [result, setResult] = useState(null);
    const requestIdRef = useRef(0);
    const abortControllerRef = useRef(null);

    const performLookup = async (nidToSearch, includeInactiveFlag) => {
        abortControllerRef.current?.abort();
        const controller = new AbortController();
        abortControllerRef.current = controller;
        const requestId = ++requestIdRef.current;

        setIsLoading(true);
        setServerError("");

        try {
            const response = await axiosClient.post(
                "/students/by-parent",
                {
                    nid: nidToSearch,
                    include_inactive: includeInactiveFlag,
                },
                { signal: controller.signal }
            );
            if (requestId !== requestIdRef.current) return;

            setResult(response.data);
            setLastSearchedNid(nidToSearch);
            sessionStorage.setItem(
                PARENT_LOOKUP_STORAGE_KEY,
                JSON.stringify({ nid: nidToSearch, includeInactive: includeInactiveFlag })
            );
        } catch (error) {
            if (
                error?.code === "ERR_CANCELED" ||
                error?.name === "CanceledError" ||
                error?.name === "AbortError" ||
                requestId !== requestIdRef.current
            ) {
                return;
            }

            setResult(null);
            setLastSearchedNid(nidToSearch);
            const validationMsg = error?.response?.data?.errors?.nid?.[0];
            const message =
                validationMsg ||
                error?.response?.data?.message ||
                "حدث خطأ أثناء البحث عن بيانات ولي الأمر";
            setServerError(message);

            if (error?.response?.status === 404) {
                sessionStorage.setItem(
                    PARENT_LOOKUP_STORAGE_KEY,
                    JSON.stringify({ nid: nidToSearch, includeInactive: includeInactiveFlag })
                );
            } else {
                sessionStorage.removeItem(PARENT_LOOKUP_STORAGE_KEY);
            }
        } finally {
            if (requestId === requestIdRef.current) {
                setIsLoading(false);
            }
        }
    };

    useEffect(() => {
        if (initialStored?.nid && validator.parents.nid(initialStored.nid)) {
            performLookup(initialStored.nid, Boolean(initialStored.includeInactive));
        }

        return () => {
            abortControllerRef.current?.abort();
        };
        // Run only once on mount to restore persisted lookup after Back navigation
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    const handleSubmit = (e) => {
        e.preventDefault();
        const normalized = normalizeNidInput(nidInput);

        if (!normalized) {
            setClientError("يرجى إدخال الرقم القومي لولي الأمر");
            return;
        }

        if (!validator.parents.nid(normalized)) {
            setClientError("يجب أن يتكون الرقم القومي من 14 رقماً");
            return;
        }

        setClientError("");
        setNidInput(normalized);
        performLookup(normalized, includeInactive);
    };

    const handleToggleInactive = (checked) => {
        setIncludeInactive(checked);
        if (lastSearchedNid && validator.parents.nid(lastSearchedNid)) {
            performLookup(lastSearchedNid, checked);
        }
    };

    const handleClear = () => {
        abortControllerRef.current?.abort();
        requestIdRef.current++;
        setIsLoading(false);
        setNidInput("");
        setLastSearchedNid("");
        setClientError("");
        setServerError("");
        setResult(null);
        setIncludeInactive(false);
        sessionStorage.removeItem(PARENT_LOOKUP_STORAGE_KEY);
    };

    const handleRowClick = (student) => {
        navigate(`/students/${student.id}`, { state: { student } });
    };

    const handleRowKeyDown = (e, student) => {
        if (e.key === "Enter" || e.key === " ") {
            e.preventDefault();
            handleRowClick(student);
        }
    };

    const parent = result?.parent;
    const students = result?.students ?? [];
    const counts = result?.counts ?? { active: 0, inactive: 0, total: 0 };

    return (
        <Page>
            <section className={styles.searchCard}>
                <form className={styles.searchForm} onSubmit={handleSubmit} noValidate>
                    <div className={styles.searchRow}>
                        <div className={styles.inputGroup}>
                            <label htmlFor="parent-nid-input" className={styles.inputLabel}>
                                الرقم القومي لولي الأمر
                            </label>
                            <div className={styles.inputWrapper}>
                                <input
                                    id="parent-nid-input"
                                    type="text"
                                    inputMode="numeric"
                                    dir="ltr"
                                    maxLength={20}
                                    className={styles.searchInput}
                                    placeholder="أدخل الرقم القومي المكون من 14 رقماً"
                                    value={toArabicNumerals(nidInput)}
                                    onChange={(e) => {
                                        setNidInput(toEnglishNumerals(e.target.value));
                                        if (clientError) setClientError("");
                                    }}
                                />
                            </div>
                            {clientError && (
                                <span className={styles.validationError} role="alert">
                                    {clientError}
                                </span>
                            )}
                        </div>

                        <div className={styles.buttonGroup}>
                            <button
                                type="submit"
                                className={styles.primaryBtn}
                                disabled={isLoading}
                            >
                                <SearchIcon fontSize="small" />
                                <span>بحث</span>
                            </button>
                            {(nidInput || result || serverError) && (
                                <button
                                    type="button"
                                    className={styles.outlineBtn}
                                    onClick={handleClear}
                                    disabled={isLoading}
                                >
                                    مسح
                                </button>
                            )}
                        </div>
                    </div>

                    <div className={styles.optionsRow}>
                        <FormControlLabel
                            control={
                                <Switch
                                    checked={includeInactive}
                                    onChange={(e) => handleToggleInactive(e.target.checked)}
                                    sx={{
                                        "& .MuiSwitch-switchBase.Mui-checked": {
                                            color: "var(--secondary-color)",
                                        },
                                        "& .MuiSwitch-switchBase.Mui-checked + .MuiSwitch-track": {
                                            backgroundColor: "var(--secondary-color)",
                                        },
                                    }}
                                />
                            }
                            label="تضمين الطلاب غير المقيدين حالياً (سحب ملف / محول / متخرج)"
                            sx={{ color: "var(--primary-text-color)", marginInline: 0 }}
                        />
                    </div>
                </form>
            </section>

            {isLoading && (
                <div className={styles.loadingWrapper}>
                    <CircularProgress sx={{ color: "var(--secondary-color)" }} />
                </div>
            )}

            {!isLoading && serverError && (
                <section className={styles.errorCard} role="alert">
                    <ErrorOutlineIcon />
                    <span>{serverError}</span>
                </section>
            )}

            {!isLoading && parent && (
                <>
                    <section className={styles.parentCard}>
                        <div className={styles.parentHeader}>
                            <h3 className={styles.sectionTitle}>بيانات ولي الأمر</h3>
                            <div className={styles.countBadges}>
                                <span className={styles.countBadge}>
                                    الطلاب المقيدون: {toArabicNumerals(counts.active)}
                                </span>
                                {counts.inactive > 0 && (
                                    <span className={`${styles.countBadge} ${styles.countBadgeMuted}`}>
                                        غير المقيدين حالياً: {toArabicNumerals(counts.inactive)}
                                    </span>
                                )}
                            </div>
                        </div>

                        <div className={styles.parentGrid}>
                            <div className={styles.parentField}>
                                <span className={styles.fieldLabel}>الاسم</span>
                                <span className={styles.fieldValue}>{parent.name || "غير مسجل"}</span>
                            </div>
                            <div className={styles.parentField}>
                                <span className={styles.fieldLabel}>الرقم القومي</span>
                                <span className={styles.fieldValue}>
                                    {toArabicNumeralsIfNumeric(parent.nid)}
                                </span>
                            </div>
                            <div className={styles.parentField}>
                                <span className={styles.fieldLabel}>الصفة</span>
                                <span className={styles.fieldValue}>{getParentRoleLabel(parent)}</span>
                            </div>
                            <div className={styles.parentField}>
                                <span className={styles.fieldLabel}>رقم الهاتف</span>
                                <span className={styles.fieldValue}>
                                    {parent.phone_number ? toArabicNumeralsIfNumeric(parent.phone_number) : "غير مسجل"}
                                </span>
                            </div>
                            <div className={styles.parentField}>
                                <span className={styles.fieldLabel}>الوظيفة</span>
                                <span className={styles.fieldValue}>{parent.job || "غير مسجل"}</span>
                            </div>
                            <div className={styles.parentField}>
                                <span className={styles.fieldLabel}>المؤهل</span>
                                <span className={styles.fieldValue}>{parent.edu || "غير مسجل"}</span>
                            </div>
                        </div>
                    </section>

                    {students.length === 0 ? (
                        <section className={styles.emptyCard}>
                            <p className={styles.emptyTitle}>
                                لا يوجد طلاب مقيدون حالياً لهذا ولي الأمر
                            </p>
                            {counts.inactive > 0 && !includeInactive && (
                                <>
                                    <p className={styles.emptyHint}>
                                        يوجد {toArabicNumerals(counts.inactive)} طالب غير مقيد حالياً (مسحوب ملفه أو محول أو متخرج).
                                    </p>
                                    <button
                                        type="button"
                                        className={styles.outlineBtn}
                                        onClick={() => handleToggleInactive(true)}
                                    >
                                        عرض الطلاب غير المقيدين
                                    </button>
                                </>
                            )}
                        </section>
                    ) : (
                        <section className={styles.tableCard}>
                            <div className={styles.parentHeader}>
                                <h3 className={styles.sectionTitle}>الطلاب المرتبطون بولي الأمر</h3>
                            </div>
                            <div className={styles.tableContainer}>
                                <table className={styles.table}>
                                    <thead>
                                        <tr>
                                            <th>رقم القيد</th>
                                            <th>الاسم</th>
                                            <th>الرقم القومي</th>
                                            <th>الصف</th>
                                            <th>الفصل</th>
                                            <th>اللغة</th>
                                            <th>حالة القيد</th>
                                            <th></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {students.map((student) => (
                                            <tr
                                                key={student.id}
                                                className={styles.clickableRow}
                                                tabIndex={0}
                                                onClick={() => handleRowClick(student)}
                                                onKeyDown={(e) => handleRowKeyDown(e, student)}
                                            >
                                                <td>{student.reg_number ? toArabicNumeralsIfNumeric(student.reg_number) : "-"}</td>
                                                <td>{StudentHelper.getStudentFullName(student)}</td>
                                                <td>{student.nid ? toArabicNumeralsIfNumeric(student.nid) : "-"}</td>
                                                <td>{getGradeStageLabel(student)}</td>
                                                <td>{student.classroom?.name || "غير مقيد"}</td>
                                                <td>{student.language || "-"}</td>
                                                <td>
                                                    <span
                                                        className={`${styles.statusBadge} ${
                                                            student.is_active ? styles.statusActive : styles.statusInactive
                                                        }`}
                                                    >
                                                        {getStudentStatusLabel(student)}
                                                    </span>
                                                </td>
                                                <td>
                                                    <span className={styles.rowArrow} aria-label="عرض بيانات التلميذ">
                                                        <ChevronLeftIcon />
                                                    </span>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </section>
                    )}
                </>
            )}
        </Page>
    );
}
