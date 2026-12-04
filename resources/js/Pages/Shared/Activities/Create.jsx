import BackButton from '@/Components/Buttons/BackButton';
import PageMeta from '@/Components/Others/PageMeta';
import { confirmCreate, useConfirm } from '@/Components/Modals/ConfirmProvider';
import PrimaryButton from '@/Components/Buttons/PrimaryButton';
import SecondaryButton from '@/Components/Buttons/SecondaryButton';
import { ActivityDetailsFields, AudienceFields, PlaceFields, emptyPlace, placeProblem } from '@/Components/Forms/ActivityFields';
import ImageField, { imageFieldProps } from '@/Components/Inputs/ImageField';
import TextInput from '@/Components/Inputs/TextInput';
import ContentCard from '@/Components/Others/ContentCard';
import PageHeader from '@/Components/Others/PageHeader';
import { activityService } from '@/Services/Activity/ActivityService';
import useServiceForm, { submitErrorMessage } from '@/Hooks/useServiceForm';
import { useNotice } from '@/Components/Others/NoticeProvider';
import { router } from '@inertiajs/react';
import Box from '@mui/material/Box';
import Stack from '@mui/material/Stack';
import { useState } from 'react';
import { checkForm, required } from '@/utils/validation';

/**
 * Single-page create form (reached from the empty activity list).
 */
export default function Create({ programs }) {
    const form = useServiceForm({
        title: '',
        description: '',
        start_date: '',
        end_date: '',
        program_scope: 'all',
        program_ids: [],
        year_levels: [],
        poster: null,
        // where it is held (one day): the venue, its photo and the check-in area, starting at the campus
        ...emptyPlace(),
        max_participants: '',
    });
    const { data, setData, errors } = form;
    const [surface, setSurface] = useState('unknown');
    const [geofenceError, setGeofenceError] = useState(null);

    const confirm = useConfirm();
    const notify = useNotice();

    const submit = async (event) => {
        event.preventDefault();
        const valid = checkForm(form, { title: required('activity title'), start_date: required('start date') });
        // check-in is always verified against the venue's pin
        const problem = placeProblem(data, surface);
        if (problem) {
            setGeofenceError(problem);
            return;
        }
        if (!valid) {
            return;
        }
        if (!(await confirm(confirmCreate('activity', data.title)))) {
            return;
        }
        await form.submit(() => activityService.create(form.data), {
            onSuccess: () => router.visit(route('admin.activities.index')),
            // Field errors show under each field; this pop-up says something went wrong.
            onError: (fieldErrors, failure) => notify(submitErrorMessage(fieldErrors, failure), 'error'),
        });
    };

    return (
        <>
            <PageMeta title="Create Activity" />
            <PageHeader title="Create New Activity" subtitle="Set up a new school activity or event" action={<BackButton href={route('admin.activities.index')} />} />

            <ContentCard maxWidth={768} component="form" onSubmit={submit} noValidate busy={form.processing}>
                <Stack spacing={3}>
                    <ActivityDetailsFields data={data} setData={setData} errors={errors} />

                    <Box sx={{ display: 'grid', gap: 2, gridTemplateColumns: { xs: '1fr', sm: 'repeat(2, 1fr)' } }}>
                        <TextInput
                            id="start_date"
                            label="Start Date & Time"
                            type="datetime-local"
                            required
                            value={data.start_date}
                            onChange={(event) => setData('start_date', event.target.value)}
                            error={errors.start_date}
                            slotProps={{ inputLabel: { shrink: true } }}
                        />
                        <TextInput
                            id="end_date"
                            label="End Date & Time"
                            type="datetime-local"
                            value={data.end_date}
                            onChange={(event) => setData('end_date', event.target.value)}
                            error={errors.end_date}
                            slotProps={{ inputLabel: { shrink: true } }}
                        />
                    </Box>

                    <AudienceFields data={data} setData={setData} programs={programs} errors={errors} />

                    <ImageField
                        id="activityPoster"
                        label="Poster"
                        hint="Portrait or landscape. Shown to students on the activity page and on their dashboard's upcoming activity."
                        orientations={{ portrait: '3 / 4', landscape: '4 / 3' }}
                        {...imageFieldProps(data, setData, errors, 'poster')}
                    />

                    <PlaceFields place={data} setPlace={setData} errors={errors} onSurface={setSurface} error={geofenceError} onChange={() => setGeofenceError(null)} />

                    <Stack direction="row" spacing={2}>
                        <PrimaryButton type="submit" size="large" loading={form.processing} loadingText="Creating...">
                            Create Activity
                        </PrimaryButton>
                        <SecondaryButton size="large" href={route('admin.activities.index')} disabled={form.processing}>
                            Cancel
                        </SecondaryButton>
                    </Stack>
                </Stack>
            </ContentCard>
        </>
    );
}
