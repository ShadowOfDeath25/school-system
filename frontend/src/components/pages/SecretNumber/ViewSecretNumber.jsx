import Page from "@ui/Page/Page.jsx";
import Table from "@ui/Table/Table.jsx";
import {useState} from "react";
import Filters from "@ui/Filters/Filters.jsx";

export default function ViewSecretNumber() {
    const [filters, setFilters] = useState();
    return (
        <>
            <Page>
                <Filters
                    resource={"secret-numbers"}
                    onSubmit={(filters) => {
                        setFilters(filters)
                    }}
                />
                <Table
                    resource={"secret-numbers"}
                    filters={filters}
                    editable={false}

                    fields={
                        [
                            {name: "academic_year", label: 'العام الدراسي', editable: false},
                            {name: "semester", label: 'الفصل الدراسي', editable: false},
                            {name: "group_number", label: 'رقم المجموعة', editable: false},
                            {name: "seat_from", label: 'رقم الجلوس من', editable: false},
                            {name: "seat_to", label: 'رقم الجلوس إلى', editable: false},
                            {name: "secret_from", label: 'الرقم السري من', editable: false},
                            {name: "secret_to", label: 'الرقم السري إلى', editable: false},
                        ]
                    }
                />
            </Page>
        </>
    );
}
