import ActionButton from '@/Components/Buttons/ActionButton';
import DialogShell, { ModalBody, ModalFooter, ModalHeader } from '@/Components/Modals/DialogShell';
import Icon from '@/Components/Others/Icon';
import ReportProgress from '@/Components/Others/ReportProgress';
import useReportExport from '@/Hooks/useReportExport';
import Button from '@mui/material/Button';
import Stack from '@mui/material/Stack';
import { useState } from 'react';

/**
 * "Generate Report": the record's PDF report, made in the queue (routeName and params: its route, e.g.
 * 'reports.activities.generate' and the activity's id). A window shows its progress from 0 to 100 %, then opens or downloads it.
 */
export default function GenerateReportButton({ routeName, params, label = 'Generate Report' }) {
    const [generate, dialog] = useGenerateReport(routeName, params);

    return (
        <>
            <ActionButton onClick={generate} icon={<Icon name="document" className="h-4 w-4" />}>
                {label}
            </ActionButton>
            {dialog}
        </>
    );
}

/** The same from anything else (e.g. an item of a MoreActions menu): [generate, its window (to render)]. */
export function useGenerateReport(routeName, params) {
    const [open, setOpen] = useState(false);
    const { report, error, start, reset } = useReportExport();
    const done = report?.status === 'done';

    const generate = () => {
        setOpen(true);
        start(routeName, params);
    };
    const close = () => {
        setOpen(false);
        reset();
    };

    return [
        generate,
        <>
            <DialogShell show={open} onClose={close} maxWidth="sm" labelledBy="generateReportTitle">
                <ModalHeader id="generateReportTitle" title={report?.title || 'Generating the report'} onClose={close} />
                <ModalBody>
                    <ReportProgress report={report} error={error} />
                </ModalBody>
                <ModalFooter>
                    {done ? (
                        <Stack direction="row" spacing={1}>
                            <Button component="a" href={report.download_url} startIcon={<Icon name="download" className="h-4 w-4" />}>
                                Download PDF
                            </Button>
                            <Button
                                variant="contained"
                                component="a"
                                href={report.url}
                                target="_blank"
                                rel="noopener noreferrer"
                                startIcon={<Icon name="maximize" className="h-4 w-4" />}
                            >
                                Open Report
                            </Button>
                        </Stack>
                    ) : (
                        <Button onClick={close}>{error ? 'Close' : 'Hide'}</Button>
                    )}
                </ModalFooter>
            </DialogShell>
        </>,
    ];
}
