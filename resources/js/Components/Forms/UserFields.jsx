import ColorField, { ROLE_COLORS } from '@/Components/Inputs/ColorField';
import SelectInput from '@/Components/Inputs/SelectInput';
import { resetPasswordOf } from '@/Components/Buttons/ResetPasswordButton';
import TextInput from '@/Components/Inputs/TextInput';
import { programOptions, yearLevelOptions } from '@/utils/format';
import Box from '@mui/material/Box';
import Stack from '@mui/material/Stack';
import Typography from '@mui/material/Typography';
import { email, required } from '@/utils/validation';

/** Two fields side by side on wider screens, stacked on phones. */
const row = { display: 'grid', gap: 2, gridTemplateColumns: { xs: '1fr', sm: 'repeat(2, minmax(0, 1fr))' }, alignItems: 'start' };

/** "Juan Santos Dela Cruz Jr.": the name parts that are filled in (for confirmations). */
/** What an edit sends: only what can be changed (not the name, the ID number nor the password). */
export const EDIT_FIELDS = ['email', 'role', 'program_id', 'program_ids', 'year_level', 'section_id', 'color'];
export const editData = (data) => Object.fromEntries(EDIT_FIELDS.map((key) => [key, data[key]]));

export const fullName = (data) =>
    [data.first_name, data.middle_name, data.last_name, data.suffix]
        .map((part) => (part ?? '').trim())
        .filter(Boolean)
        .join(' ');

/** The name fields of a new user, and of a user being edited (UserResource gives the parts). */
export const nameData = (user) => ({ first_name: user?.first_name ?? '', middle_name: user?.middle_name ?? '', last_name: user?.last_name ?? '', suffix: user?.suffix ?? '' });

/** The frontend checks of the user form (the same fields the form shows as required). */
export const userRules = (data, { isEdit = false, showProgram = true } = {}) => ({
    role: required('role'),
    // the name is set when the account is created and cannot be edited
    id_number: !isEdit && required('ID number'),
    first_name: !isEdit && required('first name'),
    last_name: !isEdit && required('last name'),
    email: email(),
    program_ids: data.role === 'Program Head' && required('programs'),
    program_id: showProgram && data.role === 'Student' && required('program'),
    year_level: showProgram && data.role === 'Student' && required('year level'),
});

/** A titled group of fields. */
function Section({ title, children }) {
    return (
        <Box>
            <Typography variant="overline" component="h3" sx={{ display: 'block', color: 'text.secondary', fontWeight: 700, lineHeight: 1.6, mb: 1.5 }}>
                {title}
            </Typography>
            <Stack spacing={2}>{children}</Stack>
        </Box>
    );
}

/**
 * Name (first, middle, last, suffix), email, password, role and (optionally) program of a user, in three groups:
 * Account, Access, Password. form: an Inertia useForm with first_name, middle_name, last_name, suffix, email, password, role, program_id and program_ids.
 * A Program Head holds one or more programs (program_ids, a multi-select, always shown for that role);
 * everyone else has at most one (program_id). A student with a program also has a year level and, when the program is
 * divided into sections, a section of that year level (section_id, optional): saved as their enrollment in the current semester.
 * isEdit: no password field (an administrator resets a password instead: passwordAction, the edit page's Reset
 * password button). showProgram: hide the single program select (keeps the current one).
 */
