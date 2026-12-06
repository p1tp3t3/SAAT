import BackButton from '@/Components/Buttons/BackButton';
import GenerateReportButton from '@/Components/Buttons/GenerateReportButton';
import RichText from '@/Components/Others/RichText';
import PageMeta from '@/Components/Others/PageMeta';
import ActionButton from '@/Components/Buttons/ActionButton';
import ActivityStatusActions from '@/Components/Buttons/ActivityStatusActions';
import GeofenceCard from '@/Components/Cards/GeofenceCard';
import QrCodeCard from '@/Components/Cards/QrCodeCard';
import ActivityScheduleTable from '@/Components/Lists/ActivityScheduleTable';
import AttendanceLogTable from '@/Components/Lists/AttendanceLogTable';
import { ActivityEditModal, DeleteActivityModal } from '@/Components/Modals/ActivityModals';
import CheckInLocationModal from '@/Components/Modals/CheckInLocationModal';
import PhotoModal, { PhotoThumb } from '@/Components/Modals/PhotoModal';
import ContentCard from '@/Components/Others/ContentCard';
import FlashMessages from '@/Components/Others/FlashMessages';
import Icon from '@/Components/Others/Icon';
import Notice from '@/Components/Others/Notice';
import PageHeader from '@/Components/Others/PageHeader';
import StatusChip from '@/Components/Others/StatusChip';
import { targetLabel } from '@/utils/format';
import { useNotice } from '@/Components/Others/NoticeProvider';
import { activityService } from '@/Services/Activity/ActivityService';
import { router, usePage } from '@inertiajs/react';
import Alert from '@mui/material/Alert';
import Box from '@mui/material/Box';
import Divider from '@mui/material/Divider';
import Stack from '@mui/material/Stack';
import Tab from '@mui/material/Tab';
import Tabs from '@mui/material/Tabs';
import Typography from '@mui/material/Typography';
import { attendanceService } from '@/Services/Attendance/AttendanceService';
import { useEffect, useRef, useState } from 'react';

