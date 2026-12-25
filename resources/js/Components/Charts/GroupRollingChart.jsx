import { srOnly, useChartTheme } from '@/Components/Charts/chartSetup';
import Box from '@mui/material/Box';
import Typography from '@mui/material/Typography';
import { Bar } from 'react-chartjs-2';

const trendIcon = (trend) => (trend === 'improving' ? '↑' : trend === 'declining' ? '↓' : '→');
const ucfirst = (text) => (text ? text.charAt(0).toUpperCase() + text.slice(1) : '');
const format = (value) => (value === null || value === undefined ? 'N/A' : `${Math.round(value * 10) / 10}%`);

/** The threshold: a dashed line from top to bottom at its value. options.plugins.threshold: { value, color } */
const thresholdLine = {
    id: 'threshold',
    afterDatasetsDraw(chart, args, options) {
        const { ctx, chartArea, scales } = chart;
        const x = scales.x.getPixelForValue(options.value);
        ctx.save();
        ctx.strokeStyle = options.color;
        ctx.lineWidth = 1;
        ctx.setLineDash([4, 3]);
        ctx.beginPath();
        ctx.moveTo(x, chartArea.top);
        ctx.lineTo(x, chartArea.bottom);
        ctx.stroke();
        ctx.restore();
    },
};

/** The rolling average at the end of its bar (text ink on a patch of the surface, so the threshold line never runs through it). */
const barValues = {
    id: 'barValues',
    afterDatasetsDraw(chart, args, options) {
        const { ctx } = chart;
        ctx.save();
        ctx.font = `600 12px ${options.font?.family ?? 'sans-serif'}`;
        ctx.textBaseline = 'middle';
        chart.getDatasetMeta(0).data.forEach((bar, index) => {
            const value = chart.data.datasets[0].data[index];
            const text = format(value);
            const x = (value === null ? chart.scales.x.left : bar.x) + 6;
            ctx.fillStyle = options.surface;
            ctx.fillRect(x - 3, bar.y - 8, ctx.measureText(text).width + 6, 16);
            ctx.fillStyle = options.color;
            ctx.fillText(text, x, bar.y);
        });
        ctx.restore();
    },
};

/** A legend swatch (also TrendLine's). */
export function Key({ color, label, dashed = false, thin = false }) {
    return (
        <Box sx={{ display: 'inline-flex', alignItems: 'center', gap: 0.75 }}>
            <Box
                component="span"
                sx={dashed ? { width: 0, height: 14, borderLeft: `1px dashed ${color}` } : { width: 14, height: thin ? 5 : 10, borderRadius: '2px', bgcolor: color }}
            />
            <Typography variant="caption" sx={{ color: 'text.secondary' }}>
                {label}
            </Typography>
        </Box>
    );
}

/**
 * The rolling average of each group of students, a program or a year level (ProgramAttendanceService::groupRollingAverages),
 * as horizontal bars on a 0-100 % scale: the rolling average (red when below the threshold), under it the overall
 * attendance rate (attendance_rate, when given) in gray (its number in the tooltip), a dashed line at the threshold. Each row names the group,
 * its students and its trend; hovering shows the numbers and the alert. The same data is in a table for screen readers.
 */
