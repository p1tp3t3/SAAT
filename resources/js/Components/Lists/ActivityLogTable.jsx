import DataTable, { StackedCell } from '@/Components/Lists/DataTable';
import StatusChip from '@/Components/Others/StatusChip';
import Tooltip from '@mui/material/Tooltip';
import Typography from '@mui/material/Typography';

/** A colour for each kind of entry (sign-ins stand out). */
const TONES = { auth: 'secondary', users: 'primary', imports: 'primary', activities: 'info', attendance: 'success', programs: 'info', settings: 'warning', profile: 'primary' };

/** The activity log's entries (administrators). total / limit: when only the latest are shown, the count says so. */
export default function ActivityLogTable({ list, total, limit, ...props }) {
    return (
        <DataTable
            title="Activity"
            countLabel={total > limit ? `latest ${limit} of ${total}` : undefined}
            columns={[
                {
                    key: 'when',
                    label: 'When',
                    render: (entry) => (
                        <Typography variant="body2" sx={{ whiteSpace: 'nowrap' }}>
                            {entry.when}
                        </Typography>
                    ),
                },
                {
                    key: 'user',
                    label: 'User',
                    render: (entry) =>
                        entry.user ? (
                            <StackedCell primary={entry.user.name} secondary={[entry.user.role, entry.user.email].filter(Boolean).join(' · ')} />
                        ) : (
                            <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                                Unknown account
                            </Typography>
                        ),
                },
                { key: 'category', label: 'Category', render: (entry) => <StatusChip label={entry.category_label} tone={TONES[entry.category] ?? 'primary'} /> },
                {
                    key: 'description',
                    label: 'Activity',
                    render: (entry) => <StackedCell primary={entry.description} secondary={entry.result && entry.result !== entry.description ? entry.result : null} />,
                },
                {
                    key: 'ip_address',
                    label: 'From',
                    render: (entry) => (
                        <Tooltip title={entry.device || ''}>
                            <Typography variant="body2" sx={{ color: 'text.secondary', whiteSpace: 'nowrap' }}>
                                {entry.ip_address || '—'}
                            </Typography>
                        </Tooltip>
                    ),
                },
            ]}
            rows={list}
            searchable={false}
            empty="No activity matches these filters."
            {...props}
        />
    );
}
