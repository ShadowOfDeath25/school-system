import { useEffect, useRef } from 'react';
import { Chart as ChartJS, ArcElement, Tooltip, Legend } from 'chart.js';
import { Doughnut } from 'react-chartjs-2';
import styles from './styles.module.css';
import LoadingScreen from "@ui/LoadingScreen/LoadingScreen.jsx";
import { toArabicNumerals } from "@helpers/numberHelper.js";

ChartJS.register(ArcElement, Tooltip, Legend);

export default function CustomPieChart({ data, loading = false }) {
    const chartRef = useRef(null);

    const getCssVariable = (variable) => {
        return getComputedStyle(document.documentElement).getPropertyValue(variable).trim();
    };

    const primaryColor = getCssVariable('--primary-color') || '#1b223c';
    const elevatedSurface = getCssVariable('--surface-elevated') || '#222943';
    const secondaryColor = getCssVariable('--secondary-color') || '#bfa15c';
    const goldAccent = getCssVariable('--ternary-text-color') || '#cbab62';
    const textColor = getCssVariable('--primary-text-color') || '#fefffe';

    const COLORS = [
        '#bfa15c',
        '#5b7bb2',
        '#3d9982',
        '#e3c37a',
        '#be434a',
        '#8468a8',
        '#5aa3b5',
        '#8f7a56'
    ];
    const HOVER_COLORS = [
        '#d1b46e',
        '#6d8dc4',
        '#4dad95',
        '#edd08d',
        '#d45a61',
        '#967ab9',
        '#6cb5c7',
        '#a38d67'
    ];

    const chartData = Array.isArray(data)
        ? data
        : data
            ? Object.entries(data).map(([name, value]) => ({ name, value }))
            : [];

    const labels = chartData.map(item => item.name);
    const values = chartData.map(item => item.value);

    const doughnutData = {
        labels: labels,
        datasets: [
            {
                data: values,
                backgroundColor: values.map((_, idx) => COLORS[idx % COLORS.length]),
                hoverBackgroundColor: values.map((_, idx) => HOVER_COLORS[idx % HOVER_COLORS.length]),
                borderColor: primaryColor,
                borderWidth: 3,
                hoverOffset: 6
            }
        ]
    };

    const options = {
        responsive: true,
        maintainAspectRatio: false,
        animation: false,
        cutout: '62%',
        layout: {
            padding: 20
        },
        plugins: {
            legend: {
                position: 'bottom',
                rtl: true,
                labels: {
                    color: textColor,
                    font: {
                        family: "'readex-pro', sans-serif",
                        size: 13
                    },
                    padding: 16,
                    usePointStyle: true,
                    pointStyle: 'rectRounded',
                    generateLabels: (chart) => {
                        const data = chart.data;
                        if (data.labels.length && data.datasets.length) {
                            return data.labels.map((label, i) => {
                                const meta = chart.getDatasetMeta(0);
                                const style = meta.controller.getStyle(i);

                                return {
                                    text: toArabicNumerals(label),
                                    fillStyle: style.backgroundColor,
                                    strokeStyle: 'transparent',
                                    lineWidth: 0,
                                    hidden: !chart.getDataVisibility(i),
                                    index: i,
                                    fontColor: textColor,
                                    pointStyle: 'rectRounded'
                                };
                            });
                        }
                        return [];
                    }
                }
            },
            tooltip: {
                rtl: true,
                backgroundColor: elevatedSurface,
                borderColor: secondaryColor,
                borderWidth: 1,
                cornerRadius: 10,
                titleColor: goldAccent,
                bodyColor: textColor,
                titleFont: {
                    family: "'readex-pro', sans-serif",
                    size: 13
                },
                bodyFont: {
                    family: "'readex-pro', sans-serif",
                    size: 13
                },
                padding: 12,
                displayColors: true,
                callbacks: {
                    label: function (context) {
                        const label = context.label || '';
                        const value = context.parsed || 0;
                        const total = context.dataset.data.reduce((acc, val) => acc + val, 0);
                        const percentage = total > 0 ? ((value / total) * 100).toFixed(1) : '0.0';
                        return `${toArabicNumerals(label)}: ${new Intl.NumberFormat('ar-EG').format(value)} (${toArabicNumerals(percentage)}%)`;
                    }
                }
            }
        }
    };

    useEffect(() => {
        return () => {
            if (chartRef.current) {
                chartRef.current.destroy();
            }
        };
    }, []);

    return (
        <div className={styles.container}>
            <h3 className={styles.title}>التلاميذ</h3>
            <div style={{ minWidth: 0, width: '100%', height: 400 }}>
                {loading && <LoadingScreen />}
                {!loading && (
                    <Doughnut ref={chartRef} data={doughnutData} options={options} />
                )}
            </div>
        </div>
    );
}
