import { useNotice } from '@/Providers/NoticeProvider';
import { usePage } from '@inertiajs/react';
import { useEffect } from 'react';

/**
 * The server's message after an action (the session flash: success / error / info, and a general error, if any),
 * shown as a toast (top right) once per response. `keys` limits which ones are shown. It draws nothing on the page.
 */
export default function FlashMessages({ keys = ['success', 'error', 'info'] }) {
    const { flash = {}, errors = {} } = usePage().props;
    const notify = useNotice();

    useEffect(() => {
        // an error first (one toast at a time), then a success, then a notice
        const order = ['error', 'success', 'info'].filter((key) => keys.includes(key));
        const key = order.find((name) => flash?.[name]);
        if (errors.general) {
            notify(errors.general, 'error');
        } else if (key) {
            notify(flash[key], key);
        }
        // the flash is a new object on each response: each message shows once
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [flash, errors.general]);

    return null;
}
