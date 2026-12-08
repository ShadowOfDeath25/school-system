import Page from "@ui/Page/Page.jsx";
import Filters from "@ui/Filters/Filters.jsx";
import Table from "@ui/Table/Table.jsx";
import { useState } from "react";
import { useGetAll } from "@hooks/api/useCrud.js";
import { ClassroomHelper } from "@helpers/ClassroomHelper.js";
import { SeatNumberHelper } from "@helpers/SeatNumberHelper.js";

export default function ViewSeatAssignments() {
    const [filters, setFilters] = useState({});
    const { data: academicYears = [] } = useGetAll('academic-years', {}, {
        select: (data) => data?.data?.map((academicYear) => academicYear.name)
    });

    const filterFields = [
        { ...ClassroomHelper.FIELDS.ACADEMIC_YEAR, options: academicYears },
        ClassroomHelper.FIELDS.LEVEL,
        ClassroomHelper.FIELDS.GRADE,
        { ...ClassroomHelper.FIELDS.LANGUAGE, type: "select" },
    ];

    const tableFields = [
        SeatNumberHelper.FIELDS.STUDENT_NAME,
        SeatNumberHelper.FIELDS.SEAT_NUMBER,
        { name: "academic_year", label: "العام الدراسي" },
        { name: "level", label: "المرحلة" },
        { name: "grade", label: "الصف" },
        { name: "language", label: "اللغة" },
    ];

    return (
        <Page>
            <Filters
                resource={'seat-numbers'}
                onSubmit={(f) => setFilters(f)}
                fields={filterFields}
            />
            <Table
                resource={'seat-numbers/assignments'}
                filters={filters}
                fields={tableFields}
                editable={false}
                deletable={false}
            />
        </Page>
    );
}
