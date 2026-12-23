/*
 * The Odoo administration screen, with more than one account connected.
 *
 * The screen used to address a single connection through a hardcoded `const CONNECTION_ID =
 * 1`, and ten calls passed that constant. Everything the server needed for several accounts
 * was already there — the table is a list, each account has its own credentials, health,
 * circuit breaker and queue lane, and `GET /admin/odoo` has always returned every account
 * with its companies under it — so a second account could be created through the API and
 * then never seen or administered from the screen again.
 *
 * Two kinds of check here, and the second is the one that matters most:
 *
 *  1. The screen's own arithmetic — which account is being administered, what each
 *     account's key is about to do — tested directly, because the web suite is `node --test`
 *     with no DOM.
 *  2. The source of the page itself, asserting that the constant is gone and that no call
 *     addresses an account by a literal. A function can be correct while the page goes on
 *     calling the API with `1`, and that is exactly the bug that was reported.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

import {
    keyTone,
    keysNeedingAttention,
    looksEmpty,
    parseConnectionId,
    resolveSelection,
} from './connections.js';

const HERE = dirname(fileURLToPath(import.meta.url));
const PAGES = join(HERE, '..', '..', 'pages', 'admin');
const ODOO_PAGE = readFileSync(join(PAGES, 'OdooPage.vue'), 'utf8');
const COMPANIES_PAGE = readFileSync(join(PAGES, 'CompaniesPage.vue'), 'utf8');

const account = (id, name, extra = {}) => ({
    id,
    name,
    is_active: true,
    is_demo: false,
    companies: [],
    initial_sync_completed_at: null,
    api_key: { installed: false, last_four: null, expires_at: null, days_remaining: null, expired: false },
    ...extra,
});

// ── Which account the screen administers ──────────────────────────────────────────────

test('with no accounts there is nothing to administer', () => {
    assert.equal(resolveSelection([], null, null), null);
    assert.equal(resolveSelection(undefined, 7, 7), null);
});

test('an account named in the address bar wins, so a key reminder lands on its own account', () => {
    const accounts = [account(1, 'First'), account(4, 'Second')];

    assert.equal(resolveSelection(accounts, 4, 1), 4);
});

test('a link naming an account that is not there falls back rather than selecting nothing', () => {
    const accounts = [account(1, 'First'), account(4, 'Second')];

    // A stale link from an old reminder — the account has since been removed. The screen
    // still has to be usable.
    assert.equal(resolveSelection(accounts, 99, null), 1);
});

test('reloading the list keeps the account the reader was already administering', () => {
    const accounts = [account(1, 'First'), account(4, 'Second')];

    assert.equal(resolveSelection(accounts, null, 4), 4);
});

test('the default is the first account the server sent, which is the oldest by id', () => {
    assert.equal(resolveSelection([account(1, 'First'), account(4, 'Second')], null, null), 1);
});

test('a malformed account id in the address bar is ignored rather than requested', () => {
    assert.equal(parseConnectionId('3'), 3);
    assert.equal(parseConnectionId(['3', '9']), 3);
    assert.equal(parseConnectionId(''), null);
    assert.equal(parseConnectionId('all'), null);
    assert.equal(parseConnectionId('2.5'), null);
    assert.equal(parseConnectionId('-1'), null);
    assert.equal(parseConnectionId(null), null);
    assert.equal(parseConnectionId(undefined), null);
});

// ── Each account's own key ────────────────────────────────────────────────────────────

test("a key's urgency is read from that account's own expiry", () => {
    assert.equal(keyTone({ installed: false }), 'warning');
    assert.equal(keyTone({ installed: true, expired: true, days_remaining: -3 }), 'danger');
    assert.equal(keyTone({ installed: true, expired: false, days_remaining: 9 }), 'warning');
    assert.equal(keyTone({ installed: true, expired: false, days_remaining: 71 }), 'positive');
});

test('a key with no recorded expiry is not reported as fine', () => {
    // Missing data is never presented as "plenty of time": an account whose key has no expiry
    // date cannot be scheduled for a reminder at all, and that is its own answer.
    assert.equal(keyTone({ installed: true, expired: false, days_remaining: null }), 'neutral');
});

test('the accounts whose keys need attention are named, nearest deadline first', () => {
    const accounts = [
        account(1, 'First', { api_key: { installed: true, expired: false, days_remaining: 71 } }),
        account(2, 'Second', { api_key: { installed: true, expired: false, days_remaining: 9 } }),
        account(3, 'Third', { api_key: { installed: true, expired: true, days_remaining: -2 } }),
        account(4, 'Fourth', { api_key: { installed: false, expired: false, days_remaining: null } }),
    ];

    assert.deepEqual(
        keysNeedingAttention(accounts).map((entry) => entry.name),
        ['Third', 'Second'],
        'an expired key comes before one that is merely close, and an account with 71 days left '
            + 'or no key at all is not in the banner',
    );
});

test('an account that appears to hold nothing is the only one offered for removal', () => {
    assert.equal(looksEmpty(account(1, 'Empty')), true);
    assert.equal(looksEmpty(account(1, 'Has companies', { companies: [{ id: 5 }] })), false);
    assert.equal(looksEmpty(account(1, 'Has history', { initial_sync_completed_at: '2026-01-01T00:00:00Z' })), false);
    assert.equal(looksEmpty(null), false);
});

// ── The page itself ───────────────────────────────────────────────────────────────────

test('the Odoo page no longer holds a hardcoded connection id', () => {
    assert.ok(
        !/CONNECTION_ID/.test(ODOO_PAGE),
        'the page addressed one connection by a constant; a second account could not be administered at all',
    );
});

test('every call from the Odoo page addresses the selected account', () => {
    /*
     * The ten calls that used to pass the constant. Each is matched with whatever it is
     * given, and the argument has to be the selected account's id — not a literal, and not
     * something computed from the list's position. `asked` is that id as it was when the reader
     * pressed: the answer belongs to it, whichever account they have opened since.
     */
    const calls = [
        'updateOdoo', 'installKey', 'clearKey', 'switchProvider', 'testOdoo', 'capabilities',
    ];

    for (const call of calls) {
        const found = [...ODOO_PAGE.matchAll(new RegExp(`admin\\.${call}\\(([^,)]+)`, 'g'))];

        assert.ok(found.length > 0, `the page no longer calls ${call} at all`);

        for (const [, argument] of found) {
            if (argument.trim() === 'asked') {
                const before = ODOO_PAGE.slice(0, ODOO_PAGE.indexOf(`admin.${call}(asked`));
                assert.match(before.slice(before.lastIndexOf('async function')), /const asked = selectedId\.value;/);

                continue;
            }

            assert.match(
                argument.trim(),
                /^selectedId\.value$/,
                `admin.${call}() must address the account being administered, not ${argument.trim()}`,
            );
        }
    }
});

