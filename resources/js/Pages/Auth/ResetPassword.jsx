import PrimaryButton from '@/Components/Buttons/PrimaryButton';
import FormBusy from '@/Components/Forms/FormBusy';
import TextInput from '@/Components/Inputs/TextInput';
import FlashMessages from '@/Components/Others/FlashMessages';
import PageMeta from '@/Components/Others/PageMeta';
import { useForm } from '@inertiajs/react';
import Box from '@mui/material/Box';
import Stack from '@mui/material/Stack';

export default function ResetPassword({ token, email }) {
    const { data, setData, post, processing, errors, reset } = useForm({
        token,
        email,
        password: '',
        password_confirmation: '',
    });

    const submit = (event) => {
        event.preventDefault();
        post(route('password.store'), { onFinish: () => reset('password', 'password_confirmation') });
    };

    return (
        <>
            <PageMeta title="Reset Password" />

            {/* e.g. too many tries: "Too many requests. Please wait ..." */}
            <FlashMessages keys={['error']} />

            <Box component="form" onSubmit={submit}>
                <FormBusy busy={processing}>
                    <Stack spacing={2.5}>
                        <TextInput
                            id="email"
                            type="email"
                            name="email"
                            label="Email Address"
                            value={data.email}
                            autoComplete="username"
                            size="medium"
                            error={errors.email}
                            onChange={(event) => setData('email', event.target.value)}
                        />
                        <TextInput
                            id="password"
                            type="password"
                            name="password"
                            label="Password"
                            value={data.password}
                            autoComplete="new-password"
                            isFocused
                            size="medium"
                            error={errors.password}
                            onChange={(event) => setData('password', event.target.value)}
                        />
                        <TextInput
                            id="password_confirmation"
                            type="password"
                            name="password_confirmation"
                            label="Confirm Password"
                            value={data.password_confirmation}
                            autoComplete="new-password"
                            size="medium"
                            error={errors.password_confirmation}
                            onChange={(event) => setData('password_confirmation', event.target.value)}
                        />
                        <Box sx={{ display: 'flex', justifyContent: 'flex-end' }}>
                            <PrimaryButton type="submit" loading={processing}>
                                Reset Password
                            </PrimaryButton>
                        </Box>
                    </Stack>
                </FormBusy>
            </Box>
        </>
    );
}
