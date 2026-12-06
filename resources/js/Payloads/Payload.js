/**
 * Parent class of SAAT's complex request payloads (Payloads/<Area>/<Name>Payload.js): the form's values turned
 * into what the server expects, and sent as JSON or as multipart form data (files) without the caller choosing.
 *
 *   export default class CheckInPayload extends Payload {
 *       static multipart = true;
 *       toObject() { return { user_id: this.data.userId, face_photo: Payload.file(this.data.photo, 'attendance.jpg') }; }
 *   }
 *
 *   // in a service (Service.request turns a Payload into its body)
 *   checkIn(activityId, details) { return this.sendPostData('activities.attendance.scan', activityId, new CheckInPayload(details)); }
 *
 * In the form data, nested values take Laravel's bracket names: objects key[field], arrays of objects key[i][field],
 * arrays of plain values key[]. null becomes '' (Laravel reads it as null), booleans 1 / 0, dates ISO 8601, and
 * undefined is left out. An empty array sends nothing (form data has no way to say it).
 */
export default class Payload {
    /** Always sent as form data (otherwise only when it holds a file). */
    static multipart = false;

    /** data: the raw values (usually the form's); options: whatever the child class needs to shape them. */
    constructor(data = {}, options = {}) {
        this.data = data;
        this.options = options;
        this.spoofedMethod = null;
    }

    /** new Payload(data, options), for chaining: ActivityPayload.from(form.data).as('PUT'). */
    static from(data = {}, options = {}) {
        return new this(data, options);
    }

    /** A Blob as a named file (a Blob alone would be uploaded as "blob"); null stays null. */
    static file(blob, name) {
        if (!blob) {
            return null;
        }
        if (blob instanceof File) {
            return blob;
        }
        return new File([blob], name, { type: blob.type || 'application/octet-stream' });
    }

    /**
     * Sends a POST that Laravel treats as PUT / PATCH / DELETE (_method): PHP only reads uploaded files on a POST,
     * so an update with files is a POST with _method=PUT.
     */
    as(method) {
        this.spoofedMethod = method ? String(method).toUpperCase() : null;
        return this;
    }

    /** The fields as the server expects them. Child classes shape this.data here. */
    toObject() {
        return { ...this.data };
    }

    /** Whether it holds a file anywhere (a File or Blob, nested included). */
    hasFiles() {
        return containsFile(this.toObject());
    }

    /** The fields as multipart form data (with _method when spoofed). */
    toFormData() {
        const form = new FormData();
        Object.entries(this.toObject()).forEach(([key, value]) => append(form, key, value));
        if (this.spoofedMethod) {
            form.append('_method', this.spoofedMethod);
        }
        return form;
    }

    /** What is sent: form data when multipart or holding a file, otherwise a plain object (JSON). */
    body() {
        if (this.constructor.multipart || this.hasFiles()) {
            return this.toFormData();
        }
        const object = this.toObject();
        return this.spoofedMethod ? { ...object, _method: this.spoofedMethod } : object;
    }

    /** JSON.stringify(payload) gives the fields. */
    toJSON() {
        return this.toObject();
    }
}

const isPlainObject = (value) => value !== null && typeof value === 'object' && !(value instanceof Blob) && !(value instanceof Date) && !Array.isArray(value);

function containsFile(value) {
    if (value instanceof Blob) {
        return true;
    }
    if (Array.isArray(value)) {
        return value.some(containsFile);
    }
    if (isPlainObject(value)) {
        return Object.values(value).some(containsFile);
    }
    return false;
}

/** Appends one value under its bracket name (nested values recursively). */
function append(form, key, value) {
    if (value === undefined) {
        return;
    }
    if (value === null) {
        form.append(key, '');
    } else if (value instanceof Blob) {
        form.append(key, value, value instanceof File ? value.name : 'blob');
    } else if (typeof value === 'boolean') {
        form.append(key, value ? '1' : '0');
    } else if (value instanceof Date) {
        form.append(key, value.toISOString());
    } else if (Array.isArray(value)) {
        value.forEach((item, index) => append(form, Array.isArray(item) || isPlainObject(item) ? `${key}[${index}]` : `${key}[]`, item));
    } else if (isPlainObject(value)) {
        Object.entries(value).forEach(([field, fieldValue]) => append(form, `${key}[${field}]`, fieldValue));
    } else {
        form.append(key, String(value));
    }
}
