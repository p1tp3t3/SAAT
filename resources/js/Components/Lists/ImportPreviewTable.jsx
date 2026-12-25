import FormBusy from '@/Components/Forms/FormBusy';
import { useConfirm } from '@/Providers/ConfirmProvider';
import RowActions from '@/Components/Buttons/RowActions';
import PrimaryButton from '@/Components/Buttons/PrimaryButton';
import SecondaryButton from '@/Components/Buttons/SecondaryButton';
import Checkbox from '@/Components/Inputs/Checkbox';
import { numberCellSx, numberHeadSx, SortHeading } from '@/Components/Lists/DataTable';
import { useTableSort } from '@/Components/Lists/tableSort';
import TextInput from '@/Components/Inputs/TextInput';
import Icon from '@/Components/Others/Icon';
import StatusChip from '@/Components/Others/StatusChip';
import { useForm } from '@inertiajs/react';
import MenuItem from '@mui/material/MenuItem';
import TextField from '@mui/material/TextField';
import Paper from '@mui/material/Paper';
import Stack from '@mui/material/Stack';
import Table from '@mui/material/Table';
import TableBody from '@mui/material/TableBody';
import TableCell from '@mui/material/TableCell';
import TableContainer from '@mui/material/TableContainer';
import TableHead from '@mui/material/TableHead';
import TableRow from '@mui/material/TableRow';
import { alpha } from '@mui/material/styles';

const statusLabel = { ready: 'Ready', duplicate: 'Duplicate', invalid: 'Invalid' };

function StatusCells({ row }) {
    return (
        <>
            <TableCell>
                <StatusChip status={row.status} label={statusLabel[row.status]} />
            </TableCell>
            <TableCell sx={{ color: 'text.secondary', minWidth: 200 }}>{row.reason ?? ''}</TableCell>
        </>
    );
}

