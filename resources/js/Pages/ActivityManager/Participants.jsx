import ProgramPicker from '@/Components/Inputs/ProgramPicker';
import StudentAttendanceTable from '@/Components/Lists/StudentAttendanceTable';
import PageHeader from '@/Components/Others/PageHeader';
import PageMeta from '@/Components/Others/PageMeta';

/**
 * Activity Manager: the participants their activities are open to, with attendance at those activities and the
 * predicted risk (all programs, or one picked).
 */
export default function Participants({ programs, selectedProgram, activityCount, participants }) {
    const program = programs.find((item) => item.id === selectedProgram);
    const subtitle = `Participants of the ${activityCount} ${activityCount === 1 ? 'activity' : 'activities'} you manage · ${program ? program.abbreviation : 'all programs'}`;

    return (
        <>
            <PageMeta title="Participants" />
            <PageHeader title="Participants" subtitle={subtitle} action={<ProgramPicker programs={programs} selected={selectedProgram} allLabel="All programs" />} />
            <StudentAttendanceTable
                list={participants}
                label="Participant"
                analyticsHref={(participant) => route('admin.participants.analytics', participant.id)}
                searchPlaceholder="Search participants..."
                empty="No participants for your activities yet."
            />
        </>
    );
}
