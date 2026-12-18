import PageMeta from '@/Components/Others/PageMeta';
import { useConfirm } from '@/Providers/ConfirmProvider';
import { lazy, Suspense, useState } from 'react';
import DangerButton from '@/Components/Buttons/DangerButton';
import PrimaryButton from '@/Components/Buttons/PrimaryButton';
import ActionCard from '@/Components/Cards/ActionCard';
import DialogShell, { ModalBody, ModalFooter, ModalForm, ModalHeader } from '@/Components/Modals/DialogShell';
import { useNotice } from '@/Providers/NoticeProvider';
import Icon from '@/Components/Others/Icon';
import RichText from '@/Components/Others/RichText';
import RichTextEditor from '@/Components/Inputs/RichTextEditor';
import { useLiveMaintenance } from '@/Components/Others/MaintenanceWatcher';
import PageHeader from '@/Components/Others/PageHeader';
import { settingsService } from '@/Services/Settings/SettingsService';
import { router, usePage } from '@inertiajs/react';
import Alert from '@mui/material/Alert';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import Chip from '@mui/material/Chip';
import FormControlLabel from '@mui/material/FormControlLabel';
import Paper from '@mui/material/Paper';
import Stack from '@mui/material/Stack';
import Switch from '@mui/material/Switch';
import Tab from '@mui/material/Tab';
import Tabs from '@mui/material/Tabs';
import TextField from '@mui/material/TextField';
import Typography from '@mui/material/Typography';

/** The page's data after a change (the forms start from it). */
const refresh = () => router.reload({ only: ['maintenanceForm', 'mailForm', 'adminLogin', 'maintenance', 'defaultLocation'] });

// Leaflet is only loaded with this page's map.
const GeofencePicker = lazy(() => import('@/Components/Others/GeofenceMap').then((module) => ({ default: module.GeofencePicker })));

/**
 * A form of this page sent as an API call (SettingsService): its values, the errors by field (from a 422), whether it
 * is sending, and submit(call, { onSuccess }), which shows the server's message as a toast (green, or red when refused)
 * and reloads the page's data.
 */
function useApiForm(initial) {
    const notify = useNotice();
    const [data, setValues] = useState(initial);
    const [errors, setErrors] = useState({});
    const [processing, setProcessing] = useState(false);

    const setData = (key, value) => {
        setValues((current) => (typeof key === 'function' ? key(current) : typeof key === 'object' ? { ...current, ...key } : { ...current, [key]: value }));
        if (typeof key === 'string') {
            setErrors((current) => ({ ...current, [key]: undefined }));
        }
    };

    const submit = async (call, { onSuccess } = {}) => {
        setProcessing(true);
        setErrors({});
        try {
            const result = await call();
            notify(result?.message ?? 'Saved.', 'success');
            onSuccess?.(result);
            refresh();
            return result;
        } catch (error) {
            setErrors(Object.fromEntries(Object.entries(error.errors ?? {}).map(([field, messages]) => [field, Array.isArray(messages) ? messages[0] : messages])));
            notify(error.message || 'It could not be saved.', 'error');
            return null;
        } finally {
            setProcessing(false);
        }
    };

    return { data, setData, errors, processing, submit, reset: (values = initial) => setValues(values), clearErrors: () => setErrors({}) };
}

/**
 * Maintenance mode (App\Support\Maintenance). The switch turns it on now (until it is turned off) or off, at once.
 * Schedule (optional) opens a dialog: when it starts and ends, and why. Every change reaches the open pages at once
 * (Reverb) and the users are notified.
 */
