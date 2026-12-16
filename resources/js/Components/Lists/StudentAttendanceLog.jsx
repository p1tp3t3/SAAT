import CheckInLocationModal from '@/Components/Modals/CheckInLocationModal';
import Icon from '@/Components/Others/Icon';
import StatusChip from '@/Components/Others/StatusChip';
import Box from '@mui/material/Box';
import Collapse from '@mui/material/Collapse';
import IconButton from '@mui/material/IconButton';
import InputAdornment from '@mui/material/InputAdornment';
import List from '@mui/material/List';
import ListItem from '@mui/material/ListItem';
import ListItemButton from '@mui/material/ListItemButton';
import ListItemText from '@mui/material/ListItemText';
import Paper from '@mui/material/Paper';
import TablePagination from '@mui/material/TablePagination';
import TextField from '@mui/material/TextField';
import Tooltip from '@mui/material/Tooltip';
import Typography from '@mui/material/Typography';
import { Link } from '@inertiajs/react';
import { Fragment, useMemo, useState } from 'react';

/** The records of one activity, oldest day first: [{ key, title, records }], newest activity first. */
function groupByActivity(list) {
    const groups = new Map();
    list.forEach((record) => {
        const key = String(record.activity_id ?? record.activity_title);
        const group = groups.get(key) ?? { key, title: [record.activity_title, record.schedule_title].filter(Boolean).join(' · '), records: [] };
        group.records.push(record);
        groups.set(key, group);
    });

    return [...groups.values()]
        .map((group) => ({ ...group, records: [...group.records].sort((a, b) => a.sort_value - b.sort_value) }))
        .sort((a, b) => String(b.records[b.records.length - 1].date_value).localeCompare(String(a.records[a.records.length - 1].date_value)));
}

/** "K-7QX4MB", or "In: K-7QX4MB / Out: K-M3RT9A"; null when it was not taken at a kiosk. */
const kioskOf = ({ kiosk, kiosk_out: out, time_out: timeOut }) =>
    kiosk && (kiosk === out || timeOut === '—') ? kiosk : [kiosk && `In: ${kiosk}`, out && `Out: ${out}`].filter(Boolean).join(' / ') || null;

/** "9:01 AM – 11:13 AM · K-7QX4MB · 8.5 m from the venue" */
const details = (record) =>
    [`${record.time_in} – ${record.time_out === '—' ? 'no Time Out' : record.time_out}`, kioskOf(record), record.distance !== '—' ? `${record.distance} from the venue` : null]
        .filter(Boolean)
        .join(' · ');

/** Opens the activity (activityHref(record)). */
function ActivityLink({ record, activityHref }) {
    return (
        <Tooltip title="View activity">
            <IconButton size="small" component={Link} href={activityHref(record)} onClick={(event) => event.stopPropagation()} aria-label={`View ${record.activity_title}`}>
                <Icon name="eye" className="h-4 w-4" />
            </IconButton>
        </Tooltip>
    );
}

/** On the right of a check-in: its status, and the map of where it was made (when the phone gave a location). */
function RecordActions({ record, onLocate, activityHref }) {
    const located = record.latitude !== null && record.latitude !== undefined;

    return (
        <Box sx={{ display: 'flex', alignItems: 'center', gap: 1 }}>
            {record.status ? <StatusChip status={record.status} /> : null}
            {activityHref && <ActivityLink record={record} activityHref={activityHref} />}
            {located && (
                <Tooltip title="View check-in location">
                    <IconButton size="small" onClick={() => onLocate(record)} aria-label={`View where ${record.activity_title} was checked in on ${record.date}`}>
                        <Icon name="location" className="h-4 w-4" />
                    </IconButton>
                </Tooltip>
            )}
        </Box>
    );
}

/**
 * A student's attendance log (their check-ins) as a list, one line per activity: an activity attended on several
 * days is one line (how many days, from the first to the last) that opens to each day. Each check-in can be seen on
 * a map (where the phone placed the student, and that day's check-in area). Searchable by activity, 10 activities a
 * page.
 */
