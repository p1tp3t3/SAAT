import { Link, router } from '@inertiajs/react';
import Menu from '@mui/material/Menu';
import MenuItem from '@mui/material/MenuItem';
import { cloneElement, createContext, useContext, useState } from 'react';

const DropdownContext = createContext(null);

/**
 * Menu that opens from a trigger:
 *   <Dropdown>
 *     <Dropdown.Trigger><button>Name</button></Dropdown.Trigger>
 *     <Dropdown.Content><Dropdown.Link href="...">Profile</Dropdown.Link></Dropdown.Content>
 *   </Dropdown>
 */
function Dropdown({ children }) {
    const [anchor, setAnchor] = useState(null);

    return <DropdownContext.Provider value={{ anchor, setAnchor }}>{children}</DropdownContext.Provider>;
}

function Trigger({ children }) {
    const { setAnchor } = useContext(DropdownContext);

    return cloneElement(children, { onClick: (event) => setAnchor(event.currentTarget), 'aria-haspopup': 'menu' });
}

function Content({ align = 'right', children }) {
    const { anchor, setAnchor } = useContext(DropdownContext);
    const horizontal = align === 'left' ? 'left' : 'right';

    return (
        <Menu
            anchorEl={anchor}
            open={Boolean(anchor)}
            onClose={() => setAnchor(null)}
            onClick={() => setAnchor(null)}
            anchorOrigin={{ vertical: 'bottom', horizontal }}
            transformOrigin={{ vertical: 'top', horizontal }}
            slotProps={{ paper: { sx: { minWidth: 192, mt: 1 } } }}
        >
            {children}
        </Menu>
    );
}

function DropdownLink({ href, method, children, ...props }) {
    // POST links (Log Out) are plain menu buttons that send the request.
    const isLink = !method || method === 'get';
    const target = isLink ? { component: Link, href } : { onClick: () => router.visit(href, { method }) };

    return (
        <MenuItem {...target} sx={{ fontSize: '0.875rem', width: '100%' }} {...props}>
            {children}
        </MenuItem>
    );
}

Dropdown.Trigger = Trigger;
Dropdown.Content = Content;
Dropdown.Link = DropdownLink;

export default Dropdown;
