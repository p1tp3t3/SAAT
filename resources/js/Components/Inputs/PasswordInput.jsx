import TextInput from '@/Components/Inputs/TextInput';
import IconButton from '@mui/material/IconButton';
import InputAdornment from '@mui/material/InputAdornment';
import { Eye, EyeOff } from 'lucide-react';
import { forwardRef, useState } from 'react';

/** A password field (TextInput) with an eye button to show or hide what was typed. */
export default forwardRef(function PasswordInput(props, ref) {
    const [visible, setVisible] = useState(false);

    return (
        <TextInput
            ref={ref}
            {...props}
            type={visible ? 'text' : 'password'}
            slotProps={{
                input: {
                    endAdornment: (
                        <InputAdornment position="end">
                            <IconButton
                                edge="end"
                                size="small"
                                onClick={() => setVisible((shown) => !shown)}
                                aria-label={visible ? 'Hide password' : 'Show password'}
                                title={visible ? 'Hide password' : 'Show password'}
                            >
                                {visible ? <EyeOff size={18} strokeWidth={1.75} /> : <Eye size={18} strokeWidth={1.75} />}
                            </IconButton>
                        </InputAdornment>
                    ),
                },
            }}
            // Edge's own show-password eye (this field has its own)
            sx={{ '& input::-ms-reveal, & input::-ms-clear': { display: 'none' }, ...props.sx }}
        />
    );
});
