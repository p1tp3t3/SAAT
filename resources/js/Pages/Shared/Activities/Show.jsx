import BackButton from '@/Components/Buttons/BackButton';
import GenerateReportButton from '@/Components/Buttons/GenerateReportButton';
import RichText from '@/Components/Others/RichText';
import PageMeta from '@/Components/Others/PageMeta';
import ActionButton from '@/Components/Buttons/ActionButton';
import GeofenceCard from '@/Components/Cards/GeofenceCard';
import useKiosks from '@/Hooks/useKiosks';
import ActivityScheduleTable from '@/Components/Lists/ActivityScheduleTable';
import AttendanceLogTable from '@/Components/Lists/AttendanceLogTable';
import { ActivityEditModal, DeleteScheduleModal } from '@/Components/Modals/ActivityModals';
import CheckInLocationModal from '@/Components/Modals/CheckInLocationModal';
import PhotoModal, { PhotoThumb } from '@/Components/Modals/PhotoModal';
import ContentCard from '@/Components/Others/ContentCard';
import FlashMessages from '@/Components/Others/FlashMessages';
import Icon from '@/Components/Others/Icon';
import Notice from '@/Components/Others/Notice';
import { KioskPin } from '@/Components/Others/StandbyKiosks';
import PageHeader from '@/Components/Others/PageHeader';
import StatusChip from '@/Components/Others/StatusChip';
import { targetLabel } from '@/utils/format';
import { currentDayIndex, datesOf, differs, scheduleCount, registrationText } from '@/utils/schedule';
import { usePage } from '@inertiajs/react';
import Alert from '@mui/material/Alert';
import Box from '@mui/material/Box';
import Divider from '@mui/material/Divider';
import Tab from '@mui/material/Tab';
import Tabs from '@mui/material/Tabs';
import Typography from '@mui/material/Typography';
import { attendanceService } from '@/Services/Attendance/AttendanceService';
import { useEffect, useRef, useState } from 'react';

