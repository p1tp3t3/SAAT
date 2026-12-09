import Icon from '@/Components/Others/Icon';
import { Link } from '@inertiajs/react';
import ListItemIcon from '@mui/material/ListItemIcon';
import ListItemText from '@mui/material/ListItemText';
import Menu from '@mui/material/Menu';
import MenuItem from '@mui/material/MenuItem';
import Tooltip from '@mui/material/Tooltip';
import { cloneElement, useState } from 'react';

/**
 * A small menu that opens next to the button it belongs to:
 *
 *   <AnchorMenu
 *       trigger={<Button>Options</Button>}
 *       items={[
 *           { label: 'View', icon: 'eye', href: route('...') },
 *           { label: 'Delete', icon: 'trash', danger: true, onClick: remove },
 *       ]}
 *   />
 *
 * trigger: the button. items: [{ label, secondary?, key?, icon?, href?, onClick?, danger?, disabled?, hidden? }]; `href` is an
 * Inertia link; `secondary` a second line; `key` when labels may repeat.
 * align: the side of the button it lines up with (right | left). tooltip: the button's, when it only has an icon.
 */
export default function AnchorMenu({ trigger, items, align = 'right', tooltip = '' }) {
    const [anchor, setAnchor] = useState(null);
    const open = Boolean(anchor);
    const close = () => setAnchor(null);

    return (
        <>
            <Tooltip title={tooltip}>{cloneElement(trigger, { onClick: (event) => setAnchor(event.currentTarget), 'aria-haspopup': 'menu', 'aria-expanded': open })}</Tooltip>
            <Menu
                anchorEl={anchor}
                open={open}
                onClose={close}
                anchorOrigin={{ vertical: 'bottom', horizontal: align }}
                transformOrigin={{ vertical: 'top', horizontal: align }}
                slotProps={{ paper: { sx: { minWidth: 170 } } }}
            >
                {items
                    .filter((item) => !item.hidden)
                    .map((item) => (
                        <MenuItem
                            key={item.key ?? item.label}
                            disabled={item.disabled}
                            {...(item.href ? { component: Link, href: item.href } : {})}
                            onClick={() => {
                                close();
                                item.onClick?.();
                            }}
                            sx={item.danger ? { color: 'error.main' } : undefined}
                        >
                            {item.icon && (
                                <ListItemIcon sx={{ color: item.danger ? 'error.main' : 'text.secondary' }}>
                                    <Icon name={item.icon} className="h-[18px] w-[18px]" />
                                </ListItemIcon>
                            )}
                            <ListItemText primary={item.label} secondary={item.secondary} />
                        </MenuItem>
                    ))}
            </Menu>
        </>
    );
}
