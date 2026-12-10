import { useEffect, useRef } from 'react';
import { CategoryScale, Chart, LinearScale, LineController, LineElement, PointElement, Tooltip } from 'chart.js';

Chart.register(LineController, LineElement, PointElement, CategoryScale, LinearScale, Tooltip);

/** Biểu đồ đường một chuỗi số liệu theo thời gian, kèm bảng số để không phụ thuộc vào hình vẽ. */
export default function LineChart({ title, categoryHeader, valueHeader, points }) {
    const canvas = useRef(null);
    const key = JSON.stringify(points);

    useEffect(() => {
        const data = JSON.parse(key);
        const theme = getComputedStyle(canvas.current);
        const color = (name) => theme.getPropertyValue(name).trim() || undefined;
        const chart = new Chart(canvas.current, {
            type: 'line',
            data: {
                labels: data.map((point) => point.label),
                datasets: [{
                    label: valueHeader,
                    data: data.map((point) => point.value),
                    borderColor: color('--fc-chart-series'),
                    backgroundColor: color('--fc-chart-series'),
                    pointRadius: 4,
                    tension: 0.2,
                }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                scales: {
                    x: { grid: { display: false }, ticks: { color: color('--fc-chart-text') } },
                    y: { grid: { color: color('--fc-chart-grid') }, ticks: { color: color('--fc-chart-text') } },
                },
                plugins: { legend: { display: false } },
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
                        {points.map((point, index) => <tr key={index}><td>{point.label}</td><td className="text-end">{point.value}</td></tr>)}
                    </tbody>
                </table>
            </details>
        </>
    );
}
