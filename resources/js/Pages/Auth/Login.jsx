import PageMeta from '@/Components/Others/PageMeta';
import FormBusy, { useFormBusy } from '@/Components/Forms/FormBusy';
import Checkbox from '@/Components/Inputs/Checkbox';
import { useNotice } from '@/Providers/NoticeProvider';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import Button from '@mui/material/Button';
import { useEffect, useState } from 'react';
import Alert from '@mui/material/Alert';
import Box from '@mui/material/Box';
import { keyframes } from '@mui/material/styles';
import ButtonBase from '@mui/material/ButtonBase';
import InputBase from '@mui/material/InputBase';
import { ArrowRight, Eye, EyeOff, Lock, LogIn, Mail } from 'lucide-react';
import MuiLink from '@mui/material/Link';
import Stack from '@mui/material/Stack';
import Typography from '@mui/material/Typography';

/** How long the "Signed in" message shows before the dashboard opens. */
const SUCCESS_DELAY_MS = 1200;

const NAVY = '#1e3a8a';

// Chrome's autofill fills the input without a change event: this no-op animation on :-webkit-autofill tells us
const autofill = keyframes`from { opacity: 1; } to { opacity: 1; }`;

/**
 * A formal, form-on-paper field: an icon and a single rule to write on. The label rests on the line like a
 * placeholder and moves up (small, uppercase) once the field is focused or filled. The rule turns navy
 * (and thicker) while focused, and red with the message below on an error. The placeholder shows once the label
 * has moved up (focused and still empty).
 */
function LineField({ id, label, placeholder, error, icon: FieldIcon, end, value, onFocus, onBlur, ...props }) {
    const busy = useFormBusy();
    const [focused, setFocused] = useState(false);
    const [autofilled, setAutofilled] = useState(false);
    const raised = focused || autofilled || String(value ?? '') !== '';
    const tone = error ? 'error.main' : focused ? NAVY : '#94a3b8';

    return (
        <Box>
            <Box sx={{ position: 'relative', pt: '20px' }}>
                <Box
                    component="label"
                    htmlFor={id}
                    sx={{
                        position: 'absolute',
                        left: raised || !FieldIcon ? 0 : '30px',
                        top: raised ? 0 : '26px',
                        lineHeight: 1.4,
                        fontSize: raised ? '0.6875rem' : '1rem',
                        fontWeight: raised ? 600 : 400,
                        letterSpacing: raised ? '0.12em' : 0,
                        textTransform: raised ? 'uppercase' : 'none',
                        color: error ? 'error.main' : raised ? (focused ? NAVY : '#475569') : '#94a3b8',
                        pointerEvents: 'none',
                        transition: 'top 0.2s ease, left 0.2s ease, font-size 0.2s ease, letter-spacing 0.2s ease, color 0.2s ease',
                    }}
                >
                    {label}
                </Box>
                <InputBase
                    id={id}
                    name={id}
                    fullWidth
                    required
                    disabled={busy}
                    value={value}
                    placeholder={raised ? placeholder : undefined}
                    startAdornment={
                        FieldIcon && (
                            <Box component="span" sx={{ display: 'flex', mr: 1.5, color: tone, transition: 'color 0.2s' }}>
                                <FieldIcon size={18} strokeWidth={1.75} aria-hidden="true" />
                            </Box>
                        )
                    }
                    endAdornment={end}
                    onFocus={(event) => {
                        setFocused(true);
                        onFocus?.(event);
                    }}
                    onBlur={(event) => {
                        setFocused(false);
                        onBlur?.(event);
                    }}
                    inputProps={{
                        'aria-invalid': Boolean(error),
                        'aria-describedby': error ? `${id}-error` : undefined,
                        onAnimationStart: (event) => event.animationName === autofill.name && setAutofilled(true),
                    }}
                    {...props}
                    sx={{
                        fontSize: '1rem',
                        color: '#0f172a',
                        py: 0.75,
                        borderBottom: '1px solid',
                        borderColor: error ? 'error.main' : '#cbd5e1',
                        boxShadow: error ? (theme) => `0 1px 0 ${theme.palette.error.main}` : 'none',
                        transition: 'border-color 0.2s, box-shadow 0.2s',
                        '&:hover:not(.Mui-disabled)': { borderColor: error ? 'error.main' : '#94a3b8' },
                        '&.Mui-focused': { borderColor: error ? 'error.main' : NAVY, boxShadow: (theme) => `0 1px 0 ${error ? theme.palette.error.main : NAVY}` },
                        '& input': { p: 0, fontSize: '1rem' },
                        '& input::placeholder': { color: '#94a3b8', opacity: 1 },
                        '& input:-webkit-autofill': { animation: `${autofill} 1ms` },
                        // Edge's own show-password eye (the form has its own)
                        '& input::-ms-reveal, & input::-ms-clear': { display: 'none' },
                    }}
                />
            </Box>
            {error && (
                <Typography id={`${id}-error`} variant="caption" sx={{ display: 'block', mt: 0.75, color: 'error.main' }}>
                    {error}
                </Typography>
            )}
        </Box>
    );
}

/**
 * The sign-in page; adminKey: the administrators' own (/admin/login/{key}), where only they sign in.
 * signedIn: after a successful sign-in, { message, redirect }: the message shows first, then the page opens.
 */
