import PrimaryButton from '@/Components/Buttons/PrimaryButton';
import RowActions from '@/Components/Buttons/RowActions';
import SelectInput from '@/Components/Inputs/SelectInput';
import DataTable from '@/Components/Lists/DataTable';
import { useConfirm } from '@/Components/Modals/ConfirmProvider';
import DialogShell, { ModalBody, ModalFooter, ModalForm, ModalHeader } from '@/Components/Modals/DialogShell';
import Icon from '@/Components/Others/Icon';
import StatusChip from '@/Components/Others/StatusChip';
import { programOptions, ucfirst } from '@/utils/format';
import { router, useForm } from '@inertiajs/react';
import Button from '@mui/material/Button';
import Stack from '@mui/material/Stack';
import { useEffect, useState } from 'react';
import { checkForm, required } from '@/utils/validation';

const statusOptions = ['enrolled', 'dropped', 'graduated'].map((status) => ({ value: status, label: ucfirst(status) }));
const statusTone = { enrolled: 'success', dropped: 'error', graduated: 'primary' };

/** Add or change a student's enrollment for one semester (program, year level, status). */
function EnrollmentModal({ open, onClose, user, enrollment, semesters, programs, yearLevels }) {
    const form = useForm({ semester_id: '', program_id: '', year_level: '', status: 'enrolled' });

    useEffect(() => {
        if (!open) {
            return;
        }
        form.clearErrors();
        form.setData({
            semester_id: enrollment?.semester_id ?? semesters.find((semester) => semester.is_current)?.value ?? '',
            program_id: enrollment?.program_id ?? user.program_id ?? '',
            year_level: enrollment?.year_level ?? '',
            status: enrollment?.status ?? 'enrolled',
        });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open, enrollment]);

    const submit = (event) => {
        event.preventDefault();
        if (!checkForm(form, { semester_id: required('semester'), program_id: required('program'), year_level: required('year level'), status: required('status') })) {
            return;
        }
        form.post(route('admin.users.enrollments.store', user.id), { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <DialogShell show={open} onClose={onClose} maxWidth="sm" labelledBy="enrollmentTitle">
            <ModalHeader id="enrollmentTitle" title={enrollment ? 'Edit Enrollment' : 'Add Enrollment'} onClose={onClose} />
            <ModalForm onSubmit={submit} noValidate busy={form.processing}>
                <ModalBody>
                    <Stack spacing={2.5}>
                        <SelectInput
                            id="enrollmentSemester"
                            label="Semester"
                            required
                            disabled={Boolean(enrollment)}
                            value={form.data.semester_id}
                            onChange={(event) => form.setData('semester_id', event.target.value)}
                            options={semesters}
                            error={form.errors.semester_id}
                            helperText="Enrolling in the current semester (the one covering today) also changes the student's current program."
                        />
                        <SelectInput
                            id="enrollmentProgram"
                            label="Program"
                            required
                            value={form.data.program_id}
                            onChange={(event) => form.setData('program_id', event.target.value)}
                            options={programOptions(programs)}
                            error={form.errors.program_id}
                        />
                        <SelectInput
                            id="enrollmentYearLevel"
                            label="Year Level"
                            required
                            value={form.data.year_level}
                            onChange={(event) => form.setData('year_level', event.target.value)}
                            options={yearLevels}
                            error={form.errors.year_level}
                        />
                        <SelectInput
                            id="enrollmentStatus"
                            label="Status"
                            required
                            value={form.data.status}
                            onChange={(event) => form.setData('status', event.target.value)}
                            options={statusOptions}
                            error={form.errors.status}
                        />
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
    const [editing, setEditing] = useState(null); // null = closed, {} = new, enrollment = edit
    const confirm = useConfirm();

    const remove = async (enrollment) => {
        const ok = await confirm({
            title: 'Remove this enrollment?',
            message: `${enrollment.semester} (${enrollment.program}${enrollment.year_level_label ? `, ${enrollment.year_level_label}` : ''}) will be removed from the history.`,
            confirmLabel: 'Remove',
            tone: 'danger',
        });
        if (ok) {
            router.delete(route('admin.users.enrollments.destroy', [user.id, enrollment.id]), { preserveScroll: true });
        }
    };

    return (
        <>
            <DataTable
                title="Enrollment History"
                action={
                    <Button variant="contained" size="small" startIcon={<Icon name="plus" className="h-4 w-4" />} onClick={() => setEditing({})} disabled={!semesters.length}>
                        Add Enrollment
                    </Button>
                }
                columns={[
                    { key: 'semester', label: 'Semester', render: (row) => (row.is_current ? `${row.semester} (current)` : row.semester) },
                    { key: 'program', label: 'Program' },
                    { key: 'year_level_label', label: 'Year Level', render: (row) => row.year_level_label ?? 'Not set' },
                    { key: 'status', label: 'Status', render: (row) => <StatusChip label={ucfirst(row.status)} tone={statusTone[row.status]} /> },
                    {
                        key: 'actions',
                        label: 'Actions',
                        align: 'right',
                        render: (row) => (
                            <RowActions
                                actions={[
                                    { label: 'Edit', icon: 'pencil', onClick: () => setEditing(row) },
                                    { label: 'Remove', icon: 'trash', danger: true, onClick: () => remove(row) },
                                ]}
                            />
                        ),
                    },
                ]}
                rows={list}
                searchable={false}
                pageSize={5}
                empty="No enrollments yet."
                sx={{ mb: 4 }}
            />
            <EnrollmentModal
                open={editing !== null}
                onClose={() => setEditing(null)}
                user={user}
                enrollment={editing?.id ? editing : null}
                semesters={semesters}
                programs={programs}
                yearLevels={yearLevels}
            />
        </>
    );
}
