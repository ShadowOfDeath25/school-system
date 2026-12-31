import styles from './styles.module.css';
import SelectField from "@ui/SelectField/SelectField.jsx";
import {Activity, useState} from "react";
import {useGetAll} from "@hooks/api/useCrud.js";
import {usePersistedState} from "@hooks/usePersistedState.js";
import TuitionReports from "@ui/TuitionReports/TuitionReports.jsx";
import {Button, Checkbox, FormControlLabel} from "@mui/material";
import axiosClient from "../../../axiosClient.js";
import {PaymentHelper} from "@helpers/PaymentHelper.js";
import {usePDFPreview} from "@contexts/PDFPreviewContext.jsx";
import {useSnackbar} from "@contexts/SnackbarContext.jsx";
import RadioField from "@ui/RadioField/RadioField.jsx";
import DailyPaymentReportsForm from "@ui/DailyPaymentReportsForm/DailyPaymentReportsForm.jsx";
import {useExport} from "@hooks/useExport.js";


export default function PaymentsReportsPicker() {
    const [reportType, setReportType] = usePersistedState("reportType", "tuition");
    const {data: academicYears = []} = useGetAll('academic-years', {}, {
        select: (data) => data?.data?.map((academicYear) => academicYear.name)
    });
    const [showNotes, setShowNotes] = useState(false);
    const [includeInactive, setIncludeInactive] = useState(false);
    const [formData, setFormData] = useState({
        reportSubType: undefined
    });
    const {showPDFPreview} = usePDFPreview();
    const {showSnackbar, hideSnackbar} = useSnackbar();
    const {exportAsExcel} = useExport();

    const normalizeData = () => {
        const result = {
            show_notes: showNotes,
            type: reportType,
            ...(reportType === "الأقساط المتأخرة" ? { include_inactive: includeInactive } : {}),
        };
        let isValid = true;
        const {sorting, language, classroom_id, ...rest} = formData;
        if (sorting !== "الكل") {
            result.sorting = sorting;
        }
        if (language !== "الكل") {
            result.language = language;
        }
        const normalizedClassroom = Array.isArray(classroom_id) ? classroom_id[0] : classroom_id;
        if (normalizedClassroom !== undefined && normalizedClassroom !== null && normalizedClassroom !== "") {
            result.classroom = normalizedClassroom;
        }
        if (!rest.reportSubType) {
            showSnackbar("يرجي اختيار تقرير", "error")
            return null;
        }

        if (["letters", "arrears-letters"].includes(rest.reportSubType) && !rest.letter) {
            showSnackbar("يرجي كتابة خطاب", "error")
            isValid = false;
        }
        if (!rest.academic_year) {
            showSnackbar("يرجي اختيار سنة دراسية", "error")
            isValid = false;
        }
        return isValid ?
            {
                ...result,
                ...rest
            } : null

    }
    const handleSubmit = async () => {
        const normalizedData = normalizeData();
        if (!normalizedData) {
            return;
        }
        const snackbarId = showSnackbar('جاري تحميل التقرير', "info")
        try {
            let response;
            if (['letters', 'arrears-letters'].includes(formData.reportSubType)) {
                response = await axiosClient.post(`reports/students/payments/${formData.reportSubType}`, normalizedData);
            } else {
                response = await axiosClient.get(`reports/students/payments/${formData.reportSubType}`, {params: normalizedData});
            }
            if (response.status !== 200) {
                showSnackbar(response.data.message, "error");
                return;
            }
            showPDFPreview({url: response.data.preview_url});
        } catch (error) {
            const errors = error?.response?.data?.errors;
            const firstErr = errors ? Object.values(errors).flat()[0] : null;
            showSnackbar(firstErr || error?.response?.data?.message || 'حدث خطأ أثناء تحميل التقرير', "error");
        } finally {
            hideSnackbar(snackbarId);
        }
    }
    const allSubTypeOptions = [
        {
            label: "سجلات المصروفات",
            value: "tuition records"
        },
        {
            label: "متأخرات المصروفات",
            value: "arrears"
        },
        {
            label: "خطابات متأخرات المصروفات",
            value: "arrears-letters"
        },
        {
            label: "خطابات",
            value: "letters"
        },
        {
            label: "احصائيات المصروفات",
            value: "stats"
        },
        {
            label: "المدفوعات اليومية",
            value: "daily"
        }
    ];
    const subTypeOptions = reportType === "الأقساط المتأخرة"
        ? allSubTypeOptions.filter((opt) => ['arrears', 'arrears-letters'].includes(opt.value))
        : allSubTypeOptions;
    return (
        <>
            <form className={styles.container}>
                <h4 className={styles.title}>خيارات العرض</h4>
                <div className={styles.body}>
                    <label htmlFor={"reportType"}>نوع التقرير</label>
                    <SelectField
                        options={[...Object.values(PaymentHelper.PAYMENT_TYPES), "الأقساط المتأخرة"]}
                        id={"reportType"}
                        placeholder={"اختر نوع التقرير"}
                        value={reportType}
                        handleChange={(e) => {
                            const nextType = e.target.value;
                            setReportType(nextType);
                            if (nextType === "الأقساط المتأخرة" && !['arrears', 'arrears-letters'].includes(formData.reportSubType)) {
                                setFormData((prev) => ({...prev, reportSubType: 'arrears'}));
                            }
                        }}
                        name={"reportType"}
                    />
                    <br/>

                    <label>اختر التقرير </label>
                    <RadioField
                        name={"reportSubType"}
                        value={formData.reportSubType}
                        handleChange={(e) => setFormData((prev) => ({...prev, [e.target.name]: e.target.value}))}
                        options={subTypeOptions}
                    />

                    <Activity
                        mode={['arrears', 'arrears-letters', 'letters'].includes(formData.reportSubType) ? "visible" : "hidden"}>
                        <TuitionReports
                            formData={formData}
                            setFormData={setFormData}
                            academicYears={academicYears}
                            reportSubType={formData.reportSubType}
                        />
                    </Activity>


                    <Activity mode={formData.reportSubType === "daily" ? "visible" : "hidden"}>
                        <DailyPaymentReportsForm
                            formData={formData}
                            setFormData={setFormData}
                            academicYears={academicYears}
                        />
                    </Activity>


                    <label>خيارات اخري</label>
                    <FormControlLabel
                        control={<Checkbox sx={{color: "var(--primary-text-color)"}}/>}
                        label={"عرض العلامات المميزة"}
                        sx={{color: "var(--primary-text-color)"}}
                        value={showNotes}
                        onChange={() => setShowNotes(!showNotes)}
                    />
                    <Activity mode={formData.reportSubType === "arrears" ? "visible" : "hidden"}>
                        <FormControlLabel
                            control={<Checkbox sx={{color: "var(--primary-text-color)"}}/>}
                            label={"مجمع"}
                            sx={{color: "var(--primary-text-color)"}}
                            value={formData.grouped}
                            onChange={() => setFormData((prev) => ({...prev, grouped: !formData.grouped}))}
                        />
                    </Activity>
                    <Activity mode={reportType === "الأقساط المتأخرة" ? "visible" : "hidden"}>
                        <FormControlLabel
                            control={<Checkbox checked={includeInactive} sx={{color: "var(--primary-text-color)", paddingInlineStart: 0}}/>}
                            label={"تضمين المسحوب ملفاتهم والمحولين"}
                            sx={{color: "var(--primary-text-color)", margin: 0}}
                            onChange={() => setIncludeInactive(!includeInactive)}
                        />
                    </Activity>
                </div>
                <div className={styles.actions}>
                    <Button
                        variant={"contained"}
                        color="primary"
                        onClick={handleSubmit}
                    >
                        طباعة
                    </Button>
                    <Activity
                        mode={["arrears-letters", "letters"].includes(formData.reportSubType) ? "hidden" : "visible"}>
                        <Button
                            variant="outlined"
                            color="primary"
                            onClick={() => {
                                exportAsExcel(
                                    `reports/students/payments/${formData.reportSubType}`,
                                    normalizeData,
                                    ["letters", 'arrears-letters'].includes(formData.reportSubType) ? "post" : "get"
                                )
                            }}
                        >
                            تصدير ك EXCEL
                        </Button>

                    </Activity>
                    <Button
                        variant={"contained"}
                        color={"error"}
                        onClick={() => {
                            setFormData({min: 0})
                        }}
                    >
                        اعادة تعيين
                    </Button>
                </div>
            </form>
        </>
    )
        ;
}

