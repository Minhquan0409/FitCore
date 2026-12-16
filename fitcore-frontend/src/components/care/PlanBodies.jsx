import { useState } from 'react';
import { Button, Form, Table } from 'react-bootstrap';
import { formatSeconds } from '../../lib/format';
import ExerciseGuideModal from './ExerciseGuideModal';

const WORKLOAD = (item) => [
    item.sets && item.reps ? `${item.sets} hiệp × ${item.reps} lần` : null,
    item.duration_seconds ? formatSeconds(item.duration_seconds) : null,
].filter(Boolean).join(' · ');

/**
 * Bài tập của một kế hoạch, nhóm theo ngày tập. Có `onToggle` (hội viên, kế hoạch đang áp dụng) thì mỗi bài
 * có ô đánh dấu đã tập; không thì chỉ hiển thị trạng thái.
 */
export function WorkoutBody({ plan, onToggle }) {
    const [guide, setGuide] = useState(null);
    const byDay = {};
    plan.items.forEach((item) => (byDay[item.day_no] ??= []).push(item));
    const days = Object.entries(byDay);

    return (
        <>
            <p className="small text-secondary mb-2">Đã hoàn thành {plan.completed_count}/{plan.items.length} bài</p>
            {days.map(([day, items]) => (
                <div key={day} className="mb-3">
                    <h3 className="h6">Ngày {day}</h3>
                    <Table responsive size="sm" className="align-middle mb-0">
                        <thead>
                            <tr><th scope="col">Bài tập</th><th scope="col">Khối lượng</th><th scope="col">Ghi chú</th><th scope="col">Trạng thái</th></tr>
                        </thead>
                        <tbody>
                            {items.map((item) => (
                                <tr key={item.id}>
                                    <td className="text-nowrap">{item.exercise.name}{item.exercise.muscle_group && <span className="small text-secondary"> · {item.exercise.muscle_group}</span>}
                                        {(item.exercise.instructions || item.exercise.video_id) && (
                                            <Button variant="link" size="sm" className="py-0" onClick={() => setGuide(item.exercise)} aria-label={`Cách tập ${item.exercise.name}`}>Cách tập</Button>
                                        )}
                                    </td>
                                    <td className="text-nowrap">{WORKLOAD(item)}</td>
                                    <td>{item.note ?? '—'}</td>
                                    <td className="text-nowrap">
                                        {onToggle ? (
                                            <Form.Check type="checkbox" id={`item-${item.id}`} label="Đã tập" aria-label={`Đã tập ${item.exercise.name}`} checked={Boolean(item.completed_at)} onChange={(event) => onToggle(item, event.target.checked)} />
                                        ) : (item.completed_at ? <span className="text-success">Đã tập</span> : <span className="text-secondary">Chưa tập</span>)}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </Table>
                </div>
            ))}
            {guide && <ExerciseGuideModal exercise={guide} onClose={() => setGuide(null)} />}
        </>
    );
}

/** Bữa ăn của một kế hoạch dinh dưỡng, kèm tổng năng lượng và chất dinh dưỡng. */
export function NutritionBody({ plan }) {
    const { totals } = plan;

    return (
        <Table responsive size="sm" className="align-middle mb-0">
            <thead>
                <tr>
                    <th scope="col">Giờ</th><th scope="col">Bữa</th><th scope="col">Món ăn</th>
                    <th scope="col" className="text-end">kcal</th><th scope="col" className="text-end">Đạm (g)</th>
                    <th scope="col" className="text-end">Tinh bột (g)</th><th scope="col" className="text-end">Béo (g)</th>
                </tr>
            </thead>
            <tbody>
                {plan.meals.map((meal) => (
                    <tr key={meal.id}>
                        <td className="text-nowrap">{meal.meal_time ?? '—'}</td>
                        <td className="text-nowrap">{meal.name}</td>
                        <td className="fc-pre-line">{meal.foods}</td>
                        <td className="text-end">{meal.calories ?? '—'}</td>
                        <td className="text-end">{meal.protein_g ?? '—'}</td>
                        <td className="text-end">{meal.carb_g ?? '—'}</td>
                        <td className="text-end">{meal.fat_g ?? '—'}</td>
                    </tr>
                ))}
            </tbody>
            <tfoot>
                <tr className="fw-semibold">
                    <td colSpan={3}>Tổng</td>
                    <td className="text-end">{totals.calories}</td>
                    <td className="text-end">{totals.protein_g}</td>
                    <td className="text-end">{totals.carb_g}</td>
                    <td className="text-end">{totals.fat_g}</td>
                </tr>
            </tfoot>
        </Table>
    );
}
