import FormLabel from '@mui/material/FormLabel';

/**
 * Label above a field.
 */
export default function InputLabel({ value, children, sx, ...props }) {
    return (
        <FormLabel sx={[{ display: 'block', mb: 1 }, ...(Array.isArray(sx) ? sx : [sx])]} {...props}>
            {value ?? children}
        </FormLabel>
    );
}
