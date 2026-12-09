import { pickFilters } from '@/Components/Inputs/ProgramPicker';
import SelectInput from '@/Components/Inputs/SelectInput';
import TextInput from '@/Components/Inputs/TextInput';
import AnchorMenu from '@/Components/Modals/AnchorMenu';
import Icon from '@/Components/Others/Icon';
import { usePage } from '@inertiajs/react';
import Box from '@mui/material/Box';
import IconButton from '@mui/material/IconButton';
import Tooltip from '@mui/material/Tooltip';
import Paper from '@mui/material/Paper';
import ToggleButton from '@mui/material/ToggleButton';
import ToggleButtonGroup from '@mui/material/ToggleButtonGroup';
import { usePageMetaSlot } from '@/Components/Others/PageMeta';
import { useLayoutEffect, useState } from 'react';

const selectProps = { inputLabel: { shrink: true }, select: { displayEmpty: true } };

/**
 * The filter bar of the report pages (and any page that wants it), for App\Support\TermFilter on the server:
 * - the period: a school year and semester, or a date range (the toggle picks which)
 * - optionally an activity (activities: [{ id, title }]) and a program (programs: [{ id, abbreviation }])
 * - optionally more dropdowns (selects: [{ key, label, placeholder, options: [{ value, label }], selected }]) and a
 *   search box (search: { key, label, placeholder, selected })
 * - programWhen: { key, values }: the program shows only when that dropdown holds one of the values (e.g. a role:
 *   program heads and students), after the dropdowns; a dropdown with when: { key, values } likewise, after the program
 *   (e.g. the year level: students)
 * - savedType: the report type of the page (attendance | activities | students | analytics | users | logs): a Saved
 *   filters button lists the user's saved filters (Generate Report) of that type, and picking one applies it
 * Apply puts them in the page's address (?school_year, ?semester, or ?period=dates&date_from&date_to; ?activity_id;
 * ?program_id, or programKey) and keeps the page's other filters; Reset clears them (?reset=1).
 *
 * A page places it like PageHeader: inside the signed-in layout it renders nothing where it is written, and the
 * layout shows it under the title bar, so it stays in place while you move between the report pages. The server
 * remembers the filter applied (App\Http\Middleware\RememberReportFilter), so the next report page opens with it.
 *
 * Give it the page's TermFilter props as they come (schoolYears, selectedSchoolYear, selectedSemester,
 * selectedPeriod, selectedDateFrom, selectedDateTo):
 *
 *   <ReportFilterBar {...termProps} programs={programs} selectedProgram={filters.program_id} />
 */
