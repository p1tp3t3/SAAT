import Notice from '@/Components/Others/Notice';
import { createContext, useCallback, useContext, useState } from 'react';

const NoticeContext = createContext(null);

/**
 * App-wide pop-up message (bottom right). Wrap the app once (see app.jsx), then:
 *
 *   const notify = useNotice();
 *   notify('This program is in use.', 'error');
 *
 * severity: success | info | warning | error. options: { position: 'top-right' } (default bottom right).
 */
export default function NoticeProvider({ children }) {
    const [notice, setNotice] = useState(null);

    const notify = useCallback((message, severity = 'success', options = {}) => setNotice({ message, severity, position: options.position, key: Date.now(), open: true }), []);
    // closing keeps the message until the slide-out has finished
    const close = useCallback(() => setNotice((current) => (current ? { ...current, open: false } : current)), []);

    return (
        <NoticeContext.Provider value={notify}>
            {children}
            <Notice key={notice?.key} open={notice?.open} message={notice?.message} severity={notice?.severity} position={notice?.position} onClose={close} />
        </NoticeContext.Provider>
    );
}

export function useNotice() {
    const notify = useContext(NoticeContext);
    if (!notify) {
        throw new Error('useNotice() must be used inside <NoticeProvider>.');
    }
    return notify;
}
