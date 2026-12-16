import Box from '@mui/material/Box';
import QRCode from 'qrcode';
import { useMemo } from 'react';

/**
 * What a QR code holds: the participant check-in link with a day's code as the `code` parameter, e.g.
 * /participant/activities/4?scan=1&code=kFYUXNjPLdlMQhky. Each day of an activity has its own code
 * (code: that day's; by default the code of the day that applies now). null when there is no code.
 */
export function attendanceQrValue(activity, code = activity?.qr_code) {
    if (!code) {
        return null;
    }

    return route('participant.activities.show', { activity: activity.id, scan: 1, code });
}

/** SVG path of the dark modules ("M x y h1 v1 h-1 z" per module). */
function modulesPath(value, margin) {
    const { modules } = QRCode.create(value, { errorCorrectionLevel: 'M' });
    let path = '';

    for (let row = 0; row < modules.size; row += 1) {
        for (let column = 0; column < modules.size; column += 1) {
            if (modules.get(row, column)) {
                path += `M${column + margin} ${row + margin}h1v1h-1z`;
            }
        }
    }

    return { path, dimension: modules.size + margin * 2 };
}

/**
 * QR code drawn as inline SVG straight from `value` (no image file, no data URL).
 * size: rendered width / height in px (it scales cleanly to any size).
 */
export default function QrCode({ value, size = 240, margin = 2, title = 'QR code', onClick, sx }) {
    const qr = useMemo(() => {
        if (!value) {
            return null;
        }
        try {
            return modulesPath(value, margin);
        } catch {
            return null; // value too long for a QR code
        }
    }, [value, margin]);

    if (!qr) {
        return null;
    }

    return (
        <Box
            component="svg"
            role="img"
            aria-label={title}
            viewBox={`0 0 ${qr.dimension} ${qr.dimension}`}
            shapeRendering="crispEdges"
            onClick={onClick}
            sx={[
                { display: 'block', width: size, height: size, maxWidth: '100%', bgcolor: '#ffffff', cursor: onClick ? 'pointer' : undefined },
                ...(Array.isArray(sx) ? sx : [sx]),
            ]}
        >
            <title>{title}</title>
            <path d={qr.path} fill="#000000" />
        </Box>
    );
}
