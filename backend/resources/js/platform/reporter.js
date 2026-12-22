/*
 * Reporting a fault from the browser — V4-OPS.
 *
 * The owner asked that monitoring pick up the websites as well as the apps. This is the browser's
 * half, and its shape is governed by one rule the server also keeps: a report is scrubbed on the
 * SERVER whatever this file does. Nothing here is a privacy guarantee — a browser can be opened,
 * read and patched by whoever is sitting at it, so a guarantee that depended on this code would not
 * be one. What this file is responsible for is sending a useful report, and not making a bad
 * situation worse.
 *
 * ## It must never turn a handled error into a broken page
 *
 * Reporting happens on the unhappy path, which is the one place where new work is most likely to
 * fail: the network is already suspect, the app's own state is already wrong. Every path here
 * swallows, and no caller ever waits for the request. A reporter that threw inside an error handler
 * would turn one fault into two and lose the first.
 *
 * ## And it must not become its own incident
 *
 * A render error in a component that is re-rendered on every frame would post thousands of reports
 * a minute: the owner's monitoring bill, their server's load and their error list, all consumed by
 * one bug. So identical faults are sent once and then held back, and the whole reporter stops for
 * the session after a ceiling — the server groups by fingerprint anyway, so the thousandth copy of
 * one fault adds nothing the first did not.
 */

import { api } from '../api/client.js';

/** How many distinct faults to report in one session before falling silent. */
const SESSION_CEILING = 25;

/** How long one fault stays "already reported" before another copy is worth sending. */
const REPEAT_AFTER_MS = 5 * 60 * 1000;

const seen = new Map();
let sent = 0;
let enabled = true;

/**
 * A fault's identity, as this browser can know it.
 *
 * Kind, message and the first frame — the same three the server fingerprints on, so a fault the
 * server would group is a fault this file also counts as one. The numbers in the message are kept
 * here, and the server's own scrubbing removes them: a client that pre-grouped by scrubbed text
 * would be guessing at the server's rules, and the two would drift.
 */
function identityOf(kind, message, trace) {
    return `${String(kind)}|${String(message).slice(0, 200)}|${trace?.[0] ?? ''}`;
}

/**
 * Whether this fault is worth sending right now.
 *
 * False for one already sent recently, and for anything at all once the session ceiling is reached.
 * The ceiling is per session rather than per minute because a page that is going to flood will
 * flood immediately, and a rate limit letting through sixty a minute for an hour would still have
 * sent three and a half thousand.
 */
function worthSending(identity) {
    if (!enabled || sent >= SESSION_CEILING) return false;

    const last = seen.get(identity);
    const now = Date.now();

    if (last !== undefined && now - last < REPEAT_AFTER_MS) return false;

    seen.set(identity, now);

    return true;
}

/**
 * Send one fault.
 *
 * Never awaited by a caller and never throws. The promise is deliberately not returned, so no
 * caller can accidentally make a page wait for a report.
 */
export function report(kind, message, options = {}) {
    try {
        const trace = Array.isArray(options.trace) ? options.trace.slice(0, 50) : [];
        const identity = identityOf(kind, message, trace);

        if (!worthSending(identity)) return;

        sent += 1;

        api.post('/client-errors', {
            surface: 'web',
            kind: String(kind).slice(0, 300),
            message: String(message).slice(0, 2000),
            trace,
            route: options.route ?? window.location?.pathname ?? null,
            release: window.__PREMIER__?.release ?? null,

            /*
             * What the browser knows about itself, and nothing about what the reader was looking
             * at. The viewport and the language are what make a fault reproducible; the data on the
             * screen is what the server would then have to scrub.
             */
            context: {
                viewport: `${window.innerWidth ?? 0}x${window.innerHeight ?? 0}`,
                language: document.documentElement?.lang ?? null,
                online: navigator?.onLine ?? null,
            },
        }).catch(() => {
            /*
             * Silent. The network is already suspect — that is often why we are here — and a failed
             * report must not produce a second fault to report.
             */
        });
    } catch {
        // Nothing here may throw. See the note at the top of the file.
    }
}

/** Turn a thrown value into a kind and a message, whatever it is. */
function describe(error) {
    if (error instanceof Error) {
        return {
            kind: error.name || 'Error',
            message: error.message || String(error),
            trace: String(error.stack ?? '')
                .split('\n')
                .slice(1, 31)
                .map((line) => line.trim())
                .filter(Boolean),
        };
    }

    /*
     * A thrown non-Error: a string, an object, a rejected promise with no reason. Common enough in a
     * browser to be worth handling, and a reporter blind to them would be blind to a whole class of
     * fault.
     */
    let message = 'unknown';

    try {
        message = typeof error === 'string' ? error : String(JSON.stringify(error ?? null)).slice(0, 500);
    } catch {
        message = 'a value that could not be described';
    }

    return { kind: 'ThrownValue', message, trace: [] };
}

/**
 * Start listening.
 *
 * Three sources, because a browser has three ways of losing an error: Vue's own handler for a fault
 * inside a component, `error` for anything thrown outside one, and `unhandledrejection` for a
 * promise nobody caught — which is the most common of the three in an application that talks to an
 * API, and the one a reporter without it would miss entirely.
 */
export function listen(app) {
    if (app) {
        const previous = app.config.errorHandler;

        app.config.errorHandler = (error, instance, info) => {
            const { kind, message, trace } = describe(error);

            report(kind, message, {
                trace: [info ? `vue: ${info}` : null, ...trace].filter(Boolean),
            });

            /*
             * Whatever Vue would have done, it still does. Replacing the handler rather than adding
             * to it would silence the console in development, where the console is how somebody
             * notices the fault in the first place.
             */
            if (typeof previous === 'function') previous(error, instance, info);
            else console.error(error);
        };
    }

    window.addEventListener?.('error', (event) => {
        /*
         * A load failure for an image or a script fires `error` too, with no `error` property and a
         * target that is an element. Those are not application faults, and reporting them would fill
         * the explorer with a broken favicon.
         */
        if (!event?.error) return;

        const { kind, message, trace } = describe(event.error);

        report(kind, message, { trace });
    });

    window.addEventListener?.('unhandledrejection', (event) => {
        const { kind, message, trace } = describe(event?.reason);

        report(kind === 'ThrownValue' ? 'UnhandledRejection' : kind, message, { trace });
    });
}

/** Stop reporting for this session. Used on sign-out, and by tests. */
export function stop() {
    enabled = false;
}

/** For tests: forget what has been sent. */
export function reset() {
    seen.clear();
    sent = 0;
    enabled = true;
}

/** For tests, and for a screen that wants to say how much it has sent. */
export function stats() {
    return { sent, ceiling: SESSION_CEILING, enabled };
}
