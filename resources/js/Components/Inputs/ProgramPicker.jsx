import { router } from '@inertiajs/react';
import MenuItem from '@mui/material/MenuItem';
import TextField from '@mui/material/TextField';

/**
 * "All programs" or one of the programs (?program=<id> on the current page). Hidden with a single program.
 * allLabel: the "all" option's text (default: "All programs (BSHM, BSTM)").
 */
export default function ProgramPicker({ programs, selected, allLabel }) {
    if (programs.length < 2) {
        return null;
    }

    // (another program: its sections are picked again)
    const pick = (event) => pickFilters({ program: event.target.value, section: '' });

    return (
        <TextField
            select
            size="small"
            value={selected ?? ''}
            onChange={pick}
            sx={{ minWidth: 160 }}
            slotProps={{ select: { displayEmpty: true, inputProps: { 'aria-label': 'Program' } } }}
        >
            <MenuItem value="">{allLabel ?? `All programs (${programs.map((program) => program.abbreviation).join(', ')})`}</MenuItem>
            {programs.map((program) => (
                <MenuItem key={program.id} value={program.id} title={program.program_name}>
                    {program.abbreviation}
                </MenuItem>
            ))}
        </TextField>
    );
}

/** Sets filters of a list page in the address (?program=, ?year_level=, ?school_year=, ?semester=), keeping the others. */
export function pickFilters(values) {
    const params = Object.fromEntries(new URLSearchParams(window.location.search));
    Object.entries(values).forEach(([key, value]) => {
        if (value === '' || value === null || value === undefined) {
            delete params[key];
        } else {
            params[key] = value;
        }
    });
    router.get(window.location.pathname, params, { preserveScroll: true });
}

/** Sets one filter of a list page in the address, keeping the others. */
export function pickFilter(key, value) {
    pickFilters({ [key]: value });
}

/**
 * The School Year and Semester dropdowns of a list (App\Support\TermFilter: ?school_year=, ?semester=): all school
 * years, a school year, or one of its semesters. schoolYears: [{ id, name, semesters: [{ id, label }] }].
 */
export function TermPicker({ schoolYears = [], selectedSchoolYear = null, selectedSemester = null }) {
    const year = schoolYears.find((item) => item.id === selectedSchoolYear) ?? null;

    return (
        <>
            <TextField
                select
                size="small"
                value={selectedSchoolYear ?? ''}
                // another school year: its whole year, until a semester is picked
                onChange={(event) => pickFilters({ school_year: event.target.value, semester: '' })}
                sx={{ minWidth: 160 }}
                slotProps={{ select: { displayEmpty: true, inputProps: { 'aria-label': 'School Year' } } }}
            >
                <MenuItem value="">All school years</MenuItem>
                {schoolYears.map((item) => (
                    <MenuItem key={item.id} value={item.id}>
                        {item.name}
                    </MenuItem>
                ))}
            </TextField>
            <TextField
                select
                size="small"
                value={selectedSemester ?? ''}
                onChange={(event) => pickFilter('semester', event.target.value)}
                disabled={!year}
                sx={{ minWidth: 160 }}
                slotProps={{ select: { displayEmpty: true, inputProps: { 'aria-label': 'Semester' } } }}
            >
                <MenuItem value="">{year ? 'Whole school year' : 'All semesters'}</MenuItem>
                {(year?.semesters ?? []).map((semester) => (
                    <MenuItem key={semester.id} value={semester.id}>
                        {semester.label}
                    </MenuItem>
                ))}
            </TextField>
        </>
    );
}

const YEAR_LEVELS = [
    [1, '1st Year'],
    [2, '2nd Year'],
    [3, '3rd Year'],
    [4, '4th Year'],
];

/** "All year levels" or one of them (?year_level=1-4 on the current page). */
export function YearLevelPicker({ selected }) {
    return (
        <TextField
            select
            size="small"
            value={selected ?? ''}
            // (another year level: its sections are picked again)
            onChange={(event) => pickFilters({ year_level: event.target.value, section: '' })}
            sx={{ minWidth: 150 }}
            slotProps={{ select: { displayEmpty: true, inputProps: { 'aria-label': 'Year Level' } } }}
        >
            <MenuItem value="">All year levels</MenuItem>
            {YEAR_LEVELS.map(([value, label]) => (
                <MenuItem key={value} value={value}>
                    {label}
                </MenuItem>
            ))}
        </TextField>
    );
}

/** "All sections" or one of them (?section=<id>): the sections of the program shown, when it is divided into sections (else hidden). */
export function SectionPicker({ sections = [], selected }) {
    if (!sections.length) {
        return null;
    }

    return (
        <TextField
            select
            size="small"
            value={selected ?? ''}
            onChange={(event) => pickFilter('section', event.target.value)}
            sx={{ minWidth: 150 }}
            slotProps={{ select: { displayEmpty: true, inputProps: { 'aria-label': 'Section' } } }}
        >
            <MenuItem value="">All sections</MenuItem>
            {sections.map((section) => (
                <MenuItem key={section.id} value={section.id}>
                    {section.label}
                </MenuItem>
            ))}
        </TextField>
    );
}

/** "BSHM, BSTM" or the one picked. */
export function programLabel(programs, selected) {
    const shown = selected ? programs.filter((program) => program.id === selected) : programs;
    return shown.map((program) => program.abbreviation).join(', ');
}
