import Icon from '@/Components/Others/Icon';
import StatusChip from '@/Components/Others/StatusChip';
import Box from '@mui/material/Box';
import Collapse from '@mui/material/Collapse';
import InputAdornment from '@mui/material/InputAdornment';
import List from '@mui/material/List';
import ListItem from '@mui/material/ListItem';
import ListItemButton from '@mui/material/ListItemButton';
import ListItemText from '@mui/material/ListItemText';
import Paper from '@mui/material/Paper';
import TablePagination from '@mui/material/TablePagination';
import TextField from '@mui/material/TextField';
import Typography from '@mui/material/Typography';
import { Fragment, useMemo, useState } from 'react';

const attended = (day) => day.status !== 'absent';

/** Each activity (all of its schedules together, as the cards count them) with its days, oldest first; the latest activity first. */
function groupByActivity(list) {
    const groups = new Map();
    list.forEach((day) => {
        const key = String(day.activity_key ?? day.activity);
        const group = groups.get(key) ?? { key, title: day.activity, days: [] };
        group.days.push(day);
        groups.set(key, group);
    });

    return [...groups.values()]
        .map((group) => ({ ...group, days: [...group.days].sort((a, b) => String(a.date_iso).localeCompare(String(b.date_iso))) }))
        .sort((a, b) => String(b.days[b.days.length - 1].date_iso).localeCompare(String(a.days[a.days.length - 1].date_iso)));
}

/** "Time In 9:01 AM · Time Out 11:13 AM · K-7QX4MB", or "No check-in" */
const details = (day) =>
    attended(day) ? [`Time In ${day.time_in ?? '—'}`, day.time_out ? `Time Out ${day.time_out}` : 'no Time Out', day.kiosk].filter(Boolean).join(' · ') : 'No check-in';

/** The activity's chip: Present (or how many late), Absent, or how many of its days were attended. */
function ActivityChip({ days }) {
    const came = days.filter(attended);
    const late = came.filter((day) => day.status === 'late').length;
    if (!came.length) {
        return <StatusChip status="absent" />;
    }
    if (came.length < days.length) {
        return <StatusChip label={`${came.length} of ${days.length} days`} tone="warning" />;
    }

    return <StatusChip label={late ? `${came.length - late} present · ${late} late` : 'Present'} tone={late ? 'warning' : 'success'} />;
}

/**
 * A student's activity days that have ended, attended or missed (the cards of their Analytics), as the Attendance
 * Log shows them: one line per activity (all of its schedules and days together, as the cards count them) that opens
 * to each day. Searchable by activity, 10 activities a page.
 */
