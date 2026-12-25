import PrimaryButton from '@/Components/Buttons/PrimaryButton';
import Checkbox from '@/Components/Inputs/Checkbox';
import FileInput from '@/Components/Inputs/FileInput';
import InputError from '@/Components/Forms/InputError';
import DialogShell, { ModalBody, ModalFooter, ModalForm, ModalHeader } from '@/Components/Modals/DialogShell';
import Icon from '@/Components/Others/Icon';
import TemplateSample from '@/Components/Modals/TemplateSample';
import { useForm } from '@inertiajs/react';
import Box from '@mui/material/Box';
import Stack from '@mui/material/Stack';
import Typography from '@mui/material/Typography';
import { alpha } from '@mui/material/styles';
import { accepted, checkForm, required } from '@/utils/validation';

/** What the file must look like (matches StudentBulkUpdateService's checks). */
const GUIDELINES = [
    'Use the CSV template (see the sample below). The first row must be exactly: ID Number, Program, Year Level (three columns, first sheet only), with an optional fourth, Section, for a program divided into sections (empty keeps their section when it still fits).',
    'Put one student per row. Empty rows are ignored.',
    "Every row needs the student's ID number (as on their account), the program (its abbreviation, e.g. BSIT) and the year level (1, 2, 3 or 4).",
    'Only student accounts can be updated. An ID number may be in the file only once.',
    "The new program and year level are saved as the student's enrollment in the current semester (their earlier semesters stay as they were).",
    'Files may be CSV, XLSX or XLS, up to 5 MB.',
    'You review every row (the current and the new program and year level) before anything is saved.',
];

/** Sample rows, the same as the downloadable template. */
const SAMPLE_COLUMNS = ['ID Number', 'Program', 'Year Level', 'Section'];
// (Section: only for a program divided into sections, e.g. BSN; blank for the others)
const SAMPLE_ROWS = [
    ['2026-10001', 'BSN', '2', 'A'],
    ['2026-10002', 'BSHM', '3', ''],
    ['2026-10003', 'BEED', '4', ''],
];

/**
 * Bulk update of students' program and year level, step 1: the file (ID Number, Program, Year Level), then review
 * the rows (BulkUpdatePreview page).
 */
export default function BulkUpdateStudentsModal({ show, onClose }) {
    const form = useForm({ bulk_file: null, guidelines_accepted: false });

    const submit = (event) => {
        event.preventDefault();
        if (!checkForm(form, { bulk_file: required('file'), guidelines_accepted: accepted('guidelines') })) {
            return;
        }
        form.post(route('admin.users.bulk-update'), { forceFormData: true, preserveScroll: true, onSuccess: () => form.reset() });
    };

    return (
        <DialogShell show={show} onClose={onClose} maxWidth="sm" labelledBy="bulkUpdateTitle">
            <ModalHeader id="bulkUpdateTitle" title="Update Students' Program and Year Level" onClose={onClose} />
            <ModalForm onSubmit={submit} noValidate busy={form.processing}>
                <ModalBody>
                    <Stack spacing={2.5}>
                        <Box
                            sx={(theme) => ({
                                p: 2,
                                borderRadius: '5px',
                                border: 1,
                                borderColor: alpha(theme.palette.primary.main, 0.25),
                                bgcolor: alpha(theme.palette.primary.main, theme.palette.mode === 'dark' ? 0.12 : 0.05),
                            })}
                        >
                            <Typography sx={{ fontWeight: 600, display: 'flex', alignItems: 'center', gap: 1 }}>
                                <Box component="span" sx={{ color: 'primary.main', display: 'flex' }}>
                                    <Icon name="info" className="h-5 w-5" />
                                </Box>
                                How It Works
                            </Typography>
                            <Box component="ol" sx={{ m: 0, mt: 1, pl: 2.5, listStyle: 'decimal', color: 'text.secondary', fontSize: '0.875rem', '& li': { mb: 0.5 } }}>
                                {GUIDELINES.map((line) => (
                                    <li key={line}>{line}</li>
                                ))}
                            </Box>
                        </Box>
                        <TemplateSample columns={SAMPLE_COLUMNS} rows={SAMPLE_ROWS} href={route('admin.users.bulk-update.template', 'csv')} />
                        <FileInput
                            id="bulkUpdateFile"
                            label="Choose CSV or Excel file"
                            accept=".csv,.xlsx,.xls"
                            required
                            file={form.data.bulk_file}
                            onChange={(file) => form.setData('bulk_file', file)}
                            error={form.errors.bulk_file}
                            helperText="Columns: ID Number, Program, Year Level, and Section if you like. Maximum 5 MB."
                        />
                        <Box>
                            <Checkbox
                                label="I have read and understood the guidelines."
                                checked={form.data.guidelines_accepted}
                                onChange={(event) => form.setData('guidelines_accepted', event.target.checked)}
                            />
                            <InputError message={form.errors.guidelines_accepted} />
                        </Box>
                    </Stack>
                </ModalBody>
                <ModalFooter>
                    <PrimaryButton type="submit" loading={form.processing} loadingText="Reading file..." disabled={!form.data.guidelines_accepted}>
                        Upload and Review
                    </PrimaryButton>
                </ModalFooter>
            </ModalForm>
        </DialogShell>
    );
}
