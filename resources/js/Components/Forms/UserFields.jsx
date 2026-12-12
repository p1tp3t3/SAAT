import ColorField, { ROLE_COLORS } from '@/Components/Inputs/ColorField';
import SelectInput from '@/Components/Inputs/SelectInput';
import TextInput from '@/Components/Inputs/TextInput';
import { programOptions, yearLevelOptions } from '@/utils/format';
import Box from '@mui/material/Box';
import Stack from '@mui/material/Stack';
import Typography from '@mui/material/Typography';
import { email, required } from '@/utils/validation';

/** Two fields side by side on wider screens, stacked on phones. */
const row = { display: 'grid', gap: 2, gridTemplateColumns: { xs: '1fr', sm: 'repeat(2, minmax(0, 1fr))' }, alignItems: 'start' };

/** "Juan Santos Dela Cruz Jr.": the name parts that are filled in (for confirmations). */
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
    first_name: !isEdit && required('first name'),
    last_name: !isEdit && required('last name'),
    email: email(),
    program_ids: data.role === 'Program Head' && required('programs'),
    program_id: showProgram && data.role === 'Participant' && required('program'),
    year_level: showProgram && data.role === 'Participant' && required('year level'),
    password: !isEdit && required('password'),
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
 * everyone else has at most one (program_id). A participant with a program also has a year level
 * (saved as their enrollment in the current semester).
 * isEdit: no password field (an administrator resets a password instead: passwordAction, the edit page's Reset
 * password button). showProgram: hide the single program select (keeps the current one).
 */
export default function UserFields({ form, roles, programs = [], isEdit = false, showProgram = true, autoFocus = true, idNumber = null, passwordAction = null }) {
    // editing: the name and the ID number are shown but cannot be changed
    const locked = isEdit;

    const set = (key) => (event) => form.setData(key, event.target.value);
    const isHead = form.data.role === 'Program Head';
    // only a participant has a program (and a year level); administrators and activity organizers have none
    const isParticipant = form.data.role === 'Participant';
    const showYearLevel = showProgram && isParticipant;

    // switching role: the fields the new role does not use are emptied (and their messages dropped), so a
    // Program Head is not saved with a single program, nor anyone but a participant with a year level
    const changeRole = (event) => {
        const next = event.target.value;
        form.setData((current) => ({
            ...current,
            role: next,
            program_ids: next === 'Program Head' ? (current.program_ids ?? []) : [],
            // a role's own colour follows the role (AUTO); a colour picked on purpose stays
            color: Object.values(ROLE_COLORS).includes(current.color) ? '' : current.color,
            program_id: next === 'Participant' ? current.program_id : '',
            year_level: next === 'Participant' ? current.year_level : '',
        }));
        form.clearErrors('role', 'program_id', 'program_ids', 'program_ids.0', 'year_level');
    };

    const changeProgram = (event) => {
        form.setData('program_id', event.target.value);
        form.clearErrors('program_id');
    };

    const role = (
        <SelectInput
            id="userRole"
            label="Role"
            required
            placeholder="Select a role"
            value={form.data.role}
            onChange={changeRole}
            error={form.errors.role}
            options={roles.map((item) => ({ value: item.name, label: item.display_name }))}
        />
    );

    return (
        <Stack spacing={3}>
            <Section title="Account">
                {isEdit && idNumber && <TextInput id="userIdNumber" label="ID Number" value={idNumber} disabled helperText="The ID number cannot be edited." />}
                <Box sx={row}>
                    <TextInput
                        id="userFirstName"
                        label="First Name"
                        required={!locked}
                        disabled={locked}
                        autoComplete="given-name"
                        isFocused={autoFocus && !locked}
                        value={form.data.first_name}
                        onChange={set('first_name')}
                        error={form.errors.first_name}
                    />
                    <TextInput
                        id="userMiddleName"
                        label="Middle Name"
                        disabled={locked}
                        autoComplete="additional-name"
                        value={form.data.middle_name}
                        onChange={set('middle_name')}
                        error={form.errors.middle_name}
                    />
                </Box>
                <Box sx={{ ...row, gridTemplateColumns: { xs: '1fr', sm: 'minmax(0, 1fr) 160px' } }}>
                    <TextInput
                        id="userLastName"
                        label="Last Name"
                        required={!locked}
                        disabled={locked}
                        autoComplete="family-name"
                        value={form.data.last_name}
                        onChange={set('last_name')}
                        error={form.errors.last_name}
                    />
                    <TextInput
                        id="userSuffix"
                        label="Suffix"
                        placeholder={locked ? undefined : 'e.g. Jr., III'}
                        disabled={locked}
                        autoComplete="honorific-suffix"
                        value={form.data.suffix}
                        onChange={set('suffix')}
                        error={form.errors.suffix}
                    />
                </Box>
                {locked && (
                    <Typography variant="caption" sx={{ color: 'text.secondary', mt: '4px !important' }}>
                        The name cannot be edited.
                    </Typography>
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
                        {showProgram && isParticipant && (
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
                    <SelectInput
                        id="userYearLevel"
                        label="Year Level"
                        required
                        placeholder="Select a year level"
                        value={form.data.year_level ?? ''}
                        onChange={set('year_level')}
                        error={form.errors.year_level}
                        helperText="Saved as the participant's enrollment in the current semester."
                        options={yearLevelOptions}
                    />
                )}
                {/* staff: the colour of the activities they create, on the activity calendar */}
                {form.data.role && !isParticipant && (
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
                <Section title="Password">
                    <TextInput
                        id="userPassword"
                        label="Password"
                        type="password"
                        required
                        autoComplete="new-password"
                        value={form.data.password}
                        onChange={set('password')}
                        error={form.errors.password}
                        helperText="Minimum 8 characters, with an uppercase letter, a lowercase letter, a number and a special character."
                        slotProps={{ inputLabel: { shrink: true } }}
                    />
                </Section>
            )}
        </Stack>
    );
}
