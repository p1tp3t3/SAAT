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

    const pick = (event) => {
        const value = event.target.value;
        router.get(window.location.pathname, value ? { program: value } : {}, { preserveScroll: true });
    };

    return (
        <TextField
            select
            size="small"
            label="Program"
            value={selected ?? ''}
            onChange={pick}
            sx={{ minWidth: 200 }}
            slotProps={{ select: { displayEmpty: true }, inputLabel: { shrink: true } }}
        >
            <MenuItem value="">{allLabel ?? `All programs (${programs.map((program) => program.abbreviation).join(', ')})`}</MenuItem>
            {programs.map((program) => (
                <MenuItem key={program.id} value={program.id}>
                    {program.abbreviation} - {program.program_name}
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
