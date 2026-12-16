import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import AuthSplitLayout from '@/Layouts/AuthSplitLayout';
import GuestLayout from '@/Layouts/GuestLayout';
import MaintenanceWatcher from '@/Components/Others/MaintenanceWatcher';

/** Pages that draw the whole screen themselves (no layout). */
const STANDALONE = ['Landing/Index', 'Shared/Attendance/Kiosk', 'Shared/Attendance/KioskStart', 'Maintenance/Index'];

/** Every page follows maintenance mode live (MaintenanceWatcher), whatever its layout. */
const watched = (page, layout = (children) => children, floating = true) => (
    <>
        <MaintenanceWatcher floating={floating} />
        {layout(page)}
    </>
);

/**
 * The layout for a page, chosen once here (app.jsx) instead of each page wrapping itself.
 * Inertia keeps the layout mounted while moving between pages that share it.
 * A page can still pick its own by setting `Page.layout`.
 */
export function layoutFor(name) {
    if (STANDALONE.includes(name)) {
        return (page) => watched(page);
    }
    if (name === 'Auth/Login') {
        return (page) => watched(page, (children) => <AuthSplitLayout>{children}</AuthSplitLayout>);
    }
    if (name.startsWith('Auth/')) {
        return (page) => watched(page, (children) => <GuestLayout>{children}</GuestLayout>);
    }
    // the signed-in pages: the notice is in the header (MaintenanceBanner)
    return (page) => watched(page, (children) => <AuthenticatedLayout>{children}</AuthenticatedLayout>, false);
}
