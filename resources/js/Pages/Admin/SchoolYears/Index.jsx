import SchoolYearTable from '@/Components/Lists/SchoolYearTable';
import PrimaryButton from '@/Components/Buttons/PrimaryButton';
import TextInput from '@/Components/Inputs/TextInput';
import DialogShell, { ModalBody, ModalFooter, ModalForm, ModalHeader } from '@/Components/Modals/DialogShell';
import StatCard from '@/Components/Cards/StatCard';
import FlashMessages from '@/Components/Others/FlashMessages';
import PageHeader from '@/Components/Others/PageHeader';
import PageMeta from '@/Components/Others/PageMeta';
import { useForm } from '@inertiajs/react';
import Box from '@mui/material/Box';
import Stack from '@mui/material/Stack';
import Typography from '@mui/material/Typography';
import { useEffect, useState } from 'react';
import { checkForm, required } from '@/utils/validation';

/** The dates of a school year's 1st and 2nd semesters. */
function SemestersModal({ year, onClose }) {
    const form = useForm({ first_start: '', first_end: '', second_start: '', second_end: '' });

    useEffect(() => {
        if (year) {
            form.clearErrors();
            form.setData({
                first_start: year.first?.start_date ?? '',
                first_end: year.first?.end_date ?? '',
                second_start: year.second?.start_date ?? '',
                second_end: year.second?.end_date ?? '',
            });
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [year]);

    const field = (key, label) => (
        <TextInput
            id={`semester-${key}`}
            label={label}
            type="date"
            required
            slotProps={{ inputLabel: { shrink: true } }}
            value={form.data[key]}
            onChange={(event) => form.setData(key, event.target.value)}
            error={form.errors[key]}
        />
    );

    const submit = (event) => {
        event.preventDefault();
        const rules = {
            first_start: required('1st semester start'),
            first_end: required('1st semester end'),
            second_start: required('2nd semester start'),
            second_end: required('2nd semester end'),
        };
        if (!checkForm(form, rules)) {
            return;
        }
        form.put(route('admin.school-years.semesters.update', year.id), { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <DialogShell show={Boolean(year)} onClose={onClose} maxWidth="sm" labelledBy="semestersTitle">
            <ModalHeader id="semestersTitle" title={year ? `Semesters of SY ${year.name}` : 'Semesters'} onClose={onClose} />
            <ModalForm onSubmit={submit} noValidate busy={form.processing}>
                <ModalBody>
                    <Stack spacing={2.5}>
                        <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                            The school year runs from the start of the 1st semester to the end of the 2nd. The current semester is the one whose dates include today.
                        </Typography>
                        <Typography variant="subtitle2">1st Semester</Typography>
                        <Box sx={{ display: 'grid', gap: 2, gridTemplateColumns: { xs: '1fr', sm: 'repeat(2, 1fr)' } }}>
                            {field('first_start', 'Starts')}
                            {field('first_end', 'Ends')}
                        </Box>
                        <Typography variant="subtitle2">2nd Semester</Typography>
                        <Box sx={{ display: 'grid', gap: 2, gridTemplateColumns: { xs: '1fr', sm: 'repeat(2, 1fr)' } }}>
                            {field('second_start', 'Starts')}
                            {field('second_end', 'Ends')}
                        </Box>
                    </Stack>
                </ModalBody>
                <ModalFooter>
                    <PrimaryButton type="submit" loading={form.processing} loadingText="Saving...">
                        Save Dates
                    </PrimaryButton>
                </ModalFooter>
            </ModalForm>
        </DialogShell>
    );
}

/**
 * The list of school years. The next one is added automatically once the current one ends;
 * the administrator only edits each year's semester dates.
 */
export default function Index({ schoolYears, current }) {
    const [editing, setEditing] = useState(null);

    const currentYear = schoolYears.find((year) => year.phase === 'current');
    // the nearest school year still to come (the list is newest first)
    const nextYear = [...schoolYears].reverse().find((year) => year.phase === 'upcoming');
    // a card opens its school year's semester dates
    const open = (year) => (year ? () => setEditing(year) : undefined);

    return (
        <>
            <PageMeta title="System - School Years" />
            <PageHeader title="System - School Years" subtitle="School years are added automatically. Edit a school year's semester dates to match the school calendar." />
            <FlashMessages keys={['success', 'error']} />

            <Box sx={{ mb: 3, display: 'grid', gap: 2, gridTemplateColumns: { xs: 'repeat(2, minmax(0, 1fr))', md: 'repeat(4, minmax(0, 1fr))' } }}>
                <StatCard
                    label="Current School Year"
                    value={currentYear ? `SY ${currentYear.name}` : 'None'}
                    icon="calendar"
                    description="The school year today falls in"
                    onClick={open(currentYear)}
                />
                <StatCard
                    label="Current Semester"
                    value={current ?? 'Between semesters'}
                    icon="clock"
                    description="The semester whose dates include today"
                    onClick={open(currentYear)}
                />
                <StatCard
                    label="Enrolled"
                    value={currentYear ? currentYear.enrolled : 0}
                    icon="group"
                    description="Participants enrolled in the current school year"
                    href={currentYear ? route('admin.users.index', { school_year: currentYear.id }) : undefined}
                />
                <StatCard
                    label="Next School Year"
                    value={nextYear ? `SY ${nextYear.name}` : 'Not listed yet'}
                    icon="calendar"
                    description="Listed ahead of time; a new one is added when the current one ends"
                    onClick={open(nextYear)}
                />
            </Box>

            <SchoolYearTable list={schoolYears} onEdit={setEditing} />

            <SemestersModal year={editing} onClose={() => setEditing(null)} />
        </>
    );
}
