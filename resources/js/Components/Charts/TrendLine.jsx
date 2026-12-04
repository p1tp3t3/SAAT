import { crosshair, srOnly, useChartTheme } from '@/Components/Charts/chartSetup';
import Box from '@mui/material/Box';
import Typography from '@mui/material/Typography';
import { Line } from 'react-chartjs-2';

export { srOnly };

/**
 * One series over time, 0-100 % (e.g. attendance per activity, oldest first), drawn with react-chartjs-2.
 * points: [{ key, label (x axis), value (0-100), title, detail }]. Hovering shows a crosshair and a tooltip;
 * the same data is in a table for screen readers.
 */
export default function TrendLine({ points, height = 240, valueLabel = 'Attendance rate', ariaLabel }) {
    const colors = useChartTheme();

    if (!points.length) {
        return (
            <Typography variant="body2" sx={{ color: 'text.secondary', py: 4, textAlign: 'center' }}>
                No activities have taken place yet.
            </Typography>
        );
    }

    const data = {
        labels: points.map((point) => point.label),
        datasets: [
            {
                data: points.map((point) => point.value),
                borderColor: colors.primary,
                backgroundColor: colors.primary,
                borderWidth: 2,
                pointRadius: 4,
                pointHoverRadius: 6,
                pointBorderColor: colors.surface,
                pointBorderWidth: 2,
                pointHitRadius: 16,
                tension: 0,
            },
        ],
    };

    const options = {
        responsive: true,
        maintainAspectRatio: false,
        animation: false,
        interaction: { mode: 'index', intersect: false },
        layout: { padding: { top: 8, right: 12 } },
        scales: {
            y: {
                min: 0,
                max: 100,
                ticks: { stepSize: 25, color: colors.ink, font: colors.font, callback: (value) => `${value}%` },
                grid: { color: colors.grid },
                border: { display: false },
            },
            x: {
                ticks: { color: colors.ink, font: colors.font, autoSkip: true, maxRotation: 0, autoSkipPadding: 16 },
                grid: { display: false },
                border: { color: colors.grid },
            },
        },
        plugins: {
            legend: { display: false },
            crosshair: { color: colors.ink },
            tooltip: {
                ...colors.tooltip,
                callbacks: {
                    title: (items) => `${points[items[0].dataIndex].label} · ${points[items[0].dataIndex].title}`,
                    label: (item) => `${valueLabel}: ${item.raw}%`,
                    footer: (items) => points[items[0].dataIndex].detail ?? '',
                },
            },
        },
    };

    return (
        <Box sx={{ position: 'relative', height }}>
            <Line data={data} options={options} plugins={[crosshair]} aria-label={ariaLabel ?? `${valueLabel} over time`} role="img" />

            <Box sx={srOnly}>
                <table>
                    <caption>{valueLabel}</caption>
                    <tbody>
                        {points.map((point) => (
                            <tr key={point.key}>
                                <th scope="row">
                                    {point.label} {point.title}
                                </th>
                                <td>{point.value}%</td>
                                <td>{point.detail}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </Box>
        </Box>
    );
}
