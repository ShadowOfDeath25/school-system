import NetIncome from "@pages/NetIncome/NetIncome.jsx";

const route = {
    path: "dashboard/net-income",
    handle: {
        sidebar: {
            header: "صافي الدخل",
            name: "net-income"
        }
    },
    children: [
        {
            index: true,
            handle: {
                sidebar: {
                    title: "صافي الدخل"
                },
                action: "view net-income"
            },
            element: <NetIncome/>
        }
    ]
}
export default route
