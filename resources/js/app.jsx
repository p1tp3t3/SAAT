import '../css/app.css';
import './bootstrap';

import ConfirmProvider from '@/Components/Modals/ConfirmProvider';
import AppThemeProvider from '@/Components/Others/AppThemeProvider';
import NoticeProvider from '@/Components/Others/NoticeProvider';
import { layoutFor } from '@/Layouts';
import { createInertiaApp } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';
import { configureEcho } from '@laravel/echo-react';

configureEcho({
    broadcaster: 'reverb',
});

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
