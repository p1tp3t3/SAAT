import ProgramPicker, { TermPicker, YearLevelPicker } from '@/Components/Inputs/ProgramPicker';
import StudentAttendanceTable from '@/Components/Lists/StudentAttendanceTable';
import PageHeader from '@/Components/Others/PageHeader';
import PageMeta from '@/Components/Others/PageMeta';

/**
 * Activity Organizer: the participants their activities are open to, with attendance at those activities and the
 * rolling average (all programs, or one picked).
 */
export default function Participants({ programs, selectedProgram, selectedYearLevel, schoolYears, selectedSchoolYear, selectedSemester, activityCount, participants }) {
    const program = programs.find((item) => item.id === selectedProgram);
    const subtitle = `Students of the ${activityCount} ${activityCount === 1 ? 'activity' : 'activities'} you manage · ${program ? program.abbreviation : 'all programs'}`;

    return (
        <>
            <PageMeta title="Students" />
            <PageHeader title="Students" subtitle={subtitle} />
            <StudentAttendanceTable
                filter={
                    <>
                        <ProgramPicker programs={programs} selected={selectedProgram} allLabel="All programs" />
                        <YearLevelPicker selected={selectedYearLevel} />
                        <TermPicker schoolYears={schoolYears} selectedSchoolYear={selectedSchoolYear} selectedSemester={selectedSemester} />
                    </>
                }
                list={participants}
                label="Student"
                searchPlaceholder="Search students..."
                empty="No students for your activities yet."
            />
        </>
    );
}
