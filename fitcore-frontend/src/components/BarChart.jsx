import { useEffect, useRef } from 'react';
import { BarController, BarElement, CategoryScale, Chart, LinearScale, Tooltip } from 'chart.js';

Chart.register(BarController, BarElement, CategoryScale, LinearScale, Tooltip);

// Sắc đậm của màu nhấn: màu nhấn gốc quá nhạt để đọc trên nền trắng.
const SERIES_COLOR = '#5c7c10';

/** Biểu đồ cột một chuỗi số liệu, kèm bảng số để không phụ thuộc vào hình vẽ. */
export default function BarChart({ title, categoryHeader, valueHeader, points, formatValue = String }) {
    const canvas = useRef(null);
    const key = JSON.stringify(points);

    useEffect(() => {
        const data = JSON.parse(key);
        const chart = new Chart(canvas.current, {
            type: 'bar',
            data: {
                labels: data.map((point) => point.label),
                datasets: [{
                    label: valueHeader,
                    data: data.map((point) => point.value),
                    backgroundColor: SERIES_COLOR,
                    borderRadius: 4,
                    maxBarThickness: 32,
                }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                scales: {
                    x: { grid: { display: false } },
                    y: { beginAtZero: true, ticks: { precision: 0, callback: (value) => formatValue(value) }, grid: { color: '#e6e8e3' } },
                },
                plugins: {
                    legend: { display: false },
                    tooltip: { callbacks: { label: (item) => `${valueHeader}: ${formatValue(item.parsed.y)}` } },
                },
            },
        });

        return () => chart.destroy();
    }, [key, valueHeader]);

    return (
        <>
            <div className="fc-chart">
                <canvas ref={canvas} role="img" aria-label={title} />
            </div>
            <details className="mt-2">
                <summary className="small text-secondary">Xem số liệu dạng bảng</summary>
                <table className="table table-sm mt-2 mb-0">
                    <thead><tr><th scope="col">{categoryHeader}</th><th scope="col" className="text-end">{valueHeader}</th></tr></thead>
                    <tbody>
                        {points.map((point) => <tr key={point.label}><td>{point.label}</td><td className="text-end">{formatValue(point.value)}</td></tr>)}
                    </tbody>
                </table>
            </details>
        </>
    );
}
