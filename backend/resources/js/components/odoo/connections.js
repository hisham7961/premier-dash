/*
 * The Integration Center's own arithmetic, outside the component.
 *
 * The Odoo administration screen used to address a single connection by the constant `1`,
 * so a second connected account could be created through the API and then never seen again.
 * Turning that screen into a list of accounts puts three small decisions in front of it —
 * which account is being administered, what each account's own key is about to do, and
 * whether an account can be removed at all — and every one of them is a decision about
 * several accounts at once, which is exactly the kind of thing that goes wrong quietly.
 *
 * They live here as plain functions rather than inside the single-file component because the
 * web suite is `node --test` with no DOM: a function in here is tested for what it answers,
 * while the same logic written inline in a template could only be tested by a test that
 * re-implements it and then agrees with itself.
 *
 * Nothing in this module talks to the API, and nothing in it knows about an API key beyond
 * the expiry date and the last four characters the server already publishes. The key itself
 * is never serialised by the server and must never be asked for here.
 */

/** Where an account is read, with the port where its address names one. Null while it has no address. */
export const hostWithPort = (host) => (host?.host ? `${host.host}${host.port ? `:${host.port}` : ''}` : null);

/** How an account is doing, as a chip tone. An account nobody has asked yet is not a healthy one. */
export const HEALTH_TONES = { healthy: 'positive', degraded: 'warning', failing: 'danger', unknown: 'neutral' };

/**
 * Which account the screen should be administering.
 *
 * The order matters, and each step is there for a specific way of arriving at this page:
 *
 *  1. An account named in the address bar wins, because that is how the key-expiry reminder
 *     deep-links: the notification is about one account's key and must land on that account,
 *     not on whichever one happens to sort first.
 *  2. Otherwise the account already being administered stays selected, so reloading the list
 *     after a save does not move the screen out from under the reader.
 *  3. Otherwise the first account in the server's order, which is by id — the oldest account,
 *     the one installed before the platform supported more than one.
 *
 * A requested id that names no account the reader can see falls through rather than selecting
 * nothing: a stale link from an old reminder should still show a usable screen.
 *
 * @param {Array<object>} accounts the accounts as `GET /admin/odoo` returned them
 * @param {?number} requestedId an account named in the address bar, if any
 * @param {?number} currentId the account already selected, if any
 * @returns {?number} the id to administer, or null when there are no accounts
 */
export function resolveSelection(accounts, requestedId = null, currentId = null) {
    const list = accounts ?? [];
    const has = (id) => id !== null && id !== undefined && list.some((account) => account.id === id);

    if (has(requestedId)) return requestedId;
    if (has(currentId)) return currentId;

    return list[0]?.id ?? null;
}

/**
 * Read an account id out of a query-string value.
 *
 * Returns null for anything that is not a positive whole number, including the empty string
 * and `?connection=all`, so a malformed link selects the default account instead of asking
 * the API for `/admin/odoo/NaN`.
 *
 * @param {*} raw
 * @returns {?number}
 */
export function parseConnectionId(raw) {
    const value = Array.isArray(raw) ? raw[0] : raw;
    if (value === null || value === undefined || value === '') return null;

    const id = Number(value);

    return Number.isInteger(id) && id > 0 ? id : null;
}

/**
 * How urgent one account's API key is, as a chip tone.
 *
 * From 18.0 on Odoo ends the key of an ordinary user after three months, so most accounts stop
 * synchronising every quarter unless somebody replaces their key. With one account that was a
 * single date on the screen. With several it is several dates, and the screen has to say
 * which account the nearest one belongs to — so the tone is computed per account from that
 * account's own `api_key` block and never from a platform-wide "the key".
 *
 * `null` is not zero: an account whose key has no recorded expiry cannot be scheduled for a
 * reminder at all, and saying "fine" about it would be a claim the data does not support. A key
 * that has no end is another matter, and the server says which of the two it is.
 *
 * @param {?object} key the account's `api_key` block
 * @returns {'positive'|'warning'|'danger'|'neutral'}
 */
export function keyTone(key) {
    if (!key?.installed) return 'warning';
    if (key.expired) return 'danger';
    if (key.ends === 'never') return 'positive';
    if (key.days_remaining === null || key.days_remaining === undefined) return 'neutral';
    if (key.days_remaining <= 14) return 'warning';

    return 'positive';
}

/**
 * The accounts whose key needs attention, nearest deadline first.
 *
 * Used for the one banner at the top of the screen. It names the accounts rather than
 * counting them: "two accounts need a new key" sends the reader hunting down the list, which
 * with several accounts connected is the whole complaint this screen exists to answer.
 *
 * @param {Array<object>} accounts
 * @returns {Array<object>} `{ id, name, days_remaining, expired, installed }`, nearest first
 */
export function keysNeedingAttention(accounts) {
    return (accounts ?? [])
        .map((account) => ({
            id: account.id,
            name: account.name,
            installed: account.api_key?.installed === true,
            expired: account.api_key?.expired === true,
            days_remaining: account.api_key?.days_remaining ?? null,
        }))
        // An account that is not live and holds no key has nothing to remind anyone about:
        // it is a half-finished setup, which the account's own row already says.
        .filter((key) => key.installed && (key.expired || (key.days_remaining !== null && key.days_remaining <= 30)))
        .sort((a, b) => (a.days_remaining ?? -Infinity) - (b.days_remaining ?? -Infinity));
}

/**
 * Whether removing this account can even be attempted.
 *
 * The server is the authority: a `deleting` listener on the model refuses while the account
 * still holds anything, because every foreign key to `odoo_connections` cascades and one
 * `delete()` would take the whole mirror — and the owner's own targets, thresholds and
 * notification rules — with it. This only decides what the button says before the request is
 * sent, from the counts the list already carries. It never decides instead of the server, and
 * the dialog shows the server's refusal verbatim when the attempt is made anyway.
 *
 * @param {?object} account
 * @returns {boolean} true when the account appears to hold nothing
 */
export function looksEmpty(account) {
    if (!account) return false;

    return (account.companies?.length ?? 0) === 0 && account.initial_sync_completed_at === null;
}
