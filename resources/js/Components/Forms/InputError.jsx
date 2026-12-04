import FormHelperText from '@mui/material/FormHelperText';

/**
 * Validation message(s) under a field.
 */
export default function InputError({ message, ...props }) {
    if (!message) {
        return null;
    }

    const messages = Array.isArray(message) ? message : [message];

    return (
        <>
            {messages.map((item, index) => (
                <FormHelperText key={index} error {...props}>
                    {item}
                </FormHelperText>
            ))}
        </>
    );
}
