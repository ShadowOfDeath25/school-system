import { useEffect, useRef } from 'react';
import {
    Chart as ChartJS,
    CategoryScale,
    LinearScale,
    BarElement,
    Title,
    Tooltip,
    Legend
} from 'chart.js';
import { Bar } from 'react-chartjs-2';
import styles from './styles.module.css';
import LoadingScreen from "@ui/LoadingScreen/LoadingScreen.jsx";
import { toArabicNumerals } from "@helpers/numberHelper.js";

ChartJS.register(
    CategoryScale,
    LinearScale,
    BarElement,
    Title,
    Tooltip,
    Legend
);

export default function CustomBarChart({ data = [], loading = false }) {
    const chartRef = useRef(null);


    const getCssVariable = (variable) => {
        return getComputedStyle(document.documentElement).getPropertyValue(variable).trim();
    };

    const elevatedSurface = getCssVariable('--surface-elevated') || '#222943';
    const secondaryColor = getCssVariable('--secondary-color') || '#bfa15c';
    const goldAccent = getCssVariable('--ternary-text-color') || '#cbab62';
    const dangerColor = getCssVariable('--color-danger') || '#be434a';
    const textColor = getCssVariable('--primary-text-color') || '#fefffe';

    const formatYAxis = (value) => {
        let formatted = value;
        if (value >= 1000000) formatted = `${(value / 1000000).toFixed(1)}M`;
        else if (value >= 1000) formatted = `${(value / 1000).toFixed(0)}K`;
        return toArabicNumerals(formatted);
    };

    const chartData = {
        labels: data.map(item => item.month),
        datasets: [
            {
                label: 'ايرادات',
                data: data.map(item => item.incomes),
                backgroundColor: secondaryColor,
                hoverBackgroundColor: '#e3c37a',
                borderColor: goldAccent,
                borderWidth: 1,
                borderRadius: 6,
                maxBarThickness: 28
            },
            {
                label: 'مصروفات',
                data: data.map(item => item.expenses),
                backgroundColor: dangerColor,
                hoverBackgroundColor: '#d45a61',
                borderColor: '#d45a61',
                borderWidth: 1,
                borderRadius: 6,
                maxBarThickness: 28
            }
        ]
    };

    const options = {
        responsive: true,
        maintainAspectRatio: false,
        animation: true,
        scales: {
            x: {
                ticks: {
                    color: 'rgba(254, 255, 254, 0.78)',
                    font: {
                        family: "'readex-pro', sans-serif",
                        size: 13
                    }
                },
                grid: {
                    color: "rgba(0,0,0,0)"
                },
                border: {
                    color: 'rgba(254, 255, 254, 0.14)'
                },
            },
            y: {
                ticks: {
                    color: 'rgba(254, 255, 254, 0.78)',
                    callback: function (value) {
                        return formatYAxis(value);
                    },
                    font: {
                        family: "'readex-pro', sans-serif",
                        size: 13
                    }
                },
                grid: {
                    color: 'rgba(254, 255, 254, 0.08)'
                },
                border: {
                    color: 'rgba(254, 255, 254, 0.14)'
                }
            }
        },
        plugins: {
            legend: {
                position: 'top',
                rtl: true,
                labels: {
                    color: textColor,
                    font: {
                        family: "'readex-pro', sans-serif",
                        size: 13
                    },
                    padding: 16,
                    usePointStyle: true,
                    pointStyle: 'rectRounded'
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
                        const label = context.dataset.label || '';
                        const val = context.parsed.y !== null ? new Intl.NumberFormat('ar-EG').format(context.parsed.y) : '';
                        return `${label}: ${val}`;
                    }
                }
            }
        }
    };

    useEffect(() => {
        return () => {
            if (chartRef.current) {
                // Cleanup handled by react-chartjs-2
            }
        };
    }, []);

    return (
        <div className={styles.container}>
            <div style={{ minWidth: "540px", width: '100%', height: 400 }}>
                {loading && <LoadingScreen />}
                {!loading && (
                    <Bar ref={chartRef} data={chartData} options={options} />
                )}
            </div>
        </div>
    );
}
