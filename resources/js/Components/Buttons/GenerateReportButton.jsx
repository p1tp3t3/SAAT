import ActionButton from '@/Components/Buttons/ActionButton';
import Icon from '@/Components/Others/Icon';

/** "Generate Report": the record's PDF report, opened in a new tab (where it can be printed or downloaded). */
export default function GenerateReportButton({ href, label = 'Generate Report' }) {
    return (
        <ActionButton component="a" href={href} target="_blank" rel="noopener noreferrer" icon={<Icon name="document" className="h-4 w-4" />}>
            {label}
        </ActionButton>
    );
}
