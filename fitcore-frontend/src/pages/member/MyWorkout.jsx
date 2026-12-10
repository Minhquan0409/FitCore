import { workoutKind } from '../../components/care/carePlanKinds';
import PlanList from '../../components/care/PlanList';

/** Bài tập trong các kế hoạch tập luyện được giao cho hội viên đang đăng nhập (chỉ xem). */
export default function MyWorkout() {
    return <PlanList kind={workoutKind} url="/api/my/workout-plans" readOnly />;
}