export default function ReportFilterBar({ inLayout = false, ...props }) {
    const setSlot = usePageMetaSlot();
    const key = JSON.stringify(props);

    // in the layout: hand the props to it (only data, so the key tells when they change)
    useLayoutEffect(() => {
        if (!setSlot || inLayout) {
            return undefined;
        }
        setSlot('filter', props);
        return () => setSlot('filter', null);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [setSlot, inLayout, key]);

    if (setSlot && !inLayout) {
        return null;
    }

    // what is applied (from the server): the form starts over from it whenever it changes
    const applied = JSON.stringify([
        props.selectedPeriod,
        props.selectedSchoolYear,
        props.selectedSemester,
        props.selectedDateFrom,
        props.selectedDateTo,
        props.selectedProgram,
        props.selectedActivity,
        ...(props.selects ?? []).map((field) => field.selected),
        props.search?.selected,
    ]);

    return <FilterBar key={applied} {...props} />;
}

function FilterBar({
    schoolYears = [],
    selectedSchoolYear = null,
    selectedSemester = null,
    selectedPeriod = 'term',
    selectedDateFrom = null,
    selectedDateTo = null,
    programs,
    selectedProgram = null,
    programKey = 'program_id',
    programAllLabel = 'All programs',
    activities,
    selectedActivity = null,
    selects = [],
    search = null,
    programWhen = null,
    savedType = null,
    sx,
}) {
    const saved = (usePage().props.savedReportFilters ?? []).filter((filter) => filter.type === savedType);
    const [extra, setExtra] = useState(() => ({
        ...Object.fromEntries(selects.map((field) => [field.key, field.selected ?? ''])),
        ...(search ? { [search.key]: search.selected ?? '' } : {}),
    }));
    const setExtraValue = (key) => (event) => setExtra((current) => ({ ...current, [key]: event.target.value }));
    const [values, setValues] = useState({
        period: selectedPeriod === 'dates' ? 'dates' : 'term',
        school_year: selectedSchoolYear ?? '',
        semester: selectedSemester ?? '',
        date_from: selectedDateFrom ?? '',
        date_to: selectedDateTo ?? '',
        activity_id: selectedActivity ?? '',
        program: selectedProgram ?? '',
    });

    // another school year: its whole year, until a semester is picked
    const set = (key) => (event) => setValues((current) => ({ ...current, [key]: event.target.value, ...(key === 'school_year' ? { semester: '' } : {}) }));
    const year = schoolYears.find((item) => item.id === values.school_year) ?? null;
    const dates = values.period === 'dates';
    // the program: always, or only while another field allows it
    const showProgram = Boolean(programs) && (!programWhen || programWhen.values.includes(extra[programWhen.key]));
    const shown = (field) => !field.when || field.when.values.includes(extra[field.when.key]);
    // the dropdowns that are hidden send nothing
    const sent = () => Object.fromEntries(Object.entries(extra).map(([key, value]) => [key, selects.some((field) => field.key === key && !shown(field)) ? '' : value]));

    const apply = (event) => {
        event.preventDefault();
        pickFilters({
            // only the period's own fields go in the address; the period always (an applied "everything" is a filter too)
            period: dates ? 'dates' : 'term',
            school_year: dates ? '' : values.school_year,
            semester: dates ? '' : values.semester,
            date_from: dates ? values.date_from : '',
            date_to: dates ? values.date_to : '',
            ...(activities ? { activity_id: values.activity_id } : {}),
            ...(programs ? { [programKey]: showProgram ? values.program : '' } : {}),
            ...sent(),
        });
    };

    // a saved filter: its period and program (and role / year level, where the page has them); the page's other filters stay
    const applySaved = ({ values: from }) => {
        const has = (key) => selects.some((field) => field.key === key);
        const byDates = from.period === 'dates';
        pickFilters({
            period: byDates ? 'dates' : 'term',
            school_year: byDates ? '' : (from.school_year ?? ''),
            semester: byDates ? '' : (from.semester ?? ''),
            date_from: byDates ? (from.date_from ?? '') : '',
            date_to: byDates ? (from.date_to ?? '') : '',
            ...(programs ? { [programKey]: from.program ?? '' } : {}),
            ...(has('role') ? { role: from.role ?? '' } : {}),
            ...(has('year_level') ? { year_level: from.year_level ?? '' } : {}),
        });
    };

    const reset = () =>
        pickFilters({
            reset: 1,
            period: '',
            school_year: '',
            semester: '',
            date_from: '',
            date_to: '',
            ...(activities ? { activity_id: '' } : {}),
            ...(programs ? { [programKey]: '' } : {}),
            ...Object.fromEntries(Object.keys(extra).map((key) => [key, ''])),
        });

    const fields = 2 + (activities ? 1 : 0) + (showProgram ? 1 : 0) + selects.filter(shown).length + (search ? 1 : 0);

    const programSelect = showProgram && (
        <SelectInput
            size="small"
            label="Program"
            placeholder={programAllLabel}
            value={values.program}
            onChange={set('program')}
            options={programs.map((program) => ({ value: program.id, label: program.abbreviation }))}
            slotProps={selectProps}
        />
    );

    return (
        <Paper
            component="form"
            onSubmit={apply}
            variant="outlined"
            sx={[
                {
                    p: 1.5,
                    mb: 3,
                    display: 'grid',
                    gap: 1.5,
                    gridTemplateColumns: { xs: '1fr', sm: 'repeat(2, 1fr)', lg: `auto repeat(${fields}, minmax(0, 1fr)) auto` },
                    alignItems: 'center',
                },
                ...(Array.isArray(sx) ? sx : [sx]),
            ]}
        >
            <ToggleButtonGroup
                exclusive
                size="small"
                color="primary"
                value={values.period}
                onChange={(_, value) => value && setValues((current) => ({ ...current, period: value }))}
                aria-label="Period"
                sx={{ '& .MuiToggleButton-root': { px: 1.5, textTransform: 'none', fontWeight: 600, whiteSpace: 'nowrap' } }}
            >
                <ToggleButton value="term">SY / Semester</ToggleButton>
                <ToggleButton value="dates">Date range</ToggleButton>
            </ToggleButtonGroup>

            {dates ? (
                <>
                    <TextInput size="small" type="date" label="From" value={values.date_from} onChange={set('date_from')} slotProps={{ inputLabel: { shrink: true } }} />
                    <TextInput
                        size="small"
                        type="date"
                        label="To"
                        value={values.date_to}
                        onChange={set('date_to')}
                        slotProps={{ inputLabel: { shrink: true }, htmlInput: { min: values.date_from || undefined } }}
                    />
                </>
            ) : (
                <>
                    <SelectInput
                        size="small"
                        label="School Year"
                        placeholder="All school years"
                        value={values.school_year}
                        onChange={set('school_year')}
                        options={schoolYears.map((item) => ({ value: item.id, label: item.name }))}
                        slotProps={selectProps}
                    />
                    <SelectInput
                        size="small"
                        label="Semester"
                        placeholder={year ? 'Whole school year' : 'All semesters'}
                        value={values.semester}
                        onChange={set('semester')}
                        disabled={!year}
                        options={(year?.semesters ?? []).map((semester) => ({ value: semester.id, label: semester.label }))}
                        slotProps={selectProps}
                    />
                </>
            )}

            {activities && (
                <SelectInput
                    size="small"
                    label="Activity"
                    placeholder="All activities"
                    value={values.activity_id}
                    onChange={set('activity_id')}
                    options={activities.map((activity) => ({ value: activity.id, label: activity.title }))}
                    slotProps={selectProps}
                />
            )}
            {!programWhen && programSelect}

            {selects
                .filter((field) => !field.when)
                .map((field) => (
                    <SelectInput
                        key={field.key}
                        size="small"
                        label={field.label}
                        placeholder={field.placeholder}
                        value={extra[field.key]}
                        onChange={setExtraValue(field.key)}
                        options={field.options}
                        slotProps={selectProps}
                    />
                ))}
            {programWhen && programSelect}
            {selects
                .filter((field) => field.when && shown(field))
                .map((field) => (
                    <SelectInput
                        key={field.key}
                        size="small"
                        label={field.label}
                        placeholder={field.placeholder}
                        value={extra[field.key]}
                        onChange={setExtraValue(field.key)}
                        options={field.options}
                        slotProps={selectProps}
                    />
                ))}
            {search && (
                <TextInput
                    size="small"
                    label={search.label ?? 'Search'}
                    placeholder={search.placeholder}
                    value={extra[search.key]}
                    onChange={setExtraValue(search.key)}
                    slotProps={{ inputLabel: { shrink: true } }}
                />
            )}

            <Box sx={{ display: 'flex', gap: 1 }}>
                {savedType && (
                    <AnchorMenu
                        tooltip="Saved filters"
                        trigger={
                            <IconButton aria-label="Saved filters" sx={{ border: 1, borderColor: 'divider', borderRadius: 1.5, color: 'text.secondary' }}>
                                <Icon name="bookmark" className="h-5 w-5" />
                            </IconButton>
                        }
                        items={
                            saved.length
                                ? saved.map((filter) => ({
                                      key: filter.id,
                                      label: filter.name || filter.type_label,
                                      secondary: [filter.period_label, filter.role_label, filter.program, filter.year_level_label].filter(Boolean).join(' · '),
                                      onClick: () => applySaved(filter),
                                  }))
                                : [{ label: 'No saved filters of this report yet', disabled: true }]
                        }
                    />
                )}
                <Tooltip title="Apply filter">
                    <IconButton
                        type="submit"
                        aria-label="Apply filter"
                        sx={{ bgcolor: 'primary.main', color: 'primary.contrastText', borderRadius: 1.5, '&:hover': { bgcolor: 'primary.dark' } }}
                    >
                        <Icon name="filter" className="h-5 w-5" />
                    </IconButton>
                </Tooltip>
                <Tooltip title="Reset filter">
                    <IconButton onClick={reset} aria-label="Reset filter" sx={{ border: 1, borderColor: 'divider', borderRadius: 1.5, color: 'text.secondary' }}>
                        <Icon name="reset" className="h-5 w-5" />
                    </IconButton>
                </Tooltip>
            </Box>
        </Paper>
    );
}
