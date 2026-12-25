import BrandLogo from '@/Components/Others/BrandLogo';
import Icon from '@/Components/Others/Icon';
import { useLiveMaintenance } from '@/Components/Others/MaintenanceWatcher';
import PageMeta from '@/Components/Others/PageMeta';
import RichText from '@/Components/Others/RichText';
import ThemeToggle from '@/Components/Others/ThemeToggle';
import { authService } from '@/Services/Auth/AuthService';
import { usePage } from '@inertiajs/react';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import Paper from '@mui/material/Paper';
import Stack from '@mui/material/Stack';
import Typography from '@mui/material/Typography';
import { useEffect, useState } from 'react';

/** "2h 05m 09s" until the time, or null. */
function useCountdown(time) {
    const [now, setNow] = useState(() => Date.now());

    useEffect(() => {
        if (!time) {
            return undefined;
        }
        const timer = setInterval(() => setNow(Date.now()), 1000);
        return () => clearInterval(timer);
    }, [time]);

    if (!time) {
        return null;
    }
    const left = Math.max(0, Math.floor((Date.parse(time) - now) / 1000));
    const [hours, minutes, seconds] = [Math.floor(left / 3600), Math.floor((left % 3600) / 60), left % 60];

    return `${hours ? `${hours}h ` : ''}${String(minutes).padStart(2, '0')}m ${String(seconds).padStart(2, '0')}s`;
}

/**
 * The maintenance page (App\Http\Controllers\MaintenanceController): why the system is down and until when, live
 * (MaintenanceWatcher goes back when it ends). Signed-in users can sign out.
 */
export default function Maintenance() {
    const { auth } = usePage().props;
    const { maintenance } = useLiveMaintenance();
    const countdown = useCountdown(maintenance?.ends_at);

    return (
        <>
            <PageMeta title="Under Maintenance" />
            <Box sx={{ minHeight: '100vh', bgcolor: 'background.default', display: 'flex', alignItems: 'center', justifyContent: 'center', p: 2, position: 'relative' }}>
                <Box sx={{ position: 'absolute', top: 12, right: 12 }}>
                    <ThemeToggle />
                </Box>
                <Paper sx={{ width: '100%', maxWidth: 520, p: { xs: 3, sm: 5 }, boxShadow: 6, textAlign: 'center' }}>
                    <Stack spacing={3} sx={{ alignItems: 'center' }}>
                        <BrandLogo size={40} compact />
                        <Box sx={{ width: 72, height: 72, borderRadius: '50%', display: 'grid', placeItems: 'center', bgcolor: 'warning.main', color: 'warning.contrastText' }}>
                            <Icon name="cog" className="h-9 w-9" />
                        </Box>
                        <Box>
                            <Typography variant="h5" sx={{ fontWeight: 700 }}>
                                We&apos;re under maintenance
                            </Typography>
                            <Typography sx={{ color: 'text.secondary', mt: 1 }}>The system is unavailable for a while. This page goes back on its own once it is over.</Typography>
                        </Box>

                        {maintenance?.reason && (
                            <Paper variant="outlined" sx={{ p: 2, width: '100%', textAlign: 'left' }}>
                                <Typography variant="overline" sx={{ color: 'text.secondary', lineHeight: 1.5 }}>
                                    Reason
                                </Typography>
                                <RichText value={maintenance.reason} />
                            </Paper>
                        )}

                        <Box>
                            {maintenance?.ends_display ? (
                                <>
                                    <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                                        Expected back by {maintenance.ends_display}
                                    </Typography>
                                    {countdown && (
                                        <Typography variant="h6" sx={{ fontWeight: 700, fontVariantNumeric: 'tabular-nums', mt: 0.5 }}>
                                            {countdown}
                                        </Typography>
                                    )}
                                </>
                            ) : (
                                <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                                    Until further notice.
                                </Typography>
                            )}
                        </Box>

                        {auth?.user && (
                            <Button variant="outlined" color="inherit" onClick={() => authService.logout()} startIcon={<Icon name="logout" className="h-4 w-4" />}>
                                Sign out
                            </Button>
                        )}
                    </Stack>
                </Paper>
            </Box>
        </>
    );
}
