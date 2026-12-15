import Page from "@ui/Page/Page.jsx";
import Filters from "@ui/Filters/Filters.jsx";
import {useState} from "react";
import Table from "@ui/Table/Table.jsx";
import InputModal from "@ui/InputModal/InputModal.jsx";
import IconButton from "@mui/material/IconButton";
import LockResetIcon from "@mui/icons-material/LockReset";
import {validator} from "@utils/validator.js";
import {useCurrentUser, useResetPassword} from "@hooks/api/auth.js";
import {useGetAll} from "@hooks/api/useCrud.js";
import {useSnackbar} from "@contexts/SnackbarContext.jsx";


export default function ViewUsers() {
    const {data: roles, isLoading} = useGetAll("roles")
    const {data: currentUser} = useCurrentUser();
    const resetPassword = useResetPassword();
    const {showSnackbar} = useSnackbar();
    const [filters, setFilters] = useState({});
    const [resetTarget, setResetTarget] = useState(null);
    const userCanUpdate = currentUser?.role.includes("Super Admin") || currentUser?.permissions.includes("update users");

    const onSubmit = (filters) => {
        setFilters(filters);
    }
    const normalizedRoles = roles?.data.map((role) => {
        return {value: role?.name, label: role?.name}
    })
    const fields = [
        {
            name: "email",
            placeholder: "البريد الإلكتروني",
            type: "text",
            validator: validator.users.email,
            label: 'البريد الإلكتروني',
            required: true,
            id: 'email',
            error: 'البريد الإلكتروني غير صالح'
        },
        {
            name: "name",
            placeholder: "الاسم",
            type: "text",
            label: 'الاسم',
            required: true,
            id: 'name'
        },
        {
            name: "role",
            type: "select",
            label: "الصلاحيات",
            placeholder: "اختر صلاحية ...",
            id: "role",
            required: true,
            multiple: true,
            error: "الرجاء اختيار صلاحية",
            validator: (value) => value !== "",
            options: normalizedRoles

        }
    ]

    const resetPasswordFields = [
        {
            name: "password",
            placeholder: "كلمة المرور الجديدة",
            type: "password",
            validator: validator.users.password,
            label: 'كلمة المرور الجديدة',
            required: true,
            id: 'reset-password',
            error: 'كلمة المرور غير صالحه'
        },
        {
            name: "password_confirmation",
            placeholder: 'تأكيد كلمة المرور',
            type: "password",
            label: 'تأكيد كلمة المرور',
            id: 'password_confirmation',
            required: true,
            dependency: "password",
            error: 'كلمتان المرور غير متطابقتان',
            validator: validator.users.confirmPassword,
        },
    ];

    const handleResetSave = (data, formActions) => {
        resetPassword.mutate({userId: resetTarget.id, data}, {
            onSuccess: () => {
                showSnackbar("تمت إعادة تعيين كلمة المرور بنجاح");
                setResetTarget(null);
                formActions.resetForm();
            },
            onError: (error) => {
                const errors = error?.response?.data?.errors;
                // InputModal runs Form in controlled mode: field errors and serverErrors don't render there, so surface via snackbar
                showSnackbar(errors ? Object.values(errors)[0][0] : (error?.response?.data?.message || "حدث خطأ أثناء إعادة تعيين كلمة المرور"), "error");
            }
        });
    };

    const resetPasswordButton = {
        header: "كلمة المرور",
        content: (row) => userCanUpdate && row.id !== currentUser?.id ? (
            <IconButton onClick={() => setResetTarget(row)} aria-label="إعادة تعيين كلمة المرور">
                <LockResetIcon sx={{color: "var(--ternary-text-color)"}}/>
            </IconButton>
        ) : null
    }


    return (
        <>
            <Page>
                <Filters
                    resource={"users"}
                    onSubmit={onSubmit}
                />
                <Table
                    resource={"users"}
                    filters={filters}
                    fields={fields}
                >
                    {resetPasswordButton}
                </Table>
            </Page>
            <InputModal
                key={resetTarget?.id ?? 'closed'}
                open={resetTarget !== null}
                onCancel={() => setResetTarget(null)}
                fields={resetPasswordFields}
                item={resetTarget}
                onSave={handleResetSave}
                isLoading={resetPassword.isPending}
                buttonText="إعادة تعيين كلمة المرور"
            />
        </>
    );
}