test('the Odoo page reads the account list rather than one account', () => {
    assert.match(
        ODOO_PAGE,
        /admin\.odooConnections\(\)/,
        'the screen is a list of accounts; `GET /admin/odoo` is what returns them, with each account\'s companies',
    );
});

test('the Odoo page shows each account\'s companies under it', () => {
    assert.match(ODOO_PAGE, /ConnectionCompanies/);
    assert.match(
        ODOO_PAGE,
        /connection\.value\?\.companies/,
        'the companies shown must be the selected account\'s own, taken from the payload the '
            + 'server already filtered by connection',
    );
});

test('the companies page groups by the account, keyed on its id and not its name', () => {
    assert.match(
        COMPANIES_PAGE,
        /company\.connection\?\.id/,
        'two accounts may carry the same name until one is renamed; grouping on the name would '
            + 'merge them and put a company under the wrong parent',
    );
    assert.ok(
        !/company\.connection\?\.name\s*===/.test(COMPANIES_PAGE),
        'the account name must not be used to decide which group a company belongs to',
    );
});

test('no page in this cluster asks the server for the API key', () => {
    // The key is never serialised — not to the admin UI, not to logs, not to the API — and a
    // page that reached for anything but the last four characters would be asking for a field
    // that must never exist.
    for (const source of [ODOO_PAGE, COMPANIES_PAGE]) {
        assert.ok(!/api_key_encrypted/.test(source));
        assert.ok(!/plainApiKey|api_key\.value|api_key\.plain/.test(source));
    }
});