export default function StudentDaysTable({ list, title, action, sx }) {
    const [term, setTerm] = useState('');
    const [open, setOpen] = useState(() => new Set());
    const [page, setPage] = useState(0);
    const [perPage, setPerPage] = useState(10);

    const groups = useMemo(() => groupByActivity(list), [list]);
    const query = term.trim().toLowerCase();
    const shown = query ? groups.filter((group) => group.title.toLowerCase().includes(query)) : groups;
    const lastPage = Math.max(0, Math.ceil(shown.length / perPage) - 1);
    const current = Math.min(page, lastPage);
    const visible = shown.slice(current * perPage, current * perPage + perPage);

    const toggle = (key) =>
        setOpen((now) => {
            const next = new Set(now);
            next.has(key) ? next.delete(key) : next.add(key);
            return next;
        });

    return (
        <Paper sx={{ overflow: 'hidden', ...sx }}>
            <Box
                sx={{
                    display: 'flex',
                    alignItems: 'center',
                    justifyContent: 'space-between',
                    gap: 2,
                    flexWrap: 'wrap',
                    px: { xs: 2, sm: 3 },
                    py: 2,
                    borderBottom: 1,
                    borderColor: 'divider',
                }}
            >
                <Box sx={{ display: 'flex', alignItems: 'baseline', gap: 1 }}>
                    <Typography component="h3" sx={{ fontWeight: 600, fontSize: '1rem' }}>
                        {title}
                    </Typography>
                    <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                        {shown.length} {shown.length === 1 ? 'activity' : 'activities'}
                    </Typography>
                </Box>
                <Box sx={{ display: 'flex', alignItems: 'center', gap: 1, width: { xs: '100%', sm: 'auto' } }}>
                    <TextField
                        size="small"
                        value={term}
                        onChange={(event) => {
                            setTerm(event.target.value);
                            setPage(0);
                        }}
                        placeholder="Search activities..."
                        sx={{ width: { xs: '100%', sm: 280 } }}
                        slotProps={{
                            htmlInput: { 'aria-label': 'Search activities' },
                            input: {
                                startAdornment: (
                                    <InputAdornment position="start">
                                        <Icon name="search" className="h-4 w-4" />
                                    </InputAdornment>
                                ),
                            },
                        }}
                    />
                    {action}
                </Box>
            </Box>

            {visible.length === 0 ? (
                <Typography variant="body2" sx={{ py: 5, textAlign: 'center', color: 'text.secondary' }}>
                    {query ? `No results for "${term.trim()}".` : 'No activities.'}
                </Typography>
            ) : (
                <List disablePadding>
                    {visible.map((group) => {
                        // one day: a plain line
                        if (group.days.length === 1) {
                            const day = group.days[0];
                            return (
                                <ListItem key={group.key} divider sx={{ px: { xs: 2, sm: 3 }, py: 1.25, gap: 2 }} secondaryAction={<StatusChip status={day.status} />}>
                                    <ListItemText
                                        primary={group.title}
                                        secondary={[day.activity_number, day.date, details(day)].filter(Boolean).join(' · ')}
                                        slotProps={{ primary: { sx: { fontWeight: 600 } } }}
                                        sx={{ pr: 12 }}
                                    />
                                </ListItem>
                            );
                        }

                        // several days: one line that opens to each day
                        const expanded = open.has(group.key);
                        const first = group.days[0];
                        const last = group.days[group.days.length - 1];

                        return (
                            <Fragment key={group.key}>
                                <ListItemButton divider onClick={() => toggle(group.key)} aria-expanded={expanded} sx={{ px: { xs: 2, sm: 3 }, py: 1.25, gap: 2 }}>
                                    <ListItemText
                                        primary={group.title}
                                        secondary={`${group.days.length} days · ${first.date === last.date ? first.date : `${first.date} – ${last.date}`}`}
                                        slotProps={{ primary: { sx: { fontWeight: 600 } } }}
                                    />
                                    <ActivityChip days={group.days} />
                                    <Box
                                        component="span"
                                        sx={{ display: 'flex', color: 'text.secondary', transition: 'transform 0.2s', transform: expanded ? 'rotate(180deg)' : 'none' }}
                                    >
                                        <Icon name="chevronDown" className="h-5 w-5" />
                                    </Box>
                                </ListItemButton>
                                <Collapse in={expanded} unmountOnExit>
                                    <List disablePadding sx={{ bgcolor: 'action.hover' }}>
                                        {group.days.map((day) => (
                                            <ListItem
                                                key={day.id}
                                                divider
                                                sx={{ pl: { xs: 4, sm: 6 }, pr: { xs: 2, sm: 3 }, py: 1 }}
                                                secondaryAction={<StatusChip status={day.status} />}
                                            >
                                                <ListItemText
                                                    primary={[day.day, day.date].filter(Boolean).join(' · ')}
                                                    secondary={[day.activity_number, details(day)].filter(Boolean).join(' · ')}
                                                    slotProps={{ primary: { sx: { fontSize: '0.875rem', fontWeight: 500 } } }}
                                                    sx={{ pr: 12 }}
                                                />
                                            </ListItem>
                                        ))}
                                    </List>
                                </Collapse>
                            </Fragment>
                        );
                    })}
                </List>
            )}

            {shown.length > perPage || perPage !== 10 ? (
                <TablePagination
                    component="div"
                    count={shown.length}
                    page={current}
                    onPageChange={(_, value) => setPage(value)}
                    rowsPerPage={perPage}
                    onRowsPerPageChange={(event) => {
                        setPerPage(Number(event.target.value));
                        setPage(0);
                    }}
                    rowsPerPageOptions={[10, 25, 50]}
                />
            ) : null}
        </Paper>
    );
}
