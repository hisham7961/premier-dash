/*
 * The two dictionaries describe the same application.
 *
 * Arabic is the default language of this dashboard, so a key written in English and
 * forgotten in Arabic does not fail loudly: `t()` falls back to English and the owner reads
 * an English phrase in the middle of an Arabic page. That is the failure this test exists
 * to catch, and it is cheap to catch here rather than in a screenshot.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readdirSync, readFileSync, statSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

import en from './en.js';
import ar from './ar.js';

function paths(value, prefix = '') {
    if (value === null || typeof value !== 'object') return [prefix];
    return Object.entries(value).flatMap(([key, child]) =>
        paths(child, prefix ? `${prefix}.${key}` : key),
    );
}

const english = paths(en);
const arabic = paths(ar);

test('every English key has an Arabic one', () => {
    const missing = english.filter((key) => !arabic.includes(key));
    assert.deepEqual(missing, [], 'these keys would show English text on the Arabic pages');
});

// Arabic distinguishes plural forms English does not, so these leaves are expected to be
// missing from the English dictionary rather than a sign of a stray key.
const ARABIC_ONLY_PLURALS = /\.(zero|two|few|many)$/;

test('every Arabic key has an English one', () => {
    const missing = arabic
        .filter((key) => !english.includes(key))
        .filter((key) => !ARABIC_ONLY_PLURALS.test(key));
    assert.deepEqual(missing, [], 'these keys exist only in Arabic');
});

test('no phrase is left blank', () => {
    const read = (dictionary, key) => key.split('.').reduce((value, part) => value?.[part], dictionary);
    const blank = [
        ...english.filter((key) => String(read(en, key)).trim() === ''),
        ...arabic.filter((key) => String(read(ar, key)).trim() === ''),
    ];
    assert.deepEqual(blank, []);
});

/*
 * Parity between the two dictionaries is only half the problem. A key a page asks for and
 * NEITHER dictionary holds falls all the way through to the key itself, so the heading on the
 * finance table read the literal string "finance.invoices" in both languages — a dotted
 * identifier where a column name belongs. Parity could not catch it, because the key was
 * equally absent from both sides.
 *
 * So the sources are read as well: every `t('a.b')` and `tn('a.b', …)` written with a literal
 * key must resolve. Keys built at runtime (`t(`metric.reason.${reason}`)` and friends) are not
 * literals and are not checked here; the dictionaries carry those families whole.
 */
const SOURCE_ROOT = join(dirname(fileURLToPath(import.meta.url)), '..');

/**
 * Literal keys this suite knows are unresolved because the page, not the dictionary, is what
 * needs changing. Empty, and meant to stay that way: it exists so that a case which genuinely
 * cannot be fixed today is written down with its reason rather than quietly deleting the test.
 *
 * @type {string[]}
 */
const KNOWN_UNRESOLVED = [];

function sourceFiles(dir, out = []) {
    for (const name of readdirSync(dir)) {
        const full = join(dir, name);
        if (statSync(full).isDirectory()) sourceFiles(full, out);
        else if (/\.(vue|js)$/.test(full)) out.push(full);
    }
    return out;
}

