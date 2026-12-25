import DirectionsButton from '@/Components/Buttons/DirectionsButton';
import Icon from '@/Components/Others/Icon';
import StandbyKiosks from '@/Components/Others/StandbyKiosks';
import StatusChip from '@/Components/Others/StatusChip';
import useStandbyKiosks from '@/Hooks/useStandbyKiosks';
import { distanceInMeters, formatDistance, geofenceStatus } from '@/utils/geo';
import { Link } from '@inertiajs/react';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import MenuItem from '@mui/material/MenuItem';
import Paper from '@mui/material/Paper';
import TextField from '@mui/material/TextField';
import Typography from '@mui/material/Typography';
import { lazy, Suspense, useCallback, useEffect, useMemo, useRef, useState } from 'react';

// Leaflet is only loaded when the card is shown.
const LiveLocationMap = lazy(() => import('@/Components/Others/GeofenceMap').then((module) => ({ default: module.LiveLocationMap })));

const hasSite = (activity) => activity.geofence_enabled && activity.latitude !== null && activity.longitude !== null;

const locationErrors = {
    1: 'Allow location access in your browser to see where you are.',
    2: 'Your location could not be determined.',
    3: 'Getting your location timed out. Try again.',
};

/**
 * Student home: live map of where the student is and where the chosen activity's site (geofence) is,
 * with the distance and whether they are inside the area. Without an activity site only the student's position is shown.
 */
export default function ActivityLocationCard({ activities, maxGpsAccuracy = 100, sx }) {
    const sites = useMemo(() => activities.filter(hasSite), [activities]);
    const [selectedId, setSelectedId] = useState(() => (sites.find((activity) => activity.status === 'active') ?? sites[0])?.id ?? null);
    const [me, setMe] = useState(null);
    const [error, setError] = useState(null);
    const watchId = useRef(null);

    const activity = sites.find((item) => item.id === selectedId) ?? sites[0];

    const { kiosks, timeOutAt } = useStandbyKiosks(activity?.id);

    const stopWatch = useCallback(() => {
        if (watchId.current !== null && navigator.geolocation) {
            navigator.geolocation.clearWatch(watchId.current);
            watchId.current = null;
        }
    }, []);

    const startWatch = useCallback(() => {
        stopWatch();
        if (!navigator.geolocation) {
            setError(locationErrors[2]);
            return;
        }
        setError(null);
        watchId.current = navigator.geolocation.watchPosition(
            (position) => {
                const { latitude, longitude, accuracy } = position.coords;
                setMe({ lat: latitude, lng: longitude, accuracy });
                setError(null);
            },
            (failure) => setError(locationErrors[failure.code] ?? locationErrors[2]),
            { enableHighAccuracy: true, maximumAge: 10000, timeout: 15000 },
        );
    }, [stopWatch]);

    useEffect(() => {
        startWatch();
        return stopWatch;
    }, [startWatch, stopWatch]);

    const site = activity ? { lat: Number(activity.latitude), lng: Number(activity.longitude) } : null;
    const radius = Number(activity?.geofence_radius ?? 100);
    const distance = me && site ? distanceInMeters(site.lat, site.lng, me.lat, me.lng) : null;
    const status = distance !== null ? geofenceStatus(distance, me.accuracy, radius, maxGpsAccuracy) : null;

    let detail;
    if (error) {
        detail = error;
    } else if (!me) {
        detail = 'Getting your location...';
    } else if (!site) {
        detail = `GPS accuracy ±${Math.round(me.accuracy)} m · No open activity has a location to compare with yet.`;
    } else {
        detail = `GPS accuracy ±${Math.round(me.accuracy)} m · Activity radius ${Math.round(radius)} m${activity.location ? ` · ${activity.location}` : ''}`;
    }

    return (
        <Paper sx={[{ overflow: 'hidden', boxShadow: 2, height: '100%' }, ...(Array.isArray(sx) ? sx : [sx])]}>
            <Box
                sx={{
                    px: 3,
                    py: 1.5,
                    minHeight: 60,
                    borderBottom: 1,
                    borderColor: 'divider',
                    display: 'flex',
                    alignItems: 'center',
                    justifyContent: 'space-between',
                    gap: 1.5,
                    flexWrap: 'wrap',
                }}
            >
                <Box sx={{ minWidth: 0 }}>
                    <Typography variant="h6" component="h2" sx={{ fontWeight: 600, fontSize: '1rem' }}>
                        Your Location
                    </Typography>
                    <Typography variant="caption" sx={{ color: 'text.secondary' }}>
                        {site ? 'Where you are compared with the activity site' : 'Where you are right now'}
                    </Typography>
                </Box>
                {sites.length > 1 && (
                    <TextField
                        select
                        size="small"
                        value={activity?.id ?? ''}
                        slotProps={{ select: { inputProps: { 'aria-label': 'Activity' } } }}
                        onChange={(event) => setSelectedId(event.target.value)}
                        sx={{ width: { xs: '100%', sm: 240 } }}
                    >
                        {sites.map((item) => (
                            <MenuItem key={item.id} value={item.id}>
                                {item.title}
                            </MenuItem>
                        ))}
                    </TextField>
                )}
            </Box>

            <Box sx={{ p: { xs: 2, md: 3 } }}>
                <Suspense fallback={<Box sx={{ height: { xs: 260, md: 320 }, borderRadius: '5px', bgcolor: 'action.hover' }} />}>
                    <LiveLocationMap
                        site={site}
                        radius={radius}
                        me={me}
                        siteLabel={activity?.location || activity?.title}
                        sitePhoto={activity?.venue_photo_url}
                        kiosks={kiosks}
                        className="h-[260px] md:h-[320px]"
                    />
                </Suspense>

                <Box sx={{ mt: 1.5, display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 1.5, flexWrap: 'wrap' }}>
                    <Box sx={{ minWidth: 0 }}>
                        <Box sx={{ display: 'flex', alignItems: 'center', gap: 1, flexWrap: 'wrap' }}>
                            <Typography sx={{ fontWeight: 700, fontSize: '1.125rem' }}>
                                {distance !== null ? formatDistance(distance) : me && !site ? 'Location found' : '--'}
                            </Typography>
                            {status && <StatusChip label={status.text} tone={{ ok: 'success', warning: 'warning', error: 'error' }[status.tone]} />}
                        </Box>
                        <Typography variant="body2" sx={{ color: error ? 'error.main' : 'text.secondary', mt: 0.25 }}>
                            {detail}
                        </Typography>
                        <StandbyKiosks kiosks={kiosks} timeOutAt={timeOutAt} />
                    </Box>
                    <Box sx={{ display: 'flex', gap: 1, flexWrap: 'wrap' }}>
                        {site && <DirectionsButton origin={me} destination={site} />}
                        <Button variant="outlined" size="small" onClick={startWatch} startIcon={<Icon name="refresh" className="h-4 w-4" />}>
                            Refresh
                        </Button>
                        {activity && (
                            <Button
                                variant="contained"
                                size="small"
                                component={Link}
                                href={route('student.activities.show', activity.id)}
                                endIcon={<Icon name="chevronRight" className="h-4 w-4" />}
                            >
                                Open
                            </Button>
                        )}
                    </Box>
                </Box>
            </Box>
        </Paper>
    );
}
