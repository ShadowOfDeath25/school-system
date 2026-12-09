import {Link, useLocation} from "react-router-dom";
import styles from "./styles.module.css";

export default function SidebarLink({to, children, setSideBarIsOpen}) {
    const {pathname} = useLocation();
    const isActive = pathname === to;

    const handleClick = () => {
        if (window.innerWidth <= 768) {
            setSideBarIsOpen(false);
            localStorage.setItem("sideBarIsOpen", JSON.stringify(false));
        }
    };

    return (
        <Link
            to={to}
            className={`${styles.sidebarLink} ${isActive ? styles.active : ''}`}
            onClick={handleClick}
        >
            {children}
        </Link>
    );
}
