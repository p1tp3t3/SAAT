import PrimaryButton from '@/Components/Buttons/PrimaryButton';
import FormBusy from '@/Components/Forms/FormBusy';
import TextInput from '@/Components/Inputs/TextInput';
import FlashMessages from '@/Components/Others/FlashMessages';
import PageMeta from '@/Components/Others/PageMeta';
import { useForm } from '@inertiajs/react';
import Box from '@mui/material/Box';
import Stack from '@mui/material/Stack';
import Typography from '@mui/material/Typography';

export default function ConfirmPassword() {
    const { data, setData, post, processing, errors, reset } = useForm({ password: '' });

    const submit = (event) => {
        event.preventDefault();
        post(route('password.confirm'), { onFinish: () => reset('password') });
    };

    return (
        <>
            <PageMeta title="Confirm Password" />

            {/* e.g. too many tries: "Too many requests. Please wait ..." */}
            <FlashMessages keys={['error']} />

            <Typography variant="body2" sx={{ mb: 3, color: 'text.secondary' }}>
                This is a secure area of the application. Please confirm your password before continuing.
            </Typography>

            <Box component="form" onSubmit={submit}>
                <FormBusy busy={processing}>
                    <Stack spacing={2.5}>
                        <TextInput
                            id="password"
                            type="password"
                            name="password"
                            label="Password"
                            value={data.password}
                            isFocused
                            size="medium"
                            error={errors.password}
                            onChange={(event) => setData('password', event.target.value)}
                        />
                        <Box sx={{ display: 'flex', justifyContent: 'flex-end' }}>
                            <PrimaryButton type="submit" loading={processing}>
                                Confirm
                            </PrimaryButton>
                        </Box>
                    </Stack>
                </FormBusy>
            </Box>
        </>
    );
}
