import PageMeta from '@/Components/Others/PageMeta';
import { useConfirm } from '@/Components/Modals/ConfirmProvider';
import { useState } from 'react';
import DangerButton from '@/Components/Buttons/DangerButton';
import ActionCard from '@/Components/Cards/ActionCard';
import SettingsForm from '@/Components/Forms/SettingsForm';
import FlashMessages from '@/Components/Others/FlashMessages';
import PageHeader from '@/Components/Others/PageHeader';
import { router } from '@inertiajs/react';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';

export default function Index({ settings }) {
    const confirm = useConfirm();
    const [clearing, setClearing] = useState(false);

    const clearCache = async () => {
        const ok = await confirm({
            title: 'Clear the cache?',
            message: 'Cached data is removed and rebuilt on the next requests. Saved settings are kept.',
            confirmLabel: 'Clear Cache',
            tone: 'danger',
        });
        if (ok) {
            router.post(route('admin.settings.clear-cache'), {}, { preserveScroll: true, onStart: () => setClearing(true), onFinish: () => setClearing(false) });
        }
    };

    return (
        <>
            <PageMeta title="Settings" />
            <PageHeader title="Settings" subtitle="Configure application settings" />

            <FlashMessages keys={['success']} />

            <Box sx={{ mb: 4, display: 'grid', gap: 3, gridTemplateColumns: { xs: '1fr', md: 'repeat(3, 1fr)' } }}>
                <ActionCard
                    title="Application Settings"
                    description="Configure application behavior"
                    action={
                        <Button variant="contained" size="small" href="#settings-form">
                            Configure
                        </Button>
                    }
                />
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
                    description="Clear application cache"
                    action={
                        <DangerButton size="small" onClick={clearCache} loading={clearing} loadingText="Clearing...">
                            Clear Cache
                        </DangerButton>
                    }
                />
            </Box>

            <SettingsForm settings={settings} />
        </>
    );
}
