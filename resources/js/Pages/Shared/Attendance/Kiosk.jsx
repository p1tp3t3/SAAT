import KioskIdCard from '@/Components/Cards/KioskIdCard';
import FullscreenToggle from '@/Components/Others/FullscreenToggle';
import { useManilaClock } from '@/Components/Others/LiveClock';
import PhotoModal, { PhotoThumb } from '@/Components/Modals/PhotoModal';
import QrCode, { attendanceQrValue } from '@/Components/Others/QrCode';
import StatusChip from '@/Components/Others/StatusChip';
import ThemeToggle from '@/Components/Others/ThemeToggle';
import useConnection from '@/Hooks/useConnection';
import useKioskLocation from '@/Hooks/useKioskLocation';
import { attendanceService } from '@/Services/Attendance/AttendanceService';
import { currentDayIndex } from '@/utils/schedule';
import { playBeep } from '@/utils/sound';
import { Head, router } from '@inertiajs/react';
import Alert from '@mui/material/Alert';
import Avatar from '@mui/material/Avatar';
import Box from '@mui/material/Box';
import Chip from '@mui/material/Chip';
import CssBaseline from '@mui/material/CssBaseline';
import List from '@mui/material/List';
import ListItem from '@mui/material/ListItem';
import ListItemAvatar from '@mui/material/ListItemAvatar';
import ListItemText from '@mui/material/ListItemText';
import MenuItem from '@mui/material/MenuItem';
import Paper from '@mui/material/Paper';
import Stack from '@mui/material/Stack';
import ToggleButton from '@mui/material/ToggleButton';
import ToggleButtonGroup from '@mui/material/ToggleButtonGroup';
import Tab from '@mui/material/Tab';
import Tabs from '@mui/material/Tabs';
import TextField from '@mui/material/TextField';
import Typography from '@mui/material/Typography';
import { useEffect, useRef, useState } from 'react';

/** The connection, in the header (useConnection). */
const CONNECTION = {
    online: { label: 'Online', tone: 'success' },
    offline: { label: 'No internet connection', tone: 'error' },
    unreachable: { label: 'Server unreachable', tone: 'error' },
};

/** What changes on a check-in row (Time In, then Time Out). */
const signature = (row) => [row.check_in_time, row.check_out_time, row.status].join('|');

const localDate = (date = new Date()) => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;

const initials = (name = '') =>
    name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((word) => word[0].toUpperCase())
        .join('') || '?';

/** Shown when its organizer has no activity today or in the coming days. */
const NO_ACTIVITY = { id: null, title: 'No activity', schedule: [] };

/** What an activity takes now: 'Time In', 'Time Out', or null (between the two, not open yet, cancelled). */
function takesNow(activity, now) {
    const day = activity.schedule[currentDayIndex(activity.schedule, now)];
    if (!day || day.status === 'cancelled' || activity.archived || activity.status === 'cancelled' || now < new Date(day.opens_iso)) {
        return null;
    }
    if (now > new Date(day.end_iso)) {
        return 'Time Out';
    }
    return now <= new Date(day.time_in_closes_iso) ? 'Time In' : null;
}

/**
 * The activity to show: of today's, one that takes attendance now (Time In before Time Out), else the first that has not ended.
 * Several can be on at the same time, e.g. one for each year level: the QR code of any of them is for all.
 */
function currentActivity(todays, now) {
    const byStart = todays
        .map((activity) => ({ activity, takes: takesNow(activity, now), day: activity.schedule[currentDayIndex(activity.schedule, now)] }))
        .sort((a, b) => new Date(a.day.start_iso) - new Date(b.day.start_iso));
    const on =
        byStart.find((item) => item.takes === 'Time In') ??
        byStart.findLast((item) => item.takes === 'Time Out') ??
        byStart.find((item) => now <= new Date(item.day.end_iso)) ??
        byStart[0];
    return on?.activity;
}

/**
 * The attendance kiosk (KioskController, by its signed link: no sign-in needed): a full, always-light screen for a display at the venue. It shows
 * its organizer's activity that is on now (several today: a choice of them; its code is for all of them, as each student has their own), with the QR code of today's day of it, a clock and the day's latest check-ins (refreshed every 3 seconds; a new
 * Time In / Time Out beeps and is shown for a few seconds). A day with several time slots: the code of the one that
 * applies now, with buttons for the others (e.g. the morning's Time Out while the afternoon checks in). Students scan the code with their phones as usual;
 * one without internet enters their ID number here instead (KioskIdCard), also while the kiosk itself is offline.
 */
