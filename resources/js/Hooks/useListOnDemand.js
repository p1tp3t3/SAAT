import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

/**
 * A page prop the server only sends when asked (Inertia::optional), e.g. the list of a clicked stat card. prop: its name
 * (null: none wanted now), value: what the page has of it. Asks for it when it is missing, and again when the page came
 * without it (another filter). Returns what its table needs: the rows, and while they are on the way, its texts.
 */
export function useListOnDemand(prop, value) {
    const [failed, setFailed] = useState(false);
    const missing = Boolean(prop) && !value;

    useEffect(() => {
        if (missing) {
            let loaded = false;
            setFailed(false);
            router.reload({ only: [prop], onSuccess: () => (loaded = true), onFinish: () => setFailed(!loaded) });
        }
    }, [missing, prop]);

    return {
        rows: value ?? [],
        waiting: missing ? { countLabel: '', empty: failed ? 'The list could not be loaded. Click the card again.' : 'Loading...' } : {},
    };
}
