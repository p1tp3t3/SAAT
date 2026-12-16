import PrimaryButton from '@/Components/Buttons/PrimaryButton';
import BrandLogo from '@/Components/Others/BrandLogo';
import LightTheme from '@/Components/Others/LightTheme';
import useConnection from '@/Hooks/useConnection';
import useKioskAttendance from '@/Hooks/useKioskAttendance';
import { Head, router } from '@inertiajs/react';
import Alert from '@mui/material/Alert';
import Box from '@mui/material/Box';
import CssBaseline from '@mui/material/CssBaseline';
import Paper from '@mui/material/Paper';
import Typography from '@mui/material/Typography';
import { useState } from 'react';

/** A kiosk's link on a device that does not run it: start it here, unless its activity is over (closed) or it runs on another device (inUse). */
export default function KioskStart({ kiosk, activity, closed, inUse, startUrl }) {
    const [busy, setBusy] = useState(false);
    const events = { onStart: () => setBusy(true), onFinish: () => setBusy(false) };

    // the kiosk was disconnected while this device still had attendance saved: that is sent from here too
    useKioskAttendance({ connection: useConnection().connection });

    return (
        <LightTheme>
            <CssBaseline />
            <Head title={kiosk} />
            <Box sx={{ minHeight: '100vh', bgcolor: 'grey.100', p: 2, display: 'grid', placeItems: 'center' }}>
                <Paper sx={{ width: '100%', maxWidth: 440, p: { xs: 3, sm: 4 }, display: 'flex', flexDirection: 'column', alignItems: 'center', gap: 2, textAlign: 'center' }}>
                    <BrandLogo size={40} compact />
                    <Box>
                        <Typography variant="h5" component="h1" sx={{ fontWeight: 700 }}>
                            {kiosk}
                        </Typography>
                        <Typography sx={{ color: 'text.secondary' }}>{activity}</Typography>
                    </Box>
                    {closed ? (
                        <Alert severity="info" sx={{ textAlign: 'left' }}>
                            This kiosk is closed because the activity is over.
                        </Alert>
                    ) : inUse ? (
                        <>
                            <Alert severity="error" sx={{ textAlign: 'left' }}>
                                {kiosk} is already in use on another device. Use the link of another kiosk, or ask the organizer to disconnect this one.
                            </Alert>
                            <PrimaryButton loading={busy} onClick={() => router.reload(events)}>
                                Try Again
                            </PrimaryButton>
                        </>
                    ) : (
                        <>
                            <Typography variant="body2">
                                Once started, it only works on this device. Allow its location, so organizers and students can find it on the map.
                            </Typography>
                            <PrimaryButton loading={busy} onClick={() => router.post(startUrl, {}, events)}>
                                Start Kiosk
                            </PrimaryButton>
                        </>
                    )}
                </Paper>
            </Box>
        </LightTheme>
    );
}
