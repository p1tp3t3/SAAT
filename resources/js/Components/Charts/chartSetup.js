import { useTheme } from '@mui/material/styles';
import { ArcElement, BarElement, CategoryScale, Chart as ChartJS, LinearScale, LineElement, PointElement, Tooltip } from 'chart.js';

/** The Chart.js pieces SAAT's charts use (react-chartjs-2), registered once. */
ChartJS.register(ArcElement, CategoryScale, LinearScale, PointElement, LineElement, BarElement, Tooltip);

/** Hidden from sight, read by screen readers (each chart's table view). px strings: in MUI sx a bare 1 means 100%. */
export const srOnly = {
    position: 'absolute',
    width: '1px',
    height: '1px',
    padding: 0,
    margin: '-1px',
    overflow: 'hidden',
    clip: 'rect(0 0 0 0)',
    whiteSpace: 'nowrap',
    border: 0,
};

/** Colours and font from the MUI theme (so the charts follow light / dark mode). */
export function useChartTheme() {
    const theme = useTheme();

    return {
        primary: theme.palette.primary.main,
        error: theme.palette.error.main,
        surface: theme.palette.background.paper,
        track: theme.palette.action.hover,
        // the rest of a whole (e.g. absent next to attended): a quiet gray, not a second hue
        neutral: theme.palette.mode === 'dark' ? theme.palette.grey[600] : theme.palette.grey[300],
        grid: theme.palette.divider,
        ink: theme.palette.text.secondary,
        text: theme.palette.text.primary,
        status: { low: theme.palette.success.main, moderate: theme.palette.warning.main, high: theme.palette.error.main },
        font: { family: theme.typography.fontFamily, size: 11 },
        tooltip: {
            // drawn as an HTML box over the page (not inside the canvas), so it is never cut off at the chart's edges
            enabled: false,
            external: (context) => htmlTooltip(context, theme),
            backgroundColor: theme.palette.mode === 'dark' ? theme.palette.grey[800] : '#ffffff',
            titleColor: theme.palette.text.primary,
            bodyColor: theme.palette.text.primary,
            footerColor: theme.palette.text.secondary,
            borderColor: theme.palette.divider,
            borderWidth: 1,
            padding: 10,
            cornerRadius: 5,
            displayColors: false,
            titleFont: { family: theme.typography.fontFamily, size: 12, weight: '600' },
            bodyFont: { family: theme.typography.fontFamily, size: 12 },
            footerFont: { family: theme.typography.fontFamily, size: 11, weight: '400' },
        },
    };
}

/**
 * Writes each bar's value at its end (text ink, not the bar colour). options.plugins.valueLabels:
 * { format: (value, index) => string, color, font }
 */
export const valueLabels = {
    id: 'valueLabels',
    afterDatasetsDraw(chart, args, options) {
        const { ctx } = chart;
        const meta = chart.getDatasetMeta(0);
        ctx.save();
        ctx.fillStyle = options.color;
        ctx.font = `600 12px ${options.font?.family ?? 'sans-serif'}`;
        ctx.textBaseline = 'middle';
        meta.data.forEach((bar, index) => {
            const value = chart.data.datasets[0].data[index];
            ctx.fillText(options.format(value, index), (value === null ? chart.scales.x.left : bar.x) + 8, bar.y);
        });
        ctx.restore();
    },
};

/** A dashed vertical line through the hovered point (line charts). */
export const crosshair = {
    id: 'crosshair',
    afterDatasetsDraw(chart, args, options) {
        const active = chart.tooltip?.getActiveElements?.() ?? [];
        if (!active.length) {
            return;
        }
        const { ctx, chartArea } = chart;
        const x = active[0].element.x;
        ctx.save();
        ctx.strokeStyle = options.color;
        ctx.lineWidth = 1;
        ctx.setLineDash([3, 3]);
        ctx.beginPath();
        ctx.moveTo(x, chartArea.top);
        ctx.lineTo(x, chartArea.bottom);
        ctx.stroke();
        ctx.restore();
    },
};

/**
 * The charts' tooltip as an HTML box on the page (Chart.js "external" tooltip): positioned at the hovered point,
 * kept inside the window, styled like the MUI theme. Uses the chart's own title / label / footer callbacks.
 */
function htmlTooltip({ chart, tooltip }, theme) {
    let box = document.getElementById('chart-tooltip');
    if (!box) {
        box = document.createElement('div');
        box.id = 'chart-tooltip';
        box.setAttribute('role', 'tooltip');
        Object.assign(box.style, {
            position: 'fixed',
            zIndex: '2000',
            pointerEvents: 'none',
            borderRadius: '5px',
            padding: '8px 10px',
            maxWidth: '280px',
            transition: 'opacity 0.1s ease',
            boxShadow: '0 4px 14px rgba(15, 23, 42, 0.15)',
        });
        document.body.appendChild(box);
    }

    if (tooltip.opacity === 0) {
        box.style.opacity = '0';
        return;
    }

    const dark = theme.palette.mode === 'dark';
    Object.assign(box.style, {
        background: dark ? theme.palette.grey[800] : '#ffffff',
        color: theme.palette.text.primary,
        border: `1px solid ${theme.palette.divider}`,
        fontFamily: theme.typography.fontFamily,
        fontSize: '12px',
        lineHeight: '1.45',
    });

    const escape = (text) => String(text).replace(/[&<>"]/g, (character) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[character]);
    const title = (tooltip.title ?? []).filter(Boolean);
    const lines = (tooltip.body ?? []).flatMap((item) => item.lines);
    const footer = (tooltip.footer ?? []).filter(Boolean);
    box.innerHTML = [
        ...title.map((line) => `<div style="font-weight:600">${escape(line)}</div>`),
        ...lines.map((line) => `<div>${escape(line)}</div>`),
        ...footer.map((line) => `<div style="margin-top:2px;color:${theme.palette.text.secondary};font-size:11px">${escape(line)}</div>`),
    ].join('');

    // above the hovered point, centred; flipped below or nudged sideways to stay inside the window
    const canvas = chart.canvas.getBoundingClientRect();
    const x = canvas.left + tooltip.caretX;
    const y = canvas.top + tooltip.caretY;
    box.style.opacity = '1';
    const { width, height } = box.getBoundingClientRect();
    const margin = 8;
    let left = x - width / 2;
    let top = y - height - 12;
    if (top < margin) {
        top = y + 12;
    }
    left = Math.min(Math.max(left, margin), window.innerWidth - width - margin);
    top = Math.min(Math.max(top, margin), window.innerHeight - height - margin);
    box.style.left = `${left}px`;
    box.style.top = `${top}px`;
}
