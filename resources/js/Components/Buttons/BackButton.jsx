import ActionButton from '@/Components/Buttons/ActionButton';
import Icon from '@/Components/Others/Icon';
import { usePageMetaSlot } from '@/Components/Others/PageMeta';
import { useLayoutEffect } from 'react';

/**
 * "Back" to the page a detail page was opened from (e.g. Activities → an activity → its analytics). Given among the title
 * bar's actions (<PageHeader action={<BackButton href={...} />} />), the signed-in layout shows it as a round arrow at the
 * end of the title bar (label: its tooltip); outside a layout it is a button where it is.
 */
export default function BackButton({ href, label = 'Back' }) {
    const setSlot = usePageMetaSlot();

    useLayoutEffect(() => {
        if (!setSlot) {
            return undefined;
        }
        setSlot('back', { href, label });
        return () => setSlot('back', null);
    }, [setSlot, href, label]);

    if (setSlot) {
        return null;
    }

    return (
        <ActionButton href={href} icon={<Icon name="arrowLeft" className="h-4 w-4" />}>
            {label}
        </ActionButton>
    );
}
