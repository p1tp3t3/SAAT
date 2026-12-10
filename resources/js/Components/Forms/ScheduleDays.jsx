import { useFormBusy } from '@/Components/Forms/FormBusy';
import TextInput from '@/Components/Inputs/TextInput';
import Icon from '@/Components/Others/Icon';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import ButtonBase from '@mui/material/ButtonBase';
import Collapse from '@mui/material/Collapse';
import FormControl from '@mui/material/FormControl';
import FormControlLabel from '@mui/material/FormControlLabel';
import FormLabel from '@mui/material/FormLabel';
import IconButton from '@mui/material/IconButton';
import InputAdornment from '@mui/material/InputAdornment';
import Paper from '@mui/material/Paper';
import Radio from '@mui/material/Radio';
import RadioGroup from '@mui/material/RadioGroup';
import Stack from '@mui/material/Stack';
import Tooltip from '@mui/material/Tooltip';
import Typography from '@mui/material/Typography';
import { useEffect, useState } from 'react';
import { MAX_SESSIONS, REGISTRATION_MINUTES, datesOf, sessionName, shortTime, slotOf } from '@/utils/schedule';

/** More dates than this: the list can be searched, and shows this many until "Show all". */
const LISTED = 10;

const asDate = (date) => new Date(`${date}T00:00:00`);

/** "Mon, Dec 07" */
const dayName = (date) => asDate(date).toLocaleDateString(undefined, { weekday: 'short', month: 'short', day: '2-digit' });

