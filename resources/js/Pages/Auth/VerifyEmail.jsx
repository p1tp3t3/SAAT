import PrimaryButton from '@/Components/Buttons/PrimaryButton';
import FormBusy from '@/Components/Forms/FormBusy';
import PageMeta from '@/Components/Others/PageMeta';
import { authService } from '@/Services/Auth/AuthService';
import { useForm } from '@inertiajs/react';
import Alert from '@mui/material/Alert';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import Typography from '@mui/material/Typography';

export default function VerifyEmail({ status }) {
    const { post, processing } = useForm({});

    const submit = (event) => {
        event.preventDefault();
        post(route('verification.send'));
    };

    return (
        <>
            <PageMeta title="Email Verification" />

            <Typography variant="body2" sx={{ mb: 3, color: 'text.secondary' }}>
                Thanks for signing up! Before getting started, could you verify your email address by clicking on the link we just emailed to you? If you didn&apos;t receive the
                email, we will gladly send you another.
            </Typography>

            {status === 'verification-link-sent' && (
                <Alert severity="success" sx={{ mb: 3 }}>
                    A new verification link has been sent to the email address you provided during registration.
                </Alert>
            )}

            <Box component="form" onSubmit={submit}>
                <FormBusy busy={processing}>
                    <Box sx={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 2, flexWrap: 'wrap' }}>
                        <PrimaryButton type="submit" loading={processing}>
                            Resend Verification Email
                        </PrimaryButton>
                        <Button type="button" onClick={() => authService.logout()} sx={{ color: 'text.secondary', textDecoration: 'underline' }}>
                            Log Out
                        </Button>
                    </Box>
                </FormBusy>
            </Box>
        </>
    );
}
