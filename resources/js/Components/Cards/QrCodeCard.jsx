import { useState } from 'react';
import { currentDayIndex, datesOf } from '@/utils/schedule';
import useKiosks from '@/Hooks/useKiosks';
import KiosksModal from '@/Components/Modals/KiosksModal';
import QrCodeDialog from '@/Components/Modals/QrCodeDialog';
import QrCode, { attendanceQrValue, downloadQrPng } from '@/Components/Others/QrCode';
import Icon from '@/Components/Others/Icon';
import ContentCard from '@/Components/Others/ContentCard';
import { Link, usePage } from '@inertiajs/react';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import Stack from '@mui/material/Stack';
import Skeleton from '@mui/material/Skeleton';
import Tab from '@mui/material/Tab';
import Tabs from '@mui/material/Tabs';
import Typography from '@mui/material/Typography';

/**
 * An activity's attendance QR codes. With kiosks (KiosksModal): a tab per kiosk, each with its own code for the day that applies now
 * (else the first), live as it changes after each student who submits. Without: the days' own codes (a day's QR only checks students
 * in on that day), a tab per day or time slot, shown larger on a screen or downloaded to print. Also the activity's analytics.
 */
export default function QrCodeCard({ activity }) {
    const isAdmin = Boolean(usePage().props.auth?.user?.is_admin);
    const days = activity.schedule ?? [];
    const multiDay = days.length > 1;
    const severalSlots = datesOf(days).length < days.length;
    const { kiosks, over, slot, refresh } = useKiosks(activity.id);
    const byKiosk = Boolean(kiosks?.length);
    const [kioskId, setKioskId] = useState(null);
    const kiosk = byKiosk ? (kiosks.find((item) => item.id === kioskId) ?? kiosks[0]) : null;
    const [selected, setSelected] = useState(() => Math.max(0, currentDayIndex(days)));
    const day = (byKiosk && days.find((item) => item.slot === slot)) || (days[Math.min(selected, days.length - 1)] ?? null);

    const qrValue = kiosk ? kiosk.qr_code && attendanceQrValue(activity, kiosk.qr_code) : attendanceQrValue(activity, day?.qr_code ?? activity.qr_code);
    // the day under the code in the downloaded PNG
    const caption = multiDay && day ? `${day.label} · ${day.date_display} · Scan to check in` : undefined;
    const [enlarged, setEnlarged] = useState(false);
    const [kiosksOpen, setKiosksOpen] = useState(false);

    return (
        <ContentCard title={multiDay || kiosks?.length > 1 ? 'QR Codes' : 'QR Code'} sx={{ height: '100%' }}>
            {byKiosk && (
                <Tabs
                    value={kiosk.id}
                    onChange={(_, value) => setKioskId(value)}
                    variant="scrollable"
                    scrollButtons="auto"
                    aria-label="Kiosks"
                    sx={{ mb: 2, mt: -1, borderBottom: 1, borderColor: 'divider', minHeight: 40 }}
                >
                    {kiosks.map((item) => (
                        <Tab key={item.id} value={item.id} label={item.name} sx={{ textTransform: 'none', fontWeight: 600, minHeight: 40, minWidth: 0, px: 1.5 }} />
                    ))}
                </Tabs>
            )}
            {kiosks?.length === 0 && multiDay && (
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
                {!kiosks ? (
                    <Skeleton variant="rounded" width={162} height={162} />
                ) : qrValue ? (
                    <Box sx={{ p: 1, borderRadius: 1, border: 1, borderColor: 'divider', bgcolor: 'common.white', flexShrink: 0 }}>
                        <QrCode value={qrValue} size={144} title={`QR code for ${activity.title}${kiosk ? `, ${kiosk.name}` : ''}${multiDay ? `, ${day.label}` : ''}`} />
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
                        {kiosk ? 'Closed' : 'No QR code yet'}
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
                            : kiosk
                              ? 'This kiosk is closed.'
                              : 'Generate a QR code for check-in.'}
                    </Typography>
                    {qrValue && (
                        <Stack direction="row" spacing={1} sx={{ mt: 0.5, flexWrap: 'wrap', justifyContent: 'center' }}>
                            <Button size="small" onClick={() => setEnlarged(true)} sx={{ px: 0, minWidth: 0 }}>
                                Open larger
                            </Button>
                            {/* a PNG to print or share: the activity's name above the code (not a kiosk's, which changes) */}
                            {!kiosk && (
                                <Button
                                    size="small"
                                    onClick={() =>
                                        downloadQrPng(qrValue, { title: activity.title, ...(caption ? { caption, filename: `${activity.title} QR code - ${day.label}` } : {}) })
                                    }
                                    startIcon={<Icon name="download" className="h-4 w-4" />}
                                >
                                    Download
                                </Button>
                            )}
                        </Stack>
                    )}
                </Box>
            </Box>

            {/* one main action; the rest are quieter */}
            <Stack spacing={1} sx={{ mt: 2.5 }}>
                {(qrValue || byKiosk) && (
                    <Button variant={isAdmin ? 'contained' : 'outlined'} fullWidth onClick={() => setKiosksOpen(true)} startIcon={<Icon name="maximize" className="h-4 w-4" />}>
                        Kiosks
                    </Button>
                )}
                {/* analytics are the activity organizer's / program head's who run it, not the administrator's */}
                {!isAdmin && (
                    <Button variant="contained" fullWidth component={Link} href={route('admin.activities.analytics', activity.id)}>
                        View Analytics
                    </Button>
                )}
            </Stack>
            <KiosksModal activity={activity} kiosks={kiosks} over={over} refresh={refresh} open={kiosksOpen} onClose={() => setKiosksOpen(false)} />
            <QrCodeDialog
                open={enlarged && Boolean(qrValue)}
                onClose={() => setEnlarged(false)}
                value={qrValue}
                title={[activity.title, kiosk?.name, multiDay && day?.label].filter(Boolean).join(' · ')}
                caption={caption}
            />
        </ContentCard>
    );
}
