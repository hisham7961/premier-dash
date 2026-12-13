/*
 * The one place the browser talks to the API.
 *
 * Token handling, in one sentence: the bearer token lives in sessionStorage, so it is gone
 * when the tab closes and is never shared with another origin. That is a deliberate choice
 * over localStorage — an executive dashboard left open on a shared machine should not stay
 * signed in forever — and over a cookie, which would need its own CSRF handling for an API
 * that is otherwise stateless. The token is a session credential; the Odoo API key never
 * reaches the browser at all, in any form.
 */

const BASE = window.__PREMIER__?.apiBase ?? '/api/v1';

/*
 * The language the reader is currently looking at, sent with every request as X-Locale.
 * Without it the server falls back to the signed-in user's saved preference, and a reader
 * who switches the interface to English keeps receiving Arabic notification text. The i18n
 * module sets this; the client does not import it, so the dependency runs one way only.
 */
let requestLocale = null;

export function setRequestLocale(locale) {
    requestLocale = locale || null;
}
const TOKEN_KEY = 'premier.token';
const TOKEN_EXPIRY_KEY = 'premier.token_expires_at';

/** Thrown for every non-2xx response, carrying the API's own error shape. */
export class ApiError extends Error {
    constructor(status, payload) {
        super(payload?.message || `Request failed with status ${status}`);
        this.name = 'ApiError';
        this.status = status;
        this.error = payload?.error ?? null;
        this.errors = payload?.errors ?? null;
        this.payload = payload ?? null;
    }

    get isUnauthenticated() {
        return this.status === 401;
    }

    get isForbidden() {
        return this.status === 403;
    }

    get isValidation() {
        return this.status === 422;
    }

    /** The first message for a field, for inline form errors. */
    fieldError(field) {
        return this.errors?.[field]?.[0] ?? null;
    }
}

let onUnauthenticated = () => {};

export function setUnauthenticatedHandler(handler) {
    onUnauthenticated = handler;
}

export function getToken() {
    return sessionStorage.getItem(TOKEN_KEY);
}

export function setToken(token, expiresAt = null) {
    if (token) {
        sessionStorage.setItem(TOKEN_KEY, token);
        if (expiresAt) sessionStorage.setItem(TOKEN_EXPIRY_KEY, expiresAt);
    } else {
        sessionStorage.removeItem(TOKEN_KEY);
        sessionStorage.removeItem(TOKEN_EXPIRY_KEY);
    }
}

export function tokenExpiresAt() {
    return sessionStorage.getItem(TOKEN_EXPIRY_KEY);
}

/** Build a query string, dropping empty values and expanding arrays as companies[]. */
export function queryString(params = {}) {
    const search = new URLSearchParams();

    Object.entries(params).forEach(([key, value]) => {
        if (value === null || value === undefined || value === '') return;
        if (Array.isArray(value)) {
            value.forEach((item) => search.append(`${key}[]`, String(item)));
            return;
        }
        if (typeof value === 'boolean') {
            search.append(key, value ? '1' : '0');
            return;
        }
        search.append(key, String(value));
    });

    const text = search.toString();
    return text ? `?${text}` : '';
}

async function request(method, path, { body = null, params = null, signal = null, raw = false } = {}) {
    const headers = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    };

    if (requestLocale) headers['X-Locale'] = requestLocale;

    const token = getToken();
    if (token) headers.Authorization = `Bearer ${token}`;
    if (body !== null) headers['Content-Type'] = 'application/json';

    let response;
    try {
        response = await fetch(BASE + path + (params ? queryString(params) : ''), {
            method,
            headers,
            signal,
            credentials: 'same-origin',
            body: body === null ? undefined : JSON.stringify(body),
        });
    } catch (cause) {
        if (cause?.name === 'AbortError') throw cause;
        // A network failure is not a server error: the UI says "no connection", not "500".
        throw new ApiError(0, { error: 'network', message: 'network_unreachable' });
    }

    if (raw) {
        if (!response.ok) throw new ApiError(response.status, await safeJson(response));
        return response;
    }

    const payload = await safeJson(response);

    if (!response.ok) {
        const error = new ApiError(response.status, payload);
        if (error.isUnauthenticated) {
            setToken(null);
            onUnauthenticated(error);
        }
        throw error;
    }

    return payload;
}

async function safeJson(response) {
    const text = await response.text();
    if (!text) return null;
    try {
        return JSON.parse(text);
    } catch {
        return { message: text.slice(0, 200) };
    }
}

export const api = {
    get: (path, options) => request('GET', path, options),
    post: (path, body, options) => request('POST', path, { ...options, body: body ?? {} }),
    put: (path, body, options) => request('PUT', path, { ...options, body: body ?? {} }),
    patch: (path, body, options) => request('PATCH', path, { ...options, body: body ?? {} }),
    delete: (path, options) => request('DELETE', path, options),
    raw: (path, options) => request('GET', path, { ...options, raw: true }),
};
