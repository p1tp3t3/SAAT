import AnchorMenu from '@/Components/Modals/AnchorMenu';
import Icon from '@/Components/Others/Icon';
import { Link } from '@inertiajs/react';
import IconButton from '@mui/material/IconButton';
import Tooltip from '@mui/material/Tooltip';
import { alpha } from '@mui/material/styles';

const buttonSx = (danger) => (theme) => {
    const tone = danger ? theme.palette.error : theme.palette.primary;

    return { color: 'text.secondary', '&:hover': { color: tone.main, bgcolor: alpha(tone.main, 0.1) } };
};

/**
 * The actions of a table row: a button that opens them in a menu (AnchorMenu); a single action is its own icon button.
 * actions: [{ label, icon, href?, onClick?, danger?, hidden? }]; `href` is an Inertia link.
 */
export default function RowActions({ actions }) {
    const shown = actions.filter((action) => !action.hidden);

    if (shown.length === 0) {
        return null;
    }

    if (shown.length === 1) {
        const [action] = shown;

        return (
            <Tooltip title={action.label}>
                <IconButton
                    size="small"
                    edge="start"
                    aria-label={action.label}
                    {...(action.href ? { component: Link, href: action.href } : { onClick: action.onClick })}
                    sx={buttonSx(action.danger)}
                >
                    <Icon name={action.icon} className="h-[18px] w-[18px]" />
                </IconButton>
            </Tooltip>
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
