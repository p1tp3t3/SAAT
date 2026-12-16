import Box from '@mui/material/Box';
import Typography from '@mui/material/Typography';

/**
 * Label above a bold value, laid out in a grid. items: [{ label, value, valueSx? }]
 */
export default function DetailGrid({ items, columns = 2, sx }) {
    return (
        <Box sx={[{ display: 'grid', gap: 2, gridTemplateColumns: `repeat(${columns}, 1fr)` }, ...(Array.isArray(sx) ? sx : [sx])]}>
            {items.map((item) => (
                <Box key={item.label}>
                    <Typography sx={{ color: 'text.secondary' }} variant="body2">
                        {item.label}
                    </Typography>
                    <Typography component="div" sx={[{ fontWeight: 700 }, ...(Array.isArray(item.valueSx) ? item.valueSx : [item.valueSx])]}>
                        {item.value}
                    </Typography>
                </Box>
            ))}
        </Box>
    );
}
