import Box from '@mui/material/Box';
import ButtonBase from '@mui/material/ButtonBase';
import Tooltip from '@mui/material/Tooltip';
import Typography from '@mui/material/Typography';

/** The colours of the staff roles (the same as App\Models\User::ROLE_COLORS and PROGRAM_HEAD_COLORS). */
export const ROLE_COLORS = { Administrator: '#2563eb', 'Activity Organizer': '#dc2626' };
export const PROGRAM_HEAD_COLORS = ['#7c3aed', '#16a34a', '#ea580c', '#0891b2', '#db2777', '#ca8a04', '#4f46e5', '#0d9488', '#9333ea', '#65a30d'];

const SWATCHES = [ROLE_COLORS.Administrator, ROLE_COLORS['Activity Organizer'], ...PROGRAM_HEAD_COLORS];

/**
 * A colour choice: swatches, plus any colour from the picker. value: '#rrggbb' or '' (empty: `emptyLabel`,
 * e.g. the role's colour, chosen by the server).
 */
export default function ColorField({ id, label, value, onChange, error, helperText, emptyLabel = 'Default' }) {
    const current = (value || '').toLowerCase();

    const swatch = (color, title, selected, onClick, content = null) => (
        <Tooltip key={title} title={title}>
            <ButtonBase
                onClick={onClick}
                aria-label={title}
                aria-pressed={selected}
                sx={{
                    width: 32,
                    height: 32,
                    borderRadius: '50%',
                    bgcolor: color,
                    border: color ? 0 : 1,
                    borderColor: 'divider',
                    color: 'text.secondary',
                    fontSize: '0.625rem',
                    fontWeight: 700,
                    boxShadow: selected ? (theme) => `0 0 0 2px ${theme.palette.background.paper}, 0 0 0 4px ${color || theme.palette.text.primary}` : 'none',
                    transition: 'box-shadow 0.15s',
                    '&.Mui-focusVisible': { outline: '2px solid', outlineColor: 'primary.main', outlineOffset: 3 },
                }}
            >
                {content}
            </ButtonBase>
        </Tooltip>
    );

    return (
        <Box>
            <Typography component="label" htmlFor={id} variant="body2" sx={{ display: 'block', fontWeight: 600, mb: 1, color: error ? 'error.main' : 'text.primary' }}>
                {label}
            </Typography>
            <Box role="group" aria-label={label} sx={{ display: 'flex', flexWrap: 'wrap', alignItems: 'center', gap: 1.25 }}>
                {swatch('', emptyLabel, current === '', () => onChange(''), 'AUTO')}
                {SWATCHES.map((color) => swatch(color, color, current === color, () => onChange(color)))}
                {/* any other colour */}
                <Tooltip title="Pick another colour">
                    <Box
                        component="input"
                        id={id}
                        type="color"
                        value={current || '#64748b'}
                        onChange={(event) => onChange(event.target.value.toLowerCase())}
                        aria-label="Pick another colour"
                        sx={{
                            width: 36,
                            height: 36,
                            p: 0,
                            border: 1,
                            borderColor: current && !SWATCHES.includes(current) ? 'text.primary' : 'divider',
                            borderRadius: '8px',
                            bgcolor: 'transparent',
                            cursor: 'pointer',
                        }}
                    />
                </Tooltip>
            </Box>
            {(error || helperText) && (
                <Typography variant="caption" sx={{ display: 'block', mt: 0.75, color: error ? 'error.main' : 'text.secondary' }}>
                    {error || helperText}
                </Typography>
            )}
        </Box>
    );
}
