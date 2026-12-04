import DirectionsButton from '@/Components/Buttons/DirectionsButton';
import { GeofencePreview } from '@/Components/Others/GeofenceMap';
import ContentCard from '@/Components/Others/ContentCard';
import Box from '@mui/material/Box';
import Tab from '@mui/material/Tab';
import Tabs from '@mui/material/Tabs';
import Typography from '@mui/material/Typography';
import { useState } from 'react';

/**
 * Where the activity is held and its check-in area on a map. Days held at different places: a tab per day,
 * opened at the day that applies now (today, else the first day).
 */
export default function GeofenceCard({ activity, sx }) {
    const days = activity.schedule ?? [];
    const separate = Boolean(activity.separate_locations) && days.length > 1;
    const today = new Date().toDateString();
    const [selected, setSelected] = useState(() =>
        Math.max(
            0,
            days.findIndex((day) => new Date(day.start_iso).toDateString() === today),
        ),
    );

    // the place shown: the chosen day's, or the activity's (the same for every day)
    const place = separate ? days[Math.min(selected, days.length - 1)] : activity;
    const hasPin = place?.latitude !== null && place?.latitude !== undefined && place?.longitude !== null && place?.longitude !== undefined;
    const radius = place?.geofence_radius ?? 100;

    return (
        <ContentCard title="Check-in Area" sx={sx}>
            {separate && (
                <Tabs
                    value={Math.min(selected, days.length - 1)}
                    onChange={(_, value) => setSelected(value)}
                    variant="scrollable"
                    scrollButtons="auto"
                    aria-label="Days"
                    sx={{ mb: 1.5, mt: -1, borderBottom: 1, borderColor: 'divider', minHeight: 40 }}
                >
                    {days.map((day, index) => (
                        <Tab key={day.date} value={index} label={`Day ${day.day}`} sx={{ textTransform: 'none', fontWeight: 600, minHeight: 40, minWidth: 0, px: 1.5 }} />
                    ))}
                </Tabs>
            )}

            {hasPin ? (
                <>
                    <Box sx={{ mb: 1.5 }}>
                        <Typography sx={{ fontWeight: 600 }}>{place.location || 'Location not named'}</Typography>
                        <Typography sx={{ color: 'text.secondary' }} variant="body2">
                            {separate && `${place.date_display} · `}Radius: <strong>{radius} meters</strong>
                        </Typography>
                    </Box>
                    <GeofencePreview key={`${place.latitude},${place.longitude}`} latitude={place.latitude} longitude={place.longitude} radius={radius} />
                    <DirectionsButton destination={{ lat: place.latitude, lng: place.longitude }} fullWidth sx={{ mt: 1.5 }} />
                </>
            ) : (
                <Typography sx={{ color: 'text.secondary' }}>No location has been set for this day.</Typography>
            )}
        </ContentCard>
    );
}
