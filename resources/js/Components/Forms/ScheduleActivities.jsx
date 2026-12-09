import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import Stack from '@mui/material/Stack';
import Typography from '@mui/material/Typography';
import { useState } from 'react';
import { targetLabel } from '@/utils/format';
import { shortTime } from '@/utils/schedule';

const asDate = (date) => new Date(`${date}T00:00:00`);

/** "8:00 AM – 5:00 PM" */
const timesOf = (entry) => `${shortTime(entry.start.slice(11, 16))} – ${shortTime(entry.end.slice(11, 16))}`;

/** One line for screen readers: "Christmas Program, Batch 1, 8:00 AM – 5:00 PM, All Programs". */
export const activityText = (entry) => `${entry.title}, ${entry.schedule_title}, ${timesOf(entry)}, ${targetLabel(entry)}${entry.status === 'cancelled' ? ', cancelled' : ''}`;

/** Each activity once, with its days and each day's time slots: [{ id, title, schedule, days: [{ date, slots: [entry] }] }], the first to start first. */
function byActivity(entries) {
    const activities = new Map();
    [...entries]
        .sort((one, two) => one.start.localeCompare(two.start))
        .forEach((entry) => {
            if (!activities.has(entry.id)) activities.set(entry.id, { id: entry.id, title: entry.title, schedule: entry.schedule_title, days: [] });
            const { days } = activities.get(entry.id);
            const day = days.find((item) => item.date === entry.date);
            if (day) day.slots.push(entry);
            else days.push({ date: entry.date, slots: [entry] });
        });
    return [...activities.values()];
}

/** "8:00 AM – 12:00 PM · BSIT" */
const slotText = (entry) => `${timesOf(entry)} · ${targetLabel(entry)}${entry.status === 'cancelled' ? ' (cancelled)' : ''}`;

/** The activities of a calendar date, in its tooltip. note: what is still open that day, when it is taken. */
export function ActivityTooltip({ entries, note }) {
    return (
        <Stack spacing={1} sx={{ p: 0.5 }}>
            {byActivity(entries).map((activity) => (
                <Box key={activity.id}>
                    <Box sx={{ fontWeight: 700 }}>
                        {activity.title} · {activity.schedule}
                    </Box>
                    {activity.days
                        .flatMap((day) => day.slots)
                        .map((entry, index) => (
                            <Box key={index}>{slotText(entry)}</Box>
                        ))}
                </Box>
            ))}
            {note && <Box sx={{ borderTop: 1, borderColor: 'divider', pt: 1 }}>{note}</Box>}
        </Stack>
    );
}

/**
 * Other activities, each once, with the times and participants of its days (a box with a title).
 *
 * entries: [{ id, title, schedule_title, date, start, end, status, program_scope, programs, year_levels }]; limit: how many activities are
 * listed until "Show all"; clashes: the dates taken for the chosen participants (audienceClashes; in red);
 * showDates: false when they are all on one date, already said above.
 */
export default function ScheduleActivities({ id, title, entries, limit, clashes, showDates = true }) {
    const [all, setAll] = useState(false);
    const activities = byActivity(entries);
    const listed = all ? activities : activities.slice(0, limit);

    return (
        <Box id={id} sx={{ border: 1, borderColor: 'divider', borderRadius: '5px', px: 2, py: 1.5 }}>
            <Typography sx={{ fontWeight: 600, fontSize: '0.95rem' }}>{title}</Typography>
            {activities.length ? (
                <Box component="ul" sx={{ listStyle: 'none', m: 0, p: 0 }}>
                    {listed.map((activity) => (
                        <Box component="li" key={activity.id} sx={{ py: 1.25, '& + &': { borderTop: 1, borderColor: 'divider' } }}>
                            <Typography sx={{ fontWeight: 600, fontSize: '0.9rem', overflowWrap: 'anywhere' }}>
                                {activity.title}
                                <Box component="span" sx={{ fontWeight: 500, color: 'text.secondary' }}>
                                    {' · '}
                                    {activity.schedule}
                                </Box>
                            </Typography>
                            {activity.days.map((day) => (
                                <Box key={day.date} sx={{ display: 'flex', gap: 1.5, mt: 0.5 }}>
                                    {showDates && (
                                        <Typography
                                            variant="body2"
                                            sx={{
                                                width: 56,
                                                flexShrink: 0,
                                                fontWeight: 600,
                                                color: clashes[day.date]?.titles.includes(activity.title) ? 'error.main' : 'text.primary',
                                            }}
                                        >
                                            {asDate(day.date).toLocaleDateString(undefined, { weekday: 'short' })} {asDate(day.date).getDate()}
                                        </Typography>
                                    )}
                                    <Box sx={{ minWidth: 0 }}>
                                        {day.slots.map((entry, index) => (
                                            <Typography key={index} variant="body2" sx={{ color: 'text.secondary' }}>
                                                {slotText(entry)}
                                            </Typography>
                                        ))}
                                    </Box>
                                </Box>
                            ))}
                        </Box>
                    ))}
                </Box>
            ) : (
                <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                    None.
                </Typography>
            )}
            {listed.length < activities.length && (
                <Button size="small" onClick={() => setAll(true)}>
                    Show all {activities.length}
                </Button>
            )}
        </Box>
    );
}
