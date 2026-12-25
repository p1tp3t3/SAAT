import BackButton from '@/Components/Buttons/BackButton';
import PrimaryButton from '@/Components/Buttons/PrimaryButton';
import SecondaryButton from '@/Components/Buttons/SecondaryButton';
import StatCard from '@/Components/Cards/StatCard';
import DataTable from '@/Components/Lists/DataTable';
import { useConfirm } from '@/Providers/ConfirmProvider';
import PageHeader from '@/Components/Others/PageHeader';
import PageMeta from '@/Components/Others/PageMeta';
import StatusChip from '@/Components/Others/StatusChip';
import { router, usePage } from '@inertiajs/react';
import Alert from '@mui/material/Alert';
import Box from '@mui/material/Box';
import Checkbox from '@mui/material/Checkbox';
import ToggleButton from '@mui/material/ToggleButton';
import ToggleButtonGroup from '@mui/material/ToggleButtonGroup';
import Typography from '@mui/material/Typography';
import { useMemo, useState } from 'react';

const YEAR = { 1: '1st Year', 2: '2nd Year', 3: '3rd Year', 4: '4th Year' };
const yearText = (value) => YEAR[value] ?? (value === '' || value === null || value === undefined ? '—' : String(value));

const FILTERS = [
    ['all', 'All'],
    ['ready', 'Ready'],
    ['unchanged', 'No change'],
    ['invalid', 'Invalid'],
];

const STATUS = { ready: ['Ready', 'success'], unchanged: ['No change', 'info'], invalid: ['Invalid', 'error'] };

/** "BSIT · 1st Year · A" → "BSIT · 2nd Year · B", the part that changes in bold (no section given: theirs, when it still fits). */
function Change({ row }) {
    const programChanges = row.current_program !== row.program;
    const yearChanges = Number(row.current_year_level) !== Number(row.year_level);
    const sectionChanges = Boolean(row.section) && row.section !== row.current_section;

    return (
        <Box sx={{ fontSize: '0.875rem' }}>
            <Typography component="span" variant="body2" sx={{ color: 'text.secondary' }}>
                {row.current_program ?? '—'} · {yearText(row.current_year_level)}
                {row.current_section ? ` · Section ${row.current_section}` : ''}
            </Typography>
            <Typography component="span" variant="body2" sx={{ mx: 0.75, color: 'text.secondary' }}>
                →
            </Typography>
            <Typography component="span" variant="body2" sx={{ fontWeight: programChanges ? 700 : 400 }}>
                {row.program || '—'}
            </Typography>
            <Typography component="span" variant="body2">
                {' · '}
            </Typography>
            <Typography component="span" variant="body2" sx={{ fontWeight: yearChanges ? 700 : 400 }}>
                {yearText(row.year_level)}
            </Typography>
            {row.section && (
                <Typography component="span" variant="body2" sx={{ fontWeight: sectionChanges ? 700 : 400 }}>
                    {` · Section ${row.section}`}
                </Typography>
            )}
        </Box>
    );
}

/**
 * Bulk update of students, step 2: every row of the file with the student, their current and new program and year
 * level, and its status. Untick any to leave out, then save (the ready rows only).
 */