/** A row being fixed: inputs for the ID number, name and email, saved to the server which checks the whole file again. */
function EditingRow({ token, row, number, programs, yearLevels, onDone }) {
    const form = useForm({
        id_number: row.id_number ?? '',
        first_name: row.first_name,
        middle_name: row.middle_name ?? '',
        last_name: row.last_name,
        suffix: row.suffix ?? '',
        email: row.email,
        program: row.program_id ? row.program : '',
        year_level: Number.isInteger(row.year_level) ? row.year_level : '',
        // (a program divided into sections; empty: none)
        section: row.section ?? '',
    });

    const confirm = useConfirm();

    const save = async () => {
        const ok = await confirm({
            title: 'Save changes?',
            message: `Save the changes to row ${row.row}? Every row is checked again afterwards.`,
            confirmLabel: 'Save Changes',
        });
        if (!ok) {
            return;
        }
        form.patch(route('admin.users.import.rows.update', [token, row.row]), { preserveScroll: true, preserveState: true, onSuccess: onDone });
    };

    const onKeyDown = (event) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            save();
        } else if (event.key === 'Escape') {
            onDone();
        }
    };

    const field = (name, label, extra = {}) => (
        <TableCell sx={{ verticalAlign: 'top' }}>
            <TextInput
                aria-label={label}
                placeholder={label}
                value={form.data[name]}
                onChange={(event) => form.setData(name, event.target.value)}
                onKeyDown={onKeyDown}
                error={form.errors[name]}
                sx={{ minWidth: name === 'email' ? 220 : name === 'suffix' ? 80 : 140 }}
                {...extra}
            />
        </TableCell>
    );

    return (
        <TableRow sx={(theme) => ({ bgcolor: alpha(theme.palette.primary.main, 0.06) })}>
            <TableCell padding="checkbox" sx={{ verticalAlign: 'top' }}>
                <Checkbox disabled slotProps={{ input: { 'aria-label': 'Editing' } }} />
            </TableCell>
            <TableCell sx={{ ...numberCellSx, verticalAlign: 'top', pt: 2.5 }}>{number}</TableCell>
            <TableCell sx={{ verticalAlign: 'top', pt: 2.5, color: 'text.secondary' }}>{row.row}</TableCell>
            <FormBusy busy={form.processing}>
                {field('id_number', 'ID number', { isFocused: true })}
                {field('first_name', 'First name')}
                {field('middle_name', 'Middle name')}
                {field('last_name', 'Last name')}
                {field('suffix', 'Suffix')}
                {field('email', 'Email', { type: 'email' })}
                <TableCell sx={{ verticalAlign: 'top' }}>
                    <TextField
                        select
                        size="small"
                        aria-label="Program"
                        value={form.data.program}
                        onChange={(event) => form.setData('program', event.target.value)}
                        error={Boolean(form.errors.program)}
                        helperText={form.errors.program}
                        sx={{ minWidth: 110 }}
                        slotProps={{ select: { displayEmpty: true } }}
                    >
                        <MenuItem value="" disabled>
                            Program
                        </MenuItem>
                        {programs.map((program) => (
                            <MenuItem key={program.id} value={program.abbreviation}>
                                {program.abbreviation}
                            </MenuItem>
                        ))}
                    </TextField>
                </TableCell>
                <TableCell sx={{ verticalAlign: 'top' }}>
                    <TextField
                        select
                        size="small"
                        aria-label="Year level"
                        value={form.data.year_level}
                        onChange={(event) => form.setData('year_level', event.target.value)}
                        error={Boolean(form.errors.year_level)}
                        helperText={form.errors.year_level}
                        sx={{ minWidth: 110 }}
                        slotProps={{ select: { displayEmpty: true } }}
                    >
                        <MenuItem value="" disabled>
                            Year
                        </MenuItem>
                        {yearLevels.map((level) => (
                            <MenuItem key={level.value} value={level.value}>
                                {level.label}
                            </MenuItem>
                        ))}
                    </TextField>
                </TableCell>
                <TableCell sx={{ verticalAlign: 'top' }}>
                    <TextField
                        size="small"
                        aria-label="Section"
                        placeholder="None"
                        value={form.data.section}
                        onChange={(event) => form.setData('section', event.target.value.toUpperCase())}
                        error={Boolean(form.errors.section)}
                        helperText={form.errors.section}
                        sx={{ width: 90 }}
                        slotProps={{ htmlInput: { maxLength: 32 } }}
                    />
                </TableCell>
            </FormBusy>
            <StatusCells row={row} />
            <TableCell sx={{ verticalAlign: 'top' }}>
                <Stack direction="row" spacing={1}>
                    <PrimaryButton size="small" onClick={save} loading={form.processing} startIcon={<Icon name="check" className="h-4 w-4" />}>
                        Save
                    </PrimaryButton>
                    <SecondaryButton size="small" onClick={onDone} disabled={form.processing}>
                        Cancel
                    </SecondaryButton>
                </Stack>
            </TableCell>
        </TableRow>
    );
}

/**
 * One row per user from an uploaded import file, for checking and fixing before the commit.
 * Only "ready" rows can be selected; selected is a Set of spreadsheet row numbers.
 * Any row (including duplicate and invalid ones) can be edited.
 */
