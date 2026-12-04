import MenuItem from '@mui/material/MenuItem';
import TextInput from '@/Components/Inputs/TextInput';

/**
 * Drop-down list. options: [{ value, label }].
 * `placeholder` adds an empty first option shown in grey; the label then stays above the field
 * so it never sits on top of the placeholder.
 */
export default function SelectInput({ options = [], placeholder, value, slotProps = {}, ...props }) {
    const hasPlaceholder = placeholder !== undefined;

    return (
        <TextInput
            select
            value={value ?? ''}
            slotProps={{
                ...slotProps,
                inputLabel: { ...(hasPlaceholder ? { shrink: true } : {}), ...slotProps.inputLabel },
                select: {
                    displayEmpty: hasPlaceholder,
                    MenuProps: { slotProps: { paper: { sx: { maxHeight: 320 } } } },
                    ...slotProps.select,
                },
            }}
            {...props}
        >
            {hasPlaceholder && (
                <MenuItem value="">
                    <span style={{ opacity: 0.6 }}>{placeholder}</span>
                </MenuItem>
            )}
            {options.map((option) => (
                <MenuItem key={option.value} value={option.value}>
                    {option.label}
                </MenuItem>
            ))}
        </TextInput>
    );
}
