import BackButton from '@/Components/Buttons/BackButton';
import PageMeta from '@/Components/Others/PageMeta';
import { useConfirm } from '@/Providers/ConfirmProvider';
import { useNotice } from '@/Providers/NoticeProvider';
import PrimaryButton from '@/Components/Buttons/PrimaryButton';
import SecondaryButton from '@/Components/Buttons/SecondaryButton';
import StatCard from '@/Components/Cards/StatCard';
import ImportPreviewTable from '@/Components/Lists/ImportPreviewTable';
import PageHeader from '@/Components/Others/PageHeader';
import { router, usePage } from '@inertiajs/react';
import Box from '@mui/material/Box';
import Paper from '@mui/material/Paper';
import ToggleButton from '@mui/material/ToggleButton';
import ToggleButtonGroup from '@mui/material/ToggleButtonGroup';
import Typography from '@mui/material/Typography';
import { useEffect, useMemo, useRef, useState } from 'react';

const filters = [
    ['all', 'All'],
    ['ready', 'Ready'],
    ['duplicate', 'Duplicates'],
    ['invalid', 'Invalid'],
];

/**
 * Bulk import, step 2: check every user from the file, untick any to leave out, then commit.
 */
export default function ImportPreview({ token, fileName, programs, yearLevels, rows, counts, defaultPassword, expiresInMinutes }) {
    const { errors, flash } = usePage().props;
    const notify = useNotice();

    // the server's answer as a toast: a saved row, or why the import could not start
    useEffect(() => {
        if (errors?.rows) {
            notify(errors.rows, 'error');
        } else if (flash?.success) {
            notify(`${flash.success} Statuses were checked again.`, 'success');
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [flash, errors?.rows]);
    const [selected, setSelected] = useState(() => new Set(rows.filter((row) => row.status === 'ready').map((row) => row.row)));
    const [filter, setFilter] = useState('all');
    const [busy, setBusy] = useState(false);
    const [editingRow, setEditingRow] = useState(null);
    const previousStatus = useRef(Object.fromEntries(rows.map((row) => [row.row, row.status])));

    // After an edit the server re-checks every row: tick rows that just became ready, untick rows that no longer are.
    useEffect(() => {
        // Read the old statuses now: the state updater below runs later, after the ref is replaced.
        const before = previousStatus.current;
        previousStatus.current = Object.fromEntries(rows.map((row) => [row.row, row.status]));

        setSelected((current) => {
            const next = new Set(current);
            rows.forEach((row) => {
                if (row.status !== 'ready') {
                    next.delete(row.row);
                } else if (before[row.row] !== 'ready') {
                    next.add(row.row);
                }
            });
            return next;
        });
    }, [rows]);

    const visibleRows = useMemo(() => (filter === 'all' ? rows : rows.filter((row) => row.status === filter)), [rows, filter]);

    const toggle = (rowNumber) =>
        setSelected((current) => {
            const next = new Set(current);
            next.has(rowNumber) ? next.delete(rowNumber) : next.add(rowNumber);
            return next;
        });

    const toggleAll = (checked) =>
        setSelected((current) => {
            const next = new Set(current);
            visibleRows.filter((row) => row.status === 'ready').forEach((row) => (checked ? next.add(row.row) : next.delete(row.row)));
            return next;
        });

    const confirm = useConfirm();
    const [cancelling, setCancelling] = useState(false);

    const commit = async () => {
        const count = selected.size;
        const ok = await confirm({
            title: `Create ${count} user account${count === 1 ? '' : 's'}?`,
            message: `${count} student account${count === 1 ? '' : 's'} will be created, each in their own program and year level. Duplicate and invalid rows are skipped.`,
            confirmLabel: 'Create Accounts',
        });
        if (!ok) {
            return;
        }
        router.post(route('admin.users.import.commit', token), { rows: [...selected] }, { onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    };

    const cancel = async () => {
        const ok = await confirm({
            title: 'Discard this import?',
            message: 'The uploaded file and any changes you made here will be discarded. No accounts will be created.',
            confirmLabel: 'Discard Import',
            tone: 'danger',
        });
        if (!ok) {
            return;
        }
        router.delete(route('admin.users.import.cancel', token), { onStart: () => setCancelling(true), onFinish: () => setCancelling(false) });
    };

    const notImported = counts.total - selected.size;

    return (
        <>
            <PageMeta title="Review Import" />
            <PageHeader
                title="Review Import"
                subtitle={
                    <>
                        Check and fix every user from <strong>{fileName}</strong> before creating their accounts. Nothing has been saved yet.
                    </>
                }
                action={<BackButton href={route('admin.users.index')} label="Back to Users" />}
                sx={{ mb: 3 }}
            />

            <Box sx={{ mb: 3, display: 'grid', gap: 2, gridTemplateColumns: { xs: 'repeat(2, 1fr)', md: 'repeat(5, 1fr)' } }}>
                <Paper sx={{ p: 2, boxShadow: 1, gridColumn: { xs: 'span 2', md: 'span 2' } }}>
                    <Typography variant="caption" sx={{ fontWeight: 600, color: 'text.secondary', textTransform: 'uppercase', letterSpacing: '0.05em' }}>
                        New accounts
                    </Typography>
                    <Typography sx={{ fontWeight: 600, mt: 0.5 }}>Each in their row&apos;s program and year level</Typography>
                    <Typography sx={{ color: 'text.secondary' }} variant="caption">
                        Accounts get the Student role and the password <code>{defaultPassword}</code>.
                    </Typography>
                </Paper>
                <StatCard label="Ready" value={counts.ready} icon="checkCircle" description="Rows that can be created" />
                <StatCard label="Duplicates" value={counts.duplicate} icon="copy" description="Rows of an account that already exists" />
                <StatCard label="Invalid" value={counts.invalid} icon="warning" description="Rows with a problem to fix first" />
            </Box>

            <Box sx={{ mb: 1.5, display: 'flex', flexWrap: 'wrap', alignItems: 'center', justifyContent: 'space-between', gap: 1.5 }}>
                <ToggleButtonGroup size="small" exclusive value={filter} onChange={(event, value) => value && setFilter(value)} aria-label="Show rows">
                    {filters.map(([value, label]) => (
                        <ToggleButton key={value} value={value} sx={{ textTransform: 'none', px: 1.5 }}>
                            {label}
                            {value !== 'all' && (
                                <Box component="span" sx={{ ml: 0.5, opacity: 0.75 }}>
                                    ({counts[value]})
                                </Box>
                            )}
                        </ToggleButton>
                    ))}
                </ToggleButtonGroup>
                <Typography sx={{ color: 'text.secondary' }} variant="body2">
                    {selected.size} of {counts.ready} ready users selected. Edit a duplicate or invalid row to fix it; otherwise it is not imported.
                </Typography>
            </Box>

            <ImportPreviewTable
                token={token}
                programs={programs}
                yearLevels={yearLevels}
                list={visibleRows}
                selected={selected}
                onToggle={toggle}
                onToggleAll={toggleAll}
                editingRow={editingRow}
                onEdit={setEditingRow}
            />

            <Box
                sx={{
                    position: 'sticky',
                    bottom: 0,
                    zIndex: 20,
                    mt: 3,
                    py: 2,
                    borderTop: 1,
                    borderColor: 'divider',
                    bgcolor: 'background.default',
                    display: 'flex',
                    flexDirection: { xs: 'column-reverse', sm: 'row' },
                    alignItems: { sm: 'center' },
                    justifyContent: 'space-between',
                    gap: 1.5,
                }}
            >
                <Typography sx={{ color: 'text.secondary' }} variant="caption">
                    This review expires after {expiresInMinutes} minutes. Upload the file again if it does.
                </Typography>
                <Box sx={{ display: 'flex', gap: 1.5, flexDirection: { xs: 'column-reverse', sm: 'row' } }}>
                    <SecondaryButton onClick={cancel} disabled={busy} loading={cancelling} loadingText="Discarding...">
                        Cancel Import
                    </SecondaryButton>
                    <PrimaryButton
                        color="success"
                        onClick={commit}
                        disabled={cancelling || selected.size === 0 || editingRow !== null}
                        loading={busy}
                        loadingText="Creating accounts..."
                    >
                        {`Commit and Create ${selected.size} User${selected.size === 1 ? '' : 's'}`}
                    </PrimaryButton>
                </Box>
            </Box>
            {notImported > 0 && (
                <Box component="span" sx={{ position: 'absolute', width: 1, height: 1, overflow: 'hidden', clip: 'rect(0 0 0 0)' }}>
                    {notImported} rows will not be imported.
                </Box>
            )}
        </>
    );
}
