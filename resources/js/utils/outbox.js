/**
 * The attendance a kiosk could not send yet, kept in the browser's storage on this device (IndexedDB: localStorage only
 * holds a few photos). It survives closing the browser.
 *
 * entry: { clientId, activityId, submitUrl, idNumber, slot, photo (Blob), submittedAt (ms), refused? (why the server refused it) }
 */
const DATABASE = 'saat-kiosk';
const STORE = 'attendance';

const open = () =>
    new Promise((resolve, reject) => {
        const request = indexedDB.open(DATABASE, 1);
        request.onupgradeneeded = () => request.result.createObjectStore(STORE, { keyPath: 'clientId' });
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    });

async function run(mode, action) {
    const database = await open();
    try {
        return await new Promise((resolve, reject) => {
            const transaction = database.transaction(STORE, mode);
            const request = action(transaction.objectStore(STORE));
            transaction.oncomplete = () => resolve(request.result);
            transaction.onerror = () => reject(transaction.error);
            transaction.onabort = () => reject(transaction.error);
        });
    } finally {
        database.close();
    }
}

export const outbox = {
    /** Every entry, the oldest first (a Time In is sent before its Time Out). */
    all: async () => (await run('readonly', (store) => store.getAll())).sort((a, b) => a.submittedAt - b.submittedAt),
    save: (entry) => run('readwrite', (store) => store.put(entry)),
    remove: (clientId) => run('readwrite', (store) => store.delete(clientId)),
};