function MaintenanceCard({ initial }) {
    const confirm = useConfirm();
    const { maintenance, running } = useLiveMaintenance();
    const [switching, setSwitching] = useState(false);
    const [scheduling, setScheduling] = useState(false);
    const blank = () => ({ enabled: true, starts_at: initial?.starts_at ?? '', ends_at: initial?.ends_at ?? '', reason: initial?.reason ?? '' });
    const { data, setData, submit, processing, errors, clearErrors, reset } = useApiForm(blank());
    const notify = useNotice();

    const enabled = Boolean(maintenance?.enabled);
    const status = running ? { label: 'Running', color: 'warning' } : maintenance?.scheduled ? { label: 'Scheduled', color: 'info' } : { label: 'Off', color: 'default' };

    // the switch: on now (no schedule) or off, at once
    const toggle = async (on) => {
        const ok = await confirm(
            on
                ? {
                      title: 'Turn on maintenance mode now?',
                      message: 'Everyone but the administrators is sent to the maintenance page at once, until you turn it off. The users are notified.',
                      confirmLabel: 'Turn On',
                      tone: 'danger',
                  }
                : {
                      title: running ? 'Turn off maintenance mode?' : 'Cancel the scheduled maintenance?',
                      message: running ? 'Everyone can use the system again at once. The users are notified.' : 'It will not take place. The users are notified.',
                      confirmLabel: running ? 'Turn Off' : 'Cancel Maintenance',
                  },
        );
        if (ok) {
            setSwitching(true);
            try {
                notify((await settingsService.maintenance({ enabled: on })).message, 'success');
                refresh();
            } catch (error) {
                notify(error.message || 'Maintenance mode could not be changed.', 'error');
            } finally {
                setSwitching(false);
            }
        }
    };

    const openSchedule = () => {
        clearErrors();
        reset(blank());
        setScheduling(true);
    };

    const saveSchedule = (event) => {
        event.preventDefault();
        submit(() => settingsService.maintenance(data), { onSuccess: () => setScheduling(false) });
    };

    const startsNow = !data.starts_at || new Date(data.starts_at) <= new Date();

    return (
        <Paper sx={{ p: 3, boxShadow: 3 }}>
            <Stack direction={{ xs: 'column', sm: 'row' }} spacing={2} sx={{ justifyContent: 'space-between', alignItems: { sm: 'center' } }}>
                <Box sx={{ minWidth: 0 }}>
                    <Stack direction="row" spacing={1} sx={{ alignItems: 'center' }}>
                        <Typography variant="h6" sx={{ fontWeight: 700, fontSize: '1rem' }}>
                            Maintenance Mode
                        </Typography>
                        <Chip label={status.label} color={status.color} size="small" sx={{ fontWeight: 600 }} />
                    </Stack>
                    <Typography variant="body2" sx={{ color: 'text.secondary', mt: 0.5 }}>
                        While it runs, everyone but the administrators sees the maintenance page, and only administrators can sign in (on their own sign-in page).
                    </Typography>
                </Box>
                <Stack direction="row" spacing={1.5} sx={{ alignItems: 'center', flexShrink: 0 }}>
                    <Button variant="outlined" size="small" onClick={openSchedule} startIcon={<Icon name="calendar" className="h-4 w-4" />}>
                        {enabled ? 'Edit Schedule' : 'Schedule'}
                    </Button>
                    <FormControlLabel
                        control={<Switch checked={enabled} disabled={switching} onChange={(event) => toggle(event.target.checked)} color="warning" />}
                        label={enabled ? 'On' : 'Off'}
                        sx={{ mr: 0 }}
                    />
                </Stack>
            </Stack>

            {enabled && (maintenance.schedule || maintenance.reason) && (
                <Alert severity={running ? 'warning' : 'info'} sx={{ mt: 2 }}>
                    {maintenance.schedule && (
                        <>
                            <strong>{running ? 'Running' : 'Scheduled'}:</strong> {maintenance.schedule}
                            {maintenance.reason ? <br /> : null}
                        </>
                    )}
                    {maintenance.reason && (
                        <>
                            <strong>Reason:</strong>
                            <RichText value={maintenance.reason} sx={{ '& p': { m: 0 } }} />
                        </>
                    )}
                </Alert>
            )}

            <DialogShell show={scheduling} onClose={processing ? undefined : () => setScheduling(false)} maxWidth="sm" labelledBy="maintenanceScheduleTitle">
                <ModalHeader id="maintenanceScheduleTitle" title="Schedule Maintenance" onClose={() => setScheduling(false)} />
                <ModalForm onSubmit={saveSchedule} noValidate busy={processing}>
                    <ModalBody>
                        <Stack spacing={2.5} sx={{ pt: 1 }}>
                            <Box sx={{ display: 'grid', gap: 2, gridTemplateColumns: { xs: '1fr', sm: 'repeat(2, 1fr)' } }}>
                                <TextField
                                    type="datetime-local"
                                    label="Starts (optional)"
                                    value={data.starts_at}
                                    onChange={(event) => setData('starts_at', event.target.value)}
                                    error={Boolean(errors.starts_at)}
                                    helperText={errors.starts_at || 'Empty: now'}
                                    slotProps={{ inputLabel: { shrink: true } }}
                                />
                                <TextField
                                    type="datetime-local"
                                    label="Ends (optional)"
                                    value={data.ends_at}
                                    onChange={(event) => setData('ends_at', event.target.value)}
                                    error={Boolean(errors.ends_at)}
                                    helperText={errors.ends_at || 'Empty: until it is turned off'}
                                    slotProps={{ inputLabel: { shrink: true }, htmlInput: { min: data.starts_at || undefined } }}
                                />
                            </Box>
                            <RichTextEditor
                                id="maintenanceReason"
                                label="Reason (optional)"
                                placeholder="e.g. Server upgrade. The system will be back shortly."
                                value={data.reason ?? ''}
                                onChange={(value) => setData('reason', value)}
                                error={errors.reason}
                                helperText="Shown on the maintenance page and in the users’ notifications"
                                minRows={3}
                            />
                            <Alert severity={startsNow ? 'warning' : 'info'}>
                                {startsNow
                                    ? 'It starts when you save: open pages switch to the maintenance page at once.'
                                    : 'The users are notified now; at the start, open pages switch to the maintenance page on their own.'}
                            </Alert>
                        </Stack>
                    </ModalBody>
                    <ModalFooter>
                        <PrimaryButton type="submit" loading={processing} loadingText="Saving...">
                            {startsNow ? 'Start Maintenance' : 'Schedule'}
                        </PrimaryButton>
                    </ModalFooter>
                </ModalForm>
            </DialogShell>
        </Paper>
    );
}