export default function Show({ activity, attendanceLogs, programs, scheduleActivities }) {
    const notifyRestore = useNotice();
    const [restoring, setRestoring] = useState(false);

    /** An archived activity back in the activity lists. */
    const restore = async () => {
        setRestoring(true);
        try {
            const data = await activityService.restore(activity.id);
            notifyRestore(data.message);
            router.reload({ preserveScroll: true });
        } catch (error) {
            notifyRestore(error.message, 'error');
        } finally {
            setRestoring(false);
        }
    };

    const { errors, auth } = usePage().props;
    const [editOpen, setEditOpen] = useState(() => Object.keys(errors).length > 0);
    const [deleting, setDeleting] = useState(null);
    const [photo, setPhoto] = useState(null);
    // a log row whose check-in location is shown on the map
    const [located, setLocated] = useState(null);
    // administrators see no attendance (attendanceLogs is null)
    const seesAttendance = attendanceLogs !== null && attendanceLogs !== undefined;
    const [rows, setRows] = useState(attendanceLogs ?? []);
    const [count, setCount] = useState(activity.attendances_count);
    const [notice, setNotice] = useState(null);
    // the page's tabs: the activity itself, or its attendance log
    const [tab, setTab] = useState('overview');
    const knownIds = useRef(new Set((attendanceLogs ?? []).map((row) => String(row.id))));

    // an activity of several days: the log has a tab per day (today's when it is one of them, else the first)
    const days = activity.schedule ?? [];
    const multiDay = days.length > 1;
    const [selectedDay, setSelectedDay] = useState(() => {
        const today = new Date();
        const todayValue = `${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, '0')}-${String(today.getDate()).padStart(2, '0')}`;
        return days.find((day) => day.date === todayValue)?.date ?? days[0]?.date ?? null;
    });
    const dayRows = multiDay ? rows.filter((row) => row.date === selectedDay) : rows;

    useEffect(() => {
        setRows(attendanceLogs ?? []);
        knownIds.current = new Set((attendanceLogs ?? []).map((row) => String(row.id)));
    }, [attendanceLogs]);

    // Live attendance log: refreshed as soon as a Time In / Time Out is broadcast (Reverb), with a slow poll as a
    // fallback (every 3 seconds when live updates are not available)
    useEffect(() => {
        if (!seesAttendance) {
            return undefined;
        }
        const refresh = async () => {
            try {
                const data = await attendanceService.fetchLog(activity.id);
                const fresh = data.attendances.find((row) => !knownIds.current.has(String(row.id)));
                // the feed has the latest records only: merge them in (new ones on top, updated ones in place),
                // so earlier records (and other days) stay in the log
                setRows((current) => {
                    const latest = new Map(data.attendances.map((row) => [String(row.id), row]));
                    const added = data.attendances.filter((row) => !current.some((item) => String(item.id) === String(row.id)));
                    return [...added, ...current.map((row) => latest.get(String(row.id)) ?? row)];
                });
                setCount(data.count);
                data.attendances.forEach((row) => knownIds.current.add(String(row.id)));

                if (fresh) {
                    setNotice(`${fresh.name} just marked attendance.`);
                }
            } catch {
                // The page stays usable if a live update fails.
            }
        };

        refresh();
        const stopListening = attendanceService.onAttendance(activity.id, refresh);
        const interval = setInterval(refresh, stopListening ? 30000 : 3000);

        return () => {
            clearInterval(interval);
            stopListening?.();
        };
    }, [activity.id, seesAttendance]);

    const status = activity.status;

    // label / value pairs of the Details card
    const details = [
        ['Activity Organizer', activity.organizer?.name ?? '—'],
        ['Date', multiDay ? `${activity.start_day} – ${activity.end_day} (${days.length} days)` : (activity.start_day ?? 'Not set')],
        ['Time', multiDay ? 'Different each day (see schedule)' : [activity.start_time, activity.end_time].filter(Boolean).join(' – ') || 'Not set'],
        ['Location', activity.separate_locations ? 'Different each day (see schedule)' : activity.location || 'Not specified'],
        ['For', targetLabel(activity)],
        ...(seesAttendance ? [['Attended', count]] : []),
    ];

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
                onOpen={() =>
                    setPhoto({
                        url,
                        participant: row.name,
                        activity: activity.title,
                        capture: label,
                        time: type === 'out' ? (row.check_out_full ?? row.check_out_time) : (row.check_in_full ?? row.check_in_time),
                    })
                }
            />
        );
    };

    return (
        <>
            <PageMeta title={activity.title} />
            <PageHeader
                title={activity.title}
                subtitle={<StatusChip status={status} />}
                action={
                    <>
                        {!activity.can_manage ? null : activity.archived ? (
                            <ActionButton
                                color="primary"
                                icon={<Icon name="restore" className="h-4 w-4" />}
                                onClick={restore}
                                loading={restoring}
                                loadingText="Restoring..."
                                sx={{ px: 2.5, py: 1, fontSize: '0.875rem' }}
                            >
                                Restore
                            </ActionButton>
                        ) : (
                            <>
                                <ActionButton color="secondary" onClick={() => setEditOpen(true)} sx={{ px: 2.5, py: 1, fontSize: '0.875rem' }}>
                                    Edit
                                </ActionButton>
                                {/* archived instead of deleted when it has attendance records: an archive button, not a red delete */}
                                {Number(activity.attendances_count ?? 0) > 0 ? (
                                    <ActionButton
                                        color="info"
                                        icon={<Icon name="archive" className="h-4 w-4" />}
                                        onClick={() => setDeleting(activity)}
                                        sx={{ px: 2.5, py: 1, fontSize: '0.875rem' }}
                                    >
                                        Archive
                                    </ActionButton>
                                ) : (
                                    <ActionButton
                                        color="error"
                                        icon={<Icon name="trash" className="h-4 w-4" />}
                                        onClick={() => setDeleting(activity)}
                                        sx={{ px: 2.5, py: 1, fontSize: '0.875rem' }}
                                    >
                                        Delete
                                    </ActionButton>
                                )}
                            </>
                        )}
                        {/* the activity's report, as a PDF (activity organizers and program heads) */}
                        {(auth.user.is_organizer || auth.user.is_program_head) && <GenerateReportButton href={route('reports.activity.pdf', activity.id)} />}
                        <BackButton href={route('admin.activities.index')} />
                    </>
                }
            />

            {activity.archived && (
                <Alert severity="info" sx={{ mb: 3 }}>
                    This activity was archived on {activity.archived_at}. It is hidden from the activity lists and takes no attendance; its attendance records stay in the reports
                    and history. Restore it to use it again.
                </Alert>
            )}

            <FlashMessages keys={['success']} />

            <Tabs value={tab} onChange={(_, value) => setTab(value)} aria-label="Activity sections" sx={{ mb: 3, borderBottom: 1, borderColor: 'divider' }}>
                <Tab value="overview" label="Overview" sx={{ textTransform: 'none', fontWeight: 600 }} />
                {seesAttendance && <Tab value="attendance" label={`Attendance Log (${count ?? 0})`} sx={{ textTransform: 'none', fontWeight: 600 }} />}
            </Tabs>

            {/* Overview — left: what the activity is; right: what staff do with it (QR code, status, location) */}
            <Box
                hidden={tab !== 'overview'}
                sx={{
                    mb: 3,
                    '&[hidden]': { display: 'none' },
                    display: 'grid',
                    gap: 3,
                    alignItems: 'start',
                    gridTemplateColumns: { xs: 'minmax(0, 1fr)', lg: 'minmax(0, 2fr) minmax(0, 1fr)' },
                }}
            >
                <ContentCard title="Details" subtitle={activity.countdown ?? undefined}>
                    <Box
                        component="dl"
                        sx={{
                            m: 0,
                            display: 'grid',
                            columnGap: 3,
                            rowGap: 2.5,
                            gridTemplateColumns: { xs: 'repeat(2, minmax(0, 1fr))', md: 'repeat(3, minmax(0, 1fr))' },
                        }}
                    >
                        {details.map(([label, value]) => (
                            <Box key={label} sx={{ minWidth: 0 }}>
                                <Typography component="dt" variant="caption" sx={{ color: 'text.secondary', fontWeight: 600, textTransform: 'uppercase', letterSpacing: '0.04em' }}>
                                    {label}
                                </Typography>
                                <Typography component="dd" sx={{ m: 0, mt: 0.25, fontWeight: 500, overflowWrap: 'anywhere' }}>
                                    {value}
                                </Typography>
                            </Box>
                        ))}
                    </Box>

                    <Divider sx={{ my: 3 }} />
                    <Typography variant="caption" sx={{ color: 'text.secondary', fontWeight: 600, textTransform: 'uppercase', letterSpacing: '0.04em' }}>
                        Description
                    </Typography>
                    {activity.description ? (
                        <RichText value={activity.description} sx={{ mt: 0.5, lineHeight: 1.7 }} />
                    ) : (
                        <Typography sx={{ mt: 0.5, color: 'text.secondary', lineHeight: 1.7 }}>No description provided.</Typography>
                    )}

                    {/* several days: each day and its time (attendance is taken every day) */}
                    {multiDay && (
                        <>
                            <Divider sx={{ my: 3 }} />
                            <Typography variant="caption" sx={{ color: 'text.secondary', fontWeight: 600, textTransform: 'uppercase', letterSpacing: '0.04em' }}>
                                Schedule · {days.length} days
                            </Typography>
                            <Box sx={{ mt: 1, mx: -1 }}>
                                <ActivityScheduleTable list={days} showLocation={activity.separate_locations} />
                            </Box>
                        </>
                    )}
                </ContentCard>

                <Stack spacing={3}>
                    <QrCodeCard activity={activity} />
                    {activity.can_manage && status !== 'completed' && !activity.archived && (
                        <ContentCard title="Status">
                            <ActivityStatusActions activity={activity} />
                        </ContentCard>
                    )}
                    <GeofenceCard activity={activity} />
                </Stack>
            </Box>

            {/* Attendance Log tab (kept mounted, so the live log keeps updating while the other tab is open) */}
            {seesAttendance && (
                <ContentCard title="Attendance Time Log" padding={false} hidden={tab !== 'attendance'} sx={{ '&[hidden]': { display: 'none' } }}>
                    <Box sx={{ px: 1, pb: 1 }}>
                        {multiDay && (
                            <Tabs
                                value={selectedDay}
                                onChange={(_, value) => setSelectedDay(value)}
                                variant="scrollable"
                                scrollButtons="auto"
                                aria-label="Attendance by day"
                                sx={{ px: 1, mb: 1, borderBottom: 1, borderColor: 'divider' }}
                            >
                                {days.map((day) => {
                                    const total = rows.filter((row) => row.date === day.date).length;
                                    return (
                                        <Tab
                                            key={day.date}
                                            value={day.date}
                                            sx={{ textTransform: 'none', alignItems: 'flex-start', minHeight: 56 }}
                                            label={
                                                <Box sx={{ textAlign: 'left' }}>
                                                    <Typography sx={{ fontWeight: 600, fontSize: '0.875rem' }}>
                                                        Day {day.day} · {total} {total === 1 ? 'record' : 'records'}
                                                    </Typography>
                                                    <Typography variant="caption" sx={{ color: 'text.secondary' }}>
                                                        {day.date_display} · {day.start_display} – {day.end_display}
                                                    </Typography>
                                                </Box>
                                            }
                                        />
                                    );
                                })}
                            </Tabs>
                        )}
                        <AttendanceLogTable
                            key={selectedDay ?? 'all'}
                            list={dayRows}
                            geofenceEnabled={activity.geofence_enabled}
                            renderPhoto={photoCell}
                            onShowLocation={setLocated}
                            empty={multiDay ? 'No attendance has been recorded for this day yet.' : undefined}
                        />
                    </Box>
                </ContentCard>
            )}

            <ActivityEditModal show={editOpen} onClose={() => setEditOpen(false)} activity={activity} programs={programs} scheduleActivities={scheduleActivities} />
            <DeleteActivityModal activity={deleting} onClose={() => setDeleting(null)} />
            <PhotoModal photo={photo} onClose={() => setPhoto(null)} />
            <CheckInLocationModal record={located} day={located ? (days.find((day) => day.date === located.date) ?? days[0]) : null} onClose={() => setLocated(null)} />
            <Notice message={notice} onClose={() => setNotice(null)} />
        </>
    );
}
