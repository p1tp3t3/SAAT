import { srOnly, useChartTheme } from '@/Components/Charts/chartSetup';
import { Key } from '@/Components/Charts/GroupRollingChart';
import Box from '@mui/material/Box';
import Typography from '@mui/material/Typography';
import { Bar } from 'react-chartjs-2';

/** Each bar's value above it (text ink), when there is room. options.plugins.columnValues: { format, color, font } */
const columnValues = {
    id: 'columnValues',
    afterDatasetsDraw(chart, args, options) {
        const { ctx } = chart;
        const bars = chart.getDatasetMeta(0).data;
        ctx.save();
        ctx.font = `600 11px ${options.font?.family ?? 'sans-serif'}`;
        ctx.textAlign = 'center';
        ctx.textBaseline = 'bottom';
        ctx.fillStyle = options.color;
        bars.forEach((bar, index) => {
            const value = chart.data.datasets[0].data[index];
            if (value !== null && value !== undefined) {
                ctx.fillText(options.format(value), bar.x, bar.y - 3);
            }
        });
        ctx.restore();
    },
};

/** The threshold across a percent chart: a dashed line at its value. options.plugins.threshold: { value, color } */
const thresholdLine = {
    id: 'threshold',
    afterDatasetsDraw(chart, args, options) {
        if (options.value === null) {
            return;
        }
        const { ctx, chartArea, scales } = chart;
        const y = scales.y.getPixelForValue(options.value);
        ctx.save();
        ctx.strokeStyle = options.color;
        ctx.lineWidth = 1;
        ctx.setLineDash([4, 3]);
        ctx.beginPath();
        ctx.moveTo(chartArea.left, y);
        ctx.lineTo(chartArea.right, y);
        ctx.stroke();
        ctx.restore();
    },
};

/**
 * Vertical bars of one measure (react-chartjs-2), one hue, rounded at the data end, a recessive grid.
 * bars: [{ key, label (x axis), value (null: no data), title?, detail? }]; percent: a 0-100 % scale;
 * valueLabel names the measure in the tooltip and the table view. Each value is written above its bar (up to 24 bars);
 * a percent chart also has a dashed line at the threshold, its bars below it in red, and a legend.
 */
export default function ColumnChart({ bars, valueLabel, percent = false, threshold = 75, height = 240, empty = 'No data yet.', ariaLabel }) {
    const colors = useChartTheme();

    if (!bars.length) {
        return (
            <Typography variant="body2" sx={{ color: 'text.secondary', py: 4, textAlign: 'center' }}>
                {empty}
            </Typography>
        );
    }

    const format = (value) => (value === null || value === undefined ? 'N/A' : percent ? `${Math.round(value * 10) / 10}%` : String(value));

    const below = (value) => percent && value !== null && value !== undefined && value < threshold;
    const barColors = bars.map((bar) => (below(bar.value) ? colors.error : colors.primary));

    const data = {
        labels: bars.map((bar) => bar.label),
        datasets: [
            {
                data: bars.map((bar) => bar.value),
                backgroundColor: barColors,
                hoverBackgroundColor: barColors,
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
        // (room for the values above the bars)
        layout: { padding: { top: 20, right: 4 } },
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
            columnValues: bars.length <= 24 ? { format, color: colors.text, font: colors.font } : false,
            threshold: { value: percent ? threshold : null, color: colors.ink },
            tooltip: {
                ...colors.tooltip,
                callbacks: {
                    title: (items) => {
                        const bar = bars[items[0].dataIndex];
                        return bar.title ? `${bar.label} · ${bar.title}` : bar.label;
                    },
                    label: (item) => `${valueLabel}: ${format(item.raw)}${below(item.raw) ? ` (below ${threshold}%)` : ''}`,
                    footer: (items) => bars[items[0].dataIndex].detail ?? '',
                },
            },
        },
    };

    return (
        <Box>
            {percent && (
                <Box sx={{ display: 'flex', flexWrap: 'wrap', gap: 2, mb: 1.5 }}>
                    <Key color={colors.primary} label={valueLabel} />
                    <Key color={colors.error} label={`Below ${threshold}%`} />
                    <Key color={colors.ink} label={`${threshold}% threshold`} dashed />
                </Box>
            )}
            <Box sx={{ position: 'relative', height }}>
                <Bar data={data} options={options} plugins={[columnValues, thresholdLine]} aria-label={ariaLabel ?? valueLabel} role="img" />
            </Box>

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
