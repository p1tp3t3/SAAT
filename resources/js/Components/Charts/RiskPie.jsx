import { srOnly, useChartTheme } from '@/Components/Charts/chartSetup';
import Box from '@mui/material/Box';
import Stack from '@mui/material/Stack';
import Typography from '@mui/material/Typography';
import { Doughnut } from 'react-chartjs-2';

/** Status colours are reserved for risk, and always come with their label. */
const RISKS = [
    { key: 'low', label: 'Low risk' },
    { key: 'moderate', label: 'Moderate risk' },
    { key: 'high', label: 'High risk' },
];

/**
 * Low / moderate / high as a doughnut (react-chartjs-2; 2px surface gaps between the slices, the total in the
 * middle), with a legend that names each slice and gives its count and share. risk: { low, moderate, high }.
 */
export default function RiskPie({ risk }) {
    const colors = useChartTheme();
    const total = RISKS.reduce((sum, item) => sum + risk[item.key], 0);
    const share = (count) => (total ? Math.round((count / total) * 100) : 0);

    if (!total) {
        return (
            <Typography variant="body2" sx={{ color: 'text.secondary', py: 2 }}>
                Not enough attendance history for predictions yet.
            </Typography>
        );
    }

    const data = {
        labels: RISKS.map((item) => item.label),
        datasets: [
            {
                data: RISKS.map((item) => risk[item.key]),
                backgroundColor: RISKS.map((item) => colors.status[item.key]),
                borderColor: colors.surface,
                borderWidth: 2,
                hoverOffset: 6,
            },
        ],
    };

    const options = {
        responsive: true,
        maintainAspectRatio: false,
        cutout: '62%',
        animation: { duration: 400 },
        layout: { padding: 6 },
        plugins: {
            legend: { display: false },
            tooltip: {
                ...colors.tooltip,
                callbacks: {
                    title: () => '',
                    label: (item) => `${item.label}: ${item.raw} ${item.raw === 1 ? 'student' : 'students'} (${share(item.raw)}%)`,
                },
            },
        },
    };

    return (
        <Box sx={{ position: 'relative', display: 'flex', alignItems: 'center', gap: { xs: 3, sm: 5 }, flexDirection: { xs: 'column', sm: 'row' } }}>
            <Box sx={{ position: 'relative', width: 200, height: 200, flexShrink: 0 }}>
                <Doughnut data={data} options={options} aria-label="Predicted risk of the students" role="img" />
                {/* the total, in the hole */}
                <Box sx={{ position: 'absolute', inset: 0, display: 'flex', flexDirection: 'column', alignItems: 'center', justifyContent: 'center', pointerEvents: 'none' }}>
                    <Typography sx={{ fontWeight: 700, fontSize: '1.75rem', lineHeight: 1 }}>{total}</Typography>
                    <Typography variant="caption" sx={{ color: 'text.secondary' }}>
                        students
                    </Typography>
                </Box>
            </Box>

            <Stack spacing={1.5} sx={{ minWidth: 0, width: { xs: '100%', sm: 'auto' } }}>
                {RISKS.map((item) => (
                    <Box key={item.key} sx={{ display: 'flex', alignItems: 'center', gap: 1.25 }}>
                        <Box sx={{ width: 12, height: 12, borderRadius: '3px', flexShrink: 0, bgcolor: colors.status[item.key] }} />
                        <Typography variant="body2" sx={{ minWidth: 110 }}>
                            {item.label}
                        </Typography>
                        <Typography variant="body2" sx={{ fontWeight: 700, minWidth: 32, textAlign: 'right' }}>
                            {risk[item.key]}
                        </Typography>
                        <Typography variant="body2" sx={{ color: 'text.secondary', minWidth: 40, textAlign: 'right' }}>
                            {share(risk[item.key])}%
                        </Typography>
                    </Box>
                ))}
            </Stack>

            <Box sx={srOnly}>
                <table>
                    <caption>Predicted risk</caption>
                    <tbody>
                        {RISKS.map((item) => (
                            <tr key={item.key}>
                                <th scope="row">{item.label}</th>
                                <td>
                                    {risk[item.key]} students ({share(risk[item.key])}%)
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </Box>
        </Box>
    );
}
