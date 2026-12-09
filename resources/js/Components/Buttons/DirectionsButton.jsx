import AnchorMenu from '@/Components/Modals/AnchorMenu';
import Button from '@mui/material/Button';
import { ChevronDown, Navigation } from 'lucide-react';

/** How to get there (Google Maps' travelmode values). */
const MODES = [
    { mode: 'walking', label: 'Walking' },
    { mode: 'driving', label: 'Driving' },
    { mode: 'transit', label: 'Commute (public transport)' },
    { mode: 'bicycling', label: 'Bicycling' },
];

const point = (place) => (place && Number.isFinite(Number(place.lat)) && Number.isFinite(Number(place.lng)) ? `${Number(place.lat)},${Number(place.lng)}` : null);

/**
 * Google Maps directions:
 * https://www.google.com/maps/dir/?api=1&origin=ORIGIN&destination=DESTINATION&travelmode=MODE
 * Without an origin, Google Maps starts from the device's current location.
 */
export function directionsUrl({ origin, destination, mode = 'walking' }) {
    const params = new URLSearchParams({ api: '1' });
    const from = point(origin);
    if (from) params.set('origin', from);
    params.set('destination', point(destination));
    params.set('travelmode', mode);

    return `https://www.google.com/maps/dir/?${params.toString()}`;
}

/**
 * "Directions" button: pick how to travel, then Google Maps opens in a new tab with the route
 * from `origin` ({ lat, lng }, optional: the participant's location) to `destination` ({ lat, lng }, the venue).
 */
export default function DirectionsButton({ origin, destination, size = 'small', variant = 'outlined', fullWidth, sx }) {
    if (!point(destination)) return null;

    return (
        <AnchorMenu
            trigger={
                <Button variant={variant} size={size} fullWidth={fullWidth} startIcon={<Navigation size={16} />} endIcon={<ChevronDown size={16} />} sx={sx}>
                    Directions
                </Button>
            }
            items={MODES.map(({ mode, label }) => ({
                label,
                onClick: () => window.open(directionsUrl({ origin, destination, mode }), '_blank', 'noopener,noreferrer'),
            }))}
        />
    );
}