export default function BulkUpdatePreview({ token, fileName, rows, counts, expiresInMinutes }) {
    const { errors } = usePage().props;
    const confirm = useConfirm();
    const [selected, setSelected] = useState(() => new Set(rows.filter((row) => row.status === 'ready').map((row) => row.row)));
    const [filter, setFilter] = useState('all');
    const [busy, setBusy] = useState(false);
    const [cancelling, setCancelling] = useState(false);

    const visible = useMemo(() => (filter === 'all' ? rows : rows.filter((row) => row.status === filter)), [rows, filter]);
    const readyVisible = visible.filter((row) => row.status === 'ready');
    const allSelected = readyVisible.length > 0 && readyVisible.every((row) => selected.has(row.row));

    const toggle = (number) =>
        setSelected((current) => {
            const next = new Set(current);
            next.has(number) ? next.delete(number) : next.add(number);
            return next;
        });
    const toggleAll = (checked) =>
        setSelected((current) => {
            const next = new Set(current);
            readyVisible.forEach((row) => (checked ? next.add(row.row) : next.delete(row.row)));
            return next;
        });

    const save = async () => {
        const count = selected.size;
        const ok = await confirm({
            title: `Update ${count} student${count === 1 ? '' : 's'}?`,
            message: `Their program and year level in the current semester will be changed as shown. Rows with no change and invalid rows are skipped.`,
            confirmLabel: 'Update Students',
        });
        if (ok) {
            router.post(route('admin.users.bulk-update.commit', token), { rows: [...selected] }, { onStart: () => setBusy(true), onFinish: () => setBusy(false) });
        }
    };

    const cancel = async () => {
        const ok = await confirm({ title: 'Discard these updates?', message: 'No students will be changed.', confirmLabel: 'Discard', tone: 'danger' });
        if (ok) {
            router.delete(route('admin.users.bulk-update.cancel', token), { onStart: () => setCancelling(true), onFinish: () => setCancelling(false) });
        }
    };

    return (
        <>
            <PageMeta title="Review Year Level Updates" />
            <PageHeader
                title="Review Year Level Updates"
                subtitle={
                    <>
                        Check every student from <strong>{fileName}</strong> before their program and year level are changed. Nothing has been saved yet.
                    </>
                }
                action={<BackButton href={route('admin.users.index')} label="Back to Users" />}
                sx={{ mb: 3 }}
            />

            <Box sx={{ mb: 3, display: 'grid', gap: 2, gridTemplateColumns: { xs: 'repeat(2, 1fr)', md: 'repeat(4, 1fr)' } }}>
                <StatCard label="Rows" value={counts.total} icon="list" description="Rows in the file" />
                <StatCard label="Ready" value={counts.ready} icon="checkCircle" description="Rows that change a student and can be saved" />
                <StatCard label="No change" value={counts.unchanged} icon="info" description="Rows that match the student already" />
                <StatCard label="Invalid" value={counts.invalid} icon="warning" description="Rows with a problem to fix first" />
            </Box>

            {errors.rows && (
                <Alert severity="error" sx={{ mb: 2 }}>
                    {errors.rows}
                </Alert>
            )}

            <Box sx={{ mb: 1.5, display: 'flex', flexWrap: 'wrap', alignItems: 'center', justifyContent: 'space-between', gap: 1.5 }}>
                <ToggleButtonGroup size="small" exclusive value={filter} onChange={(event, value) => value && setFilter(value)} aria-label="Show rows">
                    {FILTERS.map(([value, label]) => (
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
                    {selected.size} of {counts.ready} ready students selected. Fix an invalid row in the file and upload it again.
                </Typography>
            </Box>

            <DataTable
                columns={[
                    {
                        key: 'select',
                        label: (
                            <Checkbox
                                size="small"
                                checked={allSelected}
                                indeterminate={!allSelected && readyVisible.some((row) => selected.has(row.row))}
                                disabled={readyVisible.length === 0}
                                onChange={(event) => toggleAll(event.target.checked)}
                                inputProps={{ 'aria-label': 'Select every ready row shown' }}
                            />
                        ),
                        render: (row) => (
                            <Checkbox
                                size="small"
                                checked={selected.has(row.row)}
                                disabled={row.status !== 'ready'}
                                onChange={() => toggle(row.row)}
                                inputProps={{ 'aria-label': `Update row ${row.row}` }}
                            />
                        ),
                    },
                    { key: 'row', label: 'Row', render: (row) => row.row },
                    { key: 'id_number', label: 'ID Number', render: (row) => row.id_number || '—' },
                    {
                        key: 'name',
                        label: 'Student',
                        render: (row) =>
                            row.name ?? (
                                <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                                    Not found
                                </Typography>
                            ),
                    },
                    { key: 'change', label: 'Program · Year Level', render: (row) => <Change row={row} /> },
                    {
                        key: 'status',
                        label: 'Status',
                        render: (row) => (
                            <Box>
                                <StatusChip label={STATUS[row.status][0]} tone={STATUS[row.status][1]} />
                                {row.errors.map((error) => (
                                    <Typography key={error} variant="caption" component="div" sx={{ color: 'error.main', mt: 0.5 }}>
                                        {error}
                                    </Typography>
                                ))}
                            </Box>
                        ),
                    },
                ]}
                rows={visible}
                getRowKey={(row) => row.row}
                numbered={false}
                searchPlaceholder="Search rows..."
                empty="No rows to show."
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
                        Cancel
                    </SecondaryButton>
                    <PrimaryButton onClick={save} disabled={cancelling || selected.size === 0} loading={busy} loadingText="Updating...">
                        {`Update ${selected.size} Student${selected.size === 1 ? '' : 's'}`}
                    </PrimaryButton>
                </Box>
            </Box>
        </>
    );
}
