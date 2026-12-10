import { useState } from 'react';
import { Alert, Form } from 'react-bootstrap';
import { http, parseError } from '../../api/client';
import { useAuth } from '../../auth/AuthContext';
import Card from '../../components/Card';
import FormField from '../../components/FormField';
import { ErrorState, LoadingState } from '../../components/States';
import SubmitButton from '../../components/SubmitButton';
import useFetch from '../../hooks/useFetch';

const ADMIN_AUDIENCES = [
    { value: 'members', label: 'Tất cả hội viên đang hoạt động' },
    { value: 'trainers', label: 'Tất cả huấn luyện viên đang hoạt động' },
    { value: 'everyone', label: 'Hội viên và huấn luyện viên' },
];
const TRAINER_AUDIENCES = [
    { value: 'assigned', label: 'Tất cả hội viên tôi phụ trách' },
    { value: 'selected', label: 'Chọn từng hội viên' },
];

/** Danh sách hội viên đang phụ trách để chọn người nhận; chỉ mount khi huấn luyện viên chọn "từng hội viên". */
function MemberPicker({ selected, onToggle, error }) {
    const members = useFetch('/api/trainer/members/options');

    return (
        <fieldset className="mb-3">
            <legend className="fs-6">Hội viên nhận thông báo</legend>
            {members.error && <ErrorState message={members.error} onRetry={members.reload} />}
            {!members.error && !members.data && <LoadingState />}
            {members.data?.data.length === 0 && <p className="text-secondary mb-0">Bạn chưa được phân công hội viên nào.</p>}
            {members.data?.data.map((member) => (
                <Form.Check key={member.id} id={`member-${member.id}`} type="checkbox" label={`${member.member_code} · ${member.name}`} checked={selected.includes(member.id)} onChange={() => onToggle(member.id)} />
            ))}
            {error && <div className="text-danger small mt-1">{error}</div>}
        </fieldset>
    );
}

/** Soạn và gửi thông báo nội bộ. Admin gửi theo nhóm vai trò; huấn luyện viên gửi cho hội viên mình phụ trách. */
export default function Announcements() {
    const { user } = useAuth();
    const isTrainer = user.role.value === 'trainer';
    const audiences = isTrainer ? TRAINER_AUDIENCES : ADMIN_AUDIENCES;
    const [values, setValues] = useState({ audience: audiences[0].value, title: '', body: '' });
    const [selected, setSelected] = useState([]);
    const [state, setState] = useState({ loading: false, flash: null, errors: {} });

    const change = (event) => setValues({ ...values, [event.target.name]: event.target.value });
    const toggle = (id) => setSelected((current) => (current.includes(id) ? current.filter((item) => item !== id) : [...current, id]));

    const submit = async (event) => {
        event.preventDefault();
        setState({ loading: true, flash: null, errors: {} });

        try {
            const body = values.audience === 'selected' ? { ...values, member_ids: selected } : values;
            const { data } = await http.post('/api/announcements', body);
            setValues({ ...values, title: '', body: '' });
            setSelected([]);
            setState({ loading: false, flash: { variant: 'success', message: `Đã gửi thông báo cho ${data.recipients} người.` }, errors: {} });
        } catch (error) {
            const { message, fields } = parseError(error);
            setState({ loading: false, flash: { variant: 'danger', message }, errors: fields });
        }
    };

    return (
        <Card title="Gửi thông báo">
            {state.flash && <Alert variant={state.flash.variant}>{state.flash.message}</Alert>}
            <form onSubmit={submit} noValidate style={{ maxWidth: '40rem' }}>
                <FormField as="select" name="audience" label="Gửi tới" value={values.audience} onChange={change} error={state.errors.audience}>
                    {audiences.map((audience) => <option key={audience.value} value={audience.value}>{audience.label}</option>)}
                </FormField>

                {values.audience === 'selected' && <MemberPicker selected={selected} onToggle={toggle} error={state.errors.member_ids} />}

                <FormField name="title" label="Tiêu đề" value={values.title} onChange={change} error={state.errors.title} maxLength={120} />
                <FormField as="textarea" rows={4} name="body" label="Nội dung" value={values.body} onChange={change} error={state.errors.body} maxLength={1000} />
                <SubmitButton loading={state.loading}>Gửi thông báo</SubmitButton>
            </form>
        </Card>
    );
}
