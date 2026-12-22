import Settings from "@pages/Settings/Settings.jsx";

const route = {
    path: "settings",
    handle: {
        sidebar: {
            header: "الإعدادات",
            name: "settings",
            title: "الإعدادات"
        }
    },
    children: [
        {
            index: true,
            handle: {
                sidebar: {
                    title: "الإعدادات"
                }
                // no action — every authenticated user can access
            },
            element: <Settings/>
        }
    ]
}
export default route
