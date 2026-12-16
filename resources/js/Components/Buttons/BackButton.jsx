import ActionButton from '@/Components/Buttons/ActionButton';
import Icon from '@/Components/Others/Icon';

/**
 * "Back" to the page a detail page was opened from (e.g. Activities → an activity → its analytics), for the
 * title bar: <PageHeader action={<BackButton href={...} />} />.
 */
export default function BackButton({ href, label = 'Back' }) {
    return (
        <ActionButton href={href} icon={<Icon name="arrowLeft" className="h-4 w-4" />}>
            {label}
        </ActionButton>
    );
}
