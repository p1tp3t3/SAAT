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

// Live updates (Reverb). Local: ws://<page's host>:8080/app. An HTTPS page (production): wss://<page's host>:443/ws/app,
// where the web server passes /ws on to Reverb. VITE_REVERB_HOST / _PORT / _SCHEME only count when they name a real
// host: the "localhost" of a local .env means nothing to a visitor's browser. VITE_WS_PATH changes the /ws.
const env = import.meta.env;
const reverbHost = ['', 'localhost', '127.0.0.1', '0.0.0.0'].includes(env.VITE_REVERB_HOST ?? '') ? null : env.VITE_REVERB_HOST;
const reverbTls = window.location.protocol === 'https:' || (reverbHost !== null && env.VITE_REVERB_SCHEME === 'https');
const reverbPort = (!reverbTls || reverbHost) && Number(env.VITE_REVERB_PORT) ? Number(env.VITE_REVERB_PORT) : reverbTls ? 443 : 8080;
const reverbPath = reverbTls ? (env.VITE_WS_PATH ?? '/ws') : '';
const wsHost = reverbHost ?? window.location.hostname;

configureEcho({
    broadcaster: 'reverb',
    key: env.VITE_REVERB_APP_KEY,
    wsHost,
    wsPort: reverbPort,
    wssPort: reverbPort,
    wsPath: reverbPath,
    forceTLS: reverbTls,
    // both, always: pusher-js needs "ws" for wss connections too
    enabledTransports: ['ws', 'wss'],
});

// Console checks of the live updates (the browser's console, F12): where it connects, each change of the connection
// (connecting -> connected, or unavailable / failed with the reason), and saatLive() for the state at any time.
const reverbUrl = `${reverbTls ? 'wss' : 'ws'}://${wsHost}:${reverbPort}${reverbPath}`;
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
