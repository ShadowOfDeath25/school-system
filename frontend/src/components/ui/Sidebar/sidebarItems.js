import { appRoutes } from '@routes/routes.jsx';

// Group header → member route names, in render order within the group.
// Each group takes the position of its first member in route config order.
export const SIDEBAR_GROUPS = [
    { header: 'لوحة التحكم', name: 'dashboard-group', members: ['dashboard', 'academic-years', 'users', 'roles', 'activity-logs', 'settings'] },
    { header: 'الكونترول', name: 'control', members: ['marks', 'exam-halls', 'seat-numbers', 'secret-numbers', 'subjects', 'exams'] },
    { header: 'شؤون الطلاب', name: 'students-group', members: ['students', 'uniforms', 'books'] },
    { header: 'الحسابات', name: 'finance', members: ['net-income', 'incomes', 'expenses', 'payments', 'bank-accounts'] },
    { header: 'المباني والأصول', name: 'buildings', members: ['buildingsAndFloors', 'classrooms', 'buses'] },
];

const GROUPS_BY_MEMBER = new Map();
SIDEBAR_GROUPS.forEach((group, groupIndex) => {
    group.members.forEach(memberName => {
        GROUPS_BY_MEMBER.set(memberName, { group, groupIndex });
    });
});

const buildPanel = (routeGroup, panelId) => {
    const panel = {
        panel: routeGroup.handle.sidebar.panel || panelId,
        header: routeGroup.handle.sidebar.header,
        name: routeGroup.handle.sidebar.name,
        links: []
    };

    const groupFullPath = routeGroup.path ? `/${routeGroup.path}` : '';

    routeGroup.children.forEach(childRoute => {
        if (childRoute.handle?.sidebar?.title) {
            const to = childRoute.index
                ? groupFullPath || '/'
                : `${groupFullPath}/${childRoute.path}`;

            panel.links.push({
                title: childRoute.handle.sidebar.title,
                to: to.replace(/\/+/g, '/'),
                action: childRoute.handle.action
            });
        }
    });

    return panel;
};

const routeOrderIndex = (routeConfig, name) =>
    routeConfig.findIndex(routeGroup => routeGroup.handle?.sidebar?.name === name);

const generateSidebarItems = (routeConfig) => {
    const panels = []; // standalone panels, in route order
    const groupedPanels = SIDEBAR_GROUPS.map(() => []); // panels per group, in route order
    let panelCounter = 1;

    routeConfig.forEach(routeGroup => {
        if (!routeGroup.handle?.sidebar?.header || !routeGroup.children) {
            return;
        }

        const panel = buildPanel(routeGroup, `panel${panelCounter++}`);
        if (panel.links.length === 0) {
            return;
        }

        const grouped = GROUPS_BY_MEMBER.get(panel.name);
        if (grouped) {
            groupedPanels[grouped.groupIndex].push(panel);
        } else {
            panels.push(panel);
        }
    });

    // Sort each group's members into the declared `members` order.
    groupedPanels.forEach((children, groupIndex) => {
        const order = SIDEBAR_GROUPS[groupIndex].members;
        children.sort(
            (a, b) => order.indexOf(a.name) - order.indexOf(b.name)
        );
    });

    // Build all group panels + their route-order key (first member's route index),
    // then merge groups into the standalone list at the right positions.
    const groupPanels = SIDEBAR_GROUPS
        .map((group, groupIndex) => ({ group, groupIndex, children: groupedPanels[groupIndex] }))
        .filter(entry => entry.children.length > 0)
        .map(entry => ({
            orderKey: routeOrderIndex(routeConfig, entry.group.members[0]),
            panel: {
                panel: entry.group.name,
                header: entry.group.header,
                name: entry.group.name,
                children: entry.children,
            },
        }));

    const merged = [];
    let groupCursor = 0;
    panels.forEach(panel => {
        while (
            groupCursor < groupPanels.length &&
            groupPanels[groupCursor].orderKey < routeOrderIndex(routeConfig, panel.name)
        ) {
            merged.push(groupPanels[groupCursor++].panel);
        }
        merged.push(panel);
    });
    while (groupCursor < groupPanels.length) {
        merged.push(groupPanels[groupCursor++].panel);
    }

    return merged;
};

const sidebarItems = generateSidebarItems(appRoutes);

export default sidebarItems;
