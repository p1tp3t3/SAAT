import PrimaryButton from '@/Components/Buttons/PrimaryButton';
import RowActions from '@/Components/Buttons/RowActions';
import DataTable, { StackedCell } from '@/Components/Lists/DataTable';
import ConfirmDialog from '@/Components/Modals/ConfirmDialog';
import Icon from '@/Components/Others/Icon';
import { useNotice } from '@/Components/Others/NoticeProvider';
import PageHeader from '@/Components/Others/PageHeader';
import PageMeta from '@/Components/Others/PageMeta';
import StatusChip from '@/Components/Others/StatusChip';
import { backupService } from '@/Services/Backup/BackupService';
import { router } from '@inertiajs/react';
import Alert from '@mui/material/Alert';
import Button from '@mui/material/Button';
import Stack from '@mui/material/Stack';
import { useState } from 'react';

/** "12.4 MB" */
const fileSize = (bytes) => {
    const units = ['B', 'KB', 'MB', 'GB'];
    let size = bytes;
    let unit = 0;
    while (size >= 1024 && unit < units.length - 1) {
        size /= 1024;
        unit += 1;
    }
    return `${size.toFixed(unit ? 1 : 0)} ${units[unit]}`;
};

/**
 * Backups (administrators): a backup is one .zip with the whole database (database.sql) and the uploaded files
 * (attendance photos, posters, venue photos, profile pictures), kept on the server; download it to keep it safe
 * elsewhere.
 */
export default function Index({ backups }) {
    const notify = useNotice();
    // 'all' (database + files) or 'database' while one is being made
    const [creating, setCreating] = useState(null);
    const [deleting, setDeleting] = useState(null);
    const [busy, setBusy] = useState(false);
    const [downloading, setDownloading] = useState(null);

    const create = async (withFiles) => {
        setCreating(withFiles ? 'all' : 'database');
        try {
            const data = await backupService.create(withFiles);
            notify(data.message);
            router.reload({ only: ['backups'], preserveScroll: true });
        } catch (error) {
            notify(error.message || 'The backup could not be made.', 'error');
        } finally {
            setCreating(null);
        }
    };

    const download = async (backup) => {
        setDownloading(backup.name);
        try {
            await backupService.download(backup.name);
        } catch (error) {
            notify(error.message, 'error');
        } finally {
            setDownloading(null);
        }
    };

    const remove = async () => {
        setBusy(true);
        try {
            const data = await backupService.remove(deleting.name);
            notify(data.message);
            router.reload({ only: ['backups'], preserveScroll: true });
        } catch (error) {
            notify(error.message, 'error');
        } finally {
            setBusy(false);
            setDeleting(null);
        }
    };

    return (
        <>
            <PageMeta title="System - Backups" />
            <PageHeader
                title="System - Backups"
                subtitle="Back up the database and the uploaded files"
                action={
                    <Stack direction="row" spacing={1} useFlexGap sx={{ flexWrap: 'wrap' }}>
                        <Button variant="outlined" onClick={() => create(false)} disabled={Boolean(creating)} startIcon={<Icon name="document" className="h-4 w-4" />}>
                            {creating === 'database' ? 'Backing up...' : 'Database Only'}
                        </Button>
                        <PrimaryButton
                            onClick={() => create(true)}
                            loading={creating === 'all'}
                            loadingText="Backing up..."
                            disabled={Boolean(creating)}
                            startIcon={<Icon name="download" className="h-4 w-4" />}
                        >
                            Back Up Now
                        </PrimaryButton>
                    </Stack>
                }
            />

            <Alert severity="info" sx={{ mb: 3 }}>
                A backup is a .zip with the whole database (<strong>database.sql</strong>) and the uploaded files (attendance photos, posters, venue photos and profile pictures, in{' '}
                <strong>storage/</strong>). It is kept on the server: download it and store it somewhere else too. To restore the database, import database.sql into MySQL; put the
                files back in storage/app.
            </Alert>

            <DataTable
                title="Saved Backups"
                columns={[
                    { key: 'name', label: 'Backup', render: (backup) => <StackedCell primary={backup.name} secondary={backup.created_ago} /> },
                    { key: 'contents', label: 'Contains', render: (backup) => <StatusChip label={backup.contents} tone={backup.contents === 'Database' ? 'info' : 'primary'} /> },
                    { key: 'created_at', label: 'Made', render: (backup) => backup.created_at },
                    { key: 'size', label: 'Size', align: 'right', render: (backup) => fileSize(backup.size) },
                    {
                        key: 'actions',
                        label: 'Actions',
                        align: 'right',
                        render: (backup) => (
                            <RowActions
                                actions={[
                                    { label: downloading === backup.name ? 'Downloading...' : 'Download', icon: 'download', onClick: () => download(backup) },
                                    { label: 'Delete', icon: 'trash', danger: true, onClick: () => setDeleting(backup) },
                                ]}
                            />
                        ),
                    },
                ]}
                rows={backups}
                getRowKey={(backup) => backup.name}
                searchPlaceholder="Search backups..."
                empty="No backups yet. Click Back Up Now to make the first one."
            />

            <ConfirmDialog open={!!deleting} title="Delete backup" confirmLabel="Delete" onConfirm={remove} onClose={() => setDeleting(null)} busy={busy}>
                Delete <strong>{deleting?.name}</strong>? It cannot be brought back (download it first to keep a copy).
            </ConfirmDialog>
        </>
    );
}
