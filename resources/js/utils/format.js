/** Small display helpers shared by components and pages. */

export const ucfirst = (value = '') => (value ? String(value).charAt(0).toUpperCase() + String(value).slice(1) : '');

/** 87.5 -> "87.5%", null -> "N/A" */
export const pct = (value) => (value === null || value === undefined ? 'N/A' : `${value}%`);

/** Which programs an activity is for. */
/** "1st, 2nd Year" for [1, 2]. */
export const yearLevelsLabel = (levels = []) => (levels.length ? `${levels.map((level) => ['1st', '2nd', '3rd', '4th'][level - 1] ?? `${level}th`).join(', ')} Year` : '');

/** Who an activity is for: "All Programs" or "BSIT, BSN", with " · 1st, 2nd Year" when limited to year levels. */
export const targetLabel = (activity) => {
    const programs = activity.program_scope === 'specific' ? activity.programs?.map((program) => program.abbreviation).join(', ') || 'Specific programs' : 'All Programs';
    const years = yearLevelsLabel(activity.year_levels ?? []);
    return years ? `${programs} · ${years}` : programs;
};

export const programOptions = (programs = []) => programs.map((program) => ({ value: program.id, label: `${program.abbreviation} - ${program.program_name}` }));

/** Year levels (App\Models\Enrollment::YEAR_LEVELS). */
export const yearLevelOptions = [
    { value: 1, label: '1st Year' },
    { value: 2, label: '2nd Year' },
    { value: 3, label: '3rd Year' },
    { value: 4, label: '4th Year' },
];
