import SecondaryButton from '@/Components/Buttons/SecondaryButton';

/**
 * An action in a page's title bar (Edit, Delete, Archive, Analytics, Generate Report, Back...): all look the same, white and
 * outlined. Only the page's main action is a PrimaryButton. Pass `href` for an Inertia link. Table rows use RowActions.
 */
export default function ActionButton({ icon, children, ...props }) {
    return (
        <SecondaryButton startIcon={icon} sx={{ whiteSpace: 'nowrap' }} {...props}>
            {children}
        </SecondaryButton>
    );
}
