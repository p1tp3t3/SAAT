import RowActions from '@/Components/Buttons/RowActions';
import DataTable, { StackedCell } from '@/Components/Lists/DataTable';
import { useNotice } from '@/Components/Others/NoticeProvider';
import { programService } from '@/Services/Program/ProgramService';
import { router } from '@inertiajs/react';

/**
 * Programs with user / activity counts. archived: the archived programs, which can be restored.
 * A program nothing uses is deleted; one in use is archived (an archive button, not a red delete).
 * canManage: edit, delete / archive and restore (administrators); without it only View (activity organizers).
 */
export default function ProgramTable({ list, onEdit, onDelete, title, action, archived = false, canManage = false }) {
    const notify = useNotice();

    const restore = async (program) => {
        try {
            const data = await programService.restore(program.id);
            notify(data.message);
            router.reload({ preserveScroll: true });
        } catch (error) {
            notify(error.message, 'error');
        }
    };

    return (
        <DataTable
            title={title}
            action={action}
            columns={[
                { key: 'program_name', label: 'Program', render: (program) => <StackedCell primary={program.program_name} secondary={program.abbreviation} /> },
                { key: 'users_count', label: 'Users', align: 'center' },
                { key: 'activities_count', label: 'Activities', align: 'center' },
                {
                    key: 'actions',
                    label: 'Actions',
                    align: 'right',
                    render: (program) => {
                        const view = { label: 'View', icon: 'eye', href: route('admin.programs.show', program.id) };
                        const manage = !canManage
                            ? []
                            : archived
                              ? [{ label: 'Restore', icon: 'restore', onClick: () => restore(program) }]
                              : [
                                    { label: 'Edit', icon: 'pencil', onClick: () => onEdit(program) },
                                    program.deletable
                                        ? { label: 'Delete', icon: 'trash', danger: true, onClick: () => onDelete(program) }
                                        : { label: 'Archive', icon: 'archive', onClick: () => onDelete(program) },
                                ];

                        return <RowActions actions={[view, ...manage]} />;
                    },
                },
            ]}
            rows={list}
            searchPlaceholder="Search programs..."
            empty={archived ? 'No archived programs.' : 'No programs have been created yet.'}
        />
    );
}
