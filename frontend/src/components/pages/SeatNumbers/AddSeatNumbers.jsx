import Page from "@ui/Page/Page.jsx";
import Form from "@ui/Form/Form.jsx";
import { ClassroomHelper } from "@helpers/ClassroomHelper.js";
import { SeatNumberHelper } from "@helpers/SeatNumberHelper.js";
import { useState } from "react";
import { useCreate } from "@hooks/api/useCrud.js";
import { useSnackbar } from "@contexts/SnackbarContext.jsx";
import { useGetAll } from "@hooks/api/useCrud.js";
import axiosClient from "../../../axiosClient.js";
import { Button, Dialog, DialogActions, DialogContent, DialogContentText } from "@mui/material";
import WarningIcon from "@mui/icons-material/Warning";
import modalStyles from "@ui/ConfirmModal/styles.module.css";

export default function AddSeatNumbers() {
    const [serverErrors, setServerErrors] = useState();
    const mutation = useCreate('seat-numbers');
    const { data: academicYears = [] } = useGetAll('academic-years', {}, {
        select: (data) => data?.data?.map((academicYear) => academicYear.name)
    });
    const { showSnackbar } = useSnackbar();
    const fields = [
        { ...ClassroomHelper.FIELDS.ACADEMIC_YEAR, options: academicYears },
        ClassroomHelper.FIELDS.LEVEL,
        ClassroomHelper.FIELDS.GRADE,
        ClassroomHelper.FIELDS.LANGUAGE,
        SeatNumberHelper.FIELDS.STARTS_AT,
        SeatNumberHelper.FIELDS.ENDS_AT,
        {
            name: "sorting",
            type: "select",
            label: "طريقة التوزيع",
            options: [
                { label: "الترتيب الأبجدي", value: "alphabetical" },
                { label: "البنين أولًا", value: "males_first" },
                { label: "البنات أولًا", value: "females_first" },
            ],
            placeholder: "طريقة التوزيع",
        },
    ]

    const [pending, setPending] = useState(null);

    const create = (data) => {
        setPending(null);
        mutation.mutate(data, {
            onSuccess: () => {
                showSnackbar('تم اضافة وتوزيع أرقام الجلوس بنجاح')
            },
            onError: (error) => {
                setServerErrors(error?.response?.data?.errors)
                showSnackbar('حدث خطأ اثناء اضافة ارقام الجلوس', 'error')
            }
        })
    }

    const onSumbit = async (data) => {
        let count;
        try {
            const res = await axiosClient.get('/seat-numbers/student-count', {
                params: {
                    academic_year: data.academic_year,
                    level: data.level,
                    grade: data.grade,
                    language: data.language,
                    semester: data.semester,
                },
            });
            count = res.data.count;
        } catch {
            // count unavailable: skip the warning, the server still validates the range
            return create(data);
        }
        const rangeSize = Number(data.ends_at) - Number(data.starts_at) + 1;
        if (rangeSize > count) return setPending({ data, count });
        create(data);
    };

    return (
        <>
            <Page>
                <Form
                    resource={'seat-numbers'}
                    fields={fields}
                    serverErrors={serverErrors}
                    onFormSubmit={onSumbit}
                />
            </Page>
            <Dialog open={!!pending} onClose={() => setPending(null)} className="modalContent">
                <DialogContent className={modalStyles.content}>
                    <WarningIcon className={modalStyles.warningIcon} />
                    <DialogContentText className={modalStyles.msg}>تحذير: نطاق أرقام الجلوس أكبر من عدد الطلاب</DialogContentText>
                    <DialogContentText className={modalStyles.warning}>
                        إجمالي عدد الطلاب: {pending?.count}
                    </DialogContentText>
                </DialogContent>
                <DialogActions className={modalStyles.actions} sx={{ '&& button': { fontSize: '0.9rem !important' } }}>
                    <Button onClick={() => setPending(null)} sx={{ color: 'var(--btn-ghost-text)' }}>إلغاء</Button>
                    <Button variant="contained" color="error" onClick={() => create(pending.data)}>
                        إنشاء النطاق كاملًا
                    </Button>
                    <Button
                        variant="contained"
                        autoFocus
                        disabled={!pending?.count}
                        onClick={() => create({ ...pending.data, ends_at: Number(pending.data.starts_at) + pending.count - 1 })}
                    >
                        إنشاء نطاق يغطي الطلاب المتاحين فقط
                    </Button>
                </DialogActions>
            </Dialog>
        </>
    );
}

