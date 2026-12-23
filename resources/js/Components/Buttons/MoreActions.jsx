import ActionButton from '@/Components/Buttons/ActionButton';
import Icon from '@/Components/Others/Icon';
import { Link } from '@inertiajs/react';
import Divider from '@mui/material/Divider';
import ListItemIcon from '@mui/material/ListItemIcon';
import ListItemText from '@mui/material/ListItemText';
import Menu from '@mui/material/Menu';
import MenuItem from '@mui/material/MenuItem';
import { Fragment, useState } from 'react';

/**
 * "More": a title bar's less used actions in a menu under the button, so the bar keeps the main ones. items: [{ label, icon,
 * onClick | href, danger (red, after a line: delete, archive), disabled, hint }]; the ones that are false / null are left out.
 * Nothing is drawn when no item is left.
 */
export default function MoreActions({ items, label = 'More' }) {
    const [anchor, setAnchor] = useState(null);
    const shown = items.filter(Boolean);

    if (!shown.length) {
        return null;
    }

    const close = () => setAnchor(null);

    return (
        <>
            <ActionButton
                icon={<Icon name="more" className="h-4 w-4" />}
                endIcon={<Icon name="chevronDown" className="h-4 w-4" />}
                aria-haspopup="menu"
                aria-expanded={Boolean(anchor)}
                onClick={(event) => setAnchor(event.currentTarget)}
            >
                {label}
            </ActionButton>
            <Menu
                anchorEl={anchor}
                open={Boolean(anchor)}
                onClose={close}
                anchorOrigin={{ vertical: 'bottom', horizontal: 'right' }}
                transformOrigin={{ vertical: 'top', horizontal: 'right' }}
                slotProps={{ paper: { sx: { mt: 0.75, minWidth: 220 } } }}
            >
                {shown.map((item, index) => (
                    <Fragment key={item.label}>
                        {/* the destructive ones last, after a line */}
                        {item.danger && index > 0 && !shown[index - 1].danger && <Divider />}
                        <MenuItem
                            {...(item.href ? { component: Link, href: item.href } : {})}
                            disabled={item.disabled}
                            title={item.hint}
                            onClick={() => {
                                close();
                                item.onClick?.();
                            }}
                            sx={item.danger ? { color: 'error.main' } : undefined}
                        >
                            {item.icon && (
                                <ListItemIcon sx={{ color: 'inherit' }}>
                                    <Icon name={item.icon} className="h-4 w-4" />
                                </ListItemIcon>
                            )}
                            <ListItemText>{item.label}</ListItemText>
                        </MenuItem>
                    </Fragment>
                ))}
            </Menu>
        </>
    );
}
