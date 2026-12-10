import { Col, Form, Row } from 'react-bootstrap';
import useFetch from '../../hooks/useFetch';
import { NutritionBody, WorkoutBody } from './PlanBodies';

const nullIfBlank = (value) => (value === null || value === undefined ? '' : String(value));

/** Ô nhập nhỏ trong một dòng của biểu mẫu; lỗi hiển thị ngay dưới ô. */
function Cell({ label, error, children }) {
    return (
        <>
            <Form.Label className="small mb-1">{label}</Form.Label>
            {children}
            {error && <div className="invalid-feedback d-block">{error}</div>}
        </>
    );
}

function WorkoutRow({ row, index, update, errors, lookups }) {
    const at = (field) => `items.${index}.${field}`;
    const set = (field) => (event) => update(index, field, event.target.value);
    const num = (field, label, max) => (
        <Col xs={4} md={2}>
            <Cell label={label} error={errors[at(field)]}>
                <Form.Control type="number" min={1} max={max} aria-label={`${label} ${index + 1}`} value={row[field]} onChange={set(field)} isInvalid={Boolean(errors[at(field)])} />
            </Cell>
        </Col>
    );

    return (
        <Row className="g-2">
            <Col md={4}>
                <Cell label="Bài tập" error={errors[at('exercise_id')]}>
                    <Form.Select aria-label={`Bài tập ${index + 1}`} value={row.exercise_id} onChange={set('exercise_id')} isInvalid={Boolean(errors[at('exercise_id')])}>
                        <option value="">Chọn bài tập</option>
                        {lookups.exercises.map((exercise) => <option key={exercise.id} value={exercise.id}>{exercise.name}</option>)}
                    </Form.Select>
                </Cell>
            </Col>
            <Col xs={6} md={2}>
                <Cell label="Ngày tập" error={errors[at('day_no')]}>
                    <Form.Select aria-label={`Ngày tập ${index + 1}`} value={row.day_no} onChange={set('day_no')} isInvalid={Boolean(errors[at('day_no')])}>
                        {[1, 2, 3, 4, 5, 6, 7].map((day) => <option key={day} value={day}>Ngày {day}</option>)}
                    </Form.Select>
                </Cell>
            </Col>
            {num('sets', 'Số hiệp', 20)}
            {num('reps', 'Số lần', 200)}
            {num('duration_seconds', 'Thời lượng (giây)', 14400)}
            <Col xs={12}>
                <Form.Control aria-label={`Ghi chú bài ${index + 1}`} placeholder="Ghi chú (không bắt buộc)" maxLength={255} value={row.note} onChange={set('note')} />
            </Col>
        </Row>
    );
}

function MealRow({ row, index, update, errors }) {
    const at = (field) => `meals.${index}.${field}`;
    const set = (field) => (event) => update(index, field, event.target.value);
    const macro = (field, label, step, max) => (
        <Col xs={6} md={3}>
            <Cell label={label} error={errors[at(field)]}>
                <Form.Control type="number" min={0} max={max} step={step} aria-label={`${label} ${index + 1}`} value={row[field]} onChange={set(field)} isInvalid={Boolean(errors[at(field)])} />
            </Cell>
        </Col>
    );

    return (
        <Row className="g-2">
            <Col md={8}>
                <Cell label="Tên bữa" error={errors[at('name')]}>
                    <Form.Control aria-label={`Tên bữa ${index + 1}`} maxLength={255} value={row.name} onChange={set('name')} isInvalid={Boolean(errors[at('name')])} />
                </Cell>
            </Col>
            <Col md={4}>
                <Cell label="Giờ ăn" error={errors[at('meal_time')]}>
                    <Form.Control type="time" aria-label={`Giờ ăn ${index + 1}`} value={row.meal_time} onChange={set('meal_time')} isInvalid={Boolean(errors[at('meal_time')])} />
                </Cell>
            </Col>
            <Col xs={12}>
                <Cell label="Món ăn" error={errors[at('foods')]}>
                    <Form.Control as="textarea" rows={2} aria-label={`Món ăn ${index + 1}`} maxLength={1000} value={row.foods} onChange={set('foods')} isInvalid={Boolean(errors[at('foods')])} />
                </Cell>
            </Col>
            {macro('calories', 'Năng lượng (kcal)', 1, 10000)}
            {macro('protein_g', 'Đạm (g)', 0.1, 1000)}
            {macro('carb_g', 'Tinh bột (g)', 0.1, 1000)}
            {macro('fat_g', 'Chất béo (g)', 0.1, 1000)}
        </Row>
    );
}

