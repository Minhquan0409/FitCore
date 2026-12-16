import { Button, Modal } from 'react-bootstrap';

/** Video và hướng dẫn cách tập của một bài tập (chỉ đọc). Đóng hộp thoại thì trình phát bị gỡ nên video dừng. */
export default function ExerciseGuideModal({ exercise, onClose }) {
    return (
        <Modal show onHide={onClose} centered scrollable size="lg">
            <Modal.Header closeButton closeLabel="Đóng">
                <Modal.Title as="h2" className="h5">Cách tập {exercise.name}</Modal.Title>
            </Modal.Header>
            <Modal.Body>
                {exercise.muscle_group && <p className="small text-secondary mb-1">Nhóm cơ: {exercise.muscle_group}</p>}
                {exercise.description && <p className="fw-semibold">{exercise.description}</p>}
                {exercise.video_id && (
                    <div className="mb-3">
                        <div className="ratio ratio-16x9">
                            <iframe
                                src={`https://www.youtube-nocookie.com/embed/${exercise.video_id}`}
                                title={`Video hướng dẫn ${exercise.name}`}
                                allow="accelerometer; encrypted-media; gyroscope; picture-in-picture; fullscreen"
                                allowFullScreen
                                referrerPolicy="strict-origin-when-cross-origin"
                            />
                        </div>
                        <a className="small" href={exercise.video_url} target="_blank" rel="noopener noreferrer">Mở trên YouTube</a>
                    </div>
                )}
                <div className="fc-pre-line">{exercise.instructions}</div>
            </Modal.Body>
            <Modal.Footer>
                <Button variant="outline-secondary" onClick={onClose}>Đóng</Button>
            </Modal.Footer>
        </Modal>
    );
}
