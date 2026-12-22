import CustomAccordion from "@ui/Accordion/CustomAccordion.jsx";
import styles from './styles.module.css';
import {useState} from "react";
import SearchIcon from '@mui/icons-material/Search';
import sidebarItems from "./sidebarItems.js";
import SidebarLink from "@ui/SidebarLink/SidebarLink.jsx";
import CloseIcon from '@mui/icons-material/Close';
import IconButton from '@mui/material/IconButton';
import {useQueryClient} from "@tanstack/react-query";
import {useLocation} from "react-router-dom";
import DashboardOutlinedIcon from "@mui/icons-material/DashboardOutlined";
import GroupOutlinedIcon from "@mui/icons-material/GroupOutlined";
import AdminPanelSettingsOutlinedIcon from "@mui/icons-material/AdminPanelSettingsOutlined";
import SchoolOutlinedIcon from "@mui/icons-material/SchoolOutlined";
import ClassOutlinedIcon from "@mui/icons-material/ClassOutlined";
import ApartmentOutlinedIcon from "@mui/icons-material/ApartmentOutlined";
import FactCheckOutlinedIcon from "@mui/icons-material/FactCheckOutlined";
import GradingOutlinedIcon from "@mui/icons-material/GradingOutlined";
import EventSeatOutlinedIcon from "@mui/icons-material/EventSeatOutlined";
import ConfirmationNumberOutlinedIcon from "@mui/icons-material/ConfirmationNumberOutlined";
import LockOutlinedIcon from "@mui/icons-material/LockOutlined";
import MenuBookOutlinedIcon from "@mui/icons-material/MenuBookOutlined";
import QuizOutlinedIcon from "@mui/icons-material/QuizOutlined";
import ReceiptLongOutlinedIcon from "@mui/icons-material/ReceiptLongOutlined";
import AutoStoriesOutlinedIcon from "@mui/icons-material/AutoStoriesOutlined";
import CheckroomOutlinedIcon from "@mui/icons-material/CheckroomOutlined";
import TrendingUpOutlinedIcon from "@mui/icons-material/TrendingUpOutlined";
import AccountBalanceOutlinedIcon from "@mui/icons-material/AccountBalanceOutlined";
import DirectionsBusOutlinedIcon from "@mui/icons-material/DirectionsBusOutlined";
import AccountBalanceWalletOutlinedIcon from "@mui/icons-material/AccountBalanceWalletOutlined";
import FolderOutlinedIcon from "@mui/icons-material/FolderOutlined";

const PANEL_ICONS = {
    "dashboard-group": <DashboardOutlinedIcon/>,
    "students-group": <SchoolOutlinedIcon/>,
    finance: <AccountBalanceWalletOutlinedIcon/>,
    buildings: <ApartmentOutlinedIcon/>,
    control: <FactCheckOutlinedIcon/>,
    users: <GroupOutlinedIcon/>,
    roles: <AdminPanelSettingsOutlinedIcon/>,
    students: <SchoolOutlinedIcon/>,
    classrooms: <ClassOutlinedIcon/>,
    buildingsAndFloors: <ApartmentOutlinedIcon/>,
    control: <FactCheckOutlinedIcon/>,
    marks: <GradingOutlinedIcon/>,
    "exam-halls": <EventSeatOutlinedIcon/>,
    "seat-numbers": <ConfirmationNumberOutlinedIcon/>,
    "secret-numbers": <LockOutlinedIcon/>,
    subjects: <MenuBookOutlinedIcon/>,
    exams: <QuizOutlinedIcon/>,
    expenses: <ReceiptLongOutlinedIcon/>,
    books: <AutoStoriesOutlinedIcon/>,
    uniforms: <CheckroomOutlinedIcon/>,
    incomes: <TrendingUpOutlinedIcon/>,
    "bank-accounts": <AccountBalanceOutlinedIcon/>,
    buses: <DirectionsBusOutlinedIcon/>,
    payments: <AccountBalanceWalletOutlinedIcon/>,
};

const getPanelIcon = (name) => PANEL_ICONS[name] ?? <FolderOutlinedIcon/>;

