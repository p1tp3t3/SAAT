import DirectionsButton from '@/Components/Buttons/DirectionsButton';
import SectionCard from '@/Components/Cards/SectionCard';
import Icon from '@/Components/Others/Icon';
import StandbyKiosks from '@/Components/Others/StandbyKiosks';
import StatusChip from '@/Components/Others/StatusChip';
import useStandbyKiosks from '@/Hooks/useStandbyKiosks';
import Box from '@mui/material/Box';
import { Link } from '@inertiajs/react';
import Button from '@mui/material/Button';
import MuiLink from '@mui/material/Link';
import Typography from '@mui/material/Typography';
import { lazy, Suspense } from 'react';

const LiveLocationMap = lazy(() => import('@/Components/Others/GeofenceMap').then((module) => ({ default: module.LiveLocationMap })));

const toneColor = { ok: 'success', warning: 'warning', error: 'error' };

/**
 * "Check In" on the participant activity page: live map (you + the activity area) when the activity has a geofence,
 * and the distance. open: check-in is still possible (else the card says it is closed); onRetry: the Try Again
 * button after a QR check-in (without one, the card points to the Scanner), with the progress in `status`.
 * live: { me, distance, accuracy, text, tone, error }; onRefresh re-reads the location.
 */
export default function LocationCheckCard({ activity, geofenceEnabled, live, radius, onRefresh, open, onRetry, busy, buttonText, status }) {
    const { kiosks, timeOutAt } = useStandbyKiosks(geofenceEnabled && open ? activity.id : null);

    return (
        <SectionCard
            title="Check In"
            subtitle={geofenceEnabled ? 'You must be inside the activity area' : 'No location check for this activity'}
            action={
                geofenceEnabled && (
                    <Box sx={{ display: 'flex', gap: 1, flexWrap: 'wrap' }}>
                        <DirectionsButton origin={live.me} destination={{ lat: activity.latitude, lng: activity.longitude }} />
                        <Button variant="outlined" size="small" onClick={onRefresh} startIcon={<Icon name="refresh" className="h-4 w-4" />}>
                            Refresh
                        </Button>
                    </Box>
                )
            }
        >
            {geofenceEnabled && (
                <>
                    <Suspense fallback={<Box sx={{ height: 240, borderRadius: '5px', bgcolor: 'action.hover' }} />}>
                        <LiveLocationMap
                            site={{ lat: Number(activity.latitude), lng: Number(activity.longitude) }}
                            radius={radius}
                            me={live.me}
                            siteLabel={activity.location || activity.title}
                            sitePhoto={activity.venue_photo_url}
                            kiosks={kiosks}
                            className="h-[240px] md:h-[280px]"
                        />
                    </Suspense>
                    <Box sx={{ mt: 1.5, display: 'flex', alignItems: 'center', gap: 1, flexWrap: 'wrap' }}>
                        <Typography sx={{ fontWeight: 700, fontSize: '1.125rem' }}>{live.distance}</Typography>
                        {live.tone in toneColor && <StatusChip label={live.text} tone={toneColor[live.tone]} />}
                    </Box>
                    <Typography variant="body2" sx={{ color: live.error ? 'error.main' : 'text.secondary', mt: 0.25 }}>
                        {live.error ?? (live.me ? `GPS accuracy ${live.accuracy} · Activity radius ${Math.round(radius)} m` : live.text)}
                    </Typography>
                    <StandbyKiosks kiosks={kiosks} timeOutAt={timeOutAt} />
                </>
            )}

            {open ? (
                <>
                    {onRetry && !busy && (
                        <Button
                            fullWidth
                            size="large"
                            variant="contained"
                            onClick={onRetry}
                            startIcon={<Icon name="qr" className="h-5 w-5" />}
                            sx={{ mt: geofenceEnabled ? 2.5 : 0, py: 1.25 }}
                        >
                            {buttonText}
                        </Button>
                    )}
                    <Typography variant="body2" sx={{ color: 'text.secondary', mt: 1.5, textAlign: 'center' }}>
                        {status || (
                            <>
                                Scan the QR code shown at the venue on the{' '}
                                <MuiLink component={Link} href={route('participant.scanner')}>
                                    Scanner
                                </MuiLink>
                                , then take your attendance photo.
                            </>
                        )}
                    </Typography>
                </>
            ) : (
                <Box sx={{ mt: geofenceEnabled ? 2 : 0, display: 'flex', alignItems: 'center', gap: 1, color: 'text.secondary' }}>
                    <Icon name="info" className="h-5 w-5 shrink-0" />
                    <Typography variant="body2">Check-in is closed: this activity is {activity.status === 'cancelled' ? 'cancelled' : 'over'}.</Typography>
                </Box>
            )}
        </SectionCard>
    );
}
