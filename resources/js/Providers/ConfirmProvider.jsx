import ConfirmDialog from '@/Components/Modals/ConfirmDialog';
import { createContext, useCallback, useContext, useRef, useState } from 'react';

const ConfirmContext = createContext(null);

/**
 * One confirmation dialog for the whole app. Wrap the app once (see app.jsx), then in any component:
 *
 *   const confirm = useConfirm();
 *   if (!(await confirm({ title: 'Create user?', message: 'Create an account for Ana?', confirmLabel: 'Create' }))) return;
 *
 * Options: title, message (text or node), confirmLabel, cancelLabel, tone ('primary' for create / edit, 'danger' for delete).
 * Resolves true when confirmed, false when cancelled or closed.
 */
export default function ConfirmProvider({ children }) {
    // the open request; it stays (open: false) while the dialog fades out, so the dialog does not lose its
    // title, wording and colours mid-animation
    const [request, setRequest] = useState(null);
    const resolver = useRef(null);

    const confirm = useCallback(
        (options = {}) =>
            new Promise((resolve) => {
                resolver.current = resolve;
                setRequest({ tone: 'primary', confirmLabel: 'Confirm', cancelLabel: 'Cancel', title: 'Are you sure?', ...options, open: true });
            }),
        [],
    );

    const finish = (answer) => {
        resolver.current?.(answer);
        resolver.current = null;
        setRequest((current) => (current ? { ...current, open: false } : null));
    };

    return (
        <ConfirmContext.Provider value={confirm}>
            {children}
            <ConfirmDialog
                open={Boolean(request?.open)}
                title={request?.title}
                tone={request?.tone}
                confirmLabel={request?.confirmLabel}
                cancelLabel={request?.cancelLabel}
                onConfirm={() => finish(true)}
                onClose={() => finish(false)}
                // cleared only once it has closed (a new request that opened meanwhile is kept)
                onExited={() => setRequest((current) => (current?.open ? current : null))}
            >
                {request?.message}
            </ConfirmDialog>
        </ConfirmContext.Provider>
    );
}

/** Ask before a create / edit / delete: `await confirm({ title, message, confirmLabel, tone })` → true / false. */
export function useConfirm() {
    const confirm = useContext(ConfirmContext);
    if (!confirm) {
        throw new Error('useConfirm() must be used inside <ConfirmProvider>.');
    }
    return confirm;
}

/** Ready-made wording for the usual cases. */
export const confirmCreate = (thing, name) => ({
    title: `Create ${thing}?`,
    message: name ? (
        <>
            Create the {thing} <strong>{name}</strong>?
        </>
    ) : (
        `Create this ${thing}?`
    ),
    confirmLabel: 'Create',
    tone: 'primary',
});

export const confirmUpdate = (thing, name) => ({
    title: 'Save changes?',
    message: name ? (
        <>
            Save your changes to the {thing} <strong>{name}</strong>?
        </>
    ) : (
        `Save your changes to this ${thing}?`
    ),
    confirmLabel: 'Save Changes',
    tone: 'primary',
});
