import DirectionsButton from '@/Components/Buttons/DirectionsButton';
import { GeofencePreview } from '@/Components/Others/GeofenceMap';
import ContentCard from '@/Components/Others/ContentCard';
import { KioskPin } from '@/Components/Others/StandbyKiosks';
import StatusChip from '@/Components/Others/StatusChip';
import { KIOSK_STATUS } from '@/Components/Lists/KioskTable';
import Box from '@mui/material/Box';
import Tab from '@mui/material/Tab';
import Tabs from '@mui/material/Tabs';
import Typography from '@mui/material/Typography';
import { useState } from 'react';
import { currentDayIndex } from '@/utils/schedule';

/**
 * Where the activity is held and its check-in area on a map. Days held at different places: a tab per day,
 * opened at the day that applies now (today, else the first day). live: its organizer's kiosks (useKiosks), shown where they are on its days, at the place of
 * the day they are for; only organizers get their location.
 */
export default function GeofenceCard({ activity, live, sx }) {
    const days = activity.schedule ?? [];
    const separate = Boolean(activity.separate_locations) && days.length > 1;
    const [selected, setSelected] = useState(() => Math.max(0, currentDayIndex(days)));

    // the place shown: the chosen day's, or the activity's (the same for every day)
    const place = separate ? days[Math.min(selected, days.length - 1)] : activity;
    const hasPin = place?.latitude !== null && place?.latitude !== undefined && place?.longitude !== null && place?.longitude !== undefined;
    const radius = place?.geofence_radius ?? 100;
    const kiosks = (live?.kiosks ?? []).filter((kiosk) => kiosk.location && (!separate || place.slot === live.slot));

    return (
        <ContentCard sx={sx}>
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
                        <Tab key={day.slot} value={index} label={day.label} sx={{ textTransform: 'none', fontWeight: 600, minHeight: 40, minWidth: 0, px: 1.5 }} />
                    ))}
                </Tabs>
            )}

            {hasPin ? (
                <>
                    <Box sx={{ mb: 1.5 }}>
                        <Typography sx={{ fontWeight: 600 }}>{place.location || 'Location not named'}</Typography>
                        <Typography sx={{ color: 'text.secondary' }} variant="body2">
                            {separate && `${place.date_display} · `}Radius: <strong>{radius} meters</strong> · Kiosks: <strong>{place.kiosk_codes?.join(', ') || 'All'}</strong>
                        </Typography>
                    </Box>
                    <GeofencePreview
                        key={`${place.latitude},${place.longitude}`}
                        latitude={place.latitude}
                        longitude={place.longitude}
                        radius={radius}
                        kiosks={kiosks}
                        className="h-80 md:h-[460px]"
                    />
                    {kiosks.map((kiosk) => (
                        <Box key={kiosk.id} sx={{ mt: 1.5, display: 'flex', alignItems: 'center', gap: 1, flexWrap: 'wrap' }}>
                            <KioskPin color={kiosk.color} />
                            <Typography variant="body2" sx={{ fontWeight: 600 }}>
                                {kiosk.code}
                            </Typography>
                            <StatusChip status={kiosk.status} {...KIOSK_STATUS[kiosk.status]} />
                            <Typography variant="caption" sx={{ color: 'text.secondary' }}>
                                Located {kiosk.location.updated}
                                {kiosk.location.accuracy ? ` · ±${Math.round(kiosk.location.accuracy)} m` : ''}
                            </Typography>
                        </Box>
                    ))}
                    <DirectionsButton destination={{ lat: place.latitude, lng: place.longitude }} sx={{ mt: 1.5 }} />
                </>
            ) : (
                <Typography sx={{ color: 'text.secondary' }}>No location has been set for this day.</Typography>
            )}
        </ContentCard>
    );
}
