import PrimaryButton from '@/Components/Buttons/PrimaryButton';
import RowActions from '@/Components/Buttons/RowActions';
import DataTable, { StackedCell } from '@/Components/Lists/DataTable';
import ConfirmDialog from '@/Components/Modals/ConfirmDialog';
import DialogShell, { ModalBody, ModalFooter, ModalForm, ModalHeader } from '@/Components/Modals/DialogShell';
import ContentCard from '@/Components/Others/ContentCard';
import Icon from '@/Components/Others/Icon';
import { useNotice } from '@/Providers/NoticeProvider';
import PageHeader from '@/Components/Others/PageHeader';
import PageMeta from '@/Components/Others/PageMeta';
import { reportService } from '@/Services/Report/ReportService';
import { router, usePage } from '@inertiajs/react';
import Alert from '@mui/material/Alert';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import CircularProgress from '@mui/material/CircularProgress';
import MenuItem from '@mui/material/MenuItem';
import Stack from '@mui/material/Stack';
import Tab from '@mui/material/Tab';
import Tabs from '@mui/material/Tabs';
import TextField from '@mui/material/TextField';
import ToggleButton from '@mui/material/ToggleButton';
import ToggleButtonGroup from '@mui/material/ToggleButtonGroup';
import Typography from '@mui/material/Typography';
import useReportExport from '@/Hooks/useReportExport';
import ReportProgress from '@/Components/Others/ReportProgress';
import { useState } from 'react';

const today = () => new Date().toLocaleDateString('en-CA');

/** A select (MUI TextField): no label drawn on it (screen readers still read it); each one's first option says what it is. */
function Select({ id, label, value, onChange, children, error, disabled, helperText }) {
    return (
        <TextField
            id={id}
            select
            fullWidth
            value={value}
            onChange={(event) => onChange(event.target.value)}
            error={Boolean(error)}
            helperText={error || helperText}
            disabled={disabled}
            slotProps={{ select: { displayEmpty: true, inputProps: { 'aria-label': label } } }}
        >
            {children}
        </TextField>
    );
}

/**
 * Generate Report (activity organizers and program heads).
 * Filters tab: the Saved Filters list; Create Filter opens a dialog for a new one (an optional name, the type of report, its period: a date range or a school year /
 * semester, and optionally a program; an administrator's reports: a role, and a program for program heads and students); saving adds it to the list. Each saved filter's Generate Report
 * opens the Report tab with its PDF (ReportGeneratorController), which can be downloaded or opened in a new tab.
 */