/** What a date is found by: "Mon, Dec 07", "Monday, December 7, 2026", "2026-12-07", "12/07/2026". */
const searchText = (date) =>
    [dayName(date), asDate(date).toLocaleDateString(undefined, { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' }), date, asDate(date).toLocaleDateString()]
        .join(' ')
        .toLowerCase();

const endsTooEarly = (slot) => Boolean(slot.startTime && slot.endTime && slot.endTime <= slot.startTime);

/** "8:00 AM – 12:00 PM", or what is missing */
const timeText = (slot) => (slot.startTime && slot.endTime ? `${shortTime(slot.startTime)} – ${shortTime(slot.endTime)}` : 'Set the time');

/** One time slot: its start and end, when registration opens, and who it is for (participants: see ScheduleDays). */
function TimeSlot({ slot, index, name, onChange, onRemove, participants }) {
    const busy = useFormBusy();
    const invalid = endsTooEarly(slot);
    const label = `${slot.date ? dayName(slot.date) : ''} ${name}`.trim();
    const editing = participants?.openSlot === slotOf(slot);
    const problem = participants?.problem(slot);

    return (
        <Box sx={{ border: 1, borderColor: invalid || problem ? 'error.main' : 'divider', borderRadius: '5px', p: 2, bgcolor: 'background.paper' }}>
            {(name || onRemove) && (
                <Box sx={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', mt: -0.5, mb: 1.5, minHeight: 32 }}>
                    <Typography sx={{ fontWeight: 600, fontSize: '0.9rem' }}>{name}</Typography>
                    {onRemove && (
                        <Tooltip title="Remove this time">
                            <span>
                                <IconButton size="small" disabled={busy} onClick={onRemove} aria-label={`Remove ${label}`} sx={{ mr: -0.5, '&:hover': { color: 'error.main' } }}>
                                    <Icon name="trash" className="h-4 w-4" />
                                </IconButton>
                            </span>
                        </Tooltip>
                    )}
                </Box>
            )}
            <Box sx={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(150px, 1fr))', gap: 2 }}>
                <TextInput
                    id={`activityDay${index}Start`}
                    label="Start Time"
                    type="time"
                    required
                    value={slot.startTime}
                    onChange={(event) => onChange({ startTime: event.target.value })}
                    slotProps={{ inputLabel: { shrink: true }, htmlInput: { 'aria-label': `${label} start time` } }}
                />
                <TextInput
                    id={`activityDay${index}End`}
                    label="End Time"
                    type="time"
                    required
                    value={slot.endTime}
                    error={invalid ? 'Must be after the start time.' : undefined}
                    onChange={(event) => onChange({ endTime: event.target.value })}
                    slotProps={{ inputLabel: { shrink: true }, htmlInput: { 'aria-label': `${label} end time` } }}
                />
            </Box>
            <FormControl disabled={busy} sx={{ mt: 1.5, display: 'flex' }}>
                <FormLabel component="p" sx={{ fontSize: '0.8rem' }}>
                    Registration (Time In) opens
                </FormLabel>
                <RadioGroup
                    row
                    aria-label={`${label} registration (Time In) opens`.trim()}
                    name={`activityDay${index}Registration`}
                    value={Number(slot.registrationMinutes)}
                    onChange={(event) => onChange({ registrationMinutes: Number(event.target.value) })}
                >
                    {REGISTRATION_MINUTES.map((minutes) => (
                        <FormControlLabel
                            key={minutes}
                            value={minutes}
                            control={<Radio size="small" />}
                            label={`${minutes} minutes before`}
                            slotProps={{ typography: { variant: 'body2' } }}
                        />
                    ))}
                </RadioGroup>
            </FormControl>
            {participants && (
                <Box className="slot-participants" sx={{ mt: 1.5 }}>
                    <Box sx={{ display: 'flex', alignItems: 'center', gap: 1 }}>
                        <Box component="span" sx={{ display: 'flex', color: 'text.secondary' }}>
                            <Icon name="users" className="h-4 w-4" />
                        </Box>
                        <Typography variant="body2" sx={{ flex: 1, minWidth: 0, color: problem ? 'error.main' : 'text.primary' }}>
                            {problem || participants.describe(slot)}
                        </Typography>
                        <Button
                            size="small"
                            disabled={busy}
                            aria-expanded={editing}
                            aria-label={`${editing ? 'Close' : 'Change'} the participants of ${label}`}
                            onClick={() => participants.onOpenSlot(editing ? null : slotOf(slot))}
                        >
                            {editing ? 'Done' : 'Change'}
                        </Button>
                    </Box>
                    <Collapse in={editing} unmountOnExit>
                        <Box sx={{ pt: 1.5 }}>{participants.render(slot)}</Box>
                    </Collapse>
                </Box>
            )}
        </Box>
    );
}

/**
 * The time slots of the schedule, by day. One date: its slots. Several: a line per day with its times, which opens to
 * change them (one day at a time, the first at the start).
 *
 * days: [{ date, session, startTime, endTime, registrationMinutes }]; onChange(index, patch), onAdd(date), onRemove(index): a time slot;
 * onCopy(date): every day gets this day's time slots.
 * openDate / onOpenDate: the open day. participants (with participants per slot): { openSlot, onOpenSlot(slot or null),
 * describe(day), problem(day) (a text or null), render(day): its fields }.
 */
export default function ScheduleDays({ days, multi, onChange, onAdd, onRemove, onCopy, openDate, onOpenDate, participants = null }) {
    const busy = useFormBusy();
    const [query, setQuery] = useState('');
    const [all, setAll] = useState(false);
    const dates = datesOf(days);

    // a new range: open its first day
    const open = openDate === null || dates.includes(openDate) ? openDate : dates[0];
    // the open day is never among those left out
    const openIndex = dates.indexOf(open);
    useEffect(() => {
        if (openIndex >= LISTED) setAll(true);
    }, [openIndex]);

    const slotsOf = (date) => {
        const slots = days.filter((day) => day.date === date);
        return (
            <Stack spacing={1.5}>
                {slots.map((slot) => {
                    const index = days.indexOf(slot);
                    return (
                        <TimeSlot
                            key={slot.session}
                            slot={slot}
                            index={index}
                            name={sessionName(slot, days)}
                            onChange={(patch) => onChange(index, patch)}
                            onRemove={slots.length > 1 ? () => onRemove(index) : null}
                            participants={participants}
                        />
                    );
                })}
                {date && (
                    <Stack direction={{ xs: 'column', sm: 'row' }} spacing={1}>
                        {slots.length < MAX_SESSIONS && (
                            <Button
                                fullWidth
                                variant="outlined"
                                disabled={busy}
                                onClick={() => onAdd(date)}
                                startIcon={<Icon name="plus" className="h-4 w-4" />}
                                sx={{ borderStyle: 'dashed', py: 1 }}
                            >
                                Add another session
                            </Button>
                        )}
                        {multi && dates.length > 1 && (
                            <Button
                                fullWidth
                                variant="outlined"
                                color="inherit"
                                disabled={busy || slots.some((slot) => !slot.startTime || !slot.endTime)}
                                onClick={() => onCopy(date)}
                                sx={{ borderColor: 'divider', py: 1 }}
                            >
                                Copy Day {dates.indexOf(date) + 1} to all days
                            </Button>
                        )}
                    </Stack>
                )}
            </Stack>
        );
    };

    if (!multi) {
        return slotsOf(days[0]?.date ?? '');
    }

    const term = query.trim().toLowerCase();
    const found = term ? dates.filter((date) => searchText(date).includes(term)) : dates;
    const listed = all || term ? found : found.slice(0, LISTED);

    return (
        <Stack spacing={1}>
            {dates.length > LISTED && (
                <TextInput
                    id="activityDaySearch"
                    size="small"
                    value={query}
                    onChange={(event) => setQuery(event.target.value)}
                    placeholder="Search days (e.g. Dec 10, Monday)"
                    slotProps={{
                        htmlInput: { 'aria-label': 'Search days' },
                        input: {
                            startAdornment: (
                                <InputAdornment position="start">
                                    <Icon name="search" className="h-4 w-4" />
                                </InputAdornment>
                            ),
                            endAdornment: query && (
                                <InputAdornment position="end">
                                    <IconButton size="small" edge="end" aria-label="Clear search" onClick={() => setQuery('')}>
                                        <Icon name="x" className="h-4 w-4" />
                                    </IconButton>
                                </InputAdornment>
                            ),
                        },
                    }}
                />
            )}
            {listed.length === 0 && (
                <Typography variant="body2" sx={{ color: 'text.secondary', textAlign: 'center', py: 3 }}>
                    No days match “{query.trim()}”.
                </Typography>
            )}
            {listed.map((date) => {
                const slots = days.filter((day) => day.date === date);
                const expanded = open === date;
                const wrong = slots.some((slot) => endsTooEarly(slot) || participants?.problem(slot));
                return (
                    <Paper key={date} variant="outlined" data-day={date} sx={{ overflow: 'hidden', borderColor: wrong ? 'error.main' : expanded ? 'primary.main' : 'divider' }}>
                        <ButtonBase
                            onClick={(event) => {
                                const card = event.currentTarget.parentElement;
                                onOpenDate(expanded ? null : date);
                                // the day above it closes: keep this one in view
                                if (!expanded) setTimeout(() => card?.scrollIntoView({ block: 'nearest', behavior: 'smooth' }), 350);
                            }}
                            aria-expanded={expanded}
                            sx={{
                                width: '100%',
                                px: 2,
                                py: 1.5,
                                gap: 2,
                                textAlign: 'left',
                                justifyContent: 'flex-start',
                                alignItems: 'center',
                                '&:hover': { bgcolor: 'action.hover' },
                            }}
                        >
                            <Box sx={{ width: { xs: 84, sm: 104 }, flexShrink: 0 }}>
                                <Typography sx={{ fontWeight: 700, fontSize: '0.9rem', color: wrong ? 'error.main' : 'primary.main' }}>Day {dates.indexOf(date) + 1}</Typography>
                                <Typography variant="body2">{dayName(date)}</Typography>
                            </Box>
                            <Box sx={{ flex: 1, minWidth: 0 }}>
                                {expanded ? (
                                    <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                                        {slots.length === 1 ? '1 time' : `${slots.length} times`}
                                    </Typography>
                                ) : (
                                    slots.map((slot) => (
                                        <Typography key={slot.session} variant="body2">
                                            {timeText(slot)}
                                            {participants && (
                                                <Box component="span" sx={{ color: 'text.secondary' }}>
                                                    {' '}
                                                    · {participants.describe(slot)}
                                                </Box>
                                            )}
                                        </Typography>
                                    ))
                                )}
                            </Box>
                            <Box component="span" sx={{ display: 'flex', color: 'text.secondary', transition: 'transform 0.2s', transform: expanded ? 'rotate(180deg)' : 'none' }}>
                                <Icon name="chevronDown" className="h-5 w-5" />
                            </Box>
                        </ButtonBase>
                        <Collapse in={expanded} unmountOnExit>
                            <Box sx={{ p: { xs: 1.5, sm: 2 }, borderTop: 1, borderColor: 'divider', bgcolor: 'action.hover' }}>{slotsOf(date)}</Box>
                        </Collapse>
                    </Paper>
                );
            })}
            {listed.length < found.length && (
                <Button onClick={() => setAll(true)} sx={{ alignSelf: 'center' }}>
                    Show all {found.length} days
                </Button>
            )}
        </Stack>
    );
}
