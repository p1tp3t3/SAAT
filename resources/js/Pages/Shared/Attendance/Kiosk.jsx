import FullscreenToggle from '@/Components/Others/FullscreenToggle';
import LightTheme from '@/Components/Others/LightTheme';
import { useManilaClock } from '@/Components/Others/LiveClock';
import PhotoModal, { PhotoThumb } from '@/Components/Modals/PhotoModal';
import QrCode, { attendanceQrValue } from '@/Components/Others/QrCode';
import StatusChip from '@/Components/Others/StatusChip';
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
import Paper from '@mui/material/Paper';
import Stack from '@mui/material/Stack';
import ToggleButton from '@mui/material/ToggleButton';
import ToggleButtonGroup from '@mui/material/ToggleButtonGroup';
import Typography from '@mui/material/Typography';
import { useEffect, useRef, useState } from 'react';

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

/**
 * The attendance kiosk (KioskController, by its signed link: no sign-in needed): a full, always-light screen for a display at the venue, with the
 * QR code of today's day of the activity, a clock and the day's latest check-ins (refreshed every 3 seconds; a new
 * Time In / Time Out beeps and is shown for a few seconds). A day with several time slots: the code of the one that
 * applies now, with buttons for the others (e.g. the morning's Time Out while the afternoon checks in). Students scan the code with their phones as usual.
 */
