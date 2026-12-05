import DataTable from '@/Components/Lists/DataTable';
import StatusChip from '@/Components/Others/StatusChip';
import { UserAvatar } from '@/Components/Others/UserMenu';
import { ucfirst } from '@/utils/format';
import Box from '@mui/material/Box';
import Paper from '@mui/material/Paper';
import Stack from '@mui/material/Stack';
import Tab from '@mui/material/Tab';
import Tabs from '@mui/material/Tabs';
import Typography from '@mui/material/Typography';
import { useState } from 'react';

/**
 * The parts of a profile page, shared by a student's profile (Students/Profile, for staff) and My Profile
 * (Profile/Show): the header, the About list, the enrollment history and the tabs.
 */

/** Who it is: the photo (or `photo`, e.g. the picture you can change), the name, and one muted line. */
export function ProfileHeader({ person, photo = null, line, note = null }) {
    return (
        <Box sx={{ mb: 3, display: 'flex', gap: 2, alignItems: 'center' }}>
            {photo ?? <UserAvatar user={person} size={56} />}
            <Box sx={{ minWidth: 0 }}>
                <Typography variant="h6" component="h2" sx={{ fontWeight: 700, lineHeight: 1.3, overflowWrap: 'anywhere' }}>
                    {person.name}
                    {note}
                </Typography>
                <Typography variant="body2" sx={{ color: 'text.secondary', overflowWrap: 'anywhere' }}>
                    {line}
                </Typography>
            </Box>
        </Box>
    );
}

/** One line of the About list: the label on the left, the value on the right. */
export function AboutRow({ label, children }) {
    return (
        <Box
            sx={{
                display: 'grid',
                gridTemplateColumns: { xs: '1fr', sm: '180px 1fr' },
                gap: { xs: 0.25, sm: 2 },
                py: 1.5,
                borderBottom: 1,
                borderColor: 'divider',
                '&:last-of-type': { borderBottom: 0 },
            }}
        >
            <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                {label}
            </Typography>
            <Typography component="div" variant="body2" sx={{ overflowWrap: 'anywhere' }}>
                {children || '—'}
            </Typography>
        </Box>
    );
}

/** The About list (AboutRow children). */
export function AboutList({ children }) {
    return (
        <Paper variant="outlined" sx={{ px: { xs: 2, sm: 3 }, py: 1 }}>
            {children}
        </Paper>
    );
}

/** A student's program and year level in each semester, newest first. */
export function EnrollmentHistoryTable({ enrollments }) {
    return (
        <DataTable
            title="Enrollment History"
            searchable={false}
            paginated={false}
            numbered={false}
            rows={enrollments}
            empty="No enrollments yet."
            columns={[
                {
                    key: 'semester',
                    label: 'Semester',
                    render: (row) => (
                        <Stack direction="row" spacing={1} sx={{ alignItems: 'center' }}>
                            <span>{row.semester ?? '—'}</span>
                            {row.is_current && <StatusChip label="Current" tone="success" />}
                        </Stack>
                    ),
                },
                { key: 'program', label: 'Program', render: (row) => row.program ?? '—' },
                { key: 'year_level', label: 'Year Level', render: (row) => row.year_level ?? '—' },
                { key: 'status', label: 'Status', render: (row) => ucfirst(row.status) },
            ]}
        />
    );
}

/**
 * The profile's tabs, kept in the address (?tab=...): tabs = [{ value, label, content }]; the first is the default.
 */
export function ProfileTabs({ tabs }) {
    const values = tabs.map((tab) => tab.value);
    const [current, setCurrent] = useState(() => {
        const wanted = typeof window !== 'undefined' ? new URLSearchParams(window.location.search).get('tab') : null;
        return values.includes(wanted) ? wanted : values[0];
    });

    const change = (_, value) => {
        setCurrent(value);
        const url = new URL(window.location.href);
        if (value !== values[0]) url.searchParams.set('tab', value);
        else url.searchParams.delete('tab');
        window.history.replaceState(window.history.state, '', url);
    };

    return (
        <>
            {tabs.length > 1 && (
                <Tabs
                    value={current}
                    onChange={change}
                    aria-label="Profile"
                    sx={{ mb: 3, borderBottom: 1, borderColor: 'divider', '& .MuiTab-root': { textTransform: 'none', fontWeight: 600 } }}
                >
                    {tabs.map((tab) => (
                        <Tab key={tab.value} value={tab.value} label={tab.label} />
                    ))}
                </Tabs>
            )}
            {tabs.find((tab) => tab.value === current)?.content}
        </>
    );
}
