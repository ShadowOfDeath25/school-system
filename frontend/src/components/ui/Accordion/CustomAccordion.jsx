import {Accordion, AccordionDetails, AccordionSummary} from "@mui/material";
import styles from './styles.module.css';


export default function CustomAccordion({children, header, icon, expanded, onChange, nested = false}) {

    return (
        <>
            <Accordion
                expanded={expanded}
                disableGutters
                onChange={onChange}
                sx={{margin: 0}}
                className={`${styles.customAccordion} ${nested ? styles.nestedAccordion : ''}`}
            >
                <AccordionSummary className={`${styles.accordionSummary} ${nested ? styles.nestedSummary : ''}`}>
                    {header}
                </AccordionSummary>
                <AccordionDetails sx={{padding: 0}}>
                    <div className={`${styles.accordionContent} ${nested ? styles.nestedContent : ''}`}>
                        {children}
                    </div>
                </AccordionDetails>
            </Accordion>
        </>
    );
}
