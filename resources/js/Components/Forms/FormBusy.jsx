import { createContext, useContext } from 'react';

const FormBusyContext = createContext(false);

/**
 * Marks everything inside as "saving": every input component (TextInput, SelectInput, Checkbox,
 * FileInput, the activity field groups...) reads it and shows itself disabled.
 * ModalForm and ContentCard set it for you through their `busy` prop.
 */
export default function FormBusy({ busy = false, children }) {
    const parentBusy = useContext(FormBusyContext);

    return <FormBusyContext.Provider value={Boolean(busy || parentBusy)}>{children}</FormBusyContext.Provider>;
}

/** True while the surrounding form is saving. */
export function useFormBusy() {
    return useContext(FormBusyContext);
}
