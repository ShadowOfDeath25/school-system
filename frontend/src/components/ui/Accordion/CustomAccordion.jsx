import {Accordion, AccordionDetails, AccordionSummary} from "@mui/material";
import ExpandMoreIcon from "@mui/icons-material/ExpandMore";
import styles from './styles.module.css';

export default function CustomAccordion({
    children,
    header,
    icon,
    expanded,
    onChange,
    nested = false,
    active = false,
    variant = "default",
}) {
    const isSidebar = variant === "sidebar";

    return (
        <Accordion
            expanded={expanded}
            disableGutters
            elevation={0}
            onChange={onChange}
            sx={{margin: 0, '&::before': {display: 'none'}}}
            className={[
                styles.customAccordion,
                isSidebar ? styles.sidebarAccordion : '',
                nested ? styles.nestedAccordion : '',
                active ? styles.activeAccordion : '',
            ].filter(Boolean).join(' ')}
        >
            <AccordionSummary
                expandIcon={<ExpandMoreIcon className={styles.expandIcon}/>}
                className={`${styles.accordionSummary} ${nested ? styles.nestedSummary : ''}`}
            >
                <span className={styles.headerLabel}>
                    {icon && <span className={styles.headerIcon}>{icon}</span>}
                    <span className={styles.headerText}>{header}</span>
                </span>
            </AccordionSummary>
            <AccordionDetails sx={{padding: 0}}>
                <div className={`${styles.accordionContent} ${nested ? styles.nestedContent : ''}`}>
                    {children}
                </div>
            </AccordionDetails>
        </Accordion>
    );
}
