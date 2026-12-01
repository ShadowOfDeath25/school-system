import { appRoutes } from '@routes/routes.jsx';

const CONTROL_GROUP_ORDER = [
    'marks',
    'exam-halls',
    'seat-numbers',
    'secret-numbers',
    'subjects',
    'exams',
];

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

const generateSidebarItems = (routeConfig) => {
    const panels = [];
    const controlPanelsByName = {};
    let controlInsertIndex = null;
    let panelCounter = 1;

    routeConfig.forEach(routeGroup => {
        if (routeGroup.handle?.sidebar?.header && routeGroup.children) {
            const panel = buildPanel(routeGroup, `panel${panelCounter++}`);

            if (panel.links.length === 0) {
                return;
            }

            if (CONTROL_GROUP_ORDER.includes(panel.name)) {
                if (controlInsertIndex === null) {
                    controlInsertIndex = panels.length;
                }
                controlPanelsByName[panel.name] = panel;
            } else {
                panels.push(panel);
            }
        }
    });

    const controlChildren = CONTROL_GROUP_ORDER
        .map(name => controlPanelsByName[name])
        .filter(Boolean);

    if (controlChildren.length > 0) {
        const controlGroup = {
            panel: 'control',
            header: 'الكونترول',
            name: 'control',
            children: controlChildren,
        };
        panels.splice(controlInsertIndex ?? panels.length, 0, controlGroup);
    }

    return panels;
};

const sidebarItems = generateSidebarItems(appRoutes);

export default sidebarItems;
