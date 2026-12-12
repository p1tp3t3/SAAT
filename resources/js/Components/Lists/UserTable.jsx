import RowActions from '@/Components/Buttons/RowActions';
import DataTable, { StackedCell, idNumberColumn } from '@/Components/Lists/DataTable';
import StatusChip from '@/Components/Others/StatusChip';
import { UserAvatar } from '@/Components/Others/UserMenu';
import { useNotice } from '@/Providers/NoticeProvider';
import { userService } from '@/Services/User/UserService';
import { router } from '@inertiajs/react';
import Switch from '@mui/material/Switch';
import Tooltip from '@mui/material/Tooltip';
import { useState } from 'react';
import Box from '@mui/material/Box';
import Stack from '@mui/material/Stack';

/**
 * User list (admin; the signed-in administrator is not listed). Each account has an Active toggle switch (a
 * deactivated account cannot sign in), and Delete only when no records are linked to it.
 */
export default function UserTable({ list, currentUserId, onEdit, onDelete, title, action, filter }) {
    const notify = useNotice();
    const [switching, setSwitching] = useState([]);

    /** API call; the row updates in place. */
    const toggleActive = async (user, active) => {
        setSwitching((ids) => [...ids, user.id]);
        try {
            const data = await userService.setActive(user.id, active);
            router.replaceProp('users', (rows) => rows.map((row) => (row.id === user.id ? { ...row, activate: data.activate } : row)));
            notify(data.message);
        } catch (error) {
            notify(error.message || 'The account could not be changed.', 'error');
        } finally {
            setSwitching((ids) => ids.filter((id) => id !== user.id));
        }
    };

    return (
        <DataTable
            filter={filter}
            title={title}
            action={action}
            columns={[
                idNumberColumn(),
                {
                    key: 'name',
                    label: 'User',
                    render: (user) => (
                        <Box sx={{ display: 'flex', alignItems: 'center', gap: 1.5 }}>
                            <UserAvatar user={user} size={34} />
                            <Box sx={{ minWidth: 0 }}>
                                <StackedCell primary={user.name} secondary={user.email} />
                            </Box>
                        </Box>
                    ),
                },
                {
                    key: 'roles',
                    label: 'Role',
                    render: (user) => (
                        <Stack direction="row" spacing={0.5} useFlexGap sx={{ flexWrap: 'wrap' }}>
                            {user.roles.map((role) => (
                                <StatusChip key={role.id} label={role.display_name} tone="primary" />
                            ))}
                        </Stack>
                    ),
                },
                {
                    key: 'program',
                    label: 'Program',
                    render: (user) =>
                        user.headed_programs?.length ? (
                            user.headed_programs.join(', ')
                        ) : user.program ? (
                            <StackedCell primary={user.program.abbreviation} secondary={user.year_level_label} />
                        ) : (
                            '—'
                        ),
                },
                { key: 'created_at', label: 'Joined', cellSx: { whiteSpace: 'nowrap', color: 'text.secondary' } },
                {
                    key: 'actions',
                    label: 'Actions',
                    render: (user) => (
                        <Box sx={{ display: 'inline-flex', alignItems: 'center', gap: 0.5 }}>
                            {/* the account's switch: green when active, red when deactivated */}
                            <Tooltip title={user.activate ? 'Active: click to deactivate' : 'Deactivated: click to activate'}>
                                <Switch
                                    size="small"
                                    checked={Boolean(user.activate)}
                                    disabled={switching.includes(user.id) || user.id === currentUserId}
                                    onChange={(event) => toggleActive(user, event.target.checked)}
                                    slotProps={{ input: { 'aria-label': `${user.name}'s account is ${user.activate ? 'active' : 'deactivated'}` } }}
                                    sx={{
                                        mr: 0.5,
                                        '& .MuiSwitch-switchBase.Mui-checked': { color: 'success.main' },
                                        '& .MuiSwitch-switchBase.Mui-checked + .MuiSwitch-track': { bgcolor: 'success.main', opacity: 0.5 },
                                        '& .MuiSwitch-switchBase:not(.Mui-checked)': { color: 'error.main' },
                                        '& .MuiSwitch-switchBase:not(.Mui-checked) + .MuiSwitch-track': { bgcolor: 'error.main', opacity: 0.4 },
                                    }}
                                />
                            </Tooltip>
                            <RowActions
                                actions={[
                                    // a student: their profile (it links to the account); a program head: the account; the
                                    // administrator and the activity organizer: no page (one of each)
                                    {
                                        label: 'View',
                                        icon: 'eye',
                                        href: user.roles?.some((role) => role.name === 'Participant') ? route('students.profile', user.id) : route('admin.users.show', user.id),
                                        hidden: user.has_page === false,
                                    },
                                    { label: 'Edit', icon: 'pencil', onClick: () => onEdit(user) },
                                    // only an account with nothing linked to it (attendance, activities, enrollments) can be deleted
                                    { label: 'Delete', icon: 'trash', danger: true, onClick: () => onDelete(user), hidden: user.id === currentUserId || !user.deletable },
                                ]}
                            />
                        </Box>
                    ),
                },
            ]}
            rows={list}
            searchPlaceholder="Search users..."
            empty="No users found."
        />
    );
}
