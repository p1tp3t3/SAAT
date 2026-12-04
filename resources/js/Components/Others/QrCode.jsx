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

/** Wraps text into lines no wider than maxWidth (canvas measurement). */
function wrapText(context, text, maxWidth) {
    const lines = [];
    let line = '';
    text.split(/\s+/).forEach((word) => {
        const next = line ? `${line} ${word}` : word;
        if (line && context.measureText(next).width > maxWidth) {
            lines.push(line);
            line = word;
        } else {
            line = next;
        }
    });
    if (line) lines.push(line);
    return lines;
}

/**
 * Downloads the QR code as a print-ready PNG: the title above it and a caption under it, on white.
 * filename without extension (made from the title when left out). Returns false when there is no code.
 */
export function downloadQrPng(value, { title = '', caption = 'Scan to check in', filename } = {}) {
    if (!value) {
        return false;
    }
    const { modules } = QRCode.create(value, { errorCorrectionLevel: 'M' });
    const cell = 16; // px per module: about 650 px of code for an activity link
    const quiet = 4; // modules of white around the code (scanners need it)
    const codeSize = (modules.size + quiet * 2) * cell;
    const padding = 48;
    const width = codeSize + padding * 2;

    const canvas = document.createElement('canvas');
    const context = canvas.getContext('2d');
    context.font = '700 36px sans-serif';
    const titleLines = title ? wrapText(context, title, width - padding * 2) : [];
    const titleHeight = titleLines.length ? titleLines.length * 46 + 16 : 0;
    const captionHeight = caption ? 56 : 0;

    canvas.width = width;
    canvas.height = padding + titleHeight + codeSize + captionHeight + padding;

    context.fillStyle = '#ffffff';
    context.fillRect(0, 0, canvas.width, canvas.height);
    context.fillStyle = '#111827';
    context.textAlign = 'center';
    context.textBaseline = 'top';
    context.font = '700 36px sans-serif';
    titleLines.forEach((line, index) => context.fillText(line, width / 2, padding + index * 46));

    const top = padding + titleHeight;
    context.fillStyle = '#000000';
    for (let row = 0; row < modules.size; row += 1) {
        for (let column = 0; column < modules.size; column += 1) {
            if (modules.get(row, column)) {
                context.fillRect(padding + (column + quiet) * cell, top + (row + quiet) * cell, cell, cell);
            }
        }
    }

    if (caption) {
        context.fillStyle = '#4b5563';
        context.font = '500 26px sans-serif';
        context.fillText(caption, width / 2, top + codeSize + 12);
    }

    const name = (filename || `${title || 'activity'} QR code`).replace(/[\\/:*?"<>|]+/g, '').trim() || 'qr-code';
    canvas.toBlob((blob) => {
        if (!blob) return;
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = `${name}.png`;
        document.body.appendChild(link);
        link.click();
        link.remove();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    }, 'image/png');
    return true;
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
