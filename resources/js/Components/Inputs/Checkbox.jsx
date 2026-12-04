import { useFormBusy } from '@/Components/Forms/FormBusy';
import FormControlLabel from '@mui/material/FormControlLabel';
import MuiCheckbox from '@mui/material/Checkbox';

/**
 * Checkbox. With `label` it renders the label next to it.
 */
export default function Checkbox({ label, size = 'small', disabled, ...props }) {
    const busy = useFormBusy();
    const box = <MuiCheckbox size={size} {...props} disabled={Boolean(disabled || busy)} />;

    return label ? <FormControlLabel control={box} label={label} slotProps={{ typography: { sx: { fontSize: '0.875rem' } } }} /> : box;
}
