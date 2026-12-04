import { Link } from '@inertiajs/react';
import Tab from '@mui/material/Tab';
import Tabs from '@mui/material/Tabs';

const reports = [
    ['admin.reports.summary', 'Summary'],
    ['admin.reports.attendance', 'Attendance'],
    ['admin.reports.activities', 'Activities'],
    ['admin.reports.participation', 'Participation'],
];

/** The one navigation between the report pages. */
export default function ReportTabs() {
    const current = reports.find(([name]) => route().current(name))?.[0] ?? false;

    return (
        <Tabs
            value={current}
            aria-label="Reports"
            variant="scrollable"
            allowScrollButtonsMobile
            sx={{ mb: 3, minHeight: 40, borderBottom: 1, borderColor: 'divider', '& .MuiTab-root': { minHeight: 40, textTransform: 'none', fontWeight: 600, px: 2 } }}
        >
            {reports.map(([name, label]) => (
                <Tab key={name} value={name} label={label} component={Link} href={route(name)} />
            ))}
        </Tabs>
    );
}
