import ProgramPicker, { TermPicker, YearLevelPicker, programLabel } from '@/Components/Inputs/ProgramPicker';
import StudentAttendanceTable from '@/Components/Lists/StudentAttendanceTable';
import PageHeader from '@/Components/Others/PageHeader';
import PageMeta from '@/Components/Others/PageMeta';

/**
 * Program Head: the students of their programs with attendance numbers and their rolling average.
 */
export default function Students({ programs, selectedProgram, selectedYearLevel, schoolYears, selectedSchoolYear, selectedSemester, students }) {
    return (
        <>
            <PageMeta title="Students" />
            <PageHeader title="Students" subtitle={`Students of ${programLabel(programs, selectedProgram)}`} />
            <StudentAttendanceTable
                filter={
                    <>
                        <ProgramPicker programs={programs} selected={selectedProgram} />
                        <YearLevelPicker selected={selectedYearLevel} />
                        <TermPicker schoolYears={schoolYears} selectedSchoolYear={selectedSchoolYear} selectedSemester={selectedSemester} />
                    </>
                }
                list={students}
                searchPlaceholder="Search students..."
                empty="No students in these programs yet."
            />
        </>
    );
}
