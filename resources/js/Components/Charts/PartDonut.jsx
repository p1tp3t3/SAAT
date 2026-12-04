import { srOnly, useChartTheme } from '@/Components/Charts/chartSetup';
import Box from '@mui/material/Box';
import Stack from '@mui/material/Stack';
import Typography from '@mui/material/Typography';
import { Doughnut } from 'react-chartjs-2';

/**
 * Parts of a whole as a doughnut (react-chartjs-2; 2px surface gaps between the slices), a headline figure in the
 * middle and a legend naming each part with its count and share. parts: [{ key, label, value, color }];
 * center: { value, label }; unit: what is counted ("students").
 */
export default function PartDonut({ parts, center, unit = 'students', ariaLabel, empty = 'No data yet.' }) {
    const colors = useChartTheme();
    const total = parts.reduce((sum, part) => sum + part.value, 0);
    const share = (value) => (total ? Math.round((value / total) * 100) : 0);

    if (!total) {
        return (
            <Typography variant="body2" sx={{ color: 'text.secondary', py: 3, textAlign: 'center' }}>
                {empty}
            </Typography>
        );
    }

    const data = {
        labels: parts.map((part) => part.label),
        datasets: [
            {
                data: parts.map((part) => part.value),
                backgroundColor: parts.map((part) => part.color),
                borderColor: colors.surface,
                borderWidth: 2,
                hoverOffset: 6,
            },
        ],
    };

    const options = {
        responsive: true,
        maintainAspectRatio: false,
        cutout: '68%',
        animation: { duration: 400 },
        layout: { padding: 6 },
        plugins: {
            legend: { display: false },
            tooltip: {
                ...colors.tooltip,
                callbacks: {
                    title: () => '',
                    label: (item) => `${item.label}: ${item.raw} ${unit} (${share(item.raw)}%)`,
                },
            },
        },
    };

    return (
        <Box sx={{ position: 'relative', display: 'flex', alignItems: 'center', gap: { xs: 3, sm: 4 }, flexDirection: { xs: 'column', sm: 'row' } }}>
            <Box sx={{ position: 'relative', width: 190, height: 190, flexShrink: 0 }}>
                <Doughnut data={data} options={options} aria-label={ariaLabel} role="img" />
                <Box sx={{ position: 'absolute', inset: 0, display: 'flex', flexDirection: 'column', alignItems: 'center', justifyContent: 'center', pointerEvents: 'none' }}>
                    <Typography sx={{ fontWeight: 700, fontSize: '1.6rem', lineHeight: 1 }}>{center?.value ?? total}</Typography>
                    <Typography variant="caption" sx={{ color: 'text.secondary', mt: 0.5 }}>
                        {center?.label ?? unit}
                    </Typography>
                </Box>
            </Box>

            <Stack spacing={1.25} sx={{ minWidth: 0, width: { xs: '100%', sm: 'auto' } }}>
                {parts.map((part) => (
                    <Box key={part.key} sx={{ display: 'flex', alignItems: 'center', gap: 1.25 }}>
                        <Box sx={{ width: 12, height: 12, borderRadius: '3px', flexShrink: 0, bgcolor: part.color }} />
                        <Typography variant="body2" sx={{ minWidth: 80 }}>
                            {part.label}
                        </Typography>
                        <Typography variant="body2" sx={{ fontWeight: 700, minWidth: 32, textAlign: 'right' }}>
                            {part.value}
                        </Typography>
                        <Typography variant="body2" sx={{ color: 'text.secondary', minWidth: 40, textAlign: 'right' }}>
                            {share(part.value)}%
                        </Typography>
                    </Box>
                ))}
            </Stack>

            <Box sx={srOnly}>
                <table>
                    <caption>{ariaLabel}</caption>
                    <tbody>
                        {parts.map((part) => (
                            <tr key={part.key}>
                                <th scope="row">{part.label}</th>
                                <td>
                                    {part.value} {unit} ({share(part.value)}%)
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </Box>
        </Box>
    );
}
