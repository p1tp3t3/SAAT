import PrimaryButton from '@/Components/Buttons/PrimaryButton';
import SecondaryButton from '@/Components/Buttons/SecondaryButton';
import SelectInput from '@/Components/Inputs/SelectInput';
import TextInput from '@/Components/Inputs/TextInput';
import { router } from '@inertiajs/react';
import Icon from '@/Components/Others/Icon';
import { attendanceService } from '@/Services/Attendance/AttendanceService';
import Alert from '@mui/material/Alert';
import Box from '@mui/material/Box';
import Tooltip from '@mui/material/Tooltip';
import Paper from '@mui/material/Paper';
import { useState } from 'react';

/**
 * Date range, activity and program filters for the attendance report.
 */
export default function AttendanceReportFilters({ filters, activities, programs }) {
    const [values, setValues] = useState({
        date_from: filters.date_from ?? '',
        date_to: filters.date_to ?? '',
        activity_id: filters.activity_id ?? '',
        program_id: filters.program_id ?? '',
    });

    const set = (key) => (event) => setValues((current) => ({ ...current, [key]: event.target.value }));

    const [exporting, setExporting] = useState(false);
    const [exportError, setExportError] = useState(null);

    // The PDF uses the filters as applied on the page (the URL), not unsaved edits in the form.
    const exportPdf = async () => {
        setExporting(true);
        setExportError(null);
        try {
            await attendanceService.exportReport(filters);
        } catch (error) {
            setExportError(error.message);
        } finally {
            setExporting(false);
        }
    };

    const apply = (event) => {
        event.preventDefault();
        const query = Object.fromEntries(Object.entries(values).filter(([, value]) => value !== ''));
        router.get(route('admin.reports.attendance'), query, { preserveState: true });
    };

    return (
        <Paper
            component="form"
            onSubmit={apply}
            variant="outlined"
            sx={{ p: 1.5, display: 'grid', gap: 1.5, gridTemplateColumns: { xs: '1fr', sm: 'repeat(2, 1fr)', lg: 'repeat(4, 1fr) auto' }, alignItems: 'center' }}
        >
            <TextInput size="small" type="date" label="From" value={values.date_from} onChange={set('date_from')} slotProps={{ inputLabel: { shrink: true } }} />
            <TextInput size="small" type="date" label="To" value={values.date_to} onChange={set('date_to')} slotProps={{ inputLabel: { shrink: true } }} />
            <SelectInput
                size="small"
                label="Activity"
                placeholder="All activities"
                value={values.activity_id}
                onChange={set('activity_id')}
                options={activities.map((activity) => ({ value: activity.id, label: activity.title }))}
                slotProps={{ inputLabel: { shrink: true }, select: { displayEmpty: true } }}
            />
            <SelectInput
                size="small"
                label="Program"
                placeholder="All programs"
                value={values.program_id}
                onChange={set('program_id')}
                options={programs.map((program) => ({ value: program.id, label: program.abbreviation }))}
                slotProps={{ inputLabel: { shrink: true }, select: { displayEmpty: true } }}
            />
            <Box sx={{ display: 'flex', gap: 1 }}>
                <PrimaryButton type="submit">Apply</PrimaryButton>
                <SecondaryButton href={route('admin.reports.attendance')}>Reset</SecondaryButton>
                <Tooltip title="Download these records as a PDF report">
                    <span>
                        <SecondaryButton onClick={exportPdf} loading={exporting} startIcon={<Icon name="download" className="h-4 w-4" />}>
                            PDF
                        </SecondaryButton>
                    </span>
                </Tooltip>
            </Box>
            {exportError && (
                <Alert severity="error" onClose={() => setExportError(null)} sx={{ gridColumn: '1 / -1' }}>
                    {exportError}
                </Alert>
            )}
        </Paper>
    );
}
