import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import AuthSplitLayout from '@/Layouts/AuthSplitLayout';
import GuestLayout from '@/Layouts/GuestLayout';

/** Pages that draw the whole screen themselves (no layout). */
const STANDALONE = ['Landing/Index', 'Shared/Attendance/Kiosk'];

/**
 * The layout for a page, chosen once here (app.jsx) instead of each page wrapping itself.
 * Inertia keeps the layout mounted while moving between pages that share it.
 * A page can still pick its own by setting `Page.layout`.
 */
export function layoutFor(name) {
    if (STANDALONE.includes(name)) {
        return undefined;
    }
    if (name === 'Auth/Login') {
        return (page) => <AuthSplitLayout>{page}</AuthSplitLayout>;
    }
    if (name.startsWith('Auth/')) {
        return (page) => <GuestLayout>{page}</GuestLayout>;
    }
    return (page) => <AuthenticatedLayout>{page}</AuthenticatedLayout>;
}
