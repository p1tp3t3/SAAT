import ProgramPicker, { SectionPicker, TermPicker, YearLevelPicker } from '@/Components/Inputs/ProgramPicker';
import StudentAttendanceTable from '@/Components/Lists/StudentAttendanceTable';
import PageHeader from '@/Components/Others/PageHeader';
import PageMeta from '@/Components/Others/PageMeta';

/**
 * Activity Organizer: the students their activities are open to, with attendance at those activities and the
 * rolling average (all programs, or one picked).
 */
export default function Students({
    programs,
    selectedProgram,
    selectedYearLevel,
    sections,
    selectedSection,
    schoolYears,
    selectedSchoolYear,
    selectedSemester,
    activityCount,
    students,
}) {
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
                        <SectionPicker sections={sections} selected={selectedSection} />
                        <TermPicker schoolYears={schoolYears} selectedSchoolYear={selectedSchoolYear} selectedSemester={selectedSemester} />
                    </>
                }
                list={students}
                label="Student"
                searchPlaceholder="Search students..."
                empty="No students for your activities yet."
            />
        </>
    );
}
