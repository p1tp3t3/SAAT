import Button from '@mui/material/Button';
import ListItemText from '@mui/material/ListItemText';
import Menu from '@mui/material/Menu';
import MenuItem from '@mui/material/MenuItem';
import { ChevronDown, Navigation } from 'lucide-react';
import { useState } from 'react';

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
    const [anchor, setAnchor] = useState(null);

    if (!point(destination)) return null;

    const open = (mode) => {
        setAnchor(null);
        window.open(directionsUrl({ origin, destination, mode }), '_blank', 'noopener,noreferrer');
    };

    return (
        <>
            <Button
                variant={variant}
                size={size}
                fullWidth={fullWidth}
                onClick={(event) => setAnchor(event.currentTarget)}
                startIcon={<Navigation size={16} />}
                endIcon={<ChevronDown size={16} />}
                aria-haspopup="menu"
                aria-expanded={Boolean(anchor)}
                sx={sx}
            >
                Directions
            </Button>
            <Menu
                anchorEl={anchor}
                open={Boolean(anchor)}
                onClose={() => setAnchor(null)}
                anchorOrigin={{ vertical: 'bottom', horizontal: 'right' }}
                transformOrigin={{ vertical: 'top', horizontal: 'right' }}
            >
                {MODES.map(({ mode, label }) => (
                    <MenuItem key={mode} onClick={() => open(mode)}>
                        <ListItemText primary={label} />
                    </MenuItem>
                ))}
            </Menu>
        </>
    );
}
