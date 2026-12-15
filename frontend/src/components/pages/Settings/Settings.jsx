import Page from "@ui/Page/Page.jsx";
import Form from "@ui/Form/Form.jsx";
import {validator} from "@utils/validator.js";
import {useState} from "react";
import {useUpdatePassword} from "@hooks/api/auth.js";
import {useSnackbar} from "@contexts/SnackbarContext.jsx";

export default function Settings() {
    const updatePassword = useUpdatePassword();
    const [serverErrors, setServerErrors] = useState(null);
    const {showSnackbar} = useSnackbar();

    const fields = [
        {
            name: "current_password",
            placeholder: "كلمة المرور الحالية",
            type: "password",
            label: 'كلمة المرور الحالية',
            required: true,
            id: 'current_password',
            error: 'الرجاء إدخال كلمة المرور الحالية'
        },
        {
            name: "new_password",
            placeholder: "كلمة المرور الجديدة",
            type: "password",
            validator: validator.users.password,
            label: 'كلمة المرور الجديدة',
            required: true,
            id: 'new_password',
            error: 'كلمة المرور غير صالحه'
        },
        {
            name: "new_password_confirmation",
            placeholder: 'تأكيد كلمة المرور الجديدة',
            type: "password",
            label: 'تأكيد كلمة المرور الجديدة',
            id: 'new_password_confirmation',
            required: true,
            dependency: "new_password",
            error: 'كلمتان المرور غير متطابقتان',
            validator: validator.users.confirmPassword,
        },
    ];

    const onFormSubmit = (data, formActions) => {
        setServerErrors(null);
        updatePassword.mutate(data, {
            onSuccess: () => {
                showSnackbar("تم تغيير كلمة المرور بنجاح");
                formActions.resetForm();
            },
            onError: (error) => {
                if (error?.response?.data?.errors) {
                    setServerErrors(error.response.data.errors);
                } else {
                    showSnackbar(error?.response?.data?.message || "حدث خطأ أثناء تغيير كلمة المرور", "error");
                }
            }
        });
    };

    return (
        <Page>
            <h2>تغيير كلمة المرور</h2>
            <Form fields={fields} onFormSubmit={onFormSubmit} serverErrors={serverErrors} btnText="تغيير كلمة المرور"/>
        </Page>
    );
}
