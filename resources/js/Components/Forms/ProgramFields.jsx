import TextInput from '@/Components/Inputs/TextInput';

/**
 * Program name and abbreviation (abbreviation is typed in upper case).
 * form: an Inertia useForm with program_name and abbreviation.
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
        </>
    );
}
