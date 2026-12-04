import ProgramActivityTable from '@/Components/Lists/ProgramActivityTable';
import ProgramPicker, { programLabel } from '@/Components/Inputs/ProgramPicker';
import PageHeader from '@/Components/Others/PageHeader';
import PageMeta from '@/Components/Others/PageMeta';

/**
 * Program Head: every activity open to their programs, with how their students attended it.
 */
export default function Attendance({ programs, selectedProgram, activities }) {
    const query = selectedProgram ? { program: selectedProgram } : {};

    return (
        <>
            <PageMeta title="Attendance" />
            <PageHeader
                title="Attendance Monitoring"
                subtitle={`Activities open to ${programLabel(programs, selectedProgram)}`}
                action={<ProgramPicker programs={programs} selected={selectedProgram} />}
            />
            <ProgramActivityTable list={activities} query={query} />
        </>
    );
}
