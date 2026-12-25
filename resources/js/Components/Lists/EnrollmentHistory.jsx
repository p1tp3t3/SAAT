import PrimaryButton from '@/Components/Buttons/PrimaryButton';
import SelectInput from '@/Components/Inputs/SelectInput';
import DataTable from '@/Components/Lists/DataTable';
import DialogShell, { ModalBody, ModalFooter, ModalForm, ModalHeader } from '@/Components/Modals/DialogShell';
import Icon from '@/Components/Others/Icon';
import { programOptions } from '@/utils/format';
import { useForm } from '@inertiajs/react';
import Button from '@mui/material/Button';
import Box from '@mui/material/Box';
import Stack from '@mui/material/Stack';
import Typography from '@mui/material/Typography';
import { useEffect, useState } from 'react';
import { checkForm, required } from '@/utils/validation';

/** Add a student's enrollment in the current semester (program, year level, and section of a program divided into sections; the student is enrolled). Enrollments are not edited or removed. */
function EnrollmentModal({ open, onClose, user, semesters, programs, yearLevels }) {
    const form = useForm({ semester_id: '', program_id: '', year_level: '', section_id: '' });
    // the sections of the chosen program's year level (a program divided into sections; not archived ones)
    const program = programs.find((item) => String(item.id) === String(form.data.program_id));
    const sections = program?.has_sections ? (program.sections ?? []).filter((section) => String(section.year_level) === String(form.data.year_level) && !section.archived) : [];
    // a new program or year level: its section is chosen again
    const pick = (field) => (event) => form.setData((current) => ({ ...current, [field]: event.target.value, section_id: '' }));

    useEffect(() => {
        if (!open) {
            return;
        }
        form.clearErrors();
        form.setData({
            // always the current semester (shown, not chosen)
            semester_id: semesters[0]?.value ?? '',
            program_id: user.program_id ?? '',
            year_level: '',
            section_id: '',
        });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open]);

    const submit = (event) => {
        event.preventDefault();
        if (!checkForm(form, { semester_id: required('semester'), program_id: required('program'), year_level: required('year level') })) {
            return;
        }
        form.post(route('admin.users.enrollments.store', user.id), { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <DialogShell show={open} onClose={onClose} maxWidth="sm" labelledBy="enrollmentTitle">
            <ModalHeader id="enrollmentTitle" title="Add Enrollment" onClose={onClose} />
            <ModalForm onSubmit={submit} noValidate busy={form.processing}>
                <ModalBody>
                    <Stack spacing={2.5}>
                        <Box>
                            <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                                Semester
                            </Typography>
                            <Typography sx={{ fontWeight: 600 }}>{semesters[0]?.label ?? 'No current semester'}</Typography>
                            <Typography variant="caption" sx={{ color: form.errors.semester_id ? 'error.main' : 'text.secondary', display: 'block', mt: 0.5 }}>
                                {form.errors.semester_id ?? 'Adding one again (a student who shifts) keeps the old one in the history; the newest is their program now.'}
                            </Typography>
                        </Box>
                        <SelectInput
                            id="enrollmentProgram"
                            label="Program"
                            required
                            value={form.data.program_id}
                            onChange={pick('program_id')}
                            options={programOptions(programs)}
                            error={form.errors.program_id}
                        />
                        <SelectInput
                            id="enrollmentYearLevel"
                            label="Year Level"
                            placeholder="Select year level"
                            required
                            value={form.data.year_level}
                            onChange={pick('year_level')}
                            options={yearLevels}
                            error={form.errors.year_level}
                        />
                        {program?.has_sections && (
                            <SelectInput
                                id="enrollmentSection"
                                label="Section"
                                value={form.data.section_id}
                                onChange={(event) => form.setData('section_id', event.target.value)}
                                disabled={!sections.length}
                                options={[{ value: '', label: 'No section' }, ...sections.map((section) => ({ value: section.id, label: `Section ${section.name}` }))]}
                                error={form.errors.section_id}
                                helperText={
                                    form.data.year_level
                                        ? sections.length
                                            ? `${program.abbreviation} is divided into sections.`
                                            : 'This year level has no sections.'
                                        : 'Choose the year level first.'
                                }
                                slotProps={{ inputLabel: { shrink: true }, select: { displayEmpty: true } }}
                            />
                        )}
                    </Stack>
                </ModalBody>
                <ModalFooter>
                    <PrimaryButton type="submit" loading={form.processing} loadingText="Saving...">
                        Save Enrollment
                    </PrimaryButton>
                </ModalFooter>
            </ModalForm>
        </DialogShell>
    );
}

/**
 * A student's enrollment per semester, newest first: the program and year level they had in each semester.
 */
export default function EnrollmentHistory({ user, list, semesters, programs, yearLevels }) {
    const [adding, setAdding] = useState(false);
    // only the current semester (also again: a student who shifts gets a newer one there)
    const free = semesters.filter((semester) => semester.is_current);

    return (
        <>
            <DataTable
                title="Enrollment History"
                action={
                    <Button
                        variant="contained"
                        size="small"
                        startIcon={<Icon name="plus" className="h-4 w-4" />}
                        onClick={() => setAdding(true)}
                        disabled={!free.length}
                        title={free.length ? undefined : 'There is no current semester'}
                    >
                        Add Enrollment
                    </Button>
                }
                columns={[
                    { key: 'semester', label: 'Semester', render: (row) => (row.is_current ? `${row.semester} (current)` : row.semester) },
                    { key: 'program', label: 'Program' },
                    { key: 'year_level_label', label: 'Year Level', render: (row) => row.year_level_label ?? 'Not set' },
                    { key: 'section', label: 'Section', render: (row) => row.section ?? '—' },
                ]}
                rows={list}
                searchable={false}
                pageSize={5}
                empty="No enrollments yet."
                sx={{ mb: 4 }}
            />
            <EnrollmentModal open={adding} onClose={() => setAdding(false)} user={user} semesters={free} programs={programs} yearLevels={yearLevels} />
        </>
    );
}
