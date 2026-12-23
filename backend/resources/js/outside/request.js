/*
 * One request from somebody without a session.
 *
 * No token and no cookie go with it. What opens the page goes in a header or in the body and never
 * in the address, because addresses are what servers write down.
 */
import { boot } from '../boot.js';
import { either, locale, say } from './language.js';

/** Why a request was not answered. The sentence is made when it is shown, so it follows the language. */
export class Refused extends Error {
    constructor(status, payload = null) {
        super(`refused (${status})`);
        this.status = status;
        this.payload = payload;
    }

    get sentence() {
        const { details, message, message_ar: messageAr } = this.payload ?? {};

        // The reasons, where there are any: the message beside them only says that nothing was done.
        if (details?.length) return details.map(({ en, ar }) => either(en, ar)).join(' ');
        // Only what was written for a reader has its Arabic beside it.
        if (messageAr) return either(message, messageAr);
        if (this.status === 0) return say('frame.unreached');

        return say(this.status === 429 ? 'frame.tooOften' : 'frame.failed');
    }

    /** What the server said about one box of a form. */
    about(field) {
        return this.payload?.errors?.[field]?.[0] ?? null;
    }

    /** Whether this is one of the reasons. */
    is(problem) {
        return (this.payload?.problems ?? []).includes(problem);
    }

    /** Whether asking again may end differently. A link that opens nothing opens nothing the second time. */
    get passes() {
        return this.status === 0 || this.status === 429 || this.status >= 500;
    }
}

async function read(response) {
    try {
        return await response.json();
    } catch {
        // A page some server in between wrote for a browser. None of it is for the reader.
        return null;
    }
}

/**
 * @param {string} path
 * @param {{method?: string, body?: object|null, headers?: object, asFile?: boolean}} options
 * @returns {Promise<object|Response>} the answer, or the response itself where a file was asked for
 */
export async function ask(path, { method = 'GET', body = null, headers = {}, asFile = false } = {}) {
    let response;

    try {
        response = await fetch(boot.apiBase + path, {
            method,
            headers: { Accept: 'application/json', 'X-Locale': locale.value, ...(body ? { 'Content-Type': 'application/json' } : {}), ...headers },
            body: body ? JSON.stringify(body) : undefined,
            credentials: 'omit',
            cache: 'no-store',
            referrerPolicy: 'no-referrer',
        });
    } catch {
        throw new Refused(0);
    }

    if (!response.ok) throw new Refused(response.status, await read(response));

    return asFile ? response : read(response);
}
