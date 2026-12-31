import React, {forwardRef} from 'react';
import {PaymentHelper} from "@helpers/PaymentHelper";
import {StudentHelper} from "@helpers/StudentHelper";
import {toArabicNumerals} from "@helpers/numberHelper.js";
import styles from './Invoice.module.css';
import ReportsHeader from "@reports/ReportsHeader/ReportsHeader.jsx";

export const InvoicePDF = forwardRef(({payment, batch, student, academicYear, summaryData, recipientName}, ref) => {
    const isBatch = Boolean(batch);
    const receiptId = isBatch ? batch.id : payment.id;
    const receiptDate = isBatch ? batch.payment_date : payment.date;
    const receiptAmount = isBatch ? batch.total_amount : payment.value;
    const formattedAmount = PaymentHelper.formatCurrency(receiptAmount);
    const amountInWords = PaymentHelper.numberToArabicWords(receiptAmount);
    const effectiveRecipient = (isBatch ? batch?.recipient?.name : null) || recipientName || "المسؤول المالي";
    const mainTitle = isBatch
        ? (batch.is_down_payment ? "سداد دفعة مقدمة (أقساط)" : "سداد أقساط دراسية")
        : "المصروفات الدراسية";

    const nationalId = toArabicNumerals(student.nid || "--------------");
    const studentId = toArabicNumerals(student.id || "----");
    const currentYear = toArabicNumerals(academicYear || "2025 - 2026");

    return (
        <div ref={ref} className={styles.page}>
            <div className={styles.container}>
                <ReportsHeader/>
                <div className={styles.doubleLine}/>

                <div className={styles.titleContainer}>
                    <span className={styles.mainTitle}>{mainTitle}</span>
                    <span className={styles.subTitle}>العام الدراسي {currentYear}</span>
                </div>

                <div className={styles.studentIdBox}>
                    <div className={styles.studentIdCell} style={{borderLeft: 'none'}}>
                        <span className={styles.cellLabel}>رقم القيد</span>
                        <span className={styles.cellValue}>{studentId}</span>
                    </div>
                    <div className={styles.studentIdCell}>
                        <span className={styles.cellLabel}>الرقم القومي</span>
                        <span className={styles.cellValue}>{nationalId}</span>
                    </div>
                </div>

                <div className={styles.receiptBody}>
                    <span className={styles.label} style={{textAlign: 'right', marginBottom: '3px'}}>وصل من ولي امر التلميذ:</span>
                    <span className={styles.amountText}
                          style={{textAlign: 'center', marginBottom: '3px'}}>{StudentHelper.getStudentFullName(student) || "---"}</span>

                    <span className={styles.valueText} style={{
                        textAlign: 'center',
                        marginBottom: '8px',
                        fontSize: '11pt',
                        fontWeight: 'bold'
                    }}>{student.name}</span>

                    <span className={styles.label} style={{textAlign: 'right', marginBottom: '3px'}}>مبلغ وقدره:</span>
                    <span className={styles.amountText}>{amountInWords}</span>
                </div>

                <div className={styles.detailsTable}>
                    <div className={styles.tableRow}>
                        <span className={`${styles.tableHeaderCell} ${styles.noBorderLeft}`}>الفصل</span>
                        <span className={styles.tableHeaderCell}>الفرقة (الصف)</span>
                        <span className={styles.tableHeaderCell}>المرحلة</span>
                    </div>
                    <div className={styles.tableRowLast}>
                        <span
                            className={`${styles.tableCell} ${styles.noBorderLeft}`}>{toArabicNumerals(student?.classroom?.name?.match(/\d+\/\d+/)?.[0] || "-")}</span>
                        <span className={styles.tableCell}>{toArabicNumerals(student.classroom?.grade || "-")}</span>
                        <span className={styles.tableCell}>{student.classroom?.level || "-"}</span>
                    </div>
                </div>

                <div className={styles.detailsTable}>
                    <div className={styles.tableRow}>
                        <span className={`${styles.tableHeaderCell} ${styles.noBorderLeft}`}>{isBatch ? "رقم دفعة القسط" : "رقم الإيصال"}</span>
                        <span className={styles.tableHeaderCell}>التاريخ</span>
                        <span className={styles.tableHeaderCell}>القيمة</span>
                    </div>
                    <div className={styles.tableRowLast}>
                        <span className={`${styles.tableCell} ${styles.noBorderLeft}`}>{toArabicNumerals(receiptId)}</span>
                        <span className={styles.tableCell}>{toArabicNumerals(String(receiptDate || '').replaceAll("-", "/"))}</span>
                        <span className={styles.tableCell}>{formattedAmount}</span>
                    </div>
                </div>

                {isBatch && Array.isArray(batch.allocations) && batch.allocations.length > 0 && (
                    <div className={styles.summaryTable}>
                        <span className={styles.summaryTitle}>تفاصيل توزيع الدفعة</span>
                        {batch.allocations.map((alloc, idx) => (
                            <div
                                key={`${alloc.id ?? idx}-${alloc.type}`}
                                className={idx === batch.allocations.length - 1 ? styles.summaryRowLast : styles.summaryRow}
                            >
                                <span className={styles.summaryValue}>{PaymentHelper.formatCurrency(alloc.value)}</span>
                                <span className={styles.summaryLabel}>{alloc.type}</span>
                            </div>
                        ))}
                    </div>
                )}

                <div className={styles.summaryTable}>
                    <span className={styles.summaryTitle}>ملخص المصروفات الدراسية للعام</span>
                    <div className={styles.summaryRow}>
                        <span
                            className={styles.summaryValue}>{PaymentHelper.formatCurrency(summaryData?.total?.required)}</span>
                        <span className={styles.summaryLabel}>قيمة المصروفات</span>
                    </div>
                    <div className={styles.summaryRow}>
                        <span
                            className={styles.summaryValue}>{PaymentHelper.formatCurrency(summaryData?.total?.paid)}</span>
                        <span className={styles.summaryLabel}>إجمالي المدفوعات</span>
                    </div>
                    <div className={styles.summaryRow}>
                        <span
                            className={styles.summaryValue}>{PaymentHelper.formatCurrency(summaryData?.total?.exemptions ?? summaryData?.total?.exemption)}</span>
                        <span className={styles.summaryLabel}>إجمالي الإعفاءات</span>
                    </div>
                    <div className={styles.summaryRowLast}>
                        <span
                            className={styles.summaryValue}>{PaymentHelper.formatCurrency(summaryData?.total?.remaining)}</span>
                        <span className={styles.summaryLabel}>المبلغ المتبقي</span>
                    </div>
                </div>


                <div className={styles.footer}>
                    <span className={styles.footerText}>المستلم: </span>
                    <span className={styles.recipientName}>{effectiveRecipient}</span>
                </div>

                <span className={styles.timestamp}>
                    تاريخ الطباعة: {(() => {
                    const now = new Date();
                    const year = now.getFullYear();
                    const month = String(now.getMonth() + 1).padStart(2, '0');
                    const day = String(now.getDate()).padStart(2, '0');
                    const hours = String(now.getHours()).padStart(2, '0');
                    const minutes = String(now.getMinutes()).padStart(2, '0');
                    const seconds = String(now.getSeconds()).padStart(2, '0');
                    return `${year}/${month}/${day} ${hours}:${minutes}:${seconds}`;
                })()}
                </span>

            </div>
        </div>
    );
});

export default InvoicePDF;
