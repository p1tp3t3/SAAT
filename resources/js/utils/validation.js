/**
 * Frontend checks run before a form is sent, so a missing or wrong field shows its message under the MUI field
 * right away (red outline and helper text), worded like Laravel's. The server still checks everything.
 *
 *   if (!checkForm(form, { title: required('activity title'), email: email() })) return;
 */

export const isEmpty = (value) => value === null || value === undefined || (typeof value === 'string' && value.trim() === '') || (Array.isArray(value) && value.length === 0);

/** The field must be filled in (an array must have an item). */
export const required = (label) => (value) => (isEmpty(value) ? `The ${label} field is required.` : null);

/** Required and a valid email address. */
export const email =
    (label = 'email') =>
    (value) =>
        isEmpty(value) ? `The ${label} field is required.` : /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(value).trim()) ? null : `The ${label} field must be a valid email address.`;

/** Must be checked (a checkbox). */
export const accepted = (label) => (value) => (value ? null : `The ${label} must be accepted.`);

/** { field: message } for the rules that fail; a rule that is false / null is skipped (e.g. a field not shown). */
export function validate(data, rules) {
    return Object.fromEntries(
        Object.entries(rules)
            .filter(([, rule]) => typeof rule === 'function')
            .map(([field, rule]) => [field, rule(data[field], data)])
            .filter(([, message]) => message),
    );
}

/**
 * Checks form.data (an Inertia useForm or useServiceForm) and puts the messages on the form's errors.
 * True when everything passes.
 */
export function checkForm(form, rules) {
    const errors = validate(form.data, rules);
    // only the checked fields: other messages (e.g. from the server, on another step) stay
    form.clearErrors(...Object.keys(rules));
    if (Object.keys(errors).length === 0) {
        return true;
    }
    if (form.setError) {
        form.setError(errors);
    } else {
        form.setErrors(errors);
    }
    return false;
}
