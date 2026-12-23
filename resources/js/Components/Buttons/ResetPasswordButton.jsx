import { useConfirm } from '@/Providers/ConfirmProvider';
import { useNotice } from '@/Providers/NoticeProvider';
import { router, usePage } from '@inertiajs/react';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import Typography from '@mui/material/Typography';
import { useState } from 'react';

/** The password a reset (and a new account) gives: "{ID number}-{LAST NAME}" (capitals, no spaces), as App\Models\User::resetPassword. */
export const resetPasswordOf = (user) => `${(user.id_number ?? '').trim().toUpperCase()}-${(user.last_name ?? '').replace(/\s+/g, '').toUpperCase()}`;

/**
 * Users > Edit (the page and the dialog): resets another user's password to "{ID number}-{last name}", after a
 * confirmation; a student or program head then chooses a new one at their next sign-in. Not shown for one's own
 * account (Account Settings) or an account without an ID number.
 */
export default function ResetPasswordButton({ user, disabled = false }) {
    const confirm = useConfirm();
    const notify = useNotice();
    const { auth } = usePage().props;
    const [resetting, setResetting] = useState(false);

    if (!user?.id_number || user.id === auth?.user?.id) {
        return null;
    }
    const resetTo = resetPasswordOf(user);

    const reset = async () => {
        const ok = await confirm({
            title: 'Reset the password?',
            message: `The password of ${user.name} becomes ${resetTo}. They will have to choose a new one when they next sign in.`,
            confirmLabel: 'Reset password',
            tone: 'danger',
        });
        if (!ok) {
            return;
        }
        router.post(
            route('admin.users.reset-password', user.id),
            {},
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setResetting(true),
                onFinish: () => setResetting(false),
                onSuccess: (page) => page.props.flash?.success && notify(page.props.flash.success, 'success'),
                onError: () => notify('The password could not be reset.', 'error'),
            },
        );
    };

    return (
        <Box sx={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 2, flexWrap: 'wrap' }}>
            <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                Reset it to <strong>{resetTo}</strong>; they choose a new one at their next sign-in.
            </Typography>
            <Button type="button" variant="outlined" color="warning" size="small" onClick={reset} disabled={resetting || disabled}>
                {resetting ? 'Resetting...' : 'Reset password'}
            </Button>
        </Box>
    );
}
