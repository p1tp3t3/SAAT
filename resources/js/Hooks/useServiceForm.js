import { ServiceError } from '@/Services/Service';
import { useCallback, useRef, useState } from 'react';

/**
 * Form state for submitting through a service (axios). Shaped like Inertia's useForm so the
 * field components (data / setData / errors / processing) work with either.
 *
 *   const form = useServiceForm({ program_name: '', abbreviation: '' });
 *   form.submit(() => programService.create(form.data), { onSuccess: (result) => ... });
 *
 * - errors: Laravel validation errors, one message per field ({ field: 'message' })
 * - error:  a message that is not about one field (refused action, server error, offline)
 */
export default function useServiceForm(initialData = {}) {
    const initial = useRef(initialData);
    const [data, setDataState] = useState(initialData);
    const [errors, setErrors] = useState({});
    const [error, setError] = useState(null);
    const [processing, setProcessing] = useState(false);
    const [recentlySuccessful, setRecentlySuccessful] = useState(false);

    /** setData('field', value) | setData({ ...all }) | setData((current) => next) */
    const setData = useCallback((keyOrValues, value) => {
        if (typeof keyOrValues === 'function') {
            setDataState(keyOrValues);
        } else if (typeof keyOrValues === 'object' && keyOrValues !== null) {
            setDataState(keyOrValues);
        } else {
            setDataState((current) => ({ ...current, [keyOrValues]: value }));
            // a changed field drops its message
            setErrors((current) => (keyOrValues in current ? Object.fromEntries(Object.entries(current).filter(([key]) => key !== keyOrValues)) : current));
        }
    }, []);

    const clearErrors = useCallback((...fields) => {
        setError(null);
        setErrors((current) => (fields.length ? Object.fromEntries(Object.entries(current).filter(([key]) => !fields.includes(key))) : {}));
    }, []);

    const reset = useCallback((...fields) => {
        setDataState((current) => (fields.length ? { ...current, ...Object.fromEntries(fields.map((key) => [key, initial.current[key]])) } : initial.current));
    }, []);

    /**
     * Runs request() (a service call). onSuccess(result) after it resolves; onError(errors, serviceError) when it fails.
     * Resolves with the result, or null on failure (the errors are already on the form).
     */
    const submit = useCallback(async (request, { onSuccess, onError } = {}) => {
        setProcessing(true);
        setErrors({});
        setError(null);
        try {
            const result = await request();
            setRecentlySuccessful(true);
            setTimeout(() => setRecentlySuccessful(false), 2000);
            await onSuccess?.(result);
            return result;
        } catch (thrown) {
            const failure = ServiceError.from(thrown);
            const fieldErrors = Object.fromEntries(Object.entries(failure.errors).map(([field, messages]) => [field, Array.isArray(messages) ? messages[0] : messages]));
            setErrors(fieldErrors);
            if (Object.keys(fieldErrors).length === 0) {
                setError(failure.message);
            }
            onError?.(fieldErrors, failure);
            return null;
        } finally {
            setProcessing(false);
        }
    }, []);

    return { data, setData, errors, error, processing, recentlySuccessful, submit, reset, clearErrors, setErrors };
}

/**
 * Message for an onError pop-up: a nudge to the highlighted fields for validation errors,
 * otherwise what the server said (refused action, server error, offline).
 */
export function submitErrorMessage(fieldErrors, failure) {
    const count = Object.keys(fieldErrors ?? {}).length;
    if (count > 0) {
        return count === 1 ? 'Please check the highlighted field.' : `Please check the ${count} highlighted fields.`;
    }
    return failure?.message ?? 'Something went wrong. Please try again.';
}
