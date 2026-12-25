import Box from '@mui/material/Box';
import { keyframes } from '@mui/material/styles';

// the line that sweeps the target while the camera looks for a code
const sweep = keyframes`
    0% { top: 6%; opacity: 0; }
    10% { opacity: 1; }
    90% { opacity: 1; }
    100% { top: 94%; opacity: 0; }
`;

const corner = (vertical, horizontal, color) => ({
    position: 'absolute',
    width: '26%',
    height: '26%',
    [vertical]: -3,
    [horizontal]: -3,
    borderColor: color,
    borderStyle: 'solid',
    borderWidth: 0,
    [`border${vertical === 'top' ? 'Top' : 'Bottom'}Width`]: 5,
    [`border${horizontal === 'left' ? 'Left' : 'Right'}Width`]: 5,
    [`border${vertical === 'top' ? 'Top' : 'Bottom'}${horizontal === 'left' ? 'Left' : 'Right'}Radius`]: 18,
    transition: 'border-color 0.2s',
});

/**
 * The scanning target over a camera <video>: the rest of the picture dimmed, four corner brackets, a line sweeping
 * the target, and a hint under it. found: a code was read (the target turns green and the line stops).
 * size: the target's side in px (a number, or by breakpoint).
 */
export default function ScanFrame({ size = 240, found = false, hint = 'Align the QR code inside the frame' }) {
    const color = found ? '#22c55e' : '#60a5fa';

    return (
        <Box sx={{ pointerEvents: 'none', position: 'absolute', inset: 0, display: 'flex', flexDirection: 'column', alignItems: 'center', justifyContent: 'center' }}>
            <Box sx={{ position: 'relative', width: size, height: size, borderRadius: '16px', boxShadow: '0 0 0 9999px rgba(0,0,0,0.55)' }}>
                <Box sx={corner('top', 'left', color)} />
                <Box sx={corner('top', 'right', color)} />
                <Box sx={corner('bottom', 'left', color)} />
                <Box sx={corner('bottom', 'right', color)} />
                {!found && (
                    <Box
                        sx={{
                            position: 'absolute',
                            left: '8%',
                            right: '8%',
                            height: 3,
                            borderRadius: 3,
                            background: `linear-gradient(90deg, transparent, ${color}, transparent)`,
                            boxShadow: `0 0 12px 2px ${color}`,
                            animation: `${sweep} 2.2s ease-in-out infinite`,
                            '@media (prefers-reduced-motion: reduce)': { animation: 'none', top: '50%' },
                        }}
                    />
                )}
            </Box>
            {hint && (
                <Box
                    sx={{
                        mt: 2,
                        px: 1.5,
                        py: 0.5,
                        borderRadius: 99,
                        bgcolor: 'rgba(0,0,0,0.6)',
                        color: 'common.white',
                        fontSize: '0.75rem',
                        fontWeight: 500,
                        whiteSpace: 'nowrap',
                    }}
                >
                    {found ? 'QR code detected' : hint}
                </Box>
            )}
        </Box>
    );
}
