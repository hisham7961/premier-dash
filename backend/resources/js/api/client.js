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

/* What it is called when the server was not reached, or answered with nothing a reader can use. */
let failureWords = { unreached: 'network_unreachable', unreadable: 'unreadable_answer' };

export function setRequestLocale(locale, words = failureWords) {
    requestLocale = locale || null;
    failureWords = words;
}

/** Why a request failed, as a sentence in the language on screen. */
function sentenceOf(status, payload) {
    if (status === 0) return failureWords.unreached;

    return (requestLocale === 'ar' && payload?.message_ar) || payload?.message || failureWords.unreadable;
}

/*
 * The companies the reader is looking at, named on every request that does not name its own.
 * The filter store sets this, for the same one-way reason as the locale above.
 */
let requestScope = () => [];

export function setRequestScope(read) {
    requestScope = typeof read === 'function' ? read : () => [];
}

/*
 * The legal entity somebody from outside is reading. They are answered for one at a time, and one
 * who is engaged for two has to say which wherever an address names none. The auth store sets this.
 */
let requestEntity = () => null;

export function setRequestEntity(read) {
    requestEntity = typeof read === 'function' ? read : () => null;
}

/** Addresses of the center that say themselves which entity they are about, or list them all. */
const NAMES_AN_ENTITY = /^\/legal\/(entities|portal)(\/|$)/;

function entityFor(path, params, body) {
    if (!path.startsWith('/legal/') || NAMES_AN_ENTITY.test(path)) return null;
    if ([params, body].some((said) => said?.entities !== undefined || said?.legal_entity_id !== undefined)) return null;

    return requestEntity();
}

/** The query a request goes out with: its own, plus the reader's companies where it is silent. */
export function scopedParams(path, params, body) {
    // Signing in and the session itself are about the reader, not about any company.
    if (path.startsWith('/auth/') || params?.companies !== undefined || body?.companies !== undefined) {
        return params;
    }

    const companies = requestScope() ?? [];
    const entity = entityFor(path, params, body);
    const narrowed = entity === null ? params : { ...params, entities: entity };

    return companies.length > 0 ? { ...narrowed, companies } : narrowed;
}

const TOKEN_KEY = 'premier.token';
const TOKEN_EXPIRY_KEY = 'premier.token_expires_at';

/** Thrown for every non-2xx response, carrying the API's own error shape. Its message is for the reader. */
export class ApiError extends Error {
    constructor(status, payload) {
        super(sentenceOf(status, payload));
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

    /** The token is fine; the password has not been confirmed inside the window. */
    get needsReauth() {
        return this.status === 403 && this.error === 'reauth_required';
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

/*
 * Administrative acts sit behind a re-authentication window (SEC-03). The server answers 403
 * with `reauth_required`, which is not a sign-out and must not be treated as one: the token
 * is still good, the password simply has not been typed lately. The shell registers a handler
 * that raises the password prompt and resolves true once the window is open again, and the
 * request that provoked it is sent a second time. Only once: a second refusal is reported to
 * the caller rather than looping.
 */
let onReauthRequired = async () => false;

export function setReauthHandler(handler) {
    onReauthRequired = handler;
}

/**
 * Ask for the confirmation an act takes before the act is sent.
 *
 * For the few whose refusals are written down. Sent without it, each of them would stand on the audit
 * trail as an attempt that was turned away.
 *
 * @returns {Promise<boolean>} whether it was given
 */
export const confirmIdentity = (asked = {}) => onReauthRequired(new ApiError(403, { error: 'reauth_required', ...asked }));

/*
 * What somebody from outside may open can end while they have a page open, and being refused is how
 * this tab hears of it. The auth store reads again what they are engaged for before the page is told,
 * so that no page says that a permission is missing where an engagement has ended.
 */
let onForbidden = async () => {};

export function setForbiddenHandler(handler) {
    onForbidden = handler;
}

/** Hand a refusal to whoever asked, once everybody else who has to know of it does. `heard` where its mark said so already. */
async function refuse(error, path, heard = false) {
    if (error.isForbidden && !error.needsReauth && !heard) await onForbidden(error, path);
    throw error;
}

/*
 * Every signed-in answer says under which rights it was given. The auth store compares that with what it
 * holds, and where the two differ it reads again who this is before it says so.
 */
let onAuthority = async () => false;

export function setAuthorityHandler(handler) {
    onAuthority = handler;
}

/*
 * Advice lets the operation through and is said beside the answer, which may be a file with no room
 * in it for a sentence. The shell registers what shows it, so that no page has to remember to. An
 * operation that was stopped needs nothing here: it is an error with a message.
 */
let onAdvised = () => {};

export function setAdviceHandler(handler) {
    onAdvised = handler;
}

function passOnAdvice(response) {
    const said = response.headers?.get('X-Guardrail-Message');
    if (!said) return;

    try {
        onAdvised(decodeURIComponent(said));
    } catch (error) {
        // Cut short on the way. What it was said about has gone ahead, and is not to look as if it had failed.
        if (!(error instanceof URIError)) throw error;
    }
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
        // In an address it would stand as "[object Object]" and be passed over there: the parameters lie one step too deep.
        if (typeof value === 'object') throw new TypeError(`"${key}" is no value of an address`);
        search.append(key, String(value));
    });

    const text = search.toString();
    return text ? `?${text}` : '';
}

async function request(method, path, { body = null, params = null, signal = null, raw = false, retried = false, askedAgain = false } = {}) {
    const headers = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    };

