import PrimaryButton from '@/Components/Buttons/PrimaryButton';
import PageHeader from '@/Components/Others/PageHeader';
import PageMeta from '@/Components/Others/PageMeta';
import { useNotice } from '@/Providers/NoticeProvider';
import { useForm } from '@inertiajs/react';
import Box from '@mui/material/Box';
import Paper from '@mui/material/Paper';
import Stack from '@mui/material/Stack';
import TextField from '@mui/material/TextField';
import Typography from '@mui/material/Typography';

/**
 * A row of the page (a form): its title and a line of text on the left, the fields and the button on the right
 * (one above the other on a phone).
 */
function Section({ title, description, onSubmit, button, children }) {
    return (
        <Paper
            component="form"
            onSubmit={onSubmit}
            noValidate
            sx={{ p: { xs: 2.5, sm: 3 }, boxShadow: 3, display: 'grid', gap: { xs: 2, md: 4 }, gridTemplateColumns: { xs: '1fr', md: '280px 1fr' } }}
        >
            <Box>
                <Typography variant="h6" sx={{ fontWeight: 700, fontSize: '1rem' }}>
                    {title}
                </Typography>
                <Typography variant="body2" sx={{ color: 'text.secondary', mt: 0.5 }}>
                    {description}
                </Typography>
            </Box>
            <Stack spacing={2} sx={{ maxWidth: 520, width: '100%' }}>
                {children}
                <Box sx={{ display: 'flex', justifyContent: 'flex-end' }}>{button}</Box>
            </Stack>
        </Paper>
    );
}

/** A text field of a form: its value, its change and its error from the form. */
function field(form, name, label, props = {}) {
    return (
        <TextField
            label={label}
            value={form.data[name]}
            onChange={(event) => form.setData(name, event.target.value)}
            error={Boolean(form.errors[name])}
            helperText={form.errors[name] ?? props.helperText}
            fullWidth
            size="small"
            {...props}
        />
    );
}

/**
 * Account Settings (administrators): their own email and password.
 * Each form is an Inertia form; the server's message shows as a toast.
 */
export default function Show({ account }) {
    const notify = useNotice();
    const email = useForm({ email: account.email });
    const password = useForm({ current_password: '', password: '', password_confirmation: '' });
    const saved = (page) => page.props.flash?.success && notify(page.props.flash.success, 'success');

    const saveEmail = (event) => {
        event.preventDefault();
        email.put(route('admin.account.update'), { preserveScroll: true, onSuccess: saved });
    };

    const changePassword = (event) => {
        event.preventDefault();
        password.put(route('admin.account.password'), {
            preserveScroll: true,
            onSuccess: (page) => {
                saved(page);
                password.reset();
            },
            onError: () => password.reset('password', 'password_confirmation'),
        });
    };

    return (
        <>
            <PageMeta title="Account Settings" />
            <PageHeader title="Account Settings" subtitle="Your email and password" />

            <Stack spacing={3} sx={{ mb: 4 }}>
                <Section
                    title="Email"
                    description="The email you sign in with."
                    onSubmit={saveEmail}
                    button={
                        <PrimaryButton type="submit" loading={email.processing} loadingText="Saving..." disabled={!email.isDirty}>
                            Save email
                        </PrimaryButton>
                    }
                >
                    {field(email, 'email', 'Email', { type: 'email', required: true, autoComplete: 'email' })}
                </Section>

                <Section
                    title="Password"
                    description="Enter your current password, then the new one twice."
                    onSubmit={changePassword}
                    button={
                        <PrimaryButton type="submit" loading={password.processing} loadingText="Changing...">
                            Change password
                        </PrimaryButton>
                    }
                >
                    {field(password, 'current_password', 'Current password', { type: 'password', required: true, autoComplete: 'current-password' })}
                    {field(password, 'password', 'New password', { type: 'password', required: true, autoComplete: 'new-password' })}
                    {field(password, 'password_confirmation', 'Confirm new password', { type: 'password', required: true, autoComplete: 'new-password' })}
                </Section>
            </Stack>
        </>
    );
}
