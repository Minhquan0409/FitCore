import { Button, Modal } from 'react-bootstrap';

/** Hướng dẫn cách tập của một bài tập (chỉ đọc). */
export default function ExerciseGuideModal({ exercise, onClose }) {
    return (
        <Modal show onHide={onClose} centered scrollable size="lg">
            <Modal.Header closeButton closeLabel="Đóng">
                <Modal.Title as="h2" className="h5">Cách tập {exercise.name}</Modal.Title>
            </Modal.Header>
            <Modal.Body>
                {exercise.muscle_group && <p className="small text-secondary mb-1">Nhóm cơ: {exercise.muscle_group}</p>}
                {exercise.description && <p className="fw-semibold">{exercise.description}</p>}
                <div className="fc-pre-line">{exercise.instructions}</div>
            </Modal.Body>
            <Modal.Footer>
                <Button variant="outline-secondary" onClick={onClose}>Đóng</Button>
            </Modal.Footer>
        </Modal>
    );
}