export default function Sidebar({isOpen, setIsOpen}) {
    const queryClient = useQueryClient();
    const user = queryClient.getQueryData(["currentUser"]);
    const {pathname} = useLocation();
    const [expanded, setExpanded] = useState(false);
    const [expandedSubPanel, setExpandedSubPanel] = useState(false);
    const [searchTerm, setSearchTerm] = useState("");

    const isSuperAdmin = user?.role?.includes("Super Admin");
    const filterLinks = (links = []) => (
        isSuperAdmin
            ? links
            : links.filter(link => user?.permissions?.contains(link.action))
    );

    const allowedItems = sidebarItems.map(item => {
        if (item.children) {
            const allowedChildren = item.children
                .map(child => ({
                    ...child,
                    links: filterLinks(child.links),
                }))
                .filter(child => child.links.length > 0);

            return {
                ...item,
                children: allowedChildren,
            };
        }

        return {
            ...item,
            links: filterLinks(item.links),
        };
    }).filter(item => item.children ? item.children.length > 0 : item.links.length > 0);

    const normalizedSearch = searchTerm.trim().toLowerCase();
    const filteredItems = allowedItems.map(item => {
        if (!normalizedSearch) return item;

        const headerMatches = item.header.toLowerCase().includes(normalizedSearch);
        if (item.children) {
            if (headerMatches) return item;
            const matchingChildren = item.children.filter(child =>
                child.header.toLowerCase().includes(normalizedSearch)
            );
            return matchingChildren.length > 0
                ? { ...item, children: matchingChildren }
                : null;
        }

        return headerMatches ? item : null;
    }).filter(Boolean);

    const handleChange = (panel) => (event, isExpanded) => {
        setExpanded(isExpanded ? panel : false);
    };

    const handleSubPanelChange = (panel) => (event, isExpanded) => {
        setExpandedSubPanel(isExpanded ? panel : false);
    };

    const handleCloseIconClick = () => {
        setIsOpen(false);
        localStorage.setItem("sideBarIsOpen", JSON.stringify(false));
    };

    const hasActiveLink = (links = []) => links.some(link => link.to === pathname);
    const isItemActive = (item) =>
        item.children
            ? item.children.some(child => hasActiveLink(child.links))
            : hasActiveLink(item.links);

    const renderLinks = (links) => links.map((link, index) => (
        <SidebarLink
            key={index}
            setSideBarIsOpen={setIsOpen}
            to={link.to}
        >
            {link.title}
        </SidebarLink>
    ));

    return (
        <>
            <div
                className={`${styles.backdrop} ${isOpen ? styles.backdropOpen : ''}`}
                onClick={handleCloseIconClick}
                aria-hidden="true"
            />
            <aside className={`${styles.sidebar} ${isOpen ? styles.open : styles.closed}`}>
                <div className={styles.mobileHeader}>
                    <IconButton
                        onClick={handleCloseIconClick}
                        className={styles.closeButton}
                        aria-label="إغلاق القائمة"
                    >
                        <CloseIcon sx={{color: "var(--primary-text-color)"}}/>
                    </IconButton>
                </div>

                <div className={styles.searchContainer}>
                    <SearchIcon className={styles.searchIcon}/>
                    <input
                        type="text"
                        placeholder="البحث في القائمة ..."
                        value={searchTerm}
                        onChange={(e) => setSearchTerm(e.target.value)}
                        className={styles.searchInput}
                    />
                </div>

                <nav aria-label="القائمة الجانبية" className={styles.navList}>
                    {filteredItems.map(item => (
                        <CustomAccordion
                            key={item.panel}
                            variant="sidebar"
                            header={item.header}
                            icon={getPanelIcon(item.name)}
                            active={isItemActive(item)}
                            expanded={Boolean(normalizedSearch && item.children) || expanded === item.panel}
                            onChange={handleChange(item.panel)}
                        >
                            {item.children
                                ? item.children.map(child => (
                                    <CustomAccordion
                                        key={child.panel}
                                        variant="sidebar"
                                        header={child.header}
                                        icon={getPanelIcon(child.name)}
                                        active={hasActiveLink(child.links)}
                                        expanded={expandedSubPanel === child.panel}
                                        onChange={handleSubPanelChange(child.panel)}
                                        nested
                                    >
                                        {renderLinks(child.links)}
                                    </CustomAccordion>
                                ))
                                : renderLinks(item.links)}
                        </CustomAccordion>
                    ))}
                </nav>
            </aside>
        </>
    );
}
