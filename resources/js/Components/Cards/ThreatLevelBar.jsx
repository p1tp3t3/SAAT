import Icon from '@/Components/Others/Icon';
import Box from '@mui/material/Box';
import Paper from '@mui/material/Paper';
import Typography from '@mui/material/Typography';
import { alpha } from '@mui/material/styles';

export const LEVELS = {
    normal: { tone: 'success', icon: 'shield', text: 'No threat detected' },
    elevated: { tone: 'warning', icon: 'shieldAlert', text: 'Some suspicious sign-in activity' },
    high: { tone: 'error', icon: 'shieldAlert', text: 'Sign-in is under attack' },
};

/**
 * The sign-in threat level (SecurityMonitorService: normal, elevated or high) and why, as one compact bar coloured by
 * the level: the Security Monitor and the administrator's dashboard. children: what sits on the right (buttons).
 */
export default function ThreatLevelBar({ level, children, sx }) {
    const meta = LEVELS[level.key] ?? LEVELS.normal;

    return (
        <Paper
            variant="outlined"
            sx={[
                (theme) => ({
                    px: 2.5,
                    py: 2,
                    display: 'flex',
                    gap: 2,
                    alignItems: { xs: 'flex-start', md: 'center' },
                    flexDirection: { xs: 'column', md: 'row' },
                    borderColor: alpha(theme.palette[meta.tone].main, 0.35),
                    borderLeft: `4px solid ${theme.palette[meta.tone].main}`,
                }),
                ...(Array.isArray(sx) ? sx : [sx]),
            ]}
        >
            <Box sx={{ display: 'flex', gap: 1.5, alignItems: 'center', flex: 1, minWidth: 0 }}>
                <Box
                    sx={(theme) => ({
                        width: 44,
                        height: 44,
                        flexShrink: 0,
                        borderRadius: '50%',
                        display: 'flex',
                        alignItems: 'center',
                        justifyContent: 'center',
                        color: `${meta.tone}.main`,
                        bgcolor: alpha(theme.palette[meta.tone].main, 0.12),
                    })}
                >
                    <Icon name={meta.icon} className="h-6 w-6" />
                </Box>
                <Box sx={{ minWidth: 0 }}>
                    <Typography sx={{ fontWeight: 700 }}>
                        Threat level: {level.label}{' '}
                        <Typography component="span" variant="body2" sx={{ color: 'text.secondary', fontWeight: 400 }}>
                            · {meta.text}
                        </Typography>
                    </Typography>
                    <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                        {level.reasons.join(' · ')}
                    </Typography>
                </Box>
            </Box>
            {children && <Box sx={{ display: 'flex', alignItems: 'center', gap: 1, flexShrink: 0 }}>{children}</Box>}
        </Paper>
    );
}
