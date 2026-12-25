import { useFormBusy } from '@/Components/Forms/FormBusy';
import TextInput from '@/Components/Inputs/TextInput';
import Icon from '@/Components/Others/Icon';
import Tooltip from '@mui/material/Tooltip';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import Chip from '@mui/material/Chip';
import FormControlLabel from '@mui/material/FormControlLabel';
import FormHelperText from '@mui/material/FormHelperText';
import Stack from '@mui/material/Stack';
import Switch from '@mui/material/Switch';
import Typography from '@mui/material/Typography';

const YEAR_LEVELS = [
    [1, '1st Year'],
    [2, '2nd Year'],
    [3, '3rd Year'],
    [4, '4th Year'],
];

/** The form values of a program (null: a new one): name, abbreviation, sectioning and its sections. */
export const programFormData = (program) => ({
    program_name: program?.program_name ?? '',
    abbreviation: program?.abbreviation ?? '',
    has_sections: Boolean(program?.has_sections),
    // archived: kept by those who have it; in_use: has students or activities (archived, not removed)
    sections: (program?.sections ?? []).map(({ id, year_level: yearLevel, name, archived = false, in_use: inUse = false }) => ({
        id,
        year_level: yearLevel,
        name,
        archived,
        in_use: inUse,
    })),
});

/**
 * Program name and abbreviation (abbreviation is typed in upper case), and whether its students are divided into
 * sections, with the sections of each year level.
 * form: an Inertia useForm with program_name, abbreviation, has_sections and sections ([{ id?, year_level, name }]).
 */
export default function ProgramFields({ form, autoFocus = true }) {
    return (
        <>
            <TextInput
                id="programName"
                label="Program Name"
                required
                isFocused={autoFocus}
                value={form.data.program_name}
                onChange={(event) => form.setData('program_name', event.target.value)}
                error={form.errors.program_name}
            />
            <TextInput
                id="programAbbreviation"
                label="Abbreviation"
                required
                value={form.data.abbreviation}
                onChange={(event) => form.setData('abbreviation', event.target.value.toUpperCase())}
                error={form.errors.abbreviation}
                slotProps={{ htmlInput: { maxLength: 32 } }}
                helperText="Letters, numbers, spaces and . & - (e.g. BSIT)."
            />
            <SectionFields form={form} />
        </>
    );
}

/** The sectioning switch and, when on, the sections of each year level (a name each, e.g. A, B). */
function SectionFields({ form }) {
    const busy = useFormBusy();
    const sections = form.data.sections ?? [];
    const error = form.errors.sections ?? Object.entries(form.errors).find(([key]) => key.startsWith('sections.'))?.[1];

    const add = (yearLevel, name) => form.setData('sections', [...sections, { year_level: yearLevel, name }]);
    // a section in use is archived (or restored), one that is not is removed
    const remove = (section) =>
        form.setData(
            'sections',
            section.in_use ? sections.map((item) => (item === section ? { ...item, archived: !item.archived } : item)) : sections.filter((item) => item !== section),
        );

    return (
        <Box sx={{ border: 1, borderColor: 'divider', borderRadius: '5px', p: 2 }}>
            <FormControlLabel
                control={<Switch checked={Boolean(form.data.has_sections)} onChange={(event) => form.setData('has_sections', event.target.checked)} disabled={busy} />}
                label="Divide students into sections"
                slotProps={{ typography: { sx: { fontWeight: 600 } } }}
            />
            <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                {form.data.has_sections
                    ? 'Add the sections of each year level (A, B, C, ...). Students are put in one on their account, and activities can be for some of them. A section with students or activities is archived instead of removed.'
                    : 'For a program with many students in a year level. Turned off, the sections already given stay with the students and activities that have them.'}
            </Typography>

            {form.data.has_sections && (
                <Stack spacing={1.5} sx={{ mt: 2 }}>
                    {YEAR_LEVELS.map(([level, label]) => (
                        <YearSections
                            key={level}
                            label={label}
                            sections={sections.filter((section) => Number(section.year_level) === level)}
                            onAdd={(name) => add(level, name)}
                            onRemove={remove}
                            disabled={busy}
                        />
                    ))}
                    {error && <FormHelperText error>{error}</FormHelperText>}
                </Stack>
            )}
        </Box>
    );
}

/** The next section's name: the first letter not taken (A, B, C, ...), so sections are named in order. */
const LETTERS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ'.split('');
const nextName = (sections) => LETTERS.find((letter) => !sections.some((section) => section.name === letter));

/** One year level's sections, as chips (removed, or archived when in use; an archived one can be restored), and a button to add the next one. */
function YearSections({ label, sections, onAdd, onRemove, disabled }) {
    const ordered = [...sections].sort((a, b) => a.name.localeCompare(b.name));
    const full = !nextName(ordered);

    return (
        <Box sx={{ display: 'flex', alignItems: { xs: 'flex-start', sm: 'center' }, gap: 1.5, flexDirection: { xs: 'column', sm: 'row' } }}>
            <Typography variant="body2" sx={{ fontWeight: 600, width: 72, flexShrink: 0 }}>
                {label}
            </Typography>
            <Box sx={{ display: 'flex', flexWrap: 'wrap', gap: 0.75, flex: 1, alignItems: 'center' }}>
                {ordered.length === 0 && (
                    <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                        No sections
                    </Typography>
                )}
                {ordered.map((section) => (
                    <Tooltip
                        key={`${section.id ?? 'new'}-${section.name}`}
                        title={section.archived ? 'Archived: click to restore' : section.in_use ? 'Has students or activities: click to archive' : ''}
                    >
                        <Chip
                            label={section.archived ? `${section.name} (archived)` : section.name}
                            size="small"
                            variant={section.archived ? 'outlined' : 'filled'}
                            sx={section.archived ? { color: 'text.secondary', borderStyle: 'dashed' } : undefined}
                            onDelete={disabled ? undefined : () => onRemove(section)}
                            deleteIcon={
                                section.in_use ? (
                                    // (a span: the chip gives its delete icon the click)
                                    <Box component="span" sx={{ display: 'inline-flex' }}>
                                        <Icon name={section.archived ? 'restore' : 'archive'} className="h-4 w-4" />
                                    </Box>
                                ) : undefined
                            }
                        />
                    </Tooltip>
                ))}
            </Box>
            <Button variant="outlined" size="small" onClick={() => onAdd(nextName(ordered))} disabled={disabled || full} sx={{ flexShrink: 0 }}>
                {full ? 'No more sections' : `Add Section ${nextName(ordered)}`}
            </Button>
        </Box>
    );
}
