import { useState } from 'react';
import { Link, useParams } from 'react-router';
import Flash from '../../components/Flash';
import PtSessions from '../../components/PtSessions';
import useFetch from '../../hooks/useFetch';

export default function TrainerMemberSessions() {
    const { id } = useParams();
    const url = `/api/trainer/members/${encodeURIComponent(id)}/pt-sessions`;
    const record = useFetch(url);
    const [flash, setFlash] = useState(null);
    const member = record.data?.member;

    return (
        <>
            <p><Link to="/trainer/members"><i className="bi bi-arrow-left" aria-hidden="true" /> Hội viên được phân công</Link></p>
            <Flash flash={flash} onClose={() => setFlash(null)} />
            <PtSessions key={id} title={member ? `Buổi PT của ${member.name} (${member.member_code})` : 'Buổi tập PT'} url={url} recordUrl={url} onFlash={setFlash} />
        </>
    );
}
