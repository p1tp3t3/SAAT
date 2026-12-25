import ProgramActivityTable from '@/Components/Lists/ProgramActivityTable';
import ProgramPicker, { SectionPicker, TermPicker, YearLevelPicker, programLabel } from '@/Components/Inputs/ProgramPicker';
import PageHeader from '@/Components/Others/PageHeader';
import PageMeta from '@/Components/Others/PageMeta';

/**
 * Program Head: every activity open to their programs, with how their students attended it.
 */
export default function Attendance({ programs, selectedProgram, selectedYearLevel, sections, selectedSection, schoolYears, selectedSchoolYear, selectedSemester, activities }) {
    const query = selectedProgram ? { program: selectedProgram } : {};

    return (
        <>
            <PageMeta title="Attendance" />
            <PageHeader title="Attendance Monitoring" subtitle={`Activities open to ${programLabel(programs, selectedProgram)}`} />
            <ProgramActivityTable
                list={activities}
                query={query}
                filter={
                    <>
                        <ProgramPicker programs={programs} selected={selectedProgram} />
                        <YearLevelPicker selected={selectedYearLevel} />
                        <SectionPicker sections={sections} selected={selectedSection} />
                        <TermPicker schoolYears={schoolYears} selectedSchoolYear={selectedSchoolYear} selectedSemester={selectedSemester} />
                    </>
                }
            />
        </>
    );
}