export default function Kiosk({ activities, kiosk, feedUrl, locationUrl, channel }) {
    const { connection, answered } = useConnection();
    const located = useKioskLocation(locationUrl, connection);
    const clock = useManilaClock();
    const [now, setNow] = useState(() => new Date());
    const [rows, setRows] = useState([]);
    const [latest, setLatest] = useState(null);
    const [photo, setPhoto] = useState(null);
    const known = useRef(null);
    // this kiosk's QR codes by slot, from the feed: a new one after each student who submits with it
    const [codes, setCodes] = useState(null);

    const today = localDate(now);
    const todays = activities.filter((item) => item.schedule.some((slot) => slot.date === today && slot.status !== 'cancelled'));
    const onNow = currentActivity(todays, now);
    // an activity chosen by hand stays until the next one is on
    const [picked, setPicked] = useState(null);
    // (none today: the next one, to say when it is)
    const activity = (picked?.during === onNow?.id && todays.find((item) => item.id === picked?.id)) || onNow || activities[0] || NO_ACTIVITY;
    const days = activity.schedule;
    const multiDay = days.length > 1;
    const slots = days.filter((item) => item.date === today);
    const current = days[currentDayIndex(days, now)] ?? null;
    // a time slot chosen by hand stays until the next one applies
    const [chosen, setChosen] = useState(null);
    const day = (chosen?.during === current?.slot && slots.find((item) => item.slot === chosen?.slot)) || current;
    const qrValue = day ? attendanceQrValue(activity, codes?.[activity.id]?.[day.slot] ?? day.qr_code ?? activity.qr_code) : null;
    // Time Out once the day's time is over (the server decides which one a scan records)
    const timeOut = day ? now > new Date(day.end_iso) : false;
    // the activities that take attendance now: this kiosk is for all of them, and the server finds each student's own
    const taking = todays.filter((item) => takesNow(item, now));
    const several = taking.length > 1;
    const modes = new Set(taking.map((item) => takesNow(item, now)));
    const scanLabel = several && modes.size > 1 ? 'Time In / Time Out' : timeOut ? 'Time Out' : 'Time In';
    // between the two: Time In has closed (15 minutes after the start), Time Out opens at the end
    const timeInClosed = day ? !timeOut && now > new Date(day.time_in_closes_iso) : false;
    // how students check in here: 'qr' or 'id'
    const [tab, setTab] = useState('qr');
    const nextDay = days.find((item) => item.date > today) ?? null;

    // the minute (for Time In / Time Out and the day), and the activities themselves every minute
    useEffect(() => {
        const tick = setInterval(() => setNow(new Date()), 15000);
        const reload = setInterval(() => router.reload({ only: ['activities'] }), 60000);
        return () => {
            clearInterval(tick);
            clearInterval(reload);
        };
    }, []);

    // the live feed: today's check-ins
    useEffect(() => {
        let latestTimer = null;

        const refresh = async () => {
            try {
                const data = await attendanceService.fetchKioskFeed(feedUrl);
                answered();
                const fresh = (data.attendances ?? []).filter((row) => row.date === localDate());
                setRows(fresh);
                setCodes(data.codes ?? null);

                const previous = known.current;
                known.current = new Map(fresh.map((row) => [String(row.id), signature(row)]));
                const changed = previous && fresh.find((row) => previous.get(String(row.id)) !== signature(row));
                if (changed) {
                    playBeep();
                    clearTimeout(latestTimer);
                    setLatest(changed);
                    latestTimer = setTimeout(() => setLatest(null), 4000);
                }
            } catch (error) {
                answered(error);
                // disconnected by an organizer: back to its start page (otherwise the QR code stays usable without the feed)
                if (error.status === 409) {
                    router.reload();
                }
            }
        };

        // refreshed as soon as a check-in is broadcast (Reverb); polled as a fallback (every 3 s without live updates)
        refresh();
        // its own public channel: works without signing in
        const stopListening = channel ? attendanceService.onKioskAttendance(channel, refresh) : null;
        const interval = setInterval(refresh, stopListening ? 30000 : 3000);
        // the network is back
        window.addEventListener('online', refresh);
        return () => {
            clearInterval(interval);
            window.removeEventListener('online', refresh);
            clearTimeout(latestTimer);
            stopListening?.();
        };
    }, [feedUrl, channel, answered]);

    // of all of today's activities, the latest first
    const list = [...rows].sort((a, b) => b.id - a.id);
    const titleOf = (row) => activities.find((item) => item.id === row.activity_id)?.title ?? '';

    // today's code stays after its time has ended: that is when students Time Out
    const closed = activity.archived || activity.status === 'cancelled' || day?.status === 'cancelled' || (activity.status === 'completed' && !day);

    const takesAttendance = Boolean(day) && !closed && !timeInClosed && now >= new Date(day.opens_iso);
    // when it does not now: from when it will
    const opensNext = !day || closed || takesAttendance ? null : timeInClosed ? `Time Out opens at ${day.end_display}.` : `Time In opens at ${day.opens_display}.`;

    const showsQr = Boolean(qrValue) && !closed && !timeInClosed;
    const byId = tab === 'id' && (takesAttendance || Boolean(opensNext));

    return (
        <>
            <CssBaseline />
            <Head title={`${activity.title} · ${kiosk}`} />
            {/* on a large screen everything fits in it: the panels are as high as it, and only the list scrolls */}
            <Box
                sx={{
                    minHeight: '100vh',
                    height: { md: '100vh' },
                    bgcolor: (theme) => (theme.palette.mode === 'dark' ? theme.palette.background.default : theme.palette.grey[100]),
                    p: { xs: 2, md: 3 },
                    display: 'flex',
                    flexDirection: 'column',
                    gap: { xs: 2, md: 3 },
                }}
            >
                {/* the activity, the mode and the time */}
                <Paper sx={{ px: { xs: 2, md: 3 }, py: 2, display: 'flex', alignItems: 'center', gap: 2, flexWrap: 'wrap' }}>
                    <Box sx={{ minWidth: 0, flex: { xs: '1 1 100%', md: 1 } }}>
                        <Typography variant="overline" sx={{ color: 'text.secondary', lineHeight: 1.6 }}>
                            SAAT · {kiosk}
                        </Typography>
                        {todays.length > 1 ? (
                            <TextField
                                select
                                size="small"
                                label="Activity"
                                value={activity.id}
                                onChange={(event) => setPicked({ id: event.target.value, during: onNow?.id })}
                                sx={{ mt: 1, display: 'flex', maxWidth: 480 }}
                            >
                                {todays.map((item) => (
                                    <MenuItem key={item.id} value={item.id} sx={{ fontWeight: 600 }}>
                                        {item.title} · {item.schedule.find((slot) => slot.date === today).start_display}
                                    </MenuItem>
                                ))}
                            </TextField>
                        ) : (
                            <Typography variant="h5" component="h1" sx={{ fontWeight: 700 }} noWrap>
                                {activity.title}
                            </Typography>
                        )}
                    </Box>
                    <Stack direction="row" spacing={1} sx={{ alignItems: 'center' }}>
                        {day && !closed && <Chip label={timeInClosed ? 'Time In closed' : scanLabel} color={timeInClosed ? 'default' : 'primary'} sx={{ fontWeight: 700 }} />}
                        {activity.status && <StatusChip status={activity.status} />}
                        <StatusChip status={connection} {...CONNECTION[connection]} />
                        {/* not on the maps: the browser has to be allowed to share its location */}
                        {!located && <StatusChip label="Location off" tone="warning" />}
                    </Stack>
                    <Typography sx={{ fontWeight: 700, fontSize: { xs: '1rem', md: '1.25rem' }, fontVariantNumeric: 'tabular-nums' }}>{clock}</Typography>
                    <Stack direction="row">
                        <ThemeToggle />
                        <FullscreenToggle />
                    </Stack>
                </Paper>

                <Box
                    sx={{
                        flex: 1,
                        minHeight: 0,
                        display: 'grid',
                        gap: { xs: 2, md: 3 },
                        gridTemplateColumns: { xs: '1fr', md: '5fr 7fr' },
                        gridTemplateRows: { md: 'minmax(0, 1fr)' },
                    }}
                >
                    {/* a tab each: the QR code, and the ID number for those who cannot scan it */}
                    <Paper
                        sx={{
                            p: { xs: 2.5, md: 3 },
                            display: 'flex',
                            flexDirection: 'column',
                            overflowY: { md: 'auto' },
                            textAlign: 'center',
                            borderTop: 4,
                            borderColor: 'primary.main',
                        }}
                    >
                        {(takesAttendance || opensNext) && (
                            <Tabs
                                value={tab}
                                onChange={(_, value) => setTab(value)}
                                variant="fullWidth"
                                aria-label="How to check in"
                                sx={{ mt: -1, mb: 2.5, flexShrink: 0, borderBottom: 1, borderColor: 'divider' }}
                            >
                                <Tab value="qr" label="Scan QR Code" sx={{ textTransform: 'none', fontWeight: 600, fontSize: '1rem' }} />
                                <Tab value="id" label="Enter ID Number" sx={{ textTransform: 'none', fontWeight: 600, fontSize: '1rem' }} />
                            </Tabs>
                        )}
                        <Box sx={{ my: 'auto', mx: 'auto', width: '100%', maxWidth: 520 }}>
                            <Typography variant="h5" sx={{ fontWeight: 700 }}>
                                {byId && !timeInClosed
                                    ? `${scanLabel} by ID Number`
                                    : closed || !qrValue
                                      ? 'Attendance'
                                      : timeInClosed
                                        ? 'Time In is closed'
                                        : `Scan to ${scanLabel}`}
                            </Typography>
                            <Typography variant="body2" sx={{ color: 'text.secondary', mt: 0.5 }}>
                                {multiDay && day ? `${day.label} · ${day.date_display} · ` : ''}
                                {day
                                    ? `${day.start_display} – ${day.end_display}`
                                    : `${activity.start_day ?? ''}${activity.end_day && activity.end_day !== activity.start_day ? ` – ${activity.end_day}` : ''}`}
                            </Typography>

                            {slots.length > 1 && !closed && (
                                <ToggleButtonGroup
                                    exclusive
                                    size="small"
                                    color="primary"
                                    value={day.slot}
                                    onChange={(_, slot) => slot && setChosen({ slot, during: current.slot })}
                                    aria-label="Time slot"
                                    sx={{ mt: 1.5, flexWrap: 'wrap', justifyContent: 'center' }}
                                >
                                    {slots.map((item) => (
                                        <ToggleButton key={item.slot} value={item.slot} sx={{ px: 2, textTransform: 'none', fontWeight: 600 }}>
                                            {item.label}
                                        </ToggleButton>
                                    ))}
                                </ToggleButtonGroup>
                            )}

                            {!byId && (
                                <Box
                                    sx={{
                                        mt: 2.5,
                                        mx: 'auto',
                                        width: '100%',
                                        display: 'grid',
                                        placeItems: 'center',
                                        ...(showsQr && {
                                            maxWidth: { xs: 380, md: `clamp(220px, calc(100vh - ${430 + (modes.has('Time Out') ? 70 : 0) + (several ? 110 : 0)}px), 520px)` },
                                            aspectRatio: '1 / 1',
                                        }),
                                    }}
                                >
                                    {closed ? (
                                        <Alert severity="info" sx={{ textAlign: 'left' }}>
                                            This activity is {activity.archived ? 'archived' : day?.status === 'cancelled' ? 'cancelled' : activity.status}: it no longer takes
                                            attendance.
                                        </Alert>
                                    ) : timeInClosed ? (
                                        <Alert severity="info" sx={{ textAlign: 'left' }}>
                                            Time In closed at {day.time_in_closes_display}. Students who timed in at this kiosk can scan the code here for their Time Out from{' '}
                                            {day.end_display}.
                                        </Alert>
                                    ) : qrValue ? (
                                        <Box sx={{ width: '100%', height: '100%', p: 1.5, bgcolor: 'common.white', border: 1, borderColor: 'divider', borderRadius: '5px' }}>
                                            <QrCode value={qrValue} size="100%" title={`Attendance QR code for ${activity.title}`} sx={{ height: '100%' }} />
                                        </Box>
                                    ) : day ? (
                                        <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                                            No QR code yet.
                                        </Typography>
                                    ) : (
                                        <Alert severity="info" sx={{ textAlign: 'left' }}>
                                            No attendance today.
                                            {nextDay ? ` The next day is ${nextDay.date_display}, ${nextDay.start_display}: its QR code shows here that day.` : ''}
                                        </Alert>
                                    )}
                                </Box>
                            )}

                            {several && (showsQr || byId) && (
                                <Alert severity="info" sx={{ mt: 2, textAlign: 'left' }}>
                                    For: <strong>{taking.map((item) => item.title).join(', ')}</strong>. SAAT finds yours by your program and year level.
                                </Alert>
                            )}
                            {modes.has('Time Out') && !closed && (showsQr || byId) && (
                                <Alert severity="info" sx={{ mt: 2, textAlign: 'left' }}>
                                    Time Out here only if you timed in at this kiosk.
                                </Alert>
                            )}
                            {showsQr && !byId && (
                                <Typography variant="body2" sx={{ color: 'text.secondary', mt: 2.5 }}>
                                    Open SAAT on your phone, go to the Scanner and scan this code.
                                </Typography>
                            )}
                            {/* always there: it sends what is saved on this device */}
                            <KioskIdCard
                                activity={activity}
                                day={day}
                                shown={byId}
                                opensNext={opensNext}
                                scanLabel={scanLabel}
                                several={several}
                                connection={connection}
                                onDone={() => setTab('qr')}
                            />
                        </Box>
                    </Paper>

                    {/* today's check-ins */}
                    <Paper sx={{ p: { xs: 2, md: 3 }, display: 'flex', flexDirection: 'column', minHeight: 0 }}>
                        <Box sx={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 1, mb: 2 }}>
                            <Box>
                                <Typography variant="h6" sx={{ fontWeight: 700 }}>
                                    Recent Attendance
                                </Typography>
                                <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                                    Today · {list.length} {list.length === 1 ? 'record' : 'records'} · updates live
                                </Typography>
                            </Box>
                            {connection === 'online' && <StatusChip label="Live" tone="success" />}
                        </Box>

                        {latest && (
                            <Alert severity="success" sx={{ mb: 2, fontWeight: 600 }} role="status">
                                {latest.name} · {latest.check_out_time !== '—' ? `Time Out ${latest.check_out_time}` : `Time In ${latest.check_in_time}`}
                            </Alert>
                        )}

                        {list.length === 0 ? (
                            <Typography variant="body2" sx={{ color: 'text.secondary', py: 4, my: 'auto', textAlign: 'center' }}>
                                No attendance yet today. Check-ins appear here as they happen.
                            </Typography>
                        ) : (
                            <List disablePadding sx={{ flex: 1, minHeight: 0, overflowY: { md: 'auto' } }}>
                                {list.map((row, index) => (
                                    <ListItem key={row.id} disableGutters sx={{ py: 1.25, gap: 1.5, borderTop: index ? 1 : 0, borderColor: 'divider' }}>
                                        <ListItemAvatar sx={{ minWidth: 0 }}>
                                            {row.photo_url ? (
                                                <PhotoThumb
                                                    url={row.photo_url}
                                                    alt={`Photo of ${row.name}`}
                                                    onOpen={() =>
                                                        setPhoto({
                                                            url: row.photo_url,
                                                            participant: row.name,
                                                            activity: titleOf(row),
                                                            capture: 'Time In',
                                                            time: row.check_in_full,
                                                        })
                                                    }
                                                />
                                            ) : (
                                                <Avatar sx={{ width: 48, height: 48, bgcolor: 'primary.main', fontWeight: 700 }}>{initials(row.name)}</Avatar>
                                            )}
                                        </ListItemAvatar>
                                        <ListItemText
                                            primary={row.name}
                                            secondary={[
                                                todays.length > 1 && titleOf(row),
                                                `Time In ${row.check_in_time}`,
                                                row.check_out_time !== '—' && `Time Out ${row.check_out_time}`,
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')}
                                            slotProps={{ primary: { sx: { fontWeight: 600 }, noWrap: true } }}
                                            sx={{ minWidth: 0 }}
                                        />
                                        <Box sx={{ textAlign: 'right', flexShrink: 0 }}>
                                            <StatusChip status={row.status} />
                                            {row.distance !== '—' && (
                                                <Typography variant="caption" component="div" sx={{ color: 'text.secondary', mt: 0.5 }}>
                                                    {row.distance}
                                                </Typography>
                                            )}
                                        </Box>
                                    </ListItem>
                                ))}
                            </List>
                        )}
                    </Paper>
                </Box>
            </Box>

            <PhotoModal photo={photo} onClose={() => setPhoto(null)} />
        </>
    );
}
