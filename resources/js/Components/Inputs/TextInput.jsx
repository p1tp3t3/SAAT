import { useFormBusy } from '@/Components/Forms/FormBusy';
import TextField from '@mui/material/TextField';
import { forwardRef, useEffect, useImperativeHandle, useRef } from 'react';

/**
 * Text field. With `label` it renders a full MUI field (label, helper/error text);
 * without it, just the input (pair it with InputLabel / InputError).
 * `isFocused` focuses it on mount; the ref exposes focus().
 * Disabled while the surrounding form is saving (FormBusy).
 * Everything else goes to MUI TextField (type, value, onChange, select, multiline, slotProps...).
 */
export default forwardRef(function TextInput({ isFocused = false, error, helperText, size = 'small', fullWidth = true, autoComplete, disabled, ...props }, ref) {
    const inputRef = useRef(null);
    const busy = useFormBusy();

    useImperativeHandle(ref, () => ({
        focus: () => inputRef.current?.focus(),
    }));

    useEffect(() => {
        if (isFocused) {
            inputRef.current?.focus();
        }
    }, [isFocused]);

    return (
        <TextField
            inputRef={inputRef}
            size={size}
            fullWidth={fullWidth}
            autoComplete={autoComplete}
            error={Boolean(error)}
            helperText={typeof error === 'string' && error ? error : helperText}
            disabled={Boolean(disabled || busy)}
            {...props}
        />
    );
});