export default function Generate({
    types,
    programs,
    roles = null,
    adminTypes = [],
    programRoles = [],
    yearLevelRole = null,
    yearLevels = [],
    filters: saved = [],
    schoolYears = [],
    selectedSchoolYear = null,
}) {
    const notify = useNotice();
    const blank = () => ({
        name: '',
        type: types[0]?.value ?? 'attendance',
        period: 'term',
        date_from: '',
        date_to: today(),
        school_year: selectedSchoolYear ?? schoolYears[0]?.id ?? '',
        semester: '',
        program_id: '',
        role: '',
        year_level: '',
    });
    const [tab, setTab] = useState('filters');
    const [form, setForm] = useState(blank);
    const [errors, setErrors] = useState({});
    const [creating, setCreating] = useState(false);
    const [saving, setSaving] = useState(false);
    const [deleting, setDeleting] = useState(null);
    const [busy, setBusy] = useState(false);
    // the filter whose report is shown, and while it loads
    const [report, setReport] = useState(null);
    const [loading, setLoading] = useState(false);

    const set = (key) => (value) => {
        setForm((current) => ({ ...current, [key]: value, ...(key === 'school_year' ? { semester: '' } : {}) }));
        setErrors((current) => ({ ...current, [key]: undefined }));
    };
    const year = schoolYears.find((item) => item.id === form.school_year) ?? null;
    // an administrator's reports are by role; the program only for program heads and students
    const byRole = adminTypes.includes(form.type);
    // a program head's reports are of their own programs: one program needs no choice, several start with all of them
    const { auth } = usePage().props;
    const programHead = Boolean(auth.user?.is_program_head && !auth.user?.is_organizer);
    const allPrograms = programHead ? (programs.length === 1 ? programs[0].abbreviation : 'All your programs') : 'All programs';
    const showProgram = (!byRole || programRoles.includes(form.role)) && !(programHead && programs.length === 1);
    const showYearLevel = byRole && form.role === yearLevelRole;
    const scopeOf = (filter) =>
        filter.by_role ? [filter.role_label || 'All roles', filter.program, filter.year_level_label].filter(Boolean).join(' · ') : filter.program || allPrograms;

    const save = async () => {
        const problems = {};
        if (form.period === 'dates') {
            if (!form.date_from) problems.date_from = 'Choose the first day.';
            if (!form.date_to) problems.date_to = 'Choose the last day.';
            if (form.date_from && form.date_to && form.date_to < form.date_from) problems.date_to = 'The last day must be on or after the first day.';
        } else if (!form.school_year) {
            problems.school_year = 'Choose the school year.';
        }
        setErrors(problems);
        if (Object.keys(problems).length) return;

        setSaving(true);
        try {
            const data = await reportService.saveFilter({
                name: form.name.trim() || null,
                type: form.type,
                period: form.period,
                ...(form.period === 'dates' ? { date_from: form.date_from, date_to: form.date_to } : { school_year: form.school_year, semester: form.semester || null }),
                program_id: showProgram ? form.program_id || null : null,
                role: byRole ? form.role || null : null,
                year_level: showYearLevel ? form.year_level || null : null,
            });
            notify(data.message);
            setCreating(false);
            router.reload({ only: ['filters'], preserveScroll: true });
        } catch (error) {
            setErrors(Object.fromEntries(Object.entries(error.errors ?? {}).map(([key, messages]) => [key, messages[0]])));
            notify(error.message || 'The filter could not be saved.', 'error');
        } finally {
            setSaving(false);
        }
    };

    const remove = async () => {
        setBusy(true);
        try {
            const data = await reportService.removeFilter(deleting.id);
            notify(data.message);
            if (report?.id === deleting.id) setReport(null);
            router.reload({ only: ['filters'], preserveScroll: true });
        } catch (error) {
            notify(error.message, 'error');
        } finally {
            setBusy(false);
            setDeleting(null);
        }
    };

    const openCreate = () => {
        setForm(blank());
        setErrors({});
        setCreating(true);
    };

    // the report is made in the queue: its progress (0-100 %), then the PDF
    const exporter = useReportExport();
    const made = exporter.report?.status === 'done' ? exporter.report : null;

    const generate = (filter) => {
        setReport(filter);
        setLoading(true);
        setTab('report');
        exporter.start('reports.filters.generate', filter.id);
    };

    return (
        <>
            <PageMeta title="Reports - Generate Report" />
            <PageHeader
                title="Reports - Generate Report"
                subtitle="Create report filters, then generate a filter's report as a PDF"
                action={
                    <PrimaryButton size="large" startIcon={<Icon name="plus" className="h-5 w-5" />} onClick={openCreate}>
                        Create Filter
                    </PrimaryButton>
                }
            />

            <Tabs
                value={tab}
                onChange={(_, value) => setTab(value)}
                aria-label="Generate report"
                sx={{ mb: 3, borderBottom: 1, borderColor: 'divider', '& .MuiTab-root': { textTransform: 'none', fontWeight: 600 } }}
            >
                <Tab value="filters" label="Filters" />
                <Tab value="report" label="Report" disabled={!report} />
            </Tabs>

            {tab === 'filters' ? (
                <>
                    <DataTable
                        title="Saved Filters"
                        columns={[
                            {
                                key: 'name',
                                label: 'Filter',
                                sortValue: (filter) => filter.name || filter.type_label,
                                render: (filter) => <StackedCell primary={filter.name || filter.type_label} secondary={filter.name ? filter.type_label : null} />,
                            },
                            { key: 'period_label', label: 'Period', render: (filter) => <StackedCell primary={filter.period_label} secondary={filter.period_type} /> },
                            { key: 'program', label: roles ? 'Program / Role' : 'Program', sortValue: scopeOf, render: scopeOf },
                            { key: 'created_at', label: 'Created', sortValue: (filter) => filter.created_value },
                            {
                                key: 'actions',
                                label: 'Actions',
                                sortable: false,
                                render: (filter) => (
                                    <RowActions
                                        actions={[
                                            { label: 'Generate Report', icon: 'document', onClick: () => generate(filter) },
                                            { label: 'Delete', icon: 'trash', danger: true, onClick: () => setDeleting(filter) },
                                        ]}
                                    />
                                ),
                            },
                        ]}
                        rows={saved}
                        searchPlaceholder="Search filters..."
                        empty="No saved filters yet. Click Create Filter to make one."
                    />
                </>
            ) : (
                <ContentCard
                    title={report.name || report.type_label}
                    subtitle={[report.name ? report.type_label : null, report.period_label, scopeOf(report)].filter(Boolean).join(' · ')}
                    action={
                        <Stack direction="row" spacing={1}>
                            <Button size="small" onClick={() => setTab('filters')} startIcon={<Icon name="arrowLeft" className="h-4 w-4" />}>
                                Back to filters
                            </Button>
                            <Button
                                size="small"
                                component="a"
                                href={made?.url}
                                disabled={!made}
                                target="_blank"
                                rel="noopener noreferrer"
                                startIcon={<Icon name="maximize" className="h-4 w-4" />}
                            >
                                Open in new tab
                            </Button>
                        </Stack>
                    }
                    padding={false}
                >
                    <Box sx={{ position: 'relative', height: { xs: '70vh', md: '78vh' }, bgcolor: 'action.hover' }}>
                        {/* made in the queue: its progress, then (drawing the PDF) a spinner until it shows */}
                        {!made ? (
                            <Stack sx={{ position: 'absolute', inset: 0, alignItems: 'center', justifyContent: 'center', px: 3 }}>
                                <Box sx={{ width: '100%', maxWidth: 420 }}>
                                    <ReportProgress report={exporter.report} error={exporter.error} />
                                </Box>
                            </Stack>
                        ) : (
                            <>
                                {loading && (
                                    <Stack spacing={1.5} sx={{ position: 'absolute', inset: 0, alignItems: 'center', justifyContent: 'center' }}>
                                        <CircularProgress />
                                        <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                                            Opening the PDF...
                                        </Typography>
                                    </Stack>
                                )}
                                <Box
                                    component="iframe"
                                    key={made.url}
                                    src={made.url}
                                    title={report.type_label}
                                    onLoad={() => setLoading(false)}
                                    sx={{ width: '100%', height: '100%', border: 0, display: 'block' }}
                                />
                            </>
                        )}
                    </Box>
                    <Alert severity="info" sx={{ borderRadius: 0 }}>
                        Late counts as attended. The report always uses the latest records: generate it again to refresh it.
                    </Alert>
                </ContentCard>
            )}

            <DialogShell show={creating} onClose={saving ? undefined : () => setCreating(false)} maxWidth="sm" labelledBy="createFilterTitle">
                <ModalHeader id="createFilterTitle" title="Create Filter" onClose={() => setCreating(false)} />
                <ModalForm
                    onSubmit={(event) => {
                        event.preventDefault();
                        save();
                    }}
                    noValidate
                    busy={saving}
                >
                    <ModalBody>
                        <Stack spacing={3} sx={{ pt: 1 }}>
                            <Stack spacing={3}>
                                <TextField
                                    id="filterName"
                                    label="Name (optional)"
                                    placeholder="e.g. BSIT 1st semester"
                                    value={form.name}
                                    onChange={(event) => set('name')(event.target.value)}
                                    error={Boolean(errors.name)}
                                    helperText={errors.name}
                                    slotProps={{ inputLabel: { shrink: true }, htmlInput: { maxLength: 100 } }}
                                />
                                <Select id="reportType" label="Type of report" value={form.type} onChange={set('type')} error={errors.type}>
                                    {types.map((item) => (
                                        <MenuItem key={item.value} value={item.value}>
                                            {item.label}
                                        </MenuItem>
                                    ))}
                                </Select>
                            </Stack>

                            <Box>
                                <Typography variant="body2" sx={{ fontWeight: 600, mb: 1 }}>
                                    Period
                                </Typography>
                                <ToggleButtonGroup
                                    exclusive
                                    size="small"
                                    color="primary"
                                    value={form.period}
                                    onChange={(_, value) => value && set('period')(value)}
                                    aria-label="Period"
                                >
                                    <ToggleButton value="term" sx={{ px: 2, textTransform: 'none', fontWeight: 600 }}>
                                        School year / semester
                                    </ToggleButton>
                                    <ToggleButton value="dates" sx={{ px: 2, textTransform: 'none', fontWeight: 600 }}>
                                        Date range
                                    </ToggleButton>
                                </ToggleButtonGroup>
                            </Box>

                            <Box sx={{ display: 'grid', gap: 2, gridTemplateColumns: { xs: '1fr', sm: 'repeat(2, 1fr)' } }}>
                                {form.period === 'term' ? (
                                    <>
                                        <Select id="reportSchoolYear" label="School year" value={form.school_year} onChange={set('school_year')} error={errors.school_year}>
                                            <MenuItem value="" disabled>
                                                Choose a school year
                                            </MenuItem>
                                            {schoolYears.map((item) => (
                                                <MenuItem key={item.id} value={item.id}>
                                                    {item.name}
                                                </MenuItem>
                                            ))}
                                        </Select>
                                        <Select id="reportSemester" label="Semester" value={form.semester} onChange={set('semester')} disabled={!year} error={errors.semester}>
                                            <MenuItem value="">Whole school year</MenuItem>
                                            {(year?.semesters ?? []).map((semester) => (
                                                <MenuItem key={semester.id} value={semester.id}>
                                                    {semester.label}
                                                </MenuItem>
                                            ))}
                                        </Select>
                                    </>
                                ) : (
                                    <>
                                        <TextField
                                            id="reportFrom"
                                            type="date"
                                            label="From"
                                            value={form.date_from}
                                            onChange={(event) => set('date_from')(event.target.value)}
                                            error={Boolean(errors.date_from)}
                                            helperText={errors.date_from}
                                            slotProps={{ inputLabel: { shrink: true } }}
                                        />
                                        <TextField
                                            id="reportTo"
                                            type="date"
                                            label="To"
                                            value={form.date_to}
                                            onChange={(event) => set('date_to')(event.target.value)}
                                            error={Boolean(errors.date_to)}
                                            helperText={errors.date_to}
                                            slotProps={{ inputLabel: { shrink: true }, htmlInput: { min: form.date_from || undefined } }}
                                        />
                                    </>
                                )}
                            </Box>

                            {byRole && (
                                <Select id="reportRole" label="Role" value={form.role} onChange={set('role')} error={errors.role}>
                                    <MenuItem value="">All roles</MenuItem>
                                    {(roles ?? []).map((role) => (
                                        <MenuItem key={role.value} value={role.value}>
                                            {role.label}
                                        </MenuItem>
                                    ))}
                                </Select>
                            )}
                            {showProgram && (
                                <Select id="reportProgram" label="Program" value={form.program_id} onChange={set('program_id')} error={errors.program_id}>
                                    <MenuItem value="">{allPrograms}</MenuItem>
                                    {programs.map((program) => (
                                        <MenuItem key={program.id} value={program.id}>
                                            {program.abbreviation}
                                        </MenuItem>
                                    ))}
                                </Select>
                            )}
                            {showYearLevel && (
                                <Select id="reportYearLevel" label="Year level" value={form.year_level} onChange={set('year_level')} error={errors.year_level}>
                                    <MenuItem value="">All year levels</MenuItem>
                                    {yearLevels.map((level) => (
                                        <MenuItem key={level.value} value={level.value}>
                                            {level.label}
                                        </MenuItem>
                                    ))}
                                </Select>
                            )}
                        </Stack>
                    </ModalBody>
                    <ModalFooter>
                        <PrimaryButton type="submit" loading={saving} loadingText="Saving...">
                            Save Filter
                        </PrimaryButton>
                    </ModalFooter>
                </ModalForm>
            </DialogShell>

            <ConfirmDialog open={!!deleting} title="Delete filter" confirmLabel="Delete" onConfirm={remove} onClose={() => setDeleting(null)} busy={busy}>
                Delete the filter <strong>{deleting?.name || deleting?.type_label}</strong>? Its reports can no longer be generated from it.
            </ConfirmDialog>
        </>
    );
}