export default function Kiosk({ activity, feedUrl, channel }) {
    const clock = useManilaClock();
    const [now, setNow] = useState(() => new Date());
    const [rows, setRows] = useState([]);
    const [latest, setLatest] = useState(null);
    const [photo, setPhoto] = useState(null);
    const known = useRef(null);

    const today = localDate(now);
    const days = activity.schedule ?? [];
    const multiDay = days.length > 1;
    const todays = days.filter((item) => item.date === today);
    const current = days[currentDayIndex(days, now)] ?? null;
    // a time slot chosen by hand stays until the next one applies
    const [chosen, setChosen] = useState(null);
    const day = (chosen?.during === current?.slot && todays.find((item) => item.slot === chosen?.slot)) || current;
    const qrValue = day ? attendanceQrValue(activity, day.qr_code ?? activity.qr_code) : null;
    // Time Out once the day's time is over (the server decides which one a scan records)
    const timeOut = day ? now > new Date(day.end_iso) : false;
    const scanLabel = timeOut ? 'Time Out' : 'Time In';
    // between the two: Time In has closed (15 minutes after the start), Time Out opens at the end
    const timeInClosed = day ? !timeOut && now > new Date(day.time_in_closes_iso) : false;
    const nextDay = days.find((item) => item.date > today) ?? null;

    // the minute (for Time In / Time Out and the day), and the activity itself (its status and codes) every minute
    useEffect(() => {
        const tick = setInterval(() => setNow(new Date()), 15000);
        const reload = setInterval(() => router.reload({ only: ['activity'] }), 60000);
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
                const list = (data.attendances ?? []).filter((row) => row.date === localDate());
                setRows(list);

                const previous = known.current;
                known.current = new Map(list.map((row) => [String(row.id), signature(row)]));
                const changed = previous && list.find((row) => previous.get(String(row.id)) !== signature(row));
                if (changed) {
                    playBeep();
                    clearTimeout(latestTimer);
                    setLatest(changed);
                    latestTimer = setTimeout(() => setLatest(null), 4000);
                }
            } catch {
                // the QR code stays usable when the feed is unavailable
            }
        };

        // refreshed as soon as a check-in is broadcast (Reverb); polled as a fallback (every 3 s without live updates)
        refresh();
        // its own public channel: works without signing in
        const stopListening = channel ? attendanceService.onKioskAttendance(channel, refresh) : null;
        const interval = setInterval(refresh, stopListening ? 30000 : 3000);
        return () => {
            clearInterval(interval);
            clearTimeout(latestTimer);
            stopListening?.();
        };
    }, [activity.id, feedUrl, channel]);

    // today's code stays after its time has ended: that is when students Time Out
    const closed = activity.archived || activity.status === 'cancelled' || day?.status === 'cancelled' || (activity.status === 'completed' && !day);

    return (
        <LightTheme>
            <CssBaseline />
            <Head title={`${activity.title} · Kiosk`} />
            <Box sx={{ minHeight: '100vh', bgcolor: 'grey.100', p: { xs: 2, md: 3 }, display: 'flex', flexDirection: 'column', gap: { xs: 2, md: 3 } }}>
                {/* the activity, the mode and the time */}
                <Paper sx={{ px: { xs: 2, md: 3 }, py: 2, display: 'flex', alignItems: 'center', gap: 2, flexWrap: 'wrap' }}>
                    <Box sx={{ minWidth: 0, flex: 1 }}>
                        <Typography variant="overline" sx={{ color: 'text.secondary', lineHeight: 1.6 }}>
                            SAAT · Attendance Kiosk
                        </Typography>
                        <Typography variant="h5" component="h1" sx={{ fontWeight: 700 }} noWrap>
                            {activity.title}
                        </Typography>
                    </Box>
                    <Stack direction="row" spacing={1} sx={{ alignItems: 'center' }}>
                        {day && !closed && <Chip label={timeInClosed ? 'Time In closed' : scanLabel} color={timeInClosed ? 'default' : 'primary'} sx={{ fontWeight: 700 }} />}
                        <StatusChip status={activity.status} />
                    </Stack>
                    <Typography sx={{ fontWeight: 700, fontSize: { xs: '1rem', md: '1.25rem' }, fontVariantNumeric: 'tabular-nums' }}>{clock}</Typography>
                    <FullscreenToggle />
                </Paper>

                <Box sx={{ flex: 1, display: 'grid', gap: { xs: 2, md: 3 }, gridTemplateColumns: { xs: '1fr', md: '5fr 7fr' }, alignItems: 'start' }}>
                    {/* the QR code */}
                    <Paper sx={{ p: { xs: 2.5, md: 3 }, textAlign: 'center', borderTop: 4, borderColor: 'primary.main' }}>
                        <Typography variant="h5" sx={{ fontWeight: 700 }}>
                            {closed || !qrValue ? 'Attendance' : timeInClosed ? 'Time In is closed' : `Scan to ${scanLabel}`}
                        </Typography>
                        <Typography variant="body2" sx={{ color: 'text.secondary', mt: 0.5 }}>
                            {multiDay && day ? `${day.label} · ${day.date_display} · ` : ''}
                            {day
                                ? `${day.start_display} – ${day.end_display}`
                                : `${activity.start_day ?? ''}${activity.end_day && activity.end_day !== activity.start_day ? ` – ${activity.end_day}` : ''}`}
                        </Typography>

                        {todays.length > 1 && !closed && (
                            <ToggleButtonGroup
                                exclusive
                                size="small"
                                color="primary"
                                value={day.slot}
                                onChange={(_, slot) => slot && setChosen({ slot, during: current.slot })}
                                aria-label="Time slot"
                                sx={{ mt: 1.5, flexWrap: 'wrap', justifyContent: 'center' }}
                            >
                                {todays.map((item) => (
                                    <ToggleButton key={item.slot} value={item.slot} sx={{ px: 2, textTransform: 'none', fontWeight: 600 }}>
                                        {item.label}
                                    </ToggleButton>
                                ))}
                            </ToggleButtonGroup>
                        )}

                        <Box sx={{ mt: 2.5, mx: 'auto', width: '100%', maxWidth: 380, aspectRatio: '1 / 1', display: 'grid', placeItems: 'center' }}>
                            {closed ? (
                                <Alert severity="info" sx={{ textAlign: 'left' }}>
                                    This activity is {activity.archived ? 'archived' : day?.status === 'cancelled' ? 'cancelled' : activity.status}: it no longer takes attendance.
                                </Alert>
                            ) : timeInClosed ? (
                                <Alert severity="info" sx={{ textAlign: 'left' }}>
                                    Time In closed at {day.time_in_closes_display}. Students who timed in can scan the code here for their Time Out from {day.end_display}.
                                </Alert>
                            ) : qrValue ? (
                                <Box sx={{ width: '100%', height: '100%', p: 1.5, bgcolor: 'common.white', border: 1, borderColor: 'divider', borderRadius: '5px' }}>
                                    <QrCode value={qrValue} size="100%" title={`Attendance QR code for ${activity.title}`} sx={{ height: '100%' }} />
                                </Box>
                            ) : day ? (
                                <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                                    No QR code yet. Generate one from the activity page.
                                </Typography>
                            ) : (
                                <Alert severity="info" sx={{ textAlign: 'left' }}>
                                    No attendance today.
                                    {nextDay ? ` The next day is ${nextDay.date_display}, ${nextDay.start_display}: its QR code shows here that day.` : ''}
                                </Alert>
                            )}
                        </Box>

                        {!timeInClosed && (
                            <Typography variant="body2" sx={{ color: 'text.secondary', mt: 2.5 }}>
                                Open SAAT on your phone, go to the Scanner and scan this code.
                            </Typography>
                        )}
                    </Paper>

                    {/* today's check-ins */}
                    <Paper sx={{ p: { xs: 2, md: 3 } }}>
                        <Box sx={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 1, mb: 2 }}>
                            <Box>
                                <Typography variant="h6" sx={{ fontWeight: 700 }}>
                                    Recent Attendance
                                </Typography>
                                <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                                    Today · {rows.length} {rows.length === 1 ? 'record' : 'records'} · updates live
                                </Typography>
                            </Box>
                            <StatusChip label="Live" tone="success" />
                        </Box>

                        {latest && (
                            <Alert severity="success" sx={{ mb: 2, fontWeight: 600 }} role="status">
                                {latest.name} · {latest.check_out_time !== '—' ? `Time Out ${latest.check_out_time}` : `Time In ${latest.check_in_time}`}
                            </Alert>
                        )}

                        {rows.length === 0 ? (
                            <Typography variant="body2" sx={{ color: 'text.secondary', py: 4, textAlign: 'center' }}>
                                No attendance yet today. Check-ins appear here as they happen.
                            </Typography>
                        ) : (
                            <List disablePadding>
                                {rows.map((row, index) => (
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
                                                            activity: activity.title,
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
                                            secondary={
                                                row.check_out_time !== '—' ? `Time In ${row.check_in_time} · Time Out ${row.check_out_time}` : `Time In ${row.check_in_time}`
                                            }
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
        </LightTheme>
    );
}
