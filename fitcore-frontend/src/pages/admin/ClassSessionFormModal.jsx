import { http } from '../../api/client';
import FormField from '../../components/FormField';
import FormModal from '../../components/FormModal';
import { ErrorState } from '../../components/States';
import useFetch from '../../hooks/useFetch';
import { toDateTimeInput } from '../../lib/format';

/** Thêm (session = null) hoặc sửa buổi học. Chỉ mount khi đang mở. */
export default function ClassSessionFormModal({ session, onSaved, onClose }) {
    const classes = useFetch('/api/admin/gym-classes/options');
    const trainers = useFetch('/api/admin/trainers/options');
    // Buổi đã có người đặt: máy chủ chỉ cho đổi phòng và sức chứa.
    const locked = Boolean(session && session.booked_count > 0);
    const initial = {
        gym_class_id: String(session?.gym_class.id ?? ''),
        trainer_id: String(session?.trainer.id ?? ''),
        starts_at: session ? toDateTimeInput(session.starts_at) : '',
        ends_at: session ? toDateTimeInput(session.ends_at) : '',
        room: session?.room ?? '',
        capacity: String(session?.capacity ?? ''),
    };

    const submit = async (values) => {
        const { data } = session
            ? await http.put(`/api/admin/class-sessions/${session.id}`, values)
            : await http.post('/api/admin/class-sessions', values);
        onSaved(data.data);
    };

    const loadError = classes.error ?? trainers.error;

    return (
        <FormModal title={session ? 'Sửa buổi học' : 'Thêm buổi học'} initial={initial} onSubmit={submit} onClose={onClose}>
            {({ values, change, errors }) => (
                <>
                    {loadError && <ErrorState message={loadError} onRetry={() => { classes.reload(); trainers.reload(); }} />}
                    {locked && (
                        <p className="small text-secondary">
                            Buổi này đã có {session.booked_count} chỗ đặt nên chỉ đổi được phòng và sức chứa. Muốn đổi giờ, bộ môn hoặc huấn luyện viên, hãy hủy buổi và tạo buổi mới.
                        </p>
                    )}
                    <FormField as="select" name="gym_class_id" label="Bộ môn" value={values.gym_class_id} onChange={change} error={errors.gym_class_id} disabled={locked}>
                        <option value="">{classes.data ? 'Chọn bộ môn' : 'Đang tải…'}</option>
                        {session && !classes.data?.data.some((item) => item.id === session.gym_class.id) && (
                            <option value={session.gym_class.id}>{session.gym_class.name}</option>
                        )}
                        {classes.data?.data.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
                    </FormField>
                    <FormField as="select" name="trainer_id" label="Huấn luyện viên" value={values.trainer_id} onChange={change} error={errors.trainer_id} disabled={locked}>
                        <option value="">{trainers.data ? 'Chọn huấn luyện viên' : 'Đang tải…'}</option>
                        {session && !trainers.data?.data.some((item) => item.id === session.trainer.id) && (
                            <option value={session.trainer.id}>{session.trainer.name}</option>
                        )}
                        {trainers.data?.data.map((item) => <option key={item.id} value={item.id}>{item.trainer_code} · {item.name}</option>)}
                    </FormField>
                    <FormField type="datetime-local" name="starts_at" label="Giờ bắt đầu" value={values.starts_at} onChange={change} error={errors.starts_at} disabled={locked} />
                    <FormField type="datetime-local" name="ends_at" label="Giờ kết thúc" value={values.ends_at} onChange={change} error={errors.ends_at} disabled={locked} />
                    <FormField name="room" label="Phòng (không bắt buộc)" value={values.room} onChange={change} error={errors.room} maxLength={50} />
                    <FormField type="number" min="1" max="200" name="capacity" label="Sức chứa" value={values.capacity} onChange={change} error={errors.capacity} />
                </>
            )}
        </FormModal>
    );
}
