import ActivityLogTable from '@/Components/Lists/ActivityLogTable';
import StatCard from '@/Components/Cards/StatCard';
import PageHeader from '@/Components/Others/PageHeader';
import PageMeta from '@/Components/Others/PageMeta';
import { router } from '@inertiajs/react';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import MenuItem from '@mui/material/MenuItem';
import Paper from '@mui/material/Paper';
import TextField from '@mui/material/TextField';
import { useState } from 'react';

/**
 * The users' activity log (administrators): what everyone did and when, newest first, with filters.
 */
export default function Index({ entries, total, limit, filters, categories, today }) {
    const [values, setValues] = useState({
        search: filters.search ?? '',
        category: filters.category ?? '',
        date_from: filters.date_from ?? '',
        date_to: filters.date_to ?? '',
    });
    const set = (name) => (event) => setValues((current) => ({ ...current, [name]: event.target.value }));
    const filled = Object.fromEntries(Object.entries(values).filter(([, value]) => value !== ''));

    const apply = (event) => {
        event?.preventDefault();
        router.get(route('admin.activity-logs.index'), filled, { preserveScroll: true });
    };
    const reset = () => router.get(route('admin.activity-logs.index'));

    return (
        <>
            <PageMeta title="Activity Logs" />
            <PageHeader title="Activity Logs" subtitle="What every user did in the system, and when" />

            <Box sx={{ display: 'grid', gap: 2, gridTemplateColumns: { xs: 'repeat(3, minmax(0, 1fr))' }, mb: 3 }}>
                <StatCard label="Changes today" value={today.changes} icon="pencil" description="Records people created, changed or deleted today" />
                <StatCard label="Sign-ins today" value={today.sign_ins} icon="user" description="Successful sign-ins today" />
                <StatCard label="Failed sign-ins today" value={today.failed_sign_ins} icon="warning" description="Wrong passwords and refused (deactivated) accounts today" />
            </Box>

            {/* filters: what kind, when, and who or what */}
            <Paper component="form" onSubmit={apply} sx={{ p: 2, mb: 3, display: 'flex', gap: 1.5, flexWrap: 'wrap', alignItems: 'center' }}>
                <TextField
                    select
                    size="small"
                    label="Category"
                    value={values.category}
                    onChange={set('category')}
                    sx={{ minWidth: 170 }}
                    slotProps={{ inputLabel: { shrink: true }, select: { displayEmpty: true } }}
                >
                    <MenuItem value="">All categories</MenuItem>
                    {categories.map((category) => (
                        <MenuItem key={category.value} value={category.value}>
                            {category.label}
                        </MenuItem>
                    ))}
                </TextField>
                <TextField size="small" type="date" label="From" value={values.date_from} onChange={set('date_from')} slotProps={{ inputLabel: { shrink: true } }} />
                <TextField size="small" type="date" label="To" value={values.date_to} onChange={set('date_to')} slotProps={{ inputLabel: { shrink: true } }} />
                <TextField size="small" label="Search" placeholder="Name, email, activity or IP" value={values.search} onChange={set('search')} sx={{ flex: 1, minWidth: 220 }} />
                <Button type="submit" variant="contained">
                    Apply
                </Button>
                <Button onClick={reset} disabled={!Object.keys(filters).length}>
                    Reset
                </Button>
            </Paper>

            <ActivityLogTable list={entries} total={total} limit={limit} />
        </>
    );
}
