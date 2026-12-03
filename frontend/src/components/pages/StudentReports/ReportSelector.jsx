import SelectField from "@ui/SelectField/SelectField.jsx";
import { REPORT_TYPES } from "./studentReportHelpers.js";

export default function ReportSelector({ value, onChange }) {
    return (
        <SelectField
            name={"reportType"}
            label={"اختر التقرير"}
            value={value}
            handleChange={onChange}
            options={REPORT_TYPES}
        />
    );
}
