import Icon from '@/Components/Others/Icon';
import { Link } from '@inertiajs/react';
import IconButton from '@mui/material/IconButton';
import Stack from '@mui/material/Stack';
import Tooltip from '@mui/material/Tooltip';
import { alpha } from '@mui/material/styles';

/**
 * Compact icon buttons for a table row, each with a tooltip.
 * actions: [{ label, icon, href?, onClick?, danger?, hidden? }]; `href` is an Inertia link.
 */
export default function RowActions({ actions }) {
    return (
        <Stack direction="row" spacing={0.5} sx={{ justifyContent: 'flex-end' }}>
            {actions
                .filter((action) => !action.hidden)
                .map((action) => (
                    <Tooltip key={action.label} title={action.label}>
                        <IconButton
                            size="small"
                            aria-label={action.label}
                            {...(action.href ? { component: Link, href: action.href } : { onClick: action.onClick })}
                            sx={(theme) => {
                                const tone = action.danger ? theme.palette.error : theme.palette.primary;
                                return {
                                    color: 'text.secondary',
                                    '&:hover': { color: tone.main, bgcolor: alpha(tone.main, 0.1) },
                                };
                            }}
                        >
                            <Icon name={action.icon} className="h-[18px] w-[18px]" />
                        </IconButton>
                    </Tooltip>
                ))}
        </Stack>
    );
}