export default function Login({ status, canResetPassword, adminKey = null, signedIn = null }) {
    const { data, setData, errors, post, processing, reset } = useForm({
        email: '',
        password: '',
        remember: false,
    });
    const notify = useNotice();
    // a route limit (too many sign-in requests) comes back as an error notice
    const tooMany = usePage().props.flash?.error;
    const [showPassword, setShowPassword] = useState(false);
    // locked out (too many failed attempts): the seconds left, counted down; the button waits until then
    const [lockedFor, setLockedFor] = useState(0);

    useEffect(() => {
        if (lockedFor <= 0) {
            return undefined;
        }
        const timer = setTimeout(() => setLockedFor((seconds) => seconds - 1), 1000);
        return () => clearTimeout(timer);
    }, [lockedFor]);

    useEffect(() => {
        if (!signedIn) {
            return undefined;
        }
        notify(signedIn.message, 'success', { position: 'top-right' });
        const timer = setTimeout(() => router.visit(signedIn.redirect), SUCCESS_DELAY_MS);
        return () => clearTimeout(timer);
    }, [signedIn]);

    // signs in (an Inertia form): on success the page comes back with signedIn (the message, then the dashboard);
    // a refused sign-in comes back with its message under the field (and, when locked, the seconds to wait)
    const submit = (event) => {
        event.preventDefault();
        post(adminKey ? route('admin.login.store', { password: adminKey }) : route('login.store'), {
            onError: (refused) => refused.retry_after && setLockedFor(Number(refused.retry_after)),
            onFinish: () => reset('password'),
        });
    };

    return (
        <>
            <PageMeta
                title={adminKey ? 'Administrator Login' : 'Login'}
                heading={adminKey ? 'Administrator sign-in' : 'Attendance records for every school activity'}
                blurb={
                    adminKey
                        ? 'For administrators only. This page stays open during maintenance.'
                        : "Participants check in by scanning the activity's QR code. Activity organizers, program heads and administrators review attendance and reports in one system."
                }
                formTitle={adminKey ? 'Sign in as an administrator' : 'Sign in to your account'}
            />
            {/* errors show under their fields */}
            {status && (
                <Alert severity="success" sx={{ mb: 3 }}>
                    {status}
                </Alert>
            )}

            <Box component="form" onSubmit={submit} noValidate>
                <FormBusy busy={processing || Boolean(signedIn)}>
                    <Stack spacing={{ xs: 2.5, md: 3.5 }}>
                        <LineField
                            id="email"
                            type="email"
                            label="School Email"
                            placeholder="Enter your school email"
                            icon={Mail}
                            value={data.email}
                            autoFocus
                            autoComplete="username"
                            error={errors.email || tooMany}
                            onChange={(event) => setData('email', event.target.value)}
                        />
                        <LineField
                            id="password"
                            type={showPassword ? 'text' : 'password'}
                            label="Password"
                            placeholder="Enter your password"
                            icon={Lock}
                            value={data.password}
                            autoComplete="current-password"
                            error={errors.password}
                            onChange={(event) => setData('password', event.target.value)}
                            end={
                                <ButtonBase
                                    type="button"
                                    centerRipple
                                    onClick={() => setShowPassword((shown) => !shown)}
                                    aria-label={showPassword ? 'Hide password' : 'Show password'}
                                    sx={{
                                        fontSize: '0.75rem',
                                        fontWeight: 600,
                                        letterSpacing: '0.08em',
                                        textTransform: 'uppercase',
                                        color: '#64748b',
                                        p: 0.75,
                                        borderRadius: '50%',
                                        transition: 'background-color 0.2s, color 0.2s',
                                        '&:hover': { color: NAVY, bgcolor: 'rgba(30, 58, 138, 0.08)' },
                                        '&.Mui-focusVisible': { outline: `2px solid ${NAVY}`, outlineOffset: 2 },
                                    }}
                                >
                                    {showPassword ? <EyeOff size={18} strokeWidth={1.75} /> : <Eye size={18} strokeWidth={1.75} />}
                                </ButtonBase>
                            }
                        />

                        {/* remember me and the reset link on one line */}
                        <Box sx={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 2, mt: '12px !important' }}>
                            <Checkbox
                                id="remember_me"
                                name="remember"
                                label="Keep me signed in"
                                checked={data.remember}
                                onChange={(event) => setData('remember', event.target.checked)}
                            />
                            {canResetPassword && (
                                <MuiLink
                                    component={Link}
                                    href={route('password.request')}
                                    underline="always"
                                    sx={{ fontSize: '0.8125rem', fontWeight: 500, color: NAVY, textUnderlineOffset: 3 }}
                                >
                                    Forgot password?
                                </MuiLink>
                            )}
                        </Box>

                        <Button
                            type="submit"
                            variant="contained"
                            disabled={processing || Boolean(signedIn) || lockedFor > 0}
                            endIcon={!processing && !signedIn && !lockedFor && <ArrowRight size={18} />}
                            sx={{
                                py: 1.5,
                                borderRadius: '4px',
                                bgcolor: NAVY,
                                letterSpacing: '0.04em',
                                fontSize: '0.9375rem',
                                justifyContent: 'space-between',
                                px: 2.5,
                                '& .MuiButton-endIcon': { transition: 'transform 0.2s' },
                                '&:hover': { bgcolor: '#172554' },
                                '&:hover .MuiButton-endIcon': { transform: 'translateX(4px)' },
                                '&.Mui-disabled': { bgcolor: NAVY, color: 'rgba(255,255,255,0.75)' },
                            }}
                        >
                            <Box component="span" sx={{ display: 'inline-flex', alignItems: 'center', gap: 1.5 }}>
                                <LogIn size={18} strokeWidth={1.75} aria-hidden="true" />
                                {processing || signedIn
                                    ? 'Signing in...'
                                    : lockedFor > 0
                                      ? `Try again in ${lockedFor >= 60 ? `${Math.floor(lockedFor / 60)}:${String(lockedFor % 60).padStart(2, '0')}` : `${lockedFor}s`}`
                                      : 'Sign In'}
                            </Box>
                        </Button>
                    </Stack>
                </FormBusy>
            </Box>
        </>
    );
}
