import MenuItem from '@mui/material/MenuItem';
import TextInput from '@/Components/Inputs/TextInput';

/**
 * Drop-down list. options: [{ value, label }].
 * No label is drawn on the field: the label is read out by screen readers only, and an empty field shows a grey
 * placeholder instead (`placeholder`, else "Select <label>"), an empty first option. A list that already has an empty
 * option (e.g. "No section") shows that one. A multiple choice shows the placeholder while nothing is chosen.
 */
export default function SelectInput({ options = [], placeholder, value, slotProps = {}, label, ...props }) {
    const multiple = Boolean(slotProps.select?.multiple);
    const hasEmptyOption = options.some((option) => option.value === '' || option.value === null);
    const hint = placeholder ?? (typeof label === 'string' ? `Select ${label.toLowerCase()}` : undefined);
    // the empty first option (not for a multiple choice, nor when the list has its own)
    const hasPlaceholder = hint !== undefined && !multiple && !hasEmptyOption;
    const renderValue = slotProps.select?.renderValue;

    return (
        <TextInput
            select
            value={value ?? (multiple ? [] : '')}
            slotProps={{
                ...slotProps,
                select: {
                    displayEmpty: true,
                    MenuProps: { slotProps: { paper: { sx: { maxHeight: 320 } } } },
                    ...(typeof label === 'string' ? { inputProps: { 'aria-label': label } } : {}),
                    ...slotProps.select,
                    // a multiple choice with nothing chosen: the placeholder, in grey
                    ...(multiple && hint !== undefined
                        ? {
                              renderValue: (selected) =>
                                  selected?.length ? renderValue ? renderValue(selected) : selected.join(', ') : <span style={{ opacity: 0.6 }}>{hint}</span>,
                          }
                        : {}),
                },
            }}
            {...props}
        >
            {hasPlaceholder && (
                <MenuItem value="">
                    <span style={{ opacity: 0.6 }}>{hint}</span>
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
