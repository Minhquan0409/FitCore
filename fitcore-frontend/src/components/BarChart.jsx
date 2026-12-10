import { useEffect, useRef } from 'react';
import { BarController, BarElement, CategoryScale, Chart, LinearScale, Tooltip } from 'chart.js';

Chart.register(BarController, BarElement, CategoryScale, LinearScale, Tooltip);

/** Biểu đồ cột một chuỗi số liệu, kèm bảng số để không phụ thuộc vào hình vẽ. */
export default function BarChart({ title, categoryHeader, valueHeader, points, formatValue = String }) {
    const canvas = useRef(null);
    const key = JSON.stringify(points);

    useEffect(() => {
        const data = JSON.parse(key);
        const theme = getComputedStyle(canvas.current);
        const color = (name) => theme.getPropertyValue(name).trim() || undefined;
        const chart = new Chart(canvas.current, {
            type: 'bar',
            data: {
                labels: data.map((point) => point.label),
                datasets: [{
                    label: valueHeader,
                    data: data.map((point) => point.value),
                    backgroundColor: color('--fc-chart-series'),
                    borderRadius: 4,
                    maxBarThickness: 32,
                }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                scales: {
                    x: { grid: { display: false }, ticks: { color: color('--fc-chart-text') } },
                    y: { beginAtZero: true, ticks: { precision: 0, callback: (value) => formatValue(value), color: color('--fc-chart-text') }, grid: { color: color('--fc-chart-grid') } },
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
