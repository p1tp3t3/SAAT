import { loadingProps } from '@/Components/Buttons/buttonLoading';
import { useConfirm } from '@/Components/Modals/ConfirmProvider';
import { useNotice } from '@/Components/Others/NoticeProvider';
import StatusChip from '@/Components/Others/StatusChip';
import { activityService } from '@/Services/Activity/ActivityService';
import { router } from '@inertiajs/react';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import Stack from '@mui/material/Stack';
import Tab from '@mui/material/Tab';
import Tabs from '@mui/material/Tabs';
import Typography from '@mui/material/Typography';
import { useState } from 'react';

const STATUS_CHIP = {
    pending: ['Pending', 'info'],
    active: ['Active', 'success'],
    completed: ['Completed', 'secondary'],
    cancelled: ['Cancelled', 'error'],
};

/**
 * The status changes available for a day of the activity (each day has its own status): activate, force start /
 * stop, complete, cancel. An activity of several days has a tab per day (opened at today, else the first day) and
 * can also be cancelled as a whole (the days not completed yet). Each change asks first.
 */
export default function ActivityStatusActions({ activity }) {
    const days = activity.schedule ?? [];
    const multiDay = days.length > 1;
    const today = new Date().toDateString();
    const [selected, setSelected] = useState(() =>
        Math.max(
            0,
            days.findIndex((day) => new Date(day.start_iso).toDateString() === today),
        ),
    );
    const day = days[Math.min(selected, days.length - 1)] ?? null;
    const status = day?.status ?? activity.status;

    const confirm = useConfirm();
    const [running, setRunning] = useState(null);
    const notify = useNotice();

    // [action, label, color, verb]
    const actions = [
        status === 'pending' && ['activate', 'Activate', 'success', 'activate'],
        status !== 'active' && status !== 'cancelled' && status !== 'completed' && ['force-start', 'Force Start', 'secondary', 'start now'],
        status === 'active' && ['force-stop', 'Force Stop', 'warning', 'stop now'],
        status !== 'cancelled' && status !== 'completed' && ['complete', 'Mark Complete', 'primary', 'mark as completed'],
        status === 'pending' && ['cancel', multiDay ? 'Cancel Day' : 'Cancel', 'error', 'cancel'],
    ].filter(Boolean);
    const canCancelAll = multiDay && days.some((item) => item.status === 'pending' || item.status === 'active');

    // what a change is made to: "Day 2 (Tue, Dec 08) of Sports Fest", or the activity
    const target = (whole) =>
        multiDay && !whole ? (
            <>
                Day {day.day} ({day.date_display}) of <strong>{activity.title}</strong>
            </>
        ) : (
            <strong>{activity.title}</strong>
        );

    const run = async (action, label, verb, whole = false) => {
        const ok = await confirm({
            title: `${label}?`,
            message: (
                <>
                    Do you want to {verb} {target(whole)}?{whole && ' Every day that is not completed yet is cancelled.'}
                </>
            ),
            confirmLabel: label,
            tone: action === 'cancel' ? 'danger' : 'primary',
        });
        if (!ok) {
            return;
        }

        const key = whole ? 'cancel-all' : action;
        setRunning(key);
        try {
            await activityService.changeStatus(activity.id, action, whole ? null : day?.date);
            router.reload({ preserveScroll: true });
        } catch (error) {
            notify(error.message, 'error');
        } finally {
            setRunning(null);
        }
    };

    const [chipLabel, chipTone] = STATUS_CHIP[status] ?? STATUS_CHIP.pending;

    return (
        <Box>
            {multiDay && (
                <Tabs
                    value={Math.min(selected, days.length - 1)}
                    onChange={(_, value) => setSelected(value)}
                    variant="scrollable"
                    scrollButtons="auto"
                    aria-label="Days"
                    sx={{ mb: 2, mt: -1, borderBottom: 1, borderColor: 'divider', minHeight: 40 }}
                >
                    {days.map((item, index) => (
                        <Tab key={item.date} value={index} label={`Day ${item.day}`} sx={{ textTransform: 'none', fontWeight: 600, minHeight: 40, minWidth: 0, px: 1.5 }} />
                    ))}
                </Tabs>
            )}

            <Box sx={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 1, mb: actions.length ? 1.5 : 0 }}>
                <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                    {multiDay ? day.date_display : 'Status'}
                </Typography>
                <StatusChip label={chipLabel} tone={chipTone} />
            </Box>

            {actions.length > 0 ? (
                <Stack direction="row" spacing={1.5} useFlexGap sx={{ flexWrap: 'wrap' }}>
                    {actions.map(([action, label, color, verb]) => (
                        <Button
                            key={action}
                            variant="contained"
                            color={color}
                            onClick={() => run(action, label, verb)}
                            {...loadingProps({ loading: running === action, disabled: running !== null, children: label })}
                        />
                    ))}
                </Stack>
            ) : (
                <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                    {status === 'cancelled' ? 'This day is cancelled.' : 'This day is completed.'}
                </Typography>
            )}

            {canCancelAll && (
                <Button
                    color="error"
                    fullWidth
                    sx={{ mt: 2 }}
                    onClick={() => run('cancel', 'Cancel Activity', 'cancel', true)}
                    {...loadingProps({ loading: running === 'cancel-all', disabled: running !== null, children: 'Cancel Whole Activity' })}
                />
            )}
        </Box>
    );
}