export default function UserFields({ form, roles, programs = [], isEdit = false, showProgram = true, autoFocus = true, idNumber = null, passwordAction = null }) {
    // editing: the name and the ID number are shown but cannot be changed
    const locked = isEdit;

    const set = (key) => (event) => form.setData(key, event.target.value);
    // name parts: each word starts with a capital letter as it is typed (the rest is kept as typed: McDonald)
    const setName = (key) => (event) =>
        form.setData(
            key,
            event.target.value.replace(/(^|[\s-])(\p{Ll})/gu, (match, before, letter) => before + letter.toUpperCase()),
        );
    const isHead = form.data.role === 'Program Head';
    // only a student has a program (and a year level); administrators and activity organizers have none
    const isStudent = form.data.role === 'Student';
    const showYearLevel = showProgram && isStudent;

    // switching role: the fields the new role does not use are emptied (and their messages dropped), so a
    // Program Head is not saved with a single program, nor anyone but a student with a year level
    const changeRole = (event) => {
        const next = event.target.value;
        form.setData((current) => ({
            ...current,
            role: next,
            program_ids: next === 'Program Head' ? (current.program_ids ?? []) : [],
            // a role's own colour follows the role (AUTO); a colour picked on purpose stays
            color: Object.values(ROLE_COLORS).includes(current.color) ? '' : current.color,
            program_id: next === 'Student' ? current.program_id : '',
            year_level: next === 'Student' ? current.year_level : '',
            section_id: next === 'Student' ? current.section_id : '',
        }));
        form.clearErrors('role', 'program_id', 'program_ids', 'program_ids.0', 'year_level');
    };

    // a new program or year level: its section is chosen again
    const changeProgram = (event) => {
        form.setData((current) => ({ ...current, program_id: event.target.value, section_id: '' }));
        form.clearErrors('program_id', 'section_id');
    };
    const changeYearLevel = (event) => {
        form.setData((current) => ({ ...current, year_level: event.target.value, section_id: '' }));
        form.clearErrors('year_level', 'section_id');
    };
    // the sections of the chosen program's year level (a program divided into sections)
    const program = programs.find((item) => String(item.id) === String(form.data.program_id));
    const sections = program?.has_sections
        ? (program.sections ?? []).filter(
              (section) => String(section.year_level) === String(form.data.year_level) && (!section.archived || String(section.id) === String(form.data.section_id)),
          )
        : [];

    const role = (
        <SelectInput
            id="userRole"
            label="Role"
            required
            placeholder="Select a role"
            value={form.data.role}
            onChange={changeRole}
            error={form.errors.role}
            options={roles.map((item) => ({ value: item.name, label: item.name }))}
        />
    );

    return (
        <Stack spacing={3}>
            <Section title="Account">
                {locked ? (
                    // editing: who it is (not sent: the name and the ID number cannot be edited)
                    <Box sx={{ px: 2, py: 1.5, borderRadius: 1, bgcolor: 'action.hover' }}>
                        <Typography sx={{ fontWeight: 600 }}>{fullName(form.data) || '—'}</Typography>
                        <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                            {idNumber ? `ID Number ${idNumber} · ` : ''}The name and ID number cannot be edited.
                        </Typography>
                    </Box>
                ) : (
                    <>
                        <TextInput
                            id="userIdNumber"
                            label="ID Number"
                            required
                            placeholder="e.g. 2026-00001 or EMP-0001"
                            isFocused={autoFocus}
                            value={form.data.id_number ?? ''}
                            onChange={(event) => form.setData('id_number', event.target.value.toUpperCase())}
                            error={form.errors.id_number}
                            helperText="They sign in with it. It cannot be changed later."
                        />
                        <Box sx={row}>
                            <TextInput
                                id="userFirstName"
                                label="First Name"
                                required
                                autoComplete="given-name"
                                value={form.data.first_name}
                                onChange={setName('first_name')}
                                error={form.errors.first_name}
                            />
                            <TextInput
                                id="userMiddleName"
                                label="Middle Name"
                                autoComplete="additional-name"
                                value={form.data.middle_name}
                                onChange={setName('middle_name')}
                                error={form.errors.middle_name}
                            />
                        </Box>
                        <Box sx={{ ...row, gridTemplateColumns: { xs: '1fr', sm: 'minmax(0, 1fr) 160px' } }}>
                            <TextInput
                                id="userLastName"
                                label="Last Name"
                                required
                                autoComplete="family-name"
                                value={form.data.last_name}
                                onChange={setName('last_name')}
                                error={form.errors.last_name}
                            />
                            <TextInput
                                id="userSuffix"
                                label="Suffix"
                                placeholder="e.g. Jr., III"
                                autoComplete="honorific-suffix"
                                value={form.data.suffix}
                                onChange={setName('suffix')}
                                error={form.errors.suffix}
                            />
                        </Box>
                    </>
                )}
                <TextInput
                    id="userEmail"
                    label="Email Address"
                    type="email"
                    required
                    isFocused={autoFocus && locked}
                    value={form.data.email}
                    onChange={set('email')}
                    error={form.errors.email}
                />
            </Section>

            <Section title="Access">
                {isHead ? (
                    <>
                        {role}
                        <SelectInput
                            id="userProgramIds"
                            label="Programs"
                            required
                            value={form.data.program_ids ?? []}
                            onChange={(event) => {
                                const value = event.target.value;
                                form.setData('program_ids', typeof value === 'string' ? value.split(',').map(Number) : value);
                                form.clearErrors('program_ids', 'program_ids.0');
                            }}
                            error={form.errors.program_ids ?? form.errors['program_ids.0']}
                            helperText="A Program Head monitors every program chosen here."
                            options={programOptions(programs)}
                            slotProps={{
                                select: {
                                    multiple: true,
                                    renderValue: (ids) =>
                                        programs
                                            .filter((program) => ids.includes(program.id))
                                            .map((program) => program.abbreviation)
                                            .join(', '),
                                },
                            }}
                        />
                    </>
                ) : (
                    <Box sx={row}>
                        {role}
                        {showProgram && isStudent && (
                            <SelectInput
                                id="userProgramId"
                                label="Program"
                                required
                                placeholder="Select a program"
                                value={form.data.program_id}
                                onChange={changeProgram}
                                error={form.errors.program_id}
                                options={programOptions(programs)}
                            />
                        )}
                    </Box>
                )}
                {showYearLevel && (
                    <Box sx={program?.has_sections ? row : undefined}>
                        <SelectInput
                            id="userYearLevel"
                            label="Year Level"
                            required
                            placeholder="Select a year level"
                            value={form.data.year_level ?? ''}
                            onChange={changeYearLevel}
                            error={form.errors.year_level}
                            helperText="Saved as the student's enrollment in the current semester."
                            options={yearLevelOptions}
                        />
                        {program?.has_sections && (
                            <SelectInput
                                id="userSection"
                                label="Section"
                                placeholder={form.data.year_level ? (sections.length ? 'No section' : 'This year level has no sections') : 'Choose the year level first'}
                                value={form.data.section_id ?? ''}
                                onChange={set('section_id')}
                                error={form.errors.section_id}
                                disabled={!sections.length}
                                helperText={`${program.abbreviation} is divided into sections.`}
                                options={[{ value: '', label: 'No section' }, ...sections.map((section) => ({ value: section.id, label: `Section ${section.name}` }))]}
                            />
                        )}
                    </Box>
                )}
                {!showProgram && isStudent && (
                    <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                        Their program, year level and section are changed with Add Enrollment, on the Enrollment tab of their profile.
                    </Typography>
                )}
                {/* staff: the colour of the activities they create, on the activity calendar */}
                {form.data.role && !isStudent && (
                    <ColorField
                        id="userColor"
                        label="Calendar Colour"
                        value={form.data.color ?? ''}
                        onChange={(value) => {
                            form.setData('color', value);
                            form.clearErrors('color');
                        }}
                        error={form.errors.color}
                        emptyLabel={
                            isHead ? 'Automatic: a program-head colour no one else has' : `Automatic: the ${form.data.role} colour (${ROLE_COLORS[form.data.role] ?? 'grey'})`
                        }
                        helperText="The activities this person creates show in this colour on the activity calendar. AUTO uses the role's colour (each program head gets their own)."
                    />
                )}
            </Section>

            {isEdit ? (
                passwordAction && <Section title="Password">{passwordAction}</Section>
            ) : (
                // no password field: it starts as "{ID number}-{last name}" (as a reset), changed at the first sign-in
                <Section title="Password">
                    <Typography variant="body2">
                        It starts as <strong>{resetPasswordOf({ id_number: form.data.id_number || 'IDNUMBER', last_name: form.data.last_name || 'LASTNAME' })}</strong> (ID number,
                        a dash, then the last name in capitals). They choose their own at their first sign-in.
                    </Typography>
                </Section>
            )}
        </Stack>
    );
}
