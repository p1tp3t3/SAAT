import { srOnly, useChartTheme, valueLabels } from '@/Components/Charts/chartSetup';
import Box from '@mui/material/Box';
import Typography from '@mui/material/Typography';
import { Bar } from 'react-chartjs-2';

/** Height of one bar row, in px. */
const ROW = 34;

/**
 * Horizontal bars of one measure, 0-100 % (e.g. attendance rate by year level), drawn with react-chartjs-2.
 * One hue; the value is written at the end of each bar; hovering a bar shows its detail.
 * rows: [{ key, label, value (0-100 or null), detail }]; labelWidth: width of the label column in px.
 * A bar below the threshold (the 75% attendance alert) is red.
 */
export default function BarList({ rows, valueLabel = 'Attendance rate', empty = 'No data yet.', labelWidth = 84, threshold = 75 }) {
    const colors = useChartTheme();

    if (!rows.length) {
        return (
            <Typography variant="body2" sx={{ color: 'text.secondary', py: 3, textAlign: 'center' }}>
                {empty}
            </Typography>
        );
    }

    const data = {
        labels: rows.map((row) => row.label),
        datasets: [
            {
                data: rows.map((row) => (row.value === null ? null : Math.max(0, Math.min(100, row.value)))),
                backgroundColor: rows.map((row) => (row.value !== null && row.value < threshold ? colors.error : colors.primary)),
                // rounded at the data end, square at the baseline
                borderRadius: { topLeft: 0, bottomLeft: 0, topRight: 4, bottomRight: 4 },
                borderSkipped: false,
                barThickness: 10,
            },
        ],
    };

    const options = {
        indexAxis: 'y',
        responsive: true,
        maintainAspectRatio: false,
        animation: false,
        layout: { padding: { right: 48 } }, // room for the value at the bar's end
        scales: {
            x: { min: 0, max: 100, display: false, grid: { display: false } },
            y: {
                grid: { display: false },
                border: { display: false },
                ticks: { color: colors.text, font: { ...colors.font, size: 13 } },
                afterFit: (scale) => {
                    scale.width = labelWidth;
                },
            },
        },
        plugins: {
            legend: { display: false },
            valueLabels: { color: colors.text, font: colors.font, format: (value) => (value === null ? 'N/A' : `${Math.round(value)}%`) },
            tooltip: {
                ...colors.tooltip,
                callbacks: {
                    title: (items) => rows[items[0].dataIndex].label,
                    label: (item) => `${valueLabel}: ${item.raw === null ? 'N/A' : `${Math.round(item.raw * 10) / 10}%`}`,
                    footer: (items) => rows[items[0].dataIndex].detail ?? '',
                },
            },
        },
    };

    return (
        <Box sx={{ position: 'relative', height: rows.length * ROW + 8 }}>
            <Bar data={data} options={options} plugins={[valueLabels]} aria-label={valueLabel} role="img" />

            <Box sx={srOnly}>
                <table>
                    <caption>{valueLabel}</caption>
                    <tbody>
                        {rows.map((row) => (
                            <tr key={row.key}>
                                <th scope="row">{row.label}</th>
                                <td>{row.value === null ? 'No data' : `${row.value}%`}</td>
                                <td>{row.detail}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </Box>
        </Box>
    );
}
