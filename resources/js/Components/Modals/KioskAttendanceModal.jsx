import AttendanceLogTable from '@/Components/Lists/AttendanceLogTable';
import DialogShell, { ModalBody, ModalHeader } from '@/Components/Modals/DialogShell';
import PhotoModal, { PhotoThumb } from '@/Components/Modals/PhotoModal';
import { KioskPin } from '@/Components/Others/StandbyKiosks';
import { attendanceService } from '@/Services/Attendance/AttendanceService';
import Box from '@mui/material/Box';
import LinearProgress from '@mui/material/LinearProgress';
import MenuItem from '@mui/material/MenuItem';
import TextField from '@mui/material/TextField';
import Typography from '@mui/material/Typography';
import { useEffect, useState } from 'react';

/** The attendance taken at one kiosk, for the activity chosen in the dropdown (Kiosk Management). kiosk: a kiosk, or null (closed). */
export default function KioskAttendanceModal({ kiosk, onClose }) {
    const [activity, setActivity] = useState(null);
    const [data, setData] = useState(null);
    const [error, setError] = useState(null);
    const [loading, setLoading] = useState(false);
    const [photo, setPhoto] = useState(null);

    // another kiosk: start again from its activity of today (or its newest)
    useEffect(() => {
        setActivity(null);
        setData(null);
    }, [kiosk?.id]);

    useEffect(() => {
        if (!kiosk) return undefined;
        let current = true;
        setLoading(true);
        setError(null);
        attendanceService
            .fetchKioskAttendance(kiosk.key, activity)
            .then((result) => current && setData(result))
            .catch((failure) => current && setError(failure.message))
            .finally(() => current && setLoading(false));

        return () => {
            current = false;
        };
    }, [kiosk?.id, activity]);

    const chosen = data?.activities.find((item) => item.id === data.activity);

    const photoCell = (row, type) => {
        const url = type === 'out' ? row.time_out_photo_url : row.photo_url;
        if (!url) {
            return (
                <Typography sx={{ color: 'text.secondary' }} variant="caption">
                    No photo
                </Typography>
            );
        }
        const label = type === 'out' ? 'Time Out' : 'Time In';

        return (
            <PhotoThumb
                url={url}
                alt={`${label} photo of ${row.name}`}
                onOpen={() => setPhoto({ url, student: row.name, activity: chosen?.title, capture: label, time: type === 'out' ? row.check_out_full : row.check_in_full })}
            />
        );
    };

    return (
        <>
            <DialogShell show={Boolean(kiosk)} onClose={onClose} maxWidth="lg" dismissible labelledBy="kioskAttendanceTitle">
                <ModalHeader
                    id="kioskAttendanceTitle"
                    title={
                        <Box component="span" sx={{ display: 'inline-flex', alignItems: 'center', gap: 1 }}>
                            {kiosk && <KioskPin color={kiosk.color} />} Attendance Log · {kiosk?.code}
                        </Box>
                    }
                    onClose={onClose}
                />
                <ModalBody>
                    <Box sx={{ pt: 2, pb: 1.5 }}>
                        <TextField
                            select
                            size="small"
                            value={data?.activity ?? ''}
                            slotProps={{ select: { inputProps: { 'aria-label': 'Activity' } } }}
                            onChange={(event) => setActivity(event.target.value)}
                            disabled={!data?.activities.length}
                            sx={{ minWidth: { xs: '100%', sm: 360 } }}
                        >
                            {(data?.activities ?? []).map((item) => (
                                <MenuItem key={item.id} value={item.id}>
                                    {item.title} · {item.date}
                                </MenuItem>
                            ))}
                        </TextField>
                    </Box>
                    {loading && <LinearProgress sx={{ mb: 1 }} />}
                    {error ? (
                        <Typography color="error" variant="body2" sx={{ py: 2 }}>
                            {error}
                        </Typography>
                    ) : (
                        data && (
                            <AttendanceLogTable
                                key={data.activity ?? 'none'}
                                list={data.logs}
                                renderPhoto={photoCell}
                                withKiosk={false}
                                empty={data.activities.length ? 'No attendance has been recorded at this kiosk for this activity yet.' : 'This kiosk has no activity yet.'}
                            />
                        )
                    )}
                </ModalBody>
            </DialogShell>
            <PhotoModal photo={photo} onClose={() => setPhoto(null)} />
        </>
    );
}
