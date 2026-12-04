import { srOnly, useChartTheme } from '@/Components/Charts/chartSetup';
import Box from '@mui/material/Box';
import Typography from '@mui/material/Typography';
import { Bar } from 'react-chartjs-2';

/**
 * Vertical bars of one measure (react-chartjs-2), one hue, rounded at the data end, a recessive grid.
 * bars: [{ key, label (x axis), value (null: no data), title?, detail? }]; percent: a 0-100 % scale;
 * valueLabel names the measure in the tooltip and the table view.
 */
export default function ColumnChart({ bars, valueLabel, percent = false, height = 240, empty = 'No data yet.', ariaLabel }) {
    const colors = useChartTheme();

    if (!bars.length) {
        return (
            <Typography variant="body2" sx={{ color: 'text.secondary', py: 4, textAlign: 'center' }}>
                {empty}
            </Typography>
        );
    }

    const format = (value) => (value === null || value === undefined ? 'N/A' : percent ? `${Math.round(value * 10) / 10}%` : String(value));

    const data = {
        labels: bars.map((bar) => bar.label),
        datasets: [
            {
                data: bars.map((bar) => bar.value),
                backgroundColor: colors.primary,
                hoverBackgroundColor: colors.primary,
                borderRadius: { topLeft: 4, topRight: 4, bottomLeft: 0, bottomRight: 0 },
                borderSkipped: false,
                maxBarThickness: 28,
                categoryPercentage: 0.8,
                barPercentage: 0.9,
            },
        ],
    };

    const options = {
        responsive: true,
        maintainAspectRatio: false,
        animation: false,
        interaction: { mode: 'index', intersect: false },
        layout: { padding: { top: 8, right: 4 } },
        scales: {
            y: {
                beginAtZero: true,
                ...(percent ? { max: 100 } : {}),
                ticks: {
                    color: colors.ink,
                    font: colors.font,
                    precision: 0,
                    maxTicksLimit: 5,
                    callback: (value) => (percent ? `${value}%` : value),
                },
                grid: { color: colors.grid },
                border: { display: false },
            },
            x: {
                ticks: { color: colors.ink, font: colors.font, autoSkip: true, maxRotation: 0, autoSkipPadding: 12 },
                grid: { display: false },
                border: { color: colors.grid },
            },
        },
        plugins: {
            legend: { display: false },
            tooltip: {
                ...colors.tooltip,
                callbacks: {
                    title: (items) => {
                        const bar = bars[items[0].dataIndex];
                        return bar.title ? `${bar.label} · ${bar.title}` : bar.label;
                    },
                    label: (item) => `${valueLabel}: ${format(item.raw)}`,
                    footer: (items) => bars[items[0].dataIndex].detail ?? '',
                },
            },
        },
    };

    return (
        <Box sx={{ position: 'relative', height }}>
            <Bar data={data} options={options} aria-label={ariaLabel ?? valueLabel} role="img" />

            <Box sx={srOnly}>
                <table>
                    <caption>{ariaLabel ?? valueLabel}</caption>
                    <tbody>
                        {bars.map((bar) => (
                            <tr key={bar.key}>
                                <th scope="row">
                                    {bar.label} {bar.title}
                                </th>
                                <td>{format(bar.value)}</td>
                                <td>{bar.detail}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </Box>
        </Box>
    );
}
