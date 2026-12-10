import { nutritionKind } from '../../components/care/carePlanKinds';
import PlanList from '../../components/care/PlanList';

/** Kế hoạch dinh dưỡng được giao cho hội viên đang đăng nhập (chỉ xem). */
export default function MyNutrition() {
    return <PlanList kind={nutritionKind} url="/api/my/nutrition-plans" readOnly />;
}
