import CustomAccordion from "@ui/Accordion/CustomAccordion.jsx";
import styles from './styles.module.css';
import {useState} from "react";
import SearchIcon from '@mui/icons-material/Search';
import sidebarItems from "./sidebarItems.js";
import SidebarLink from "@ui/SidebarLink/SidebarLink.jsx";
import CloseIcon from '@mui/icons-material/Close';
import IconButton from '@mui/material/IconButton';
import {useQueryClient} from "@tanstack/react-query";


export default function Sidebar({isOpen, setIsOpen}) {
    const queryClient = useQueryClient();
    const user = queryClient.getQueryData(["currentUser"]);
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
    }

    const handleSubPanelChange = (panel) => (event, isExpanded) => {
        setExpandedSubPanel(isExpanded ? panel : false);
    }

    const handleCloseIconClick = () => {
        setIsOpen(false);
        localStorage.setItem("sideBarIsOpen", JSON.stringify(false));
    }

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
        <aside className={`${styles.sidebar} ${isOpen ? styles.open : styles.closed}`}>
            <IconButton
                onClick={handleCloseIconClick}
                className={styles.closeButton}
            >
                <CloseIcon sx={{color: "var(--primary-text-color)"}}/>
            </IconButton>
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
            {filteredItems.map(item => (<CustomAccordion
                key={item.panel}
                header={item.header}
                expanded={Boolean(normalizedSearch && item.children) || expanded === item.panel}
                onChange={handleChange(item.panel)}
            >
                {item.children
                    ? item.children.map(child => (
                        <CustomAccordion
                            key={child.panel}
                            header={child.header}
                            expanded={expandedSubPanel === child.panel}
                            onChange={handleSubPanelChange(child.panel)}
                            nested
                        >
                            {renderLinks(child.links)}
                        </CustomAccordion>
                    ))
                    : renderLinks(item.links)}
            </CustomAccordion>))}
        </aside>
    );
}
