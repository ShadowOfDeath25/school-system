import styles from './styles.module.css';
import MenuIcon from '@mui/icons-material/Menu';
import ProfileMenu from "@ui/ProfileMenu/ProfileMenu.jsx";
import {Link} from "react-router-dom";

export default function Navbar({handleMenuClick}) {
    return (
        <header className={styles.navbar}>
            <button
                type="button"
                className={styles.menuButton}
                onClick={handleMenuClick}
                aria-label="تبديل القائمة الجانبية"
            >
                <MenuIcon className={styles.menuIcon}/>
            </button>

            <Link to="/" className={styles.logoFrame} aria-label="الصفحة الرئيسية">
                <img src="/logo.svg" alt="شعار مدرسة التربية الحديثة الخاصة"/>
            </Link>

            <ProfileMenu/>
        </header>
    );
}
