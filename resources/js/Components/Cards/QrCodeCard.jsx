import { useState } from 'react';
import { currentDayIndex, datesOf } from '@/utils/schedule';
import QrCodeDialog from '@/Components/Modals/QrCodeDialog';
import QrCode, { attendanceQrValue, downloadQrPng } from '@/Components/Others/QrCode';
import Icon from '@/Components/Others/Icon';
import ContentCard from '@/Components/Others/ContentCard';
import { Link, usePage } from '@inertiajs/react';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import Stack from '@mui/material/Stack';
import Tab from '@mui/material/Tab';
import Tabs from '@mui/material/Tabs';
import Typography from '@mui/material/Typography';

/**
 * An activity's attendance QR codes: each day has its own (a day's QR only checks students in on that day), with
 * a tab per day (or time slot of a day) when there are several, opened at the one that applies now (else the first). Shown larger on a screen
 * or downloaded to print, or on the attendance kiosk (a full screen for a display at the venue, in a new tab);
 * students scan it with their phones. Also the activity's analytics.
 */
export default function QrCodeCard({ activity }) {
    const isAdmin = Boolean(usePage().props.auth?.user?.is_admin);
    const days = activity.schedule ?? [];
    const multiDay = days.length > 1;
    const severalSlots = datesOf(days).length < days.length;
    const [selected, setSelected] = useState(() => Math.max(0, currentDayIndex(days)));
    const day = days[Math.min(selected, days.length - 1)] ?? null;

    const qrValue = attendanceQrValue(activity, day?.qr_code ?? activity.qr_code);
    // the day under the code in the downloaded PNG
    const caption = multiDay && day ? `${day.label} · ${day.date_display} · Scan to check in` : undefined;
    const [enlarged, setEnlarged] = useState(false);

    return (
        <ContentCard title={multiDay ? 'QR Codes' : 'QR Code'} sx={{ height: '100%' }}>
            {multiDay && (
                <Tabs
                    value={Math.min(selected, days.length - 1)}
                    onChange={(_, value) => setSelected(value)}
                    variant="scrollable"
                    scrollButtons="auto"
                    aria-label="Days"
                    sx={{ mb: 2, mt: -1, borderBottom: 1, borderColor: 'divider', minHeight: 40 }}
                >
                    {days.map((item, index) => (
                        <Tab key={item.slot} value={index} label={item.label} sx={{ textTransform: 'none', fontWeight: 600, minHeight: 40, minWidth: 0, px: 1.5 }} />
                    ))}
                </Tabs>
            )}
            <Box sx={{ display: 'flex', flexDirection: 'column', alignItems: 'center', textAlign: 'center', gap: 1.5 }}>
                {qrValue ? (
                    <Box sx={{ p: 1, borderRadius: 1, border: 1, borderColor: 'divider', bgcolor: 'common.white', flexShrink: 0 }}>
                        <QrCode value={qrValue} size={144} title={`QR code for ${activity.title}${multiDay ? `, ${day.label}` : ''}`} />
                    </Box>
                ) : (
                    <Box
                        sx={{
                            width: 128,
                            height: 128,
                            display: 'flex',
                            alignItems: 'center',
                            justifyContent: 'center',
                            borderRadius: 1,
                            border: 1,
                            borderStyle: 'dashed',
                            borderColor: 'divider',
                            color: 'text.secondary',
                            fontSize: '0.75rem',
                        }}
                    >
                        No QR code yet
                    </Box>
                )}
                <Box sx={{ minWidth: 0, display: 'flex', flexDirection: 'column', alignItems: 'center' }}>
                    {/* the code itself is not shown: only the QR image */}
                    {multiDay && day && (
                        <Typography sx={{ fontWeight: 600 }}>
                            {day.date_display}
                            {severalSlots && ` · ${day.start_display} – ${day.end_display}`}
                        </Typography>
                    )}
                    <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                        {qrValue
                            ? multiDay
                                ? `Students scan this code to check in ${severalSlots ? 'at this time slot' : 'on this day'} only.`
                                : 'Students scan this code to check in.'
                            : 'Generate a QR code for check-in.'}
                    </Typography>
                    {qrValue && (
                        <Stack direction="row" spacing={1} sx={{ mt: 0.5, flexWrap: 'wrap', justifyContent: 'center' }}>
                            <Button size="small" onClick={() => setEnlarged(true)} sx={{ px: 0, minWidth: 0 }}>
                                Open larger
                            </Button>
                            {/* a PNG to print or share: the activity's name above the code */}
                            <Button
                                size="small"
                                onClick={() =>
                                    downloadQrPng(qrValue, { title: activity.title, ...(caption ? { caption, filename: `${activity.title} QR code - ${day.label}` } : {}) })
                                }
                                startIcon={<Icon name="download" className="h-4 w-4" />}
                            >
                                Download
                            </Button>
                        </Stack>
                    )}
                </Box>
            </Box>

            {/* one main action; the rest are quieter */}
            <Stack spacing={1} sx={{ mt: 2.5 }}>
                {qrValue && (
                    <Button
                        variant={isAdmin ? 'contained' : 'outlined'}
                        fullWidth
                        component="a"
                        href={route('admin.activities.kiosk', activity.id)}
                        target="_blank"
                        rel="noopener"
                        startIcon={<Icon name="maximize" className="h-4 w-4" />}
                    >
                        Open Kiosk
                    </Button>
                )}
                {/* analytics are the activity organizer's / program head's who run it, not the administrator's */}
                {!isAdmin && (
                    <Button variant="contained" fullWidth component={Link} href={route('admin.activities.analytics', activity.id)}>
                        View Analytics
                    </Button>
                )}
            </Stack>
            <QrCodeDialog
                open={enlarged}
                onClose={() => setEnlarged(false)}
                value={qrValue}
                title={multiDay ? `${activity.title} · ${day.label}` : activity.title}
                caption={caption}
            />
        </ContentCard>
    );
}