/** A text field of these forms (MUI), its label always above. */
function Field({ label, value, onChange, error, helperText, ...props }) {
    return (
        <TextField
            fullWidth
            label={label}
            value={value ?? ''}
            onChange={(event) => onChange(event.target.value)}
            error={Boolean(error)}
            helperText={error || helperText}
            {...props}
            slotProps={{ inputLabel: { shrink: true }, ...props.slotProps }}
        />
    );
}

/** A card of these settings: a title, a line about it, a source chip, then its form. */
function SettingsCard({ title, description, chip, children, onSubmit }) {
    return (
        <Paper component="form" onSubmit={onSubmit} noValidate sx={{ p: 3, boxShadow: 3 }}>
            <Stack direction="row" spacing={1} sx={{ alignItems: 'center' }}>
                <Typography variant="h6" sx={{ fontWeight: 700, fontSize: '1rem' }}>
                    {title}
                </Typography>
                {chip}
            </Stack>
            <Typography variant="body2" sx={{ color: 'text.secondary', mt: 0.5, mb: 3 }}>
                {description}
            </Typography>
            {children}
        </Paper>
    );
}

/**
 * Email (SMTP): only the account (username, password) and the from address (App\Support\MailSettings). The server
 * (host, port) stays the one in use (saved, else .env's); the encryption follows the port (465: SSL, else TLS); the
 * sender's name is the app's. Until saved here, .env's MAIL_* values are used (and shown). The password is never sent back: empty keeps it.
 */
function MailCard({ initial }) {
    const { data, setData, submit, processing, errors } = useApiForm({
        username: initial.username ?? '',
        password: '',
        from_address: initial.from_address ?? '',
    });
    const test = useApiForm({ to: '' });
    const [showPassword, setShowPassword] = useState(false);

    const save = (event) => {
        event.preventDefault();
        submit(() => settingsService.saveMail(data), { onSuccess: () => setData('password', '') });
    };
    const sendTest = (event) => {
        event.preventDefault();
        test.submit(() => settingsService.testMail(test.data.to));
    };

    return (
        <>
            <SettingsCard
                title="Email (SMTP)"
                description="The mail server the system sends its emails with (activity reminders and other notices)."
                chip={
                    <Chip
                        size="small"
                        label={initial.source === 'settings' ? 'Saved here' : 'From .env'}
                        color={initial.source === 'settings' ? 'success' : 'default'}
                        sx={{ fontWeight: 600 }}
                    />
                }
                onSubmit={save}
            >
                <Box sx={{ display: 'grid', gap: 2, gridTemplateColumns: { xs: '1fr', sm: 'repeat(2, minmax(0, 1fr))' } }}>
                    <Field label="Username" autoComplete="off" value={data.username} onChange={(value) => setData('username', value)} error={errors.username} required />
                    <Field
                        label="Password"
                        type={showPassword ? 'text' : 'password'}
                        autoComplete="new-password"
                        placeholder={initial.has_password ? '•••••••• (saved: leave empty to keep it)' : ''}
                        value={data.password}
                        onChange={(value) => setData('password', value)}
                        error={errors.password}
                        helperText="Kept encrypted."
                        required={!initial.has_password}
                        slotProps={{
                            input: {
                                endAdornment: (
                                    <Button size="small" onClick={() => setShowPassword((shown) => !shown)} sx={{ minWidth: 0 }}>
                                        {showPassword ? 'Hide' : 'Show'}
                                    </Button>
                                ),
                            },
                        }}
                    />
                    <Field
                        label="From address"
                        sx={{ gridColumn: '1 / -1' }}
                        type="email"
                        placeholder="e.g. noreply@school.edu"
                        value={data.from_address}
                        onChange={(value) => setData('from_address', value)}
                        error={errors.from_address}
                        required
                    />
                </Box>
                <Box sx={{ display: 'flex', justifyContent: 'flex-end', mt: 3 }}>
                    <PrimaryButton type="submit" loading={processing} loadingText="Saving...">
                        Save Email Settings
                    </PrimaryButton>
                </Box>
            </SettingsCard>

            {/* a test email with the saved settings: its own form (Enter sends it) */}
            <SettingsCard title="Test Email" description="Sends a test email with the saved email settings: save your changes first." onSubmit={sendTest}>
                <Box sx={{ display: 'flex', gap: 1.5, alignItems: 'flex-start', flexWrap: 'wrap' }}>
                    <Field
                        label="Email"
                        type="email"
                        placeholder="you@example.com"
                        value={test.data.to}
                        onChange={(value) => test.setData('to', value)}
                        error={test.errors.to}
                        required
                        sx={{ flex: '1 1 280px' }}
                    />
                    <PrimaryButton
                        type="submit"
                        loading={test.processing}
                        loadingText="Sending..."
                        disabled={!test.data.to}
                        startIcon={<Icon name="mail" className="h-4 w-4" />}
                        sx={{ mt: 1 }}
                    >
                        Send Test Email
                    </PrimaryButton>
                </Box>
            </SettingsCard>
        </>
    );
}

