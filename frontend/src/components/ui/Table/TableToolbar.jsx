import styles from './styles.module.css';
import SearchIcon from '@mui/icons-material/Search';
import {MenuItem, Select} from "@mui/material";
import { toArabicNumerals, toEnglishNumerals } from "@helpers/numberHelper.js";

const PER_PAGE_OPTIONS = [10, 20, 30, 40, 50];

export default function TableToolbar({
                                          searchTerm,
                                          setSearchTerm,
                                          perPage = localStorage.getItem("per_page"),
                                          setPerPage,
                                          disabled = false,
                                          searchable = true
                                      }) {
    const handlePerPageChange = (e) => {
        setPerPage(e.target.value)
        localStorage.setItem('per_page', e.target.value)
    }
    return (<div className={styles.toolbar}>
        {searchable && (
            <div className={styles.searchContainer}>
                <input
                    type="text"
                    placeholder="بحث..."
                    value={toArabicNumerals(searchTerm)}
                    onChange={(e) => setSearchTerm(toEnglishNumerals(e.target.value))}
                    className={styles.searchInput}
                    disabled={disabled}
                />
                <SearchIcon className={styles.searchIcon}/>
            </div>
        )}
        <Select
            variant={'outlined'}
            value={perPage}
            onChange={handlePerPageChange}
            disabled={disabled}
            sx={{
                color: 'white',
                borderRadius: '10px',
                '.MuiOutlinedInput-notchedOutline': {borderColor: 'var(--secondary-color)', borderWidth: "2px"},
                '&.Mui-focused .MuiOutlinedInput-notchedOutline': {
                    borderColor: 'white',
                },
                '&:hover .MuiOutlinedInput-notchedOutline': {borderColor: 'white'},
                '.MuiSvgIcon-root': {color: 'white'},
                '.MuiSelect-select': {padding: '8.5px 14px'},

                backgroundColor: 'rgba(255,255,255,0.1)'
            }}
        >
            {PER_PAGE_OPTIONS.map((option) => (
                <MenuItem key={option} value={option}>{toArabicNumerals(option)}</MenuItem>
            ))}
        </Select>
    </div>);
}
