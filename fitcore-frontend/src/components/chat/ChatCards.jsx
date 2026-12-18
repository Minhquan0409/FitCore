import { Link } from 'react-router';
import { formatDate } from '../../lib/format';

const YOUTUBE_HOSTS = ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtu.be', 'www.youtube-nocookie.com', 'youtube-nocookie.com'];

/** Chỉ mở liên kết https tới YouTube; dữ liệu do máy chủ gửi nhưng giao diện không tin tuyệt đối. */
export function isSafeVideoUrl(value) {
    try {
        const url = new URL(value);

        return url.protocol === 'https:' && YOUTUBE_HOSTS.includes(url.hostname);
    } catch {
        return false;
    }
}

function ClassSessionCard({ card }) {
    return (
        <div className="fc-chat-card">
            <div className="fw-semibold">{card.title}</div>
            <div className="small">
                {card.weekday} {formatDate(card.date)} · {card.start_time}–{card.end_time}
                {card.room ? ` · ${card.room}` : ''}
            </div>
            <div className="small text-secondary">HLV {card.trainer} · còn {card.seats_left} chỗ</div>
            {!card.can_book && card.unavailable_reason && (
                <div className="small text-secondary">Chưa đặt được: {card.unavailable_reason}</div>
            )}
            <Link to="/my/classes" className="small">Mở lịch lớp để đặt chỗ</Link>
        </div>
    );
}

function ExerciseCard({ card }) {
    return (
        <div className="fc-chat-card">
            <div className="fw-semibold">{card.title}</div>
            {card.muscle_group && <div className="small text-secondary">Nhóm cơ: {card.muscle_group}</div>}
            {isSafeVideoUrl(card.video_url) && (
                <a className="small" href={card.video_url} target="_blank" rel="noopener noreferrer">
                    Xem video hướng dẫn
                </a>
            )}
        </div>
    );
}

const CARD_TYPES = { class_session: ClassSessionCard, exercise: ExerciseCard };

/** Thẻ đi kèm câu trả lời; loại thẻ lạ bị bỏ qua thay vì làm hỏng khung chat. */
export default function ChatCards({ cards }) {
    const known = cards.filter((card) => CARD_TYPES[card.type]);

    if (known.length === 0) {
        return null;
    }

    return (
        <div className="d-flex flex-column gap-2 mt-2">
            {known.map((card, index) => {
                const Card = CARD_TYPES[card.type];

                return <Card key={`${card.type}-${card.id ?? card.title}-${index}`} card={card} />;
            })}
        </div>
    );
}
