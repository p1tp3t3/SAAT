import PrimaryButton from '@/Components/Buttons/PrimaryButton';
import Checkbox from '@/Components/Inputs/Checkbox';
import FileInput from '@/Components/Inputs/FileInput';
import DialogShell, { ModalBody, ModalFooter, ModalForm, ModalHeader } from '@/Components/Modals/DialogShell';
import Icon from '@/Components/Others/Icon';
import InputError from '@/Components/Forms/InputError';
import { useForm } from '@inertiajs/react';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import Stack from '@mui/material/Stack';
import Typography from '@mui/material/Typography';
import { alpha } from '@mui/material/styles';
import { accepted, checkForm, required } from '@/utils/validation';

/** What the file must look like (matches UserImportService's checks). */
const GUIDELINES = [
    'Use the Excel or CSV template. The first row must be exactly: Firstname, Middlename, Lastname, Suffix, email, Program, Year Level (seven columns, first sheet only).',
    'Put one user per row. Empty rows are ignored.',
    'Every row needs a first name, a last name, a valid email address, the program (its abbreviation, e.g. BSIT) and the year level (1, 2, 3 or 4).',
    'Middle name and suffix (e.g. Jr., Sr., III) are optional: leave the cell blank when there is none.',
    'Each email must be unique: emails repeated in the file or already registered are flagged and not imported.',
    "Each user is added as a Participant to their own row's program and year level, enrolled in the current semester.",
    'New accounts start with a default password, shown on the review screen.',
    'Files may be CSV, XLSX or XLS, up to 5 MB.',
    'You review every row before any account is created; the accounts are then created in the background, with a progress bar.',
];

/**
 * Bulk import, step 1: a CSV / Excel file (each row with its program and year level), then review the users (ImportPreview page).
 */
export default function ImportUsersModal({ show, onClose, programs }) {
    const form = useForm({ import_file: null, guidelines_accepted: false });

    const submit = (event) => {
        event.preventDefault();
        if (!checkForm(form, { import_file: required('import file'), guidelines_accepted: accepted('guidelines') })) {
            return;
        }
        form.post(route('admin.users.import'), { forceFormData: true, preserveScroll: true, onSuccess: () => form.reset() });
    };

    return (
        <DialogShell show={show} onClose={onClose} maxWidth="sm" labelledBy="importUsersTitle">
            <ModalHeader id="importUsersTitle" title="Import Users" onClose={onClose} />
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
                                Import Guidelines
                            </Typography>
                            <Box component="ol" sx={{ m: 0, mt: 1, pl: 2.5, listStyle: 'decimal', color: 'text.secondary', fontSize: '0.875rem', '& li': { mb: 0.5 } }}>
                                {GUIDELINES.map((line) => (
                                    <li key={line}>{line}</li>
                                ))}
                            </Box>
                        </Box>
                        <Stack direction="row" spacing={1.5} useFlexGap sx={{ flexWrap: 'wrap' }}>
                            <Button size="small" href={route('admin.users.import-template', 'xlsx')} startIcon={<Icon name="download" className="h-4 w-4" />}>
                                Excel template
                            </Button>
                            <Button size="small" href={route('admin.users.import-template', 'csv')} startIcon={<Icon name="download" className="h-4 w-4" />}>
                                CSV template
                            </Button>
                        </Stack>
                        <FileInput
                            id="importFile"
                            label="Choose CSV or Excel file"
                            accept=".csv,.xlsx,.xls"
                            required
                            file={form.data.import_file}
                            onChange={(file) => form.setData('import_file', file)}
                            error={form.errors.import_file}
                            helperText="Columns: Firstname, Middlename, Lastname, Suffix, email, Program, Year Level (middle name and suffix may be blank). Maximum 5 MB."
                        />
                        <Box>
                            <Checkbox
                                label="I have read and understood the import guidelines."
                                checked={form.data.guidelines_accepted}
                                onChange={(event) => form.setData('guidelines_accepted', event.target.checked)}
                            />
                            <InputError message={form.errors.guidelines_accepted} />
                        </Box>
                    </Stack>
                </ModalBody>
                <ModalFooter>
                    <PrimaryButton type="submit" color="success" loading={form.processing} loadingText="Reading file..." disabled={!form.data.guidelines_accepted}>
                        Upload and Review
                    </PrimaryButton>
                </ModalFooter>
            </ModalForm>
        </DialogShell>
    );
}