/**
 * The administrators' sign-in page (/admin/login/{key}): a new key. The current key first (when there is one); the
 * new one is kept hashed in .env (ADMIN_LOGIN_PASSWORD).
 */
function AdminLoginCard({ configured }) {
    const { data, setData, submit, processing, errors, reset } = useApiForm({ current_password: '', password: '', password_confirmation: '' });

    const save = (event) => {
        event.preventDefault();
        submit(() => settingsService.changeAdminKey(data), { onSuccess: () => reset() });
    };

    return (
        <SettingsCard
            title="Administrator Sign-in Page"
            description="During maintenance the usual sign-in page is closed: administrators sign in at /admin/login/{key}, which opens only then. Change the key here: the old address stops working at once."
            chip={<Chip size="small" label={configured ? 'Key set' : 'No key'} color={configured ? 'success' : 'warning'} sx={{ fontWeight: 600 }} />}
            onSubmit={save}
        >
            {!configured && (
                <Alert severity="warning" sx={{ mb: 2.5 }}>
                    No key is set: administrators sign in on the usual sign-in page. Once set, they sign in only on their own page.
                </Alert>
            )}
            <Box sx={{ display: 'grid', gap: 2 }}>
                {configured && (
                    <Field
                        label="Current key"
                        type="password"
                        autoComplete="off"
                        value={data.current_password}
                        onChange={(value) => setData('current_password', value)}
                        error={errors.current_password}
                        required
                    />
                )}
                <Field
                    label="New key"
                    type="password"
                    autoComplete="new-password"
                    value={data.password}
                    onChange={(value) => setData('password', value)}
                    error={errors.password}
                    helperText="8 to 128 letters, numbers, - or _"
                    required
                />
                <Field
                    label="Confirm new key"
                    type="password"
                    autoComplete="new-password"
                    value={data.password_confirmation}
                    onChange={(value) => setData('password_confirmation', value)}
                    error={errors.password_confirmation}
                    required
                />
            </Box>
            <Box sx={{ display: 'flex', justifyContent: 'flex-end', mt: 3 }}>
                <PrimaryButton type="submit" loading={processing} loadingText="Saving...">
                    Change Key
                </PrimaryButton>
            </Box>
        </SettingsCard>
    );
}

/**
 * The default location (App\Support\DefaultLocation): where every map starts and new activity days are placed, and where the map's
 * corner button goes. The days saved before keep their own place.
 */
