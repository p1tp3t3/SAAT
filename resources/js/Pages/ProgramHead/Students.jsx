import ProgramPicker, { programLabel } from '@/Components/Inputs/ProgramPicker';
import StudentAttendanceTable from '@/Components/Lists/StudentAttendanceTable';
import PageHeader from '@/Components/Others/PageHeader';
import PageMeta from '@/Components/Others/PageMeta';

/**
 * Program Head: the students of their programs with attendance numbers and predicted risk.
 */
export default function Students({ programs, selectedProgram, students }) {
    return (
        <>
            <PageMeta title="Students" />
            <PageHeader
                title="Students"
                subtitle={`Students of ${programLabel(programs, selectedProgram)}`}
                action={<ProgramPicker programs={programs} selected={selectedProgram} />}
            />
            <StudentAttendanceTable
                list={students}
                analyticsHref={(student) => route('program-head.students.analytics', student.id)}
                searchPlaceholder="Search students..."
                empty="No students in these programs yet."
            />
        </>
    );
}
