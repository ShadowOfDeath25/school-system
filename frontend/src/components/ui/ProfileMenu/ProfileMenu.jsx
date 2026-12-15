import {useEffect, useRef, useState} from "react";
import {Link, useOutletContext} from "react-router";
import styles from './styles.module.css';
import PersonOutlineIcon from "@mui/icons-material/PersonOutline";
import ExpandMoreIcon from "@mui/icons-material/ExpandMore";
import LogoutIcon from "@mui/icons-material/Logout";
import SettingsOutlinedIcon from "@mui/icons-material/SettingsOutlined";
import {useLogout} from "@hooks/api/auth.js";

export default function ProfileMenu() {
    const {user} = useOutletContext();
    const logoutMutation = useLogout();
    const [open, setOpen] = useState(false);
    const wrapperRef = useRef(null);

    useEffect(() => {
        if (!open) return;

        const handlePointerDown = (e) => {
            if (wrapperRef.current && !wrapperRef.current.contains(e.target)) {
                setOpen(false);
            }
        };

        const handleKeyDown = (e) => {
            if (e.key === "Escape") {
                setOpen(false);
            }
        };

        document.addEventListener("mousedown", handlePointerDown);
        document.addEventListener("keydown", handleKeyDown);
        return () => {
            document.removeEventListener("mousedown", handlePointerDown);
            document.removeEventListener("keydown", handleKeyDown);
        };
    }, [open]);

    const handleLogout = () => {
        setOpen(false);
        logoutMutation.mutate();
    };

    return (
        <div className={styles.profileWrapper} ref={wrapperRef}>
            <button
                type="button"
                className={styles.profileButton}
                onClick={() => setOpen(prev => !prev)}
                aria-expanded={open}
                aria-haspopup="menu"
            >
                {user?.name && <span className={styles.userName}>{user.name}</span>}
                <span className={styles.avatar}>
                    <PersonOutlineIcon className={styles.avatarIcon}/>
                </span>
                <ExpandMoreIcon className={`${styles.chevron} ${open ? styles.chevronOpen : ''}`}/>
            </button>

            <div
                className={`${styles.dropdown} ${open ? styles.dropdownOpen : ''}`}
                role="menu"
            >
                <Link
                    to="/settings"
                    className={styles.settingsBtn}
                    role="menuitem"
                    onClick={() => setOpen(false)}
                >
                    <SettingsOutlinedIcon className={styles.settingsIcon}/>
                    <span>الإعدادات</span>
                </Link>
                <button
                    type="button"
                    className={styles.logoutBtn}
                    onClick={handleLogout}
                    role="menuitem"
                >
                    <LogoutIcon className={styles.logoutIcon}/>
                    <span>تسجيل الخروج</span>
                </button>
            </div>
        </div>
    );
}