export default function ImportPreviewTable({ token, programs = [], yearLevels = [], list, selected, onToggle, onToggleAll, editingRow, onEdit }) {
    const yearLabel = (value) => yearLevels.find((level) => level.value === value)?.label ?? (value === '' || value === null ? '—' : String(value));
    const readyRows = list.filter((row) => row.status === 'ready');
    const allSelected = readyRows.length > 0 && readyRows.every((row) => selected.has(row.row));
    const someSelected = readyRows.some((row) => selected.has(row.row));

    const columns = [
        { key: 'row', label: 'Row' },
        { key: 'id_number', label: 'ID Number' },
        { key: 'first_name', label: 'First Name' },
        { key: 'middle_name', label: 'Middle Name' },
        { key: 'last_name', label: 'Last Name' },
        { key: 'suffix', label: 'Suffix' },
        { key: 'email', label: 'Email' },
        { key: 'program', label: 'Program' },
        { key: 'year_level', label: 'Year Level', sortValue: (row) => (Number.isInteger(row.year_level) ? row.year_level : null) },
        { key: 'section', label: 'Section' },
        { key: 'status', label: 'Status', sortValue: (row) => statusLabel[row.status] },
        { key: 'reason', label: 'Notes' },
        { key: 'actions', label: 'Actions' },
    ];
    const { sorted, orderBy, order, toggle } = useTableSort(list, columns);

    return (
        <Paper sx={{ overflow: 'hidden', boxShadow: 3, borderRadius: '5px' }}>
            <TableContainer sx={{ maxHeight: '60vh' }}>
                <Table stickyHeader size="small">
                    <TableHead>
                        <TableRow>
                            <TableCell padding="checkbox">
                                <Checkbox
                                    checked={allSelected}
                                    indeterminate={someSelected && !allSelected}
                                    disabled={readyRows.length === 0}
                                    onChange={(event) => onToggleAll(event.target.checked)}
                                    slotProps={{ input: { 'aria-label': 'Select all ready users' } }}
                                />
                            </TableCell>
                            <TableCell sx={numberHeadSx}>#</TableCell>
                            {columns.map((column) => (
                                <TableCell key={column.key} sortDirection={orderBy === column.key ? order : false} sx={{ whiteSpace: 'nowrap' }}>
                                    <SortHeading column={column} orderBy={orderBy} order={order} onSort={toggle} />
                                </TableCell>
                            ))}
                        </TableRow>
                    </TableHead>
                    <TableBody>
                        {list.length === 0 && (
                            <TableRow>
                                <TableCell colSpan={15} align="center" sx={{ py: 5, color: 'text.secondary' }}>
                                    No rows match this filter.
                                </TableCell>
                            </TableRow>
                        )}
                        {sorted.map((row, index) => {
                            if (editingRow === row.row) {
                                return (
                                    <EditingRow key={row.row} token={token} row={row} number={index + 1} programs={programs} yearLevels={yearLevels} onDone={() => onEdit(null)} />
                                );
                            }

                            const ready = row.status === 'ready';
                            const checked = ready && selected.has(row.row);

                            return (
                                <TableRow key={row.row} hover={ready} sx={{ opacity: ready && !checked ? 0.6 : 1, bgcolor: ready ? undefined : 'action.hover' }}>
                                    <TableCell padding="checkbox">
                                        <Checkbox
                                            checked={checked}
                                            disabled={!ready}
                                            onChange={() => onToggle(row.row)}
                                            slotProps={{ input: { 'aria-label': `Import ${row.email || `row ${row.row}`}` } }}
                                        />
                                    </TableCell>
                                    <TableCell sx={numberCellSx}>{index + 1}</TableCell>
                                    <TableCell sx={{ color: 'text.secondary' }}>{row.row}</TableCell>
                                    <TableCell sx={{ whiteSpace: 'nowrap', color: row.id_number ? 'text.primary' : 'error.main' }}>{row.id_number || '—'}</TableCell>
                                    <TableCell sx={{ fontWeight: 500 }}>{row.first_name || '—'}</TableCell>
                                    <TableCell>{row.middle_name || '—'}</TableCell>
                                    <TableCell sx={{ fontWeight: 500 }}>{row.last_name || '—'}</TableCell>
                                    <TableCell>{row.suffix || '—'}</TableCell>
                                    <TableCell>{row.email || '—'}</TableCell>
                                    <TableCell sx={{ fontWeight: 500, color: row.program_id ? 'text.primary' : 'error.main' }}>{row.program || '—'}</TableCell>
                                    <TableCell sx={{ whiteSpace: 'nowrap', color: Number.isInteger(row.year_level) ? 'text.primary' : 'error.main' }}>
                                        {yearLabel(row.year_level)}
                                    </TableCell>
                                    <TableCell>{row.section || '—'}</TableCell>
                                    <StatusCells row={row} />
                                    <TableCell>
                                        <RowActions actions={[{ label: 'Edit', icon: 'pencil', disabled: editingRow !== null, onClick: () => onEdit(row.row) }]} />
                                    </TableCell>
                                </TableRow>
                            );
                        })}
                    </TableBody>
                </Table>
            </TableContainer>
        </Paper>
    );
}
