import PrimaryButton from '@/Components/Buttons/PrimaryButton';
import FormBusy from '@/Components/Forms/FormBusy';
import TextInput from '@/Components/Inputs/TextInput';
import FlashMessages from '@/Components/Others/FlashMessages';
import PageMeta from '@/Components/Others/PageMeta';
import { useForm } from '@inertiajs/react';
import Alert from '@mui/material/Alert';
import Box from '@mui/material/Box';
import Stack from '@mui/material/Stack';
import Typography from '@mui/material/Typography';

export default function ForgotPassword({ status }) {
    const { data, setData, post, processing, errors } = useForm({ email: '' });

    const submit = (event) => {
        event.preventDefault();
        post(route('password.email'));
    };

    return (
        <>
            <PageMeta title="Forgot Password" />

            {/* e.g. too many tries: "Too many requests. Please wait ..." */}
            <FlashMessages keys={['error']} />

            <Typography variant="body2" sx={{ mb: 3, color: 'text.secondary' }}>
                Forgot your password? No problem. Just let us know your email address and we will email you a password reset link that will allow you to choose a new one.
            </Typography>

            {status && (
                <Alert severity="success" sx={{ mb: 3 }}>
                    {status}
                </Alert>
            )}

            <Box component="form" onSubmit={submit}>
                <FormBusy busy={processing}>
                    <Stack spacing={2.5}>
                        <TextInput
                            id="email"
                            type="email"
                            name="email"
                            label="Email Address"
                            value={data.email}
                            isFocused
                            size="medium"
                            error={errors.email}
                            onChange={(event) => setData('email', event.target.value)}
                        />
                        <Box sx={{ display: 'flex', justifyContent: 'flex-end' }}>
                            <PrimaryButton type="submit" loading={processing}>
                                Email Password Reset Link
                            </PrimaryButton>
                        </Box>
                    </Stack>
                </FormBusy>
            </Box>
        </>
    );
}
