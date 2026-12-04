import RowActions from '@/Components/Buttons/RowActions';
import DataTable, { StackedCell } from '@/Components/Lists/DataTable';
import StatusChip from '@/Components/Others/StatusChip';

/** Participants' signed-in devices (session management). onSignOut(row) signs a participant out everywhere. */
export default function SessionTable({ list, onSignOut }) {
    return (
        <DataTable
            columns={[
                {
                    key: 'user',
                    label: 'Participant',
                    render: (row) => <StackedCell primary={row.user.name} secondary={[row.user.program, row.user.email].filter(Boolean).join(' · ')} />,
                },
                { key: 'device', label: 'Device', render: (row) => <StackedCell primary={row.device} secondary={row.ip_address} /> },
                { key: 'last_active', label: 'Last active' },
                // the session ends when unused this long (session lifetime): then they can sign in on another device
                { key: 'expires_at', label: 'Expires', render: (row) => <StackedCell primary={row.expires_at} secondary={row.expires_in} /> },
                {
                    key: 'asked',
                    label: 'Status',
                    render: (row) => (row.asked ? <StatusChip label="Asked to sign out" tone="warning" /> : <StatusChip label="Signed in" tone="success" />),
                },
                {
                    key: 'actions',
                    label: 'Actions',
                    align: 'right',
                    render: (row) => <RowActions actions={[{ label: 'Sign out', icon: 'logout', onClick: () => onSignOut(row) }]} />,
                },
            ]}
            rows={list}
            searchPlaceholder="Search participants..."
            empty="No participant is signed in."
        />
    );
}
