import { useFormBusy } from '@/Components/Forms/FormBusy';
import Icon from '@/Components/Others/Icon';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import FormHelperText from '@mui/material/FormHelperText';
import Typography from '@mui/material/Typography';

/**
 * File picker: a button plus the chosen file's name. onChange receives the File (or null).
 */
export default function FileInput({ id, accept, file, onChange, label = 'Choose file', error, helperText, required }) {
    const busy = useFormBusy();

    return (
        <Box>
            <Box sx={{ display: 'flex', alignItems: 'center', gap: 1.5, flexWrap: 'wrap' }}>
                <Button component="label" htmlFor={id} variant="outlined" size="small" disabled={busy} startIcon={<Icon name="upload" className="h-4 w-4" />}>
                    {label}
                    <input id={id} type="file" hidden disabled={busy} accept={accept} required={required} onChange={(event) => onChange(event.target.files?.[0] ?? null)} />
                </Button>
                <Typography variant="body2" noWrap sx={{ color: 'text.secondary', maxWidth: 260 }}>
                    {file ? file.name : 'No file chosen'}
                </Typography>
            </Box>
            {(error || helperText) && <FormHelperText error={Boolean(error)}>{error || helperText}</FormHelperText>}
        </Box>
    );
}
