import { useState } from 'react';
import Flash from '../../components/Flash';
import MyFixedSchedule from '../../components/MyFixedSchedule';
import MyPtAppointments from '../../components/MyPtAppointments';
import PtSessions from '../../components/PtSessions';

/** Trang PT của hội viên: lịch cố định, buổi sắp tới, số buổi còn lại và lịch sử. */
export default function MyPt() {
    const [flash, setFlash] = useState(null);
    // Tăng lên khi một buổi vừa bị trừ để thẻ số buổi tải lại.
    const [version, setVersion] = useState(0);

    return (
        <>
            <Flash flash={flash} onClose={() => setFlash(null)} />
            <MyFixedSchedule onFlash={setFlash} />
            <MyPtAppointments onFlash={setFlash} onChanged={() => setVersion((current) => current + 1)} />
            <PtSessions title="Buổi PT của tôi" url="/api/my/pt-sessions" version={version} />
        </>
    );
}