    if (requestLocale) headers['X-Locale'] = requestLocale;

    const token = getToken();
    if (token) headers.Authorization = `Bearer ${token}`;

    // An upload goes as multipart, and the browser has to set that header itself: the
    // boundary is part of the content type and only fetch knows what it chose. Setting
    // `application/json` here, or stringifying a FormData, sends an empty body with a
    // confident header on it.
    const isForm = typeof FormData !== 'undefined' && body instanceof FormData;

    if (body !== null && !isForm) headers['Content-Type'] = 'application/json';

    let response;
    try {
        response = await fetch(BASE + path + queryString(scopedParams(path, params, body) ?? {}), {
            method,
            headers,
            signal,
            credentials: 'same-origin',
            body: body === null ? undefined : isForm ? body : JSON.stringify(body),
        });
    } catch (cause) {
        if (cause?.name === 'AbortError') throw cause;
        // A network failure is not a server error: the UI says "no connection", not "500".
        throw new ApiError(0, { error: 'network' });
    }

    if (response.ok) passOnAdvice(response);

    /** A refusal ends the session it was sent with, and none that somebody has opened since. */
    const endsTheSession = (error) => {
        if (!error.isUnauthenticated || getToken() !== token) return;
        setToken(null);
        onUnauthenticated(error);
    };

    /*
     * Rights that are not the ones the page was drawn with. What was read is dropped and asked for once
     * more, now that the menus are right: it may be an answer from before, that came late. What was
     * written stands as it is, for doing it twice is worse than hearing of it once.
     */
    const mark = response.headers?.get?.('X-Authority') ?? null;
    if (mark !== null && !path.startsWith('/auth/') && getToken() === token && (await onAuthority(mark)) && response.ok && method === 'GET' && !askedAgain) {
        signal?.throwIfAborted();

        return request(method, path, { body, params, signal, raw, retried, askedAgain: true });
    }

    if (raw) {
        if (response.ok) return response;

        const error = new ApiError(response.status, await safeJson(response));
        endsTheSession(error);

        if (error.needsReauth && !retried && (await onReauthRequired(error))) {
            return request(method, path, { body, params, signal, raw, retried: true, askedAgain });
        }

        return refuse(error, path, mark !== null);
    }

    const payload = await safeJson(response);

    if (!response.ok) {
        const error = new ApiError(response.status, payload);
        endsTheSession(error);
        if (error.needsReauth && !retried) {
            const confirmed = await onReauthRequired(error);
            if (confirmed) {
                return request(method, path, { body, params, signal, raw, retried: true, askedAgain });
            }
        }

        return refuse(error, path, mark !== null);
    }

    return payload;
}

async function safeJson(response) {
    const text = await response.text();
    if (!text) return null;
    try {
        return JSON.parse(text);
    } catch {
        // A page some server in between wrote for a browser. None of it is for the reader.
        return null;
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
