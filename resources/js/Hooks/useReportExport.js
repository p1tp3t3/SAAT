import { reportService } from '@/Services/Report/ReportService';
import { usePage } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';

/** How often the server is asked for a report's progress: only a backup, the progress itself comes over Reverb. */
const POLL_MS = 4000;

/**
 * A report made in the queue (GenerateReportJob): start(routeName, params) queues it, then its progress is followed
 * until it is done or failed. report: { id, title, status, progress (0-100), error, url, download_url } or null;
 * error: a message when it could not be started or made. reset() forgets it.
 */
export default function useReportExport() {
    const userId = usePage().props.auth.user.id;
    const [report, setReport] = useState(null);
    const [error, setError] = useState(null);
    const timer = useRef(null);
    const following = useRef(null);

    const stop = () => {
        clearTimeout(timer.current);
        following.current = null;
    };
    useEffect(() => stop, []);

    const follow = useCallback((current) => {
        clearTimeout(timer.current);
        following.current = current.status === 'done' || current.status === 'failed' ? null : current.id;
        setReport(current);
        if (current.status === 'failed') {
            setError(current.error || 'The report could not be made. Please try again.');
            return;
        }
        if (current.status === 'done') {
            return;
        }
        timer.current = setTimeout(async () => {
            try {
                const latest = (await reportService.reportProgress(current.id)).export;
                if (following.current === current.id) {
                    follow(latest);
                }
            } catch (failure) {
                setError(failure.message);
            }
        }, POLL_MS);
    }, []);

    // its progress as the job sends it (over Reverb)
    useEffect(() => {
        const unsubscribe = reportService.onReportProgress(userId, ({ export: current }) => {
            if (current?.id && current.id === following.current) {
                follow(current);
            }
        });
        return () => unsubscribe?.();
    }, [userId, follow]);

    const start = useCallback(
        async (name, params) => {
            stop();
            setError(null);
            setReport({ status: 'queued', progress: 0 });
            try {
                follow((await reportService.startReport(name, params)).export);
            } catch (failure) {
                setReport(null);
                setError(failure.message);
            }
        },
        [follow],
    );

    const reset = useCallback(() => {
        stop();
        setReport(null);
        setError(null);
    }, []);

    return { report, error, start, reset };
}