export default function Show({ activity, attendanceLogs, programs, kiosks: kioskOptions, scheduleActivities }) {
    const { errors, auth } = usePage().props;
    const kiosks = useKiosks(activity.id);
    const [editOpen, setEditOpen] = useState(() => Object.keys(errors).length > 0);
    const [deleting, setDeleting] = useState(null);
    const [photo, setPhoto] = useState(null);
    // a log row whose check-in location is shown on the map
    const [located, setLocated] = useState(null);
    // the attendance log: for the one who created it (an administrator's: the activity organizers); null for the others, also administrators
    const seesAttendance = attendanceLogs !== null && attendanceLogs !== undefined;
    const [rows, setRows] = useState(attendanceLogs ?? []);
    const [count, setCount] = useState(activity.attendances_count);
    const [notice, setNotice] = useState(null);
    // the page's tabs: the activity itself, or its attendance log
    const [tab, setTab] = useState('overview');
    const knownIds = useRef(new Set((attendanceLogs ?? []).map((row) => String(row.id))));

    // an activity of several days or time slots: the log has a tab for each (the one that applies now, else the first)
    const days = activity.schedule ?? [];
    const multiDay = days.length > 1;
    const [selectedDay, setSelectedDay] = useState(() => days[Math.max(0, currentDayIndex(days))]?.slot ?? null);
    const dayRows = multiDay ? rows.filter((row) => row.slot === selectedDay) : rows;

    // the log's kiosk tabs: all, each kiosk it has attendance at, and the records not taken at one
    const [selectedKiosk, setSelectedKiosk] = useState('all');
    const kioskCodes = [...new Set(rows.map((row) => row.kiosk).filter(Boolean))].sort();
    const withoutKiosk = dayRows.filter((row) => !row.kiosk);
    const kioskTabs = kioskCodes.length
        ? [
              { value: 'all', label: 'All', rows: dayRows },
              ...kioskCodes.map((code) => ({
                  value: code,
                  label: code,
                  color: kiosks.kiosks?.find((kiosk) => kiosk.code === code)?.color,
                  rows: dayRows.filter((row) => row.kiosk === code),
              })),
              ...(withoutKiosk.length ? [{ value: 'none', label: 'No kiosk', rows: withoutKiosk }] : []),
          ]
        : [];
    const kioskTab = kioskTabs.find((item) => item.value === selectedKiosk) ?? kioskTabs[0];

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
        ['Activity No.', activity.activity_number ?? '—'],
        ['Schedule', activity.schedule_title],
        ['Schedule No.', activity.schedule_no],
        ['Activity Organizer', activity.organizer?.name ?? '—'],
        ['Date', datesOf(days).length > 1 ? `${activity.start_day} – ${activity.end_day} (${datesOf(days).length} days)` : (activity.start_day ?? 'Not set')],
        ['Time', multiDay ? differs(days) : [activity.start_time, activity.end_time].filter(Boolean).join(' – ') || 'Not set'],
        ['Registration', registrationText(activity)],
        ['Location', activity.separate_locations ? differs(days) : activity.location || 'Not specified'],
        ['Students', activity.separate_audiences ? differs(days) : targetLabel(activity)],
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
                        {activity.can_manage && !activity.archived && (
                            <>
                                <ActionButton icon={<Icon name="pencil" className="h-4 w-4" />} onClick={() => setEditOpen(true)}>
                                    Edit
                                </ActionButton>
                                {/* one with attendance records is kept (its activity can be archived) */}
                                {!activity.has_attendance && (
                                    <ActionButton icon={<Icon name="trash" className="h-4 w-4" />} onClick={() => setDeleting(activity)}>
                                        Delete
                                    </ActionButton>
                                )}
                            </>
                        )}
                        {/* analytics are the activity organizer's / program head's who run it, not the administrator's */}
                        {!auth.user.is_admin && (
                            <ActionButton icon={<Icon name="chart" className="h-4 w-4" />} href={route('admin.activities.analytics', activity.id)}>
                                Analytics
                            </ActionButton>
                        )}
                        {/* the activity's report, as a PDF (activity organizers and program heads) */}
                        {(auth.user.is_organizer || auth.user.is_program_head) && <GenerateReportButton href={route('reports.activity.pdf', activity.id)} />}
                        <BackButton href={route('admin.activities.series.show', activity.series_id)} />
                    </>
                }
            />

            {activity.archived && (
                <Alert severity="info" sx={{ mb: 3 }}>
                    This activity was archived on {activity.archived_at}. This schedule is hidden and takes no attendance; its records stay in the reports and history. Go back to
                    the activity to restore it.
                </Alert>
            )}

            <FlashMessages keys={['success']} />

            <Tabs
                value={tab}
                onChange={(_, value) => setTab(value)}
                variant="scrollable"
                scrollButtons="auto"
                aria-label="Activity sections"
                sx={{ mb: 3, borderBottom: 1, borderColor: 'divider' }}
            >
                <Tab value="overview" label="Overview" sx={{ textTransform: 'none', fontWeight: 600 }} />
                <Tab value="map" label="Map" sx={{ textTransform: 'none', fontWeight: 600 }} />
                {seesAttendance && <Tab value="attendance" label={`Attendance Log (${count ?? 0})`} sx={{ textTransform: 'none', fontWeight: 600 }} />}
            </Tabs>

            {tab === 'overview' && (
                <ContentCard subtitle={activity.countdown ?? undefined}>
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
                                Days · {scheduleCount(days)}
                            </Typography>
                            <Box sx={{ mt: 1, mx: -1 }}>
                                <ActivityScheduleTable list={days} showLocation={activity.separate_locations} showAudience={activity.separate_audiences} />
                            </Box>
                        </>
                    )}
                </ContentCard>
            )}

            {/* the check-in area, and where the kiosks are */}
            {tab === 'map' && <GeofenceCard activity={activity} live={kiosks} />}

            {/* Attendance Log tab (kept mounted, so the live log keeps updating while the other tab is open) */}
            {seesAttendance && (
                <ContentCard padding={false} hidden={tab !== 'attendance'} sx={{ '&[hidden]': { display: 'none' } }}>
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
                                    const total = rows.filter((row) => row.slot === day.slot).length;
                                    return (
                                        <Tab
                                            key={day.slot}
                                            value={day.slot}
                                            sx={{ textTransform: 'none', alignItems: 'flex-start', minHeight: 56 }}
                                            label={
                                                <Box sx={{ textAlign: 'left' }}>
                                                    <Typography sx={{ fontWeight: 600, fontSize: '0.875rem' }}>
                                                        {day.label} · {total} {total === 1 ? 'record' : 'records'}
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
                        {kioskTab && (
                            <Tabs
                                value={kioskTab.value}
                                onChange={(_, value) => setSelectedKiosk(value)}
                                variant="scrollable"
                                scrollButtons="auto"
                                aria-label="Attendance by kiosk"
                                sx={{ px: 1, mb: 1, borderBottom: 1, borderColor: 'divider' }}
                            >
                                {kioskTabs.map((item) => (
                                    <Tab
                                        key={item.value}
                                        value={item.value}
                                        icon={item.color ? <KioskPin color={item.color} /> : undefined}
                                        iconPosition="start"
                                        label={`${item.label} (${item.rows.length})`}
                                        sx={{ textTransform: 'none', fontWeight: 600, minHeight: 48 }}
                                    />
                                ))}
                            </Tabs>
                        )}
                        <AttendanceLogTable
                            key={`${selectedDay ?? 'all'}-${kioskTab?.value ?? 'all'}`}
                            list={kioskTab?.rows ?? dayRows}
                            geofenceEnabled={activity.geofence_enabled}
                            renderPhoto={photoCell}
                            onShowLocation={setLocated}
                            empty={
                                kioskTab && kioskTab.value !== 'all'
                                    ? 'No attendance has been recorded at this kiosk yet.'
                                    : multiDay
                                      ? 'No attendance has been recorded for this day yet.'
                                      : undefined
                            }
                        />
                    </Box>
                </ContentCard>
            )}

            <ActivityEditModal
                show={editOpen}
                onClose={() => setEditOpen(false)}
                activity={activity}
                programs={programs}
                kiosks={kioskOptions}
                scheduleActivities={scheduleActivities}
            />
            <DeleteScheduleModal activity={deleting} onClose={() => setDeleting(null)} />
            <PhotoModal photo={photo} onClose={() => setPhoto(null)} />
            <CheckInLocationModal record={located} day={located ? (days.find((day) => day.slot === located.slot) ?? days[0]) : null} onClose={() => setLocated(null)} />
            <Notice message={notice} onClose={() => setNotice(null)} />
        </>
    );
}
