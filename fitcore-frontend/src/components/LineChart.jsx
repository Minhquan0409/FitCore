import { useEffect, useRef } from 'react';
import { CategoryScale, Chart, LinearScale, LineController, LineElement, PointElement, Tooltip } from 'chart.js';

Chart.register(LineController, LineElement, PointElement, CategoryScale, LinearScale, Tooltip);

// Cùng sắc đậm của màu nhấn với BarChart.
const SERIES_COLOR = '#5c7c10';

/** Biểu đồ đường một chuỗi số liệu theo thời gian, kèm bảng số để không phụ thuộc vào hình vẽ. */
export default function LineChart({ title, categoryHeader, valueHeader, points }) {
    const canvas = useRef(null);
    const key = JSON.stringify(points);

    useEffect(() => {
        const data = JSON.parse(key);
        const chart = new Chart(canvas.current, {
            type: 'line',
            data: {
                labels: data.map((point) => point.label),
                datasets: [{
                    label: valueHeader,
                    data: data.map((point) => point.value),
                    borderColor: SERIES_COLOR,
                    backgroundColor: SERIES_COLOR,
                    pointRadius: 4,
                    tension: 0.2,
                }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                scales: {
                    x: { grid: { display: false } },
                    y: { grid: { color: '#e6e8e3' } },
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