test('every phrase a page asks for by name exists in the dictionaries', () => {
    const read = (dictionary, key) => key.split('.').reduce((value, part) => value?.[part], dictionary);
    const asked = new Map();

    for (const file of sourceFiles(SOURCE_ROOT)) {
        for (const [, key] of readFileSync(file, 'utf8').matchAll(/\bt\(\s*'([A-Za-z]\w*(?:\.\w+)+)'/g)) {
            if (!asked.has(key)) asked.set(key, file.slice(SOURCE_ROOT.length));
        }
    }

    assert.ok(asked.size > 500, `only ${asked.size} keys were scanned — the scan is not reaching the sources`);

    const unresolved = [...asked]
        .filter(([key]) => read(en, key) === undefined && read(ar, key) === undefined)
        .filter(([key]) => !KNOWN_UNRESOLVED.includes(key))
        .map(([key, where]) => `${key} (${where})`);

    assert.deepEqual(unresolved, [], 'these would print as a raw dotted key on the page');
});

test('the audit log can name the actions the backend records', () => {
    // Not every action, but the ones a reader meets most: a sign-in, an export, a key change.
    for (const key of ['auth.login', 'export.created', 'odoo.key_installed']) {
        const [family, rest] = key.split('.');
        assert.ok(ar.admin.audit.actions[family][rest], `no Arabic name for ${key}`);
        assert.ok(en.admin.audit.actions[family][rest], `no English name for ${key}`);
    }
});

test('every key built from a server reason code resolves in both languages', () => {
    // The scan above reads literal `t('a.b')` calls, so an interpolated key — the exports
    // table builds `exports.revoked_${row.revoked}` from what the server sent — is invisible
    // to it. The reasons are a closed set of four (ExportController::noLongerPermitted), so
    // they are named here; a fifth added server-side fails this rather than a page.
    const read = (dictionary, key) => key.split('.').reduce((value, part) => value?.[part], dictionary);

    for (const reason of ['company_revoked', 'combined_not_permitted', 'legal_entity_revoked', 'not_permitted']) {
        const key = `exports.revoked_${reason}`;
        assert.ok(read(en, key), `no English text for ${key}`);
        assert.ok(read(ar, key), `no Arabic text for ${key}`);
    }
});

test('every unavailable reason the server can send has a sentence in both languages', () => {
    // `unavailableText` builds `metric.reason.${metric.reason}` from whatever the envelope
    // carried, so the literal scan above cannot see any of these. The codes are a closed set —
    // the constants of `App\Domain\Analytics\Support\Unavailable` — and they are listed here
    // by hand so that a reason added server-side with no sentence fails this test rather than
    // showing the reader "Not available" where a specific explanation was available.
    const read = (dictionary, key) => key.split('.').reduce((value, part) => value?.[part], dictionary);

    const reasons = [
        'missing_exchange_rate',
        'data_not_available',
        'no_cost_basis',
        'no_orders',
        'no_activity',
        'new_activity',
        'valuation_not_available',
        'accounts_not_classified',
        'lines_not_classified',
        'no_company_in_scope',
        'not_permitted',
        'never_synced',
        'before_coverage',
        'no_target_set',
        'result_too_large',
        'insufficient_history',
        'dimension_not_available',
        'no_subscription_source',
        'measured_in_points',
        'no_legal_coverage',
        'no_obligations_on_record',
        'not_yet_measured',
        'no_loss_relief_rule_in_force',
        'loss_relief_not_settled',
        'taxable_result_not_recorded',
        'no_credit_on_register',
        'no_rate_rule_in_force',
        'nothing_to_compare',
        'rate_not_settled',
        'base_not_mirrored',
        'tax_lines_not_mirrored',
        'rules_do_not_settle_it',
        'worked_out_from_an_unknown',
        'nobody_recorded_it',
        'financial_year_not_recorded',
        'no_registration_on_record',
        'taxes_not_sorted',
        'recurring_amount_not_recorded',
        'units_do_not_convert',
    ];

    for (const reason of reasons) {
        const key = `metric.reason.${reason}`;
        assert.ok(read(en, key), `no English text for ${key}`);
        assert.ok(read(ar, key), `no Arabic text for ${key}`);
    }
});

test('a withheld conversation title has its own words, not "Untitled"', () => {
    // A conversation whose title covers a company the reader has lost comes back with the
    // title null and `title_withheld` true. Falling through to `assistant.untitled` would
    // tell them it was never named, which is a different and untrue thing — so the two keys
    // have to exist separately and say different things.
    for (const dictionary of [en, ar]) {
        const withheld = dictionary.assistant?.titleWithheld;
        const untitled = dictionary.assistant?.untitled;

        assert.ok(withheld, 'no text for assistant.titleWithheld');
        assert.ok(untitled, 'no text for assistant.untitled');
        assert.notEqual(withheld, untitled);
    }
});

/*
 * ── The switch sticks ─────────────────────────────────────────────────────────────────────
 *
 * `setLocale()` changed the language and wrote nowhere, while `auth.refresh()` and
 * `auth.acceptToken()` re-applied `user.preferences.locale` on every boot and no route lets
 * a reader write that preference. An Arabic-preferring owner whose stored preference says
 * English switched language on every page load and had no way to make it stick.
 *
 * These load the module afresh for each case, because the chosen locale is read once when
 * the module is evaluated — which is exactly the moment under test.
 */
function tab(stored, serverLocale) {
    globalThis.localStorage = {
        _v: stored === null ? {} : { 'premier.locale': stored },
        getItem(key) { return this._v[key] ?? null; },
        setItem(key, value) { this._v[key] = value; },
        removeItem(key) { delete this._v[key]; },
    };
    globalThis.window = { __PREMIER__: { locale: serverLocale } };
    // Enough of a document for `@vue/runtime-dom`, which `vue` pulls in, plus the two
    // attributes `applyDocumentLocale()` writes.
    globalThis.document = {
        documentElement: {},
        createElement: () => ({ innerHTML: '', content: { firstChild: null } }),
        querySelector: () => null,
        getElementById: () => null,
    };

    // A fresh module instance per case: `state.locale` is initialised at evaluation.
    return import(`./index.js?case=${Math.random()}`);
}

test('a language the reader chose is the language the next load opens in', async () => {
    const i18n = await tab(null, 'en');
    assert.equal(i18n.locale.value, 'en');

    i18n.useI18n().setLocale('ar');
    assert.equal(i18n.locale.value, 'ar');
    assert.equal(globalThis.localStorage.getItem('premier.locale'), 'ar');

    // The reload: the server still says English, and the choice still wins.
    const reloaded = await tab('ar', 'en');
    assert.equal(reloaded.locale.value, 'ar');
});

test("a stored preference cannot undo a choice made on this device", async () => {
    /*
     * The actual regression. `auth.refresh()` calls the module's `setLocale` with
     * `user.preferences.locale` on every boot, one request after the first paint — so
     * without this guard the language visibly flipped back a moment after the reader
     * changed it.
     */
    const i18n = await tab('ar', 'ar');
    i18n.useI18n().setLocale('en');
    assert.equal(i18n.locale.value, 'en');

    i18n.setLocale('ar'); // what the auth store does with the server's preference
    assert.equal(i18n.locale.value, 'en', "the server's preference overwrote the reader's choice");
});

test('with no choice made, the stored preference still governs', async () => {
    // The switch is new; the preference is not. A reader who has never touched the switch
    // must still be served the language their account says.
    const i18n = await tab(null, 'ar');
    assert.equal(i18n.locale.value, 'ar');

    i18n.setLocale('en');
    assert.equal(i18n.locale.value, 'en');
    assert.equal(globalThis.localStorage.getItem('premier.locale'), null, 'a preference was remembered as a choice');
});

test('a language the application does not have is not applied', async () => {
    const i18n = await tab(null, 'ar');
    i18n.useI18n().setLocale('fr');
    assert.equal(i18n.locale.value, 'ar');
    assert.equal(globalThis.localStorage.getItem('premier.locale'), null);
});

test('a stored value that is not a language is ignored', async () => {
    const i18n = await tab('klingon', 'en');
    assert.equal(i18n.locale.value, 'en');
});
