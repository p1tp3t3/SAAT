import '../css/app.css';
import './bootstrap';

import ConfirmProvider from '@/Providers/ConfirmProvider';
import AppThemeProvider from '@/Providers/AppThemeProvider';
import NoticeProvider from '@/Providers/NoticeProvider';
import { layoutFor } from '@/Layouts';
import { createInertiaApp } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';
import { configureEcho, echo } from '@laravel/echo-react';

// Live updates (Reverb), from .env's VITE_REVERB_* (rebuild after changing them):
// - local: ws://REVERB_HOST:8080
// - production on HTTPS: wss://REVERB_HOST:443 (REVERB_SCHEME=https, REVERB_PORT=443, the web server passing it on to
//   Reverb), or wss://REVERB_HOST:8080 when Reverb has the certificate itself (REVERB_TLS_CERT / REVERB_TLS_KEY)
// An HTTPS page always uses wss (a browser refuses ws:// there). With no host set: the page's own host.
const reverbScheme = import.meta.env.VITE_REVERB_SCHEME || window.location.protocol.replace(':', '');
const reverbTls = reverbScheme === 'https' || window.location.protocol === 'https:';
const reverbPort = Number(import.meta.env.VITE_REVERB_PORT) || (reverbTls ? 443 : 8080);


console.info(`[SAAT live] ${reverbTls ? 'wss' : 'ws'}://${import.meta.env.VITE_REVERB_HOST || window.location.hostname}:${reverbPort}${import.meta.env.VITE_WS_PATH || '/ws'}`);

configureEcho({
    broadcaster: 'reverb',
    key: import.meta.env.VITE_REVERB_APP_KEY,
    wsHost: import.meta.env.VITE_REVERB_HOST || window.location.hostname,
    wsPort: reverbPort,
    wssPort: reverbPort,
    forceTLS: reverbTls,
    enabledTransports: reverbTls ? ['wss'] : ['ws'],
    wsPath: import.meta.env.VITE_WS_PATH || '/ws',
});


// Console checks of the live updates (the browser's console, F12): where it connects, each change of the connection
// (connecting -> connected, or unavailable / failed with the reason), and saatLive() for the state at any time.
const reverbUrl = `${reverbTls ? 'wss' : 'ws'}://${import.meta.env.VITE_REVERB_HOST || window.location.hostname}:${reverbPort}`;
try {
    const connection = echo().connector.pusher.connection;
    console.info(`[SAAT live] connecting to ${reverbUrl}`);
    connection.bind('state_change', ({ previous, current }) => {
        const log = ['unavailable', 'failed'].includes(current) ? console.warn : console.info;
        log(`[SAAT live] ${previous} -> ${current}${current === 'connected' ? ` (socket ${connection.socket_id})` : ''}`);
    });
    connection.bind('error', (error) => console.warn('[SAAT live] error:', error?.error?.data?.message ?? error?.error ?? error));
    window.saatLive = () => {
        const channels = Object.keys(echo().connector.channels);
        console.table({ url: reverbUrl, state: connection.state, socket: connection.socket_id ?? '-', channels: channels.join(', ') || '-' });
        return connection.state;
    };
} catch (error) {
    console.warn('[SAAT live] not set up:', error.message);
}

const appName = import.meta.env.VITE_APP_NAME || 'SAAT';

createInertiaApp({
    title: (title) => `${title} - ${appName}`,
    // Every page gets its layout here (see Layouts/index.jsx), so pages don't wrap themselves.
    resolve: async (name) => {
        const page = await resolvePageComponent(`./Pages/${name}.jsx`, import.meta.glob('./Pages/**/*.jsx'));
        page.default.layout ??= layoutFor(name);
        return page;
    },
    setup({ el, App, props }) {
        const root = createRoot(el);

        root.render(
            <AppThemeProvider>
                <NoticeProvider>
                    <ConfirmProvider>
                        <App {...props} />
                    </ConfirmProvider>
                </NoticeProvider>
            </AppThemeProvider>,
        );
    },
    // the bar at the top while a page loads: the main blue, set per theme in app.css (--progress-color)
    progress: {
        color: 'var(--progress-color)',
    },
});
