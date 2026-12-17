import Icon from '@/Components/Others/Icon';
import Box from '@mui/material/Box';
import Typography from '@mui/material/Typography';

/** The kiosk's pin as on the map, in its color, next to its code. */
export function KioskPin({ color }) {
    return (
        <Box component="span" aria-hidden sx={{ display: 'inline-flex', color, flexShrink: 0 }}>
            <Icon name="location" className="h-4 w-4" />
        </Box>
    );
}

/** Under a student's map: the kiosks running now (useStandbyKiosks), each with the color of its pin; and the one to Time Out at (timeOutAt). */
export default function StandbyKiosks({ kiosks, timeOutAt }) {
    return (
        <>
            {kiosks.length > 0 && (
                <Typography variant="body2" component="div" sx={{ color: 'text.secondary', mt: 0.5, display: 'flex', alignItems: 'center', flexWrap: 'wrap', columnGap: 1.5 }}>
                    {kiosks.length === 1 ? 'Kiosk' : 'Kiosks'} on standby:
                    {kiosks.map((kiosk) => (
                        <Box key={kiosk.id} component="span" sx={{ display: 'inline-flex', alignItems: 'center', gap: 0.75, fontWeight: 700 }}>
                            <KioskPin color={kiosk.color} /> {kiosk.code}
                        </Box>
                    ))}
                </Typography>
            )}
            {timeOutAt && (
                <Typography variant="body2" sx={{ color: 'text.secondary', mt: 0.5 }}>
                    You timed in at <strong>{timeOutAt}</strong>. Time Out at that same kiosk.
                </Typography>
            )}
        </>
    );
}