function LocationCard({ initial }) {
    const { data, setData, submit, processing, errors } = useApiForm({ latitude: initial.latitude, longitude: initial.longitude });

    return (
        <SettingsCard
            title="Default Location"
            description="Where the maps start and new activity days are placed. Activities already saved keep their own place."
            onSubmit={(event) => {
                event.preventDefault();
                submit(() => settingsService.saveLocation(data));
            }}
        >
            <Typography variant="caption" component="p" sx={{ color: 'text.secondary', mb: 1 }}>
                Click the map or drag the pin to set it (on land).
            </Typography>
            <Suspense fallback={<Box sx={{ height: 320, borderRadius: '5px', bgcolor: 'action.hover' }} />}>
                <GeofencePicker
                    latitude={data.latitude}
                    longitude={data.longitude}
                    radius={null}
                    className="h-80"
                    onChange={(latitude, longitude) => setData({ latitude, longitude })}
                />
            </Suspense>
            {(errors.latitude || errors.longitude) && (
                <Typography variant="caption" color="error">
                    {errors.latitude || errors.longitude}
                </Typography>
            )}
            <Box sx={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 2, mt: 2, flexWrap: 'wrap' }}>
                <Typography variant="body2" sx={{ color: 'text.secondary', fontVariantNumeric: 'tabular-nums' }}>
                    {Number(data.latitude).toFixed(7)}, {Number(data.longitude).toFixed(7)}
                </Typography>
                <PrimaryButton type="submit" loading={processing} loadingText="Saving...">
                    Save Location
                </PrimaryButton>
            </Box>
        </SettingsCard>
    );
}

/** The page's tabs: [value, label]. */
const TABS = [
    ['maintenance', 'Maintenance'],
    ['location', 'Default Location'],
    ['email', 'Email'],
    ['sign-in', 'Sign-in Page'],
    ['system', 'Logs & Cache'],
];

export default function Index({ maintenanceForm, mailForm, adminLogin }) {
    const { defaultLocation } = usePage().props;
    const [tab, setTab] = useState('maintenance');
    const confirm = useConfirm();
    const notify = useNotice();
    const [clearing, setClearing] = useState(false);

    const clearCache = async () => {
        const ok = await confirm({
            title: 'Clear the optimization caches?',
            message: 'Runs optimize:clear: the cached config, routes, views, events and data are removed and rebuilt on the next requests. Saved settings are kept.',
            confirmLabel: 'Optimize Clear',
            tone: 'danger',
        });
        if (ok) {
            setClearing(true);
            try {
                notify((await settingsService.clearCache()).message, 'success');
            } catch (error) {
                notify(error.message || 'The cache could not be cleared.', 'error');
            } finally {
                setClearing(false);
            }
        }
    };

    return (
        <>
            <PageMeta title="System - Settings" />
            <PageHeader title="System - Settings" subtitle="Maintenance mode, the default location, email, the administrators' sign-in page, logs and the cache" />

            {/* one tab for each setting */}
            <Tabs
                value={tab}
                onChange={(_, value) => setTab(value)}
                variant="scrollable"
                scrollButtons="auto"
                aria-label="Settings"
                sx={{ mb: 3, borderBottom: 1, borderColor: 'divider' }}
            >
                {TABS.map(([value, label]) => (
                    <Tab key={value} value={value} label={label} sx={{ textTransform: 'none', fontWeight: 600 }} />
                ))}
            </Tabs>

            <Stack spacing={3} sx={{ mb: 4 }}>
                {tab === 'maintenance' && <MaintenanceCard initial={maintenanceForm} />}

                {tab === 'location' && defaultLocation && <LocationCard key={JSON.stringify(defaultLocation)} initial={defaultLocation} />}

                {tab === 'email' && <MailCard key={JSON.stringify(mailForm)} initial={mailForm} />}

                {tab === 'sign-in' && <AdminLoginCard configured={Boolean(adminLogin?.configured)} />}

                {tab === 'system' && (
                    <Box sx={{ display: 'grid', gap: 3, gridTemplateColumns: { xs: '1fr', sm: 'repeat(2, minmax(0, 1fr))' } }}>
                        {/* A full page load (not an Inertia visit): the logs page is a Laravel error page. */}
                        <ActionCard
                            title="System Logs"
                            description="View application logs and debug information"
                            action={
                                <Button variant="contained" size="small" href={route('admin.settings.logs')}>
                                    View Logs
                                </Button>
                            }
                        />
                        <ActionCard
                            title="Cache & Performance"
                            description="Clears the cached config, routes, views, events and data (php artisan optimize:clear)"
                            action={
                                <DangerButton size="small" onClick={clearCache} loading={clearing} loadingText="Clearing...">
                                    Optimize Clear
                                </DangerButton>
                            }
                        />
                    </Box>
                )}
            </Stack>
        </>
    );
}