export default function GroupRollingChart({ list, label = 'Rolling average by group' }) {
    const colors = useChartTheme();

    if (!list.length) {
        return (
            <Typography variant="body2" sx={{ color: 'text.secondary', py: 4, textAlign: 'center' }}>
                No attendance data yet.
            </Typography>
        );
    }

    const threshold = Number(list[0].threshold ?? 75);
    const below = (group) => group.below_threshold;
    const hasRate = list.some((group) => group.attendance_rate !== null && group.attendance_rate !== undefined);

    const data = {
        // two lines per row: the group, then its students and trend
        labels: list.map((group) => [group.label, `${group.students} students · ${trendIcon(group.trend)} ${ucfirst(group.trend ?? 'stable')}`]),
        datasets: [
            {
                label: 'Rolling avg',
                data: list.map((group) => group.rolling_attendance),
                backgroundColor: list.map((group) => (below(group) ? colors.error : colors.primary)),
                hoverBackgroundColor: list.map((group) => (below(group) ? colors.error : colors.primary)),
                borderRadius: { topRight: 4, bottomRight: 4, topLeft: 0, bottomLeft: 0 },
                borderSkipped: false,
                borderColor: colors.surface,
                borderWidth: { bottom: 2 },
                barThickness: 16,
            },
            ...(hasRate
                ? [
                      {
                          label: 'Overall rate',
                          data: list.map((group) => group.attendance_rate ?? null),
                          backgroundColor: colors.neutral,
                          hoverBackgroundColor: colors.neutral,
                          borderRadius: { topRight: 3, bottomRight: 3, topLeft: 0, bottomLeft: 0 },
                          borderSkipped: false,
                          barThickness: 6,
                      },
                  ]
                : []),
        ],
    };

    const options = {
        indexAxis: 'y',
        responsive: true,
        maintainAspectRatio: false,
        animation: false,
        interaction: { mode: 'index', axis: 'y', intersect: false },
        // room for the value at the end of a full bar
        layout: { padding: { top: 4, right: 52 } },
        scales: {
            x: {
                min: 0,
                max: 100,
                ticks: { stepSize: 25, color: colors.ink, font: colors.font, callback: (value) => `${value}%` },
                grid: { color: colors.grid },
                border: { display: false },
            },
            y: {
                ticks: {
                    color: colors.text,
                    font: { ...colors.font, size: 12 },
                    padding: 8,
                },
                grid: { display: false },
                border: { color: colors.grid },
            },
        },
        plugins: {
            legend: { display: false },
            threshold: { value: threshold, color: colors.ink },
            barValues: { color: colors.text, surface: colors.surface, font: colors.font },
            tooltip: {
                ...colors.tooltip,
                callbacks: {
                    title: (items) => list[items[0].dataIndex].label,
                    label: (item) => `${item.dataset.label}: ${format(item.raw)}`,
                    footer: (items) => {
                        const group = list[items[0].dataIndex];
                        return [
                            `${group.students} students · last ${group.activities_analyzed} activities`,
                            `Trend: ${ucfirst(group.trend ?? 'stable')}`,
                            ...(below(group) ? [`Alert: below ${Math.round(threshold)}%`] : []),
                        ];
                    },
                },
            },
        },
    };

    return (
        <Box>
            <Box sx={{ display: 'flex', flexWrap: 'wrap', gap: 2, mb: 1.5 }}>
                <Key color={colors.primary} label="Rolling avg" />
                <Key color={colors.error} label={`Rolling avg below ${Math.round(threshold)}%`} />
                {hasRate && <Key color={colors.neutral} label="Overall rate" thin />}
                <Key color={colors.ink} label={`${Math.round(threshold)}% threshold`} dashed />
            </Box>
            <Box sx={{ position: 'relative', height: list.length * 54 + 36 }}>
                <Bar data={data} options={options} plugins={[thresholdLine, barValues]} aria-label={label} role="img" />
            </Box>

            <Box sx={srOnly}>
                <table>
                    <caption>{label}</caption>
                    <thead>
                        <tr>
                            <th>Group</th>
                            <th>Students</th>
                            <th>Overall rate</th>
                            <th>Rolling avg</th>
                            <th>Trend</th>
                            <th>Alert</th>
                        </tr>
                    </thead>
                    <tbody>
                        {list.map((group) => (
                            <tr key={group.label}>
                                <th scope="row">{group.label}</th>
                                <td>{group.students}</td>
                                <td>{format(group.attendance_rate)}</td>
                                <td>{format(group.rolling_attendance)}</td>
                                <td>{ucfirst(group.trend ?? 'stable')}</td>
                                <td>{below(group) ? `Below ${Math.round(threshold)}%` : group.trend === 'declining' ? 'Declining' : '—'}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </Box>
        </Box>
    );
}
