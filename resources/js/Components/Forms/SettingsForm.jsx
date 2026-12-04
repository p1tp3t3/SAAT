import { confirmUpdate, useConfirm } from '@/Components/Modals/ConfirmProvider';
import PrimaryButton from '@/Components/Buttons/PrimaryButton';
import Checkbox from '@/Components/Inputs/Checkbox';
import TextInput from '@/Components/Inputs/TextInput';
import ContentCard from '@/Components/Others/ContentCard';
import { useForm } from '@inertiajs/react';
import FormHelperText from '@mui/material/FormHelperText';
import Stack from '@mui/material/Stack';

/**
 * Application configuration (default capacity, e-mail notifications).
 */
export default function SettingsForm({ settings }) {
    const form = useForm({
        max_participants_default: settings.max_participants_default,
        email_notifications: settings.email_notifications,
    });

    const confirm = useConfirm();

    const submit = async (event) => {
        event.preventDefault();
        if (!(await confirm(confirmUpdate('settings')))) {
            return;
        }
        form.post(route('admin.settings.update'), { preserveScroll: true });
    };

    return (
        <ContentCard id="settings-form" title="Application Configuration" component="form" onSubmit={submit} noValidate busy={form.processing}>
            <Stack spacing={3} sx={{ maxWidth: 560 }}>
                <TextInput
                    id="max_participants_default"
                    label="Default Max Participants"
                    type="number"
                    slotProps={{ htmlInput: { min: 1 } }}
                    value={form.data.max_participants_default}
                    onChange={(event) => form.setData('max_participants_default', event.target.value)}
                    error={form.errors.max_participants_default}
                    helperText="Default maximum participants for new activities"
                />
                <div>
                    <Checkbox
                        id="email_notifications"
                        label="Enable Email Notifications"
                        checked={!!form.data.email_notifications}
                        onChange={(event) => form.setData('email_notifications', event.target.checked)}
                    />
                    <FormHelperText sx={{ mt: 0 }}>Send email notifications for activities and attendance</FormHelperText>
                </div>
                <div>
                    <PrimaryButton type="submit" size="large" loading={form.processing} loadingText="Saving...">
                        Save Settings
                    </PrimaryButton>
                </div>
            </Stack>
        </ContentCard>
    );
}
