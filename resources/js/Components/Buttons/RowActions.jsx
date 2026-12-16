import AnchorMenu from '@/Components/Modals/AnchorMenu';
import Icon from '@/Components/Others/Icon';
import { Link } from '@inertiajs/react';
import Box from '@mui/material/Box';
import IconButton from '@mui/material/IconButton';
import Tooltip from '@mui/material/Tooltip';
import { alpha } from '@mui/material/styles';
import useMediaQuery from '@mui/material/useMediaQuery';

const buttonSx = (danger) => (theme) => {
    const tone = danger ? theme.palette.error : theme.palette.primary;

    return { color: 'text.secondary', '&:hover': { color: tone.main, bgcolor: alpha(tone.main, 0.1) } };
};

/** From this many actions on, they are in a menu. */
const MENU_FROM = 4;

function ActionIcon({ action }) {
    return (
        <Tooltip title={action.label}>
            {/* (a disabled button has no hover of its own for the tooltip) */}
            <span>
                <IconButton
                    size="small"
                    aria-label={action.label}
                    disabled={action.disabled}
                    {...(action.href ? { component: Link, href: action.href } : { onClick: action.onClick })}
                    sx={buttonSx(action.danger)}
                >
                    <Icon name={action.icon} className="h-[18px] w-[18px]" />
                </IconButton>
            </span>
        </Tooltip>
    );
}

/**
 * The actions of a table row, the same in every table: an icon button each, or one button that opens them in a menu
 * (AnchorMenu) when there are 4 or more, or on a phone. A single action is always its own button.
 * actions: [{ label, icon, href?, onClick?, danger?, disabled?, hidden? }]; `href` is an Inertia link.
 */
export default function RowActions({ actions }) {
    const phone = useMediaQuery((theme) => theme.breakpoints.down('sm'));
    const shown = actions.filter((action) => !action.hidden);

    if (shown.length === 0) {
        return null;
    }

    if (shown.length === 1 || (shown.length < MENU_FROM && !phone)) {
        return (
            <Box sx={{ display: 'inline-flex', alignItems: 'center', gap: 0.5, ml: '-5px' }}>
                {shown.map((action) => (
                    <ActionIcon key={action.label} action={action} />
                ))}
            </Box>
        );
    }

    return (
        <AnchorMenu
            tooltip="Actions"
            items={shown}
            trigger={
                <IconButton size="small" edge="start" aria-label="Actions" sx={buttonSx(false)}>
                    <Icon name="more" className="h-[18px] w-[18px]" />
                </IconButton>
            }
        />
    );
}
