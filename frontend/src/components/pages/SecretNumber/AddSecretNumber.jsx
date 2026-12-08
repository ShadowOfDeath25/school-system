import Page from "@ui/Page/Page.jsx";
import Form from "@ui/Form/Form.jsx";
import { ClassroomHelper } from "@helpers/ClassroomHelper.js";
import { SubjectHelper } from "@helpers/SubjectHelper.js";
import { useSnackbar } from '@contexts/SnackbarContext.jsx'
import { useState } from "react";
import { useCreate, useGetAll } from "@hooks/api/useCrud.js";

const rangeFrom = (name, label) => ({
    name,
    type: "number",
    label,
    required: true,
    placeholder: label,
});

const rangeTo = (name, label, from) => ({
    name,
    type: "number",
    label,
    required: true,
    dependency: from,
    placeholder: label,
    validator: (to, fromValue) => Number(to) >= Number(fromValue),
    error: "هذا الرقم يجب ألا يقل عن رقم البداية",
});

export default function AddSecretNumber() {
    const mutation = useCreate('secret-numbers');
    const { showSnackbar } = useSnackbar();
    const [serverErrors, setServerErrors] = useState();
    const { data: academicYears = [] } = useGetAll('academic-years', {}, {
        select: (data) => data?.data?.map((academicYear) => academicYear.name)
    })
    const onSubmit = (data) => {
        mutation.mutate(data, {
            onSuccess: () => {
                setServerErrors(null);
                showSnackbar('تم اضافة الرقم السري بنجاح')
            },
            onError: (error) => {
                const errors = error?.response?.data?.errors;
                setServerErrors(errors);
                showSnackbar(Object.values(errors ?? {})[0]?.[0] ?? 'حدث خطأ اثناء اضافة الرقم السري', 'error')
            }
        })
    };
    return (
        <>
            <Page>
                <Form
                    fields={[
                        { ...ClassroomHelper.FIELDS.ACADEMIC_YEAR, options: academicYears },
                        SubjectHelper.FIELDS.SEMESTER,
                        { name: "group_number", type: "number", label: "رقم المجموعة", placeholder: "رقم المجموعة" },
                        rangeFrom("seat_from", "رقم الجلوس من"),
                        rangeTo("seat_to", "رقم الجلوس إلى", "seat_from"),
                        rangeFrom("secret_from", "الرقم السري من"),
                        rangeTo("secret_to", "الرقم السري إلى", "secret_from"),
                    ]}
                    onFormSubmit={onSubmit}
                    serverErrors={serverErrors}

                />
            </Page>
        </>
    );
}
