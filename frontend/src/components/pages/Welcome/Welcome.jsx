import {useMemo} from "react";
import styles from './styles.module.css';
import {Link} from "react-router-dom";
import {useCurrentUser} from "@hooks/api/auth.js";
import sidebarItems from "@ui/Sidebar/sidebarItems.js";
import RocketLaunchIcon from '@mui/icons-material/RocketLaunch';

export default function Welcome() {
    const {data: user} = useCurrentUser();

    const groups = useMemo(() => {
        if (!user) return [];

        const isSuperAdmin = user.role.includes("Super Admin");
        const filterAccessible = (itemLinks = []) =>
            isSuperAdmin
                ? itemLinks
                : itemLinks.filter(link => user.permissions?.contains(link.action));

        return sidebarItems
            .map(item => {
                if (item.children) {
                    const subgroups = item.children
                        .map(child => {
                            const accessible = filterAccessible(child.links);
                            return {
                                header: child.header,
                                links: accessible.map(link => ({
                                    ...link,
                                    panelHeader: `${item.header} - ${child.header}`,
                                })),
                            };
                        })
                        .filter(sub => sub.links.length > 0);

                    const directLinks = filterAccessible(item.links).map(link => ({
                        ...link,
                        panelHeader: item.header,
                    }));

                    if (subgroups.length === 0 && directLinks.length === 0) return null;

                    return {
                        header: item.header,
                        links: directLinks,
                        subgroups,
                    };
                }

                const accessible = filterAccessible(item.links);
                if (accessible.length === 0) return null;

                return {
                    header: item.header,
                    links: accessible.map(link => ({
                        ...link,
                        panelHeader: item.header,
                    })),
                    subgroups: [],
                };
            })
            .filter(Boolean);
    }, [user]);

    const renderTiles = (items) => (
        <div className={styles.tiles}>
            {items.map((link, index) => (
                <Link key={`${link.to}-${index}`} to={link.to} className={styles.tile}>
                    <span className={styles.tileIcon}>
                        <RocketLaunchIcon/>
                    </span>
                    <span className={styles.tileText}>
                        <strong>{link.title}</strong>
                        <small>{link.panelHeader}</small>
                    </span>
                </Link>
            ))}
        </div>
    );

    return (
        <div className={styles.welcome}>
            <div className={styles.hero}>
                <div className={styles.logoFrame}>
                    <img src="/logo.svg" alt="شعار مدرسة التربية الحديثة الخاصة"/>
                </div>
                <div className={styles.heroText}>
                    <h1>أهلاً بك{user?.name ? `، ${user.name}` : ''}</h1>
                    <p>نظام إدارة مدرسة التربية الحديثة الخاصة</p>
                </div>
            </div>

            <section className={styles.section}>
                <h2 className={styles.sectionTitle}>الوصول السريع</h2>
                {groups.length > 0 ? (
                    <div className={styles.groups}>
                        {groups.map((group) => (
                            <div key={group.header} className={styles.group}>
                                <h3 className={styles.groupTitle}>{group.header}</h3>
                                {group.links.length > 0 && renderTiles(group.links)}
                                {group.subgroups.length > 0 && (
                                    <div className={styles.subgroups}>
                                        {group.subgroups.map((sub) => (
                                            <div key={sub.header} className={styles.subgroup}>
                                                <h4 className={styles.subgroupTitle}>{sub.header}</h4>
                                                {renderTiles(sub.links)}
                                            </div>
                                        ))}
                                    </div>
                                )}
                            </div>
                        ))}
                    </div>
                ) : (
                    <p className={styles.empty}>لا توجد صفحات متاحة لك حالياً، تواصل مع المسؤول.</p>
                )}
            </section>
        </div>
    );
}