export default function StudentAttendanceLog({ list, title = 'Attendance Log', studentName = '', activityHref = null, emptyText = 'No check-ins yet.' }) {
    // the check-in shown on the map
    const [located, setLocated] = useState(null);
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
        <Paper sx={{ overflow: 'hidden' }}>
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
                        {/* an activity held several times counts once; each time it was held is a schedule */}
                        {(() => {
                            const activities = new Set(shown.map((group) => group.records[0].activity_title)).size;
                            const label = `${activities} ${activities === 1 ? 'activity' : 'activities'}`;
                            return activities === shown.length ? label : `${label} · ${shown.length} schedules`;
                        })()}
                    </Typography>
                </Box>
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
            </Box>

            {visible.length === 0 ? (
                <Typography variant="body2" sx={{ py: 5, textAlign: 'center', color: 'text.secondary' }}>
                    {query ? `No results for "${term.trim()}".` : emptyText}
                </Typography>
            ) : (
                <List disablePadding>
                    {visible.map((group) => {
                        // one day: a plain line
                        if (group.records.length === 1) {
                            const record = group.records[0];
                            return (
                                <ListItem
                                    key={group.key}
                                    divider
                                    sx={{ px: { xs: 2, sm: 3 }, py: 1.25, gap: 2 }}
                                    secondaryAction={<RecordActions record={record} onLocate={setLocated} activityHref={activityHref} />}
                                >
                                    <ListItemText
                                        primary={group.title}
                                        secondary={[record.location, record.date, details(record)].filter(Boolean).join(' · ')}
                                        slotProps={{ primary: { sx: { fontWeight: 600 } } }}
                                        sx={{ pr: 16 }}
                                    />
                                </ListItem>
                            );
                        }

                        // several days: one line that opens to each day
                        const expanded = open.has(group.key);
                        const first = group.records[0];
                        const last = group.records[group.records.length - 1];
                        const late = group.records.filter((record) => String(record.status).toLowerCase() === 'late').length;

                        return (
                            <Fragment key={group.key}>
                                <ListItemButton divider onClick={() => toggle(group.key)} aria-expanded={expanded} sx={{ px: { xs: 2, sm: 3 }, py: 1.25, gap: 2 }}>
                                    <ListItemText
                                        primary={group.title}
                                        secondary={
                                            first.date === last.date
                                                ? `${group.records.length} time slots · ${first.date}`
                                                : `${new Set(group.records.map((record) => record.date_value)).size} days · ${first.date} – ${last.date}`
                                        }
                                        slotProps={{ primary: { sx: { fontWeight: 600 } } }}
                                    />
                                    <StatusChip label={late ? `${group.records.length - late} present · ${late} late` : 'Present'} tone={late ? 'warning' : 'success'} />
                                    {activityHref && <ActivityLink record={first} activityHref={activityHref} />}
                                    <Box
                                        component="span"
                                        sx={{ display: 'flex', color: 'text.secondary', transition: 'transform 0.2s', transform: expanded ? 'rotate(180deg)' : 'none' }}
                                    >
                                        <Icon name="chevronDown" className="h-5 w-5" />
                                    </Box>
                                </ListItemButton>
                                <Collapse in={expanded} unmountOnExit>
                                    <List disablePadding sx={{ bgcolor: 'action.hover' }}>
                                        {group.records.map((record, index) => (
                                            <ListItem
                                                key={record.id}
                                                divider
                                                sx={{ pl: { xs: 4, sm: 6 }, pr: { xs: 2, sm: 3 }, py: 1 }}
                                                secondaryAction={<RecordActions record={record} onLocate={setLocated} activityHref={activityHref} />}
                                            >
                                                <ListItemText
                                                    primary={`${record.day_label ?? `Day ${index + 1}`} · ${record.date}`}
                                                    secondary={[record.location, details(record)].filter(Boolean).join(' · ')}
                                                    slotProps={{ primary: { sx: { fontSize: '0.875rem', fontWeight: 500 } } }}
                                                    sx={{ pr: 16 }}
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

            <CheckInLocationModal
                record={located ? { ...located, name: studentName || 'The student', check_in_time: located.check_in_full } : null}
                day={located?.venue ?? null}
                onClose={() => setLocated(null)}
            />
        </Paper>
    );
}
