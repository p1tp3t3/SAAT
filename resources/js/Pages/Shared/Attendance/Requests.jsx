import AttendanceRequestTable from '@/Components/Lists/AttendanceRequestTable';
import PhotoModal from '@/Components/Modals/PhotoModal';
import RejectRequestModal from '@/Components/Modals/RejectRequestModal';
import PageHeader from '@/Components/Others/PageHeader';
import PageMeta from '@/Components/Others/PageMeta';
import { useConfirm } from '@/Providers/ConfirmProvider';
import { useNotice } from '@/Providers/NoticeProvider';
import { attendanceService } from '@/Services/Attendance/AttendanceService';
import { router, usePoll } from '@inertiajs/react';
import ToggleButton from '@mui/material/ToggleButton';
import ToggleButtonGroup from '@mui/material/ToggleButtonGroup';
import { useState } from 'react';

const STATUSES = ['pending', 'approved', 'rejected'];

/** Attendance sent at the kiosk by ID number (students without internet): the organizer approves it, or rejects it with a reason. */
export default function Requests({ requests }) {
    const notify = useNotice();
    const confirm = useConfirm();
    const [status, setStatus] = useState('pending');
    const [photo, setPhoto] = useState(null);
    const [rejecting, setRejecting] = useState(null);
    const [approving, setApproving] = useState(null);

    // new ones appear by themselves
    usePoll(15000, { only: ['requests'] });

    const reload = () => router.reload({ only: ['requests'] });

    const approve = async (row) => {
        const message = (
            <>
                The {row.mode} of <strong>{row.name}</strong> for <strong>{row.activity}</strong> ({row.submitted_at}) will be recorded as attendance. This cannot be undone.
            </>
        );
        if (!(await confirm({ title: 'Approve request?', message, confirmLabel: 'Approve' }))) {
            return;
        }
        setApproving(row.id);
        try {
            notify((await attendanceService.approveRequest(row.id)).message);
        } catch (error) {
            notify(error.message, 'error');
        } finally {
            setApproving(null);
            reload();
        }
    };

    const reject = async (reason) => {
        notify((await attendanceService.rejectRequest(rejecting.id, reason)).message);
        setRejecting(null);
        reload();
    };

    return (
        <>
            <PageMeta title="Attendance Requests" />
            <PageHeader title="Attendance Requests" subtitle="Sent at the kiosk by ID number, by students without internet" />

            <AttendanceRequestTable
                list={requests.filter((row) => row.status === status)}
                empty={`No ${status} requests.`}
                busy={approving}
                onPhoto={(row) => setPhoto({ url: row.photo_url, participant: row.name, activity: row.activity, capture: row.mode, time: row.submitted_at })}
                onApprove={approve}
                onReject={setRejecting}
                filter={
                    <ToggleButtonGroup exclusive size="small" color="primary" value={status} onChange={(_, next) => next && setStatus(next)} aria-label="Status">
                        {STATUSES.map((item) => (
                            <ToggleButton key={item} value={item} sx={{ px: 1.5, textTransform: 'capitalize' }}>
                                {item} ({requests.filter((row) => row.status === item).length})
                            </ToggleButton>
                        ))}
                    </ToggleButtonGroup>
                }
            />

            <PhotoModal photo={photo} onClose={() => setPhoto(null)} />
            <RejectRequestModal request={rejecting} onReject={reject} onClose={() => setRejecting(null)} />
        </>
    );
}
