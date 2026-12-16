import { Badge } from 'react-bootstrap';
import { isToday } from '../lib/format';

/** Nhãn "Hôm nay" cạnh thời gian của buổi học diễn ra trong ngày. */
export default function TodayBadge({ at }) {
    return isToday(at) ? <Badge bg="warning" text="dark" className="ms-2">Hôm nay</Badge> : null;
}