/** Bài tập đang áp dụng, cộng các bài tập của chính kế hoạch (có thể đã ngừng áp dụng). */
function useWorkoutLookups(plan) {
    const options = useFetch('/api/staff/exercises/options');
    const own = plan?.items.map((item) => item.exercise) ?? [];
    const known = new Set((options.data?.data ?? []).map((exercise) => exercise.id));
    const exercises = [...(options.data?.data ?? []), ...own.filter((exercise, index) => !known.has(exercise.id) && own.findIndex((other) => other.id === exercise.id) === index)];

    return { loading: !options.data && !options.error, error: options.error, reload: options.reload, exercises };
}

const noLookups = () => ({ loading: false, error: null, reload: () => {} });

/**
 * Phần khác nhau giữa hai loại kế hoạch. Giao diện chung (danh sách, hộp thoại sửa, đổi trạng thái)
 * đọc cấu hình này thay vì viết hai lần.
 */
export const workoutKind = {
    key: 'workout',
    noun: 'kế hoạch tập luyện',
    title: 'Kế hoạch tập luyện',
    rowsKey: 'items',
    rowLabel: 'bài tập',
    addRowLabel: 'Thêm bài tập',
    emptyMessage: 'Hội viên chưa có kế hoạch tập luyện nào.',
    listUrl: (memberId) => `/api/staff/members/${memberId}/workout-plans`,
    saveUrl: (plan) => `/api/staff/workout-plans/${plan.id}`,
    statusUrl: (plan) => `/api/staff/workout-plans/${plan.id}/status`,
    // Hội viên tự đánh dấu bài đã tập.
    completionUrl: (item) => `/api/my/workout-items/${item.id}/completion`,
    blankRow: () => ({ exercise_id: '', day_no: '1', sets: '', reps: '', duration_seconds: '', note: '' }),
    toRow: (item) => ({
        id: item.id,
        exercise_id: String(item.exercise.id),
        day_no: String(item.day_no),
        sets: nullIfBlank(item.sets),
        reps: nullIfBlank(item.reps),
        duration_seconds: nullIfBlank(item.duration_seconds),
        note: nullIfBlank(item.note),
    }),
    rowsOf: (plan) => plan.items,
    useLookups: useWorkoutLookups,
    Row: WorkoutRow,
    Body: WorkoutBody,
};

export const nutritionKind = {
    key: 'nutrition',
    noun: 'kế hoạch dinh dưỡng',
    title: 'Kế hoạch dinh dưỡng',
    rowsKey: 'meals',
    rowLabel: 'bữa ăn',
    addRowLabel: 'Thêm bữa ăn',
    emptyMessage: 'Hội viên chưa có kế hoạch dinh dưỡng nào.',
    listUrl: (memberId) => `/api/staff/members/${memberId}/nutrition-plans`,
    saveUrl: (plan) => `/api/staff/nutrition-plans/${plan.id}`,
    statusUrl: (plan) => `/api/staff/nutrition-plans/${plan.id}/status`,
    blankRow: () => ({ name: '', meal_time: '', foods: '', calories: '', protein_g: '', carb_g: '', fat_g: '' }),
    toRow: (meal) => ({
        id: meal.id,
        name: meal.name,
        meal_time: nullIfBlank(meal.meal_time),
        foods: meal.foods,
        calories: nullIfBlank(meal.calories),
        protein_g: nullIfBlank(meal.protein_g),
        carb_g: nullIfBlank(meal.carb_g),
        fat_g: nullIfBlank(meal.fat_g),
    }),
    rowsOf: (plan) => plan.meals,
    useLookups: noLookups,
    Row: MealRow,
    Body: NutritionBody,
};
