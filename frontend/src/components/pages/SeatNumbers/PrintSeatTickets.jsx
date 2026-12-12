import { useState } from "react";
import styles from "@pages/StudentReports/styles.module.css";
import Page from "@ui/Page/Page.jsx";
import SelectField from "@ui/SelectField/SelectField.jsx";
import Button from "@mui/material/Button";
import Dialog from "@mui/material/Dialog";
import DialogTitle from "@mui/material/DialogTitle";
import DialogContent from "@mui/material/DialogContent";
import DialogActions from "@mui/material/DialogActions";
import axiosClient from "../../../axiosClient.js";
import { useGetAll } from "@hooks/api/useCrud.js";
import { usePDFPreview } from "@contexts/PDFPreviewContext.jsx";
import { useSnackbar } from "@contexts/SnackbarContext.jsx";
import { ClassroomHelper } from "@helpers/ClassroomHelper.js";

const SEMESTER_OPTIONS = [
    { value: "الأول", label: "الفصل الدراسي الأول" },
    { value: "الثاني", label: "الفصل الدراسي الثاني" },
];

const SORTING_OPTIONS = [
    { value: "maleFirst", label: "الذكور أولاً" },
    { value: "femaleFirst", label: "الإناث أولاً" },
];

export default function PrintSeatTickets() {
    const [formData, setFormData] = useState({ semester: "الأول" });
    const [loading, setLoading] = useState(false);
    const [missingSeatsWarning, setMissingSeatsWarning] = useState(null);
    const [force, setForce] = useState(false);
    const { showPDFPreview } = usePDFPreview();
    const { showSnackbar } = useSnackbar();

    const { data: academicYears = [] } = useGetAll("academic-years", {}, {
        select: (data) => data?.data?.map((ay) => ay.name),
    });

    const { data: classrooms = [] } = useGetAll("classrooms", {
        academic_year: formData.academic_year
    }, {
        select: (data) => data?.data?.map((c) => ({ value: c.id, label: c.name })) || [],
    });

    const handleChange = (e) => {
        setFormData((prev) => ({ ...prev, [e.target.name]: e.target.value }));
    };

    const normalizeData = () => {
        const result = { ...formData };
        if (!result.academic_year) return null;
        if (result.grade === "" || result.grade === undefined) {
            delete result.grade;
        }
        if (!result.level) {
            delete result.level;
        }
        if (!result.language) {
            delete result.language;
        }
        if (!result.sorting) {
            delete result.sorting;
        }
        if (!result.classroom_id) {
            delete result.classroom_id;
        }
        return result;
    };

    const handlePrint = async () => {
        const params = normalizeData();
        if (!params) {
            showSnackbar("يجب اختيار عام دراسي", "error");
            return;
        }

        setLoading(true);
        try {
            const response = await axiosClient.get("/reports/students/seat-tickets", {
                params: { ...params, force: force ? '1' : undefined }
            });
            showPDFPreview({ url: response.data.preview_url });
            setMissingSeatsWarning(null);
            setForce(false);
        } catch (error) {
            if (error?.response?.status === 422 && error?.response?.data?.warning) {
                setMissingSeatsWarning({
                    count: error.response.data.missingSeatsCount,
                    message: error.response.data.message,
                });
            } else {
                showSnackbar(error?.response?.data?.message || "فشل تحميل التقرير", "error");
            }
        } finally {
            setLoading(false);
        }
    };

    const handleContinueAnyway = () => {
        setForce(true);
        setTimeout(() => {
            handlePrintWithForce();
        }, 100);
    };

    const handlePrintWithForce = async () => {
        const params = normalizeData();
        setLoading(true);
        try {
            const response = await axiosClient.get("/reports/students/seat-tickets", {
                params: { ...params, force: '1' }
            });
            showPDFPreview({ url: response.data.preview_url });
            setMissingSeatsWarning(null);
            setForce(false);
        } catch (error) {
            showSnackbar(error?.response?.data?.message || "فشل تحميل التقرير", "error");
        } finally {
            setLoading(false);
        }
    };

    const handleReset = () => {
        setFormData({ semester: "الأول" });
        setMissingSeatsWarning(null);
        setForce(false);
    };

    const filterContent = (
        <div className={styles.body}>
            <SelectField
                label={"العام الدراسي"}
                options={academicYears}
                placeholder={"اختر العام الدراسي"}
                value={formData.academic_year}
                handleChange={handleChange}
                name={"academic_year"}
            />
            <SelectField
                label={"اللغة"}
                options={["عربي", "لغات"]}
                placeholder={"اختر اللغة"}
                value={formData.language}
                handleChange={handleChange}
                name={"language"}
            />
            <SelectField
                {...ClassroomHelper.FIELDS.LEVEL}
                value={formData.level}
                handleChange={handleChange}
                name={"level"}
            />
            <SelectField
                {...ClassroomHelper.FIELDS.GRADE}
                options={ClassroomHelper.getGradeOptionsByLevel(formData.level)}
                disabled={!formData.level}
                value={formData.grade}
                handleChange={handleChange}
                name={"grade"}
            />
            <SelectField
                label={"الفصل الدراسي"}
                options={SEMESTER_OPTIONS}
                placeholder={"اختر الفصل الدراسي"}
                value={formData.semester}
                handleChange={handleChange}
                name={"semester"}
            />
            <SelectField
                label={"ترتيب"}
                options={SORTING_OPTIONS}
                placeholder={"اختر الترتيب"}
                value={formData.sorting}
                handleChange={handleChange}
                name={"sorting"}
            />
            <SelectField
                label={"الفصل"}
                options={classrooms}
                placeholder={"اختر الفصل"}
                value={formData.classroom_id}
                handleChange={handleChange}
                name={"classroom_id"}
            />
        </div>
    );

    const actions = (
        <div className={styles.actions}>
            <Button variant={"contained"} color="primary" onClick={handlePrint} disabled={loading}>
                {loading ? "جاري التحميل..." : "طباعة"}
            </Button>
            <Button variant={"outlined"} onClick={handleReset} disabled={loading}>
                مسح
            </Button>
        </div>
    );

    return (
        <>
            <Page>
                <div className={styles.container}>
                    <h4 className={styles.title}>خيارات العرض</h4>
                    {filterContent}
                    {actions}
                </div>
            </Page>

            {/* Missing Seats Warning Dialog */}
            <Dialog open={!!missingSeatsWarning} onClose={() => setMissingSeatsWarning(null)} dir="rtl" fullWidth maxWidth="xs">
                <DialogTitle sx={{ px: 3, pt: 3, pb: 2 }}>تحذير</DialogTitle>
                <DialogContent sx={{ px: 3, py: 3, display: 'flex', flexDirection: 'column', gap: 1.5, '& p': { m: 0 }, '.MuiDialogTitle-root + &': { pt: 3 } }}>
                    <p>{missingSeatsWarning?.message}</p>
                    <p>هل تريد متابعة الطباعة بدون هؤلاء الطلاب؟</p>
                </DialogContent>
                <DialogActions sx={{ gap: 1.5, px: 3, pt: 2, pb: 3, '& > :not(:first-of-type)': { ml: 0 } }}>
                    <Button onClick={() => setMissingSeatsWarning(null)} variant="outlined">
                        إلغاء
                    </Button>
                    <Button
                        onClick={handleContinueAnyway}
                        variant="contained"
                        color="primary"
                        disabled={loading}
                    >
                        {loading ? "جاري التحميل..." : "متابعة"}
                    </Button>
                </DialogActions>
            </Dialog>
        </>
    );
}
