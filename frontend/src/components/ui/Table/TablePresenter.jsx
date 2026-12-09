import styles from './styles.module.css';
import EditIcon from '@mui/icons-material/Edit';
import DeleteIcon from '@mui/icons-material/Delete';
import IconButton from "@mui/material/IconButton";
import { toArabicNumeralsIfNumeric } from "@helpers/numberHelper.js";

const get = (obj, path, defaultValue) => {
  const keys = Array.isArray(path) ? path : path.split('.');
  let result = obj;
  for (const key of keys) {
    if (result == null) return defaultValue;
    result = result[key];
  }
  return result !== undefined ? result : defaultValue;
};

export default function TablePresenter({
                                           data,
                                           columnKeys,
                                           t,
                                           userCanEdit,
                                           userCanDelete,
                                           onEditClick,
                                           onDeleteClick,
                                           children = [],
                                           fields,
                                           onClick = null
                                       }) {
    if (data.length === 0) {
        return (
            <div style={{display: 'flex', alignItems: 'center', justifyContent: 'center', height: '100%'}}>
                <h3>لا يوجد بيانات للعرض</h3>
            </div>
        );
    }
    const childrenArray = children ? Array.isArray(children) ? children : [children] : [];
    const childHeaders = new Set(childrenArray.map(child => child.header));
    return (
        <table className={styles.table}>
            <thead>
                <tr>
                    {columnKeys.map(key => (key !== "id" &&
                        !childHeaders.has(key) &&
                        <th key={key} className={styles.cell}>
                            {(() => {
                                const field = fields.find(f => f.name === key);
                                return field?.label || field?.header || t(key) || key;
                            })()}
                        </th>
                    ))}
                    {childrenArray.map(child => (
                        <th key={child.header} className={styles.actionCell}>{child.header}</th>))}
                    {userCanEdit && <th className={`${styles.actionCell} ${styles.cell}`}>تعديل</th>}
                    {userCanDelete && <th className={`${styles.actionCell} ${styles.cell}`}>حذف</th>}
                </tr>
            </thead>
            <tbody>
                {data.map((row) => (
                    <tr
                        key={row.id || row.name}
                        className={onClick !== null ? styles.clickable : ''}
                        onClick={typeof onClick === 'function' ? () => onClick(row) : null}
                    >
                        {columnKeys.map((key) => (
                            key !== 'id' && !childHeaders.has(key) &&
                            <td key={`${row.id}-${key}`} className={styles.cell}>
                                {(() => {
                                    const field = fields.find(f => f.name === key);
                                    const rawVal = field?.render ? field.render(row) : (Array.isArray(get(row, key)) ? get(row, key).join(', ') : get(row, key));
                                    return (typeof rawVal === 'string' || typeof rawVal === 'number')
                                        ? toArabicNumeralsIfNumeric(rawVal)
                                        : rawVal;
                                })()}
                            </td>
                        ))}
                        {
                            childrenArray.map((child, index) => {
                                if (typeof child.content === 'function') {
                                    return <td key={`additionalColumn-${index}`} className={styles.actionCell} onClick={(e) => e.stopPropagation()}>
                                        {child.content(row)}
                                    </td>
                                } else {
                                    return <td key={`additionalColumn-${index}`} className={styles.actionCell} onClick={(e) => e.stopPropagation()}>
                                        {child.content}
                                    </td>
                                }
                            })
                        }
                        {userCanEdit && row.name !== "Super Admin" &&
                            <td className={styles.actionCell} onClick={(e) => e.stopPropagation()}>
                                <IconButton onClick={(e) => {
                                    e.stopPropagation();
                                    onEditClick(row);
                                }}>
                                    <EditIcon sx={{color: "var(--ternary-text-color)"}}/>
                                </IconButton>
                            </td>
                        }
                        {userCanDelete && row.name !== "Super Admin" &&
                            <td className={styles.actionCell} onClick={(e) => e.stopPropagation()}>
                                <IconButton onClick={(e) => {
                                    e.stopPropagation();
                                    onDeleteClick(row.id);
                                }}>
                                    <DeleteIcon sx={{color: "var(--color-danger)"}}/>
                                </IconButton>
                            </td>
                        }
                    </tr>
                ))}
            </tbody>
        </table>
    );
}
