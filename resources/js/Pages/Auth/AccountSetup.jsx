import PrimaryButton from '@/Components/Buttons/PrimaryButton';
import InputError from '@/Components/Forms/InputError';
import FormBusy from '@/Components/Forms/FormBusy';
import Checkbox from '@/Components/Inputs/Checkbox';
import PasswordInput from '@/Components/Inputs/PasswordInput';
import TextInput from '@/Components/Inputs/TextInput';
import TermsModal from '@/Components/Modals/TermsModal';
import FlashMessages from '@/Components/Others/FlashMessages';
import PageMeta from '@/Components/Others/PageMeta';
import ProfilePhoto from '@/Components/Others/ProfilePhoto';
import { authService } from '@/Services/Auth/AuthService';
import { useForm } from '@inertiajs/react';
import Box from '@mui/material/Box';
import Link from '@mui/material/Link';
import Stack from '@mui/material/Stack';
import Typography from '@mui/material/Typography';
import { useState } from 'react';

/**
 * The first sign-in (AccountSetupController): the user adds their profile picture and contact number, chooses their
 * own password and agrees to the Terms and Conditions (a modal) before using the system, all in one submit. Their name is set by the
 * administrator.
 */
export default function AccountSetup({ profile }) {
    const { data, setData, put, processing, errors, reset } = useForm({
        contact_number: profile.contact_number ?? '',
        password: '',
        password_confirmation: '',
        terms_accepted: false,
    });
    const [termsOpen, setTermsOpen] = useState(false);

    const submit = (event) => {
        event.preventDefault();
        put(route('account.setup.update'), { preserveScroll: true, onError: () => reset('password', 'password_confirmation') });
    };

    const field = (name, label, props = {}, Input = TextInput) => (
        <Input id={name} name={name} label={label} value={data[name]} error={errors[name]} onChange={(event) => setData(name, event.target.value)} {...props} />
    );

    return (
        <>
            <PageMeta title="Set Up Your Account" />

            <Box sx={{ textAlign: 'center' }}>
                <Typography variant="h6" sx={{ fontWeight: 700 }}>
                    Set up your account
                </Typography>
                <Typography variant="body2" sx={{ mt: 0.5, color: 'text.secondary' }}>
                    Add your photo and contact number, then choose your own password.
                </Typography>
            </Box>

            <FlashMessages keys={['error']} sx={{ mt: 2 }} />

            {/* who they are; the picture is saved as soon as it is chosen (camera button) */}
            <Box sx={{ my: 3, display: 'flex', flexDirection: 'column', alignItems: 'center', textAlign: 'center' }}>
                <ProfilePhoto name={profile.name} url={profile.avatar_url} size={96} />
                <Typography sx={{ mt: 1.5, fontWeight: 600 }}>{profile.name}</Typography>
                {profile.id_number && (
                    <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                        {profile.id_number}
                    </Typography>
                )}
                <Typography variant="body2" sx={{ color: 'text.secondary', wordBreak: 'break-all' }}>
                    {profile.email}
                </Typography>
                {errors.photo ? (
                    <InputError message={errors.photo} className="mt-1" />
                ) : (
                    !profile.avatar_url && (
                        <Typography variant="caption" sx={{ mt: 1, color: 'primary.main' }}>
                            Tap the camera to add your profile picture.
                        </Typography>
                    )
                )}
            </Box>

            <Box component="form" onSubmit={submit} noValidate>
                <FormBusy busy={processing}>
                    <Stack spacing={1.5}>
                        {/* digits only (the number keypad on phones) */}
                        {field('contact_number', 'Contact number', {
                            required: true,
                            type: 'tel',
                            placeholder: '09171234567',
                            autoComplete: 'tel',
                            onChange: (event) => setData('contact_number', event.target.value.replace(/\D/g, '').slice(0, 15)),
                            slotProps: { htmlInput: { inputMode: 'numeric', pattern: '[0-9]*', maxLength: 15 } },
                        })}
                        {field('password', 'New password', { required: true, autoComplete: 'new-password' }, PasswordInput)}
                        {field('password_confirmation', 'Confirm new password', { required: true, autoComplete: 'new-password' }, PasswordInput)}

                        <Box>
                            <Checkbox
                                label={
                                    <>
                                        I agree to the{' '}
                                        <Link
                                            component="button"
                                            type="button"
                                            underline="hover"
                                            sx={{ fontSize: 'inherit', verticalAlign: 'baseline' }}
                                            onClick={(event) => {
                                                // open the terms without ticking the box
                                                event.preventDefault();
                                                setTermsOpen(true);
                                            }}
                                        >
                                            Terms and Conditions
                                        </Link>
                                        .
                                    </>
                                }
                                checked={data.terms_accepted}
                                onChange={(event) => setData('terms_accepted', event.target.checked)}
                            />
                            <InputError message={errors.terms_accepted} />
                        </Box>

                        <PrimaryButton type="submit" fullWidth loading={processing} disabled={!data.terms_accepted}>
                            Save and continue
                        </PrimaryButton>
                        <Typography variant="body2" sx={{ textAlign: 'center', color: 'text.secondary' }}>
                            Not you?{' '}
                            <Link component="button" type="button" variant="body2" underline="hover" onClick={() => authService.logout()}>
                                Sign out
                            </Link>
                        </Typography>
                    </Stack>
                </FormBusy>
            </Box>

            <TermsModal
                show={termsOpen}
                onClose={() => setTermsOpen(false)}
                onAgree={() => {
                    setData('terms_accepted', true);
                    setTermsOpen(false);
                }}
            />
        </>
    );
}
