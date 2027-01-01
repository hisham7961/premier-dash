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
 * literals: those a page builds from its own words are read further down, and those built from a
 * code the server sends by `tests/Architecture/WordsOfCodesTest.php`.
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

/*
 * A key that a page puts together out of its own words is as good as one it spells out, and it is
 * read here in the shapes the pages use: a helper that adds the first half, a choice written inside
 * the key, a map or a list beside it, and a count. The codes a server sends are held by
 * `WordsOfCodesTest`, which can see the constants they come from.
 */
function askedInPieces(file, source) {
    const asked = [];
    const need = (key) => asked.push([key, file.slice(SOURCE_ROOT.length)]);
    const names = (list) => [...list.matchAll(/'([\w.]+)'/g)].map(([, name]) => name);

    /** What `const NAME = …` holds, here or in the file it is imported from. */
    const declared = (name, from = file, text = source) => {
        const here = text.match(new RegExp(`const ${name} = (?:Object\\.freeze\\()?([[{][\\s\\S]*?\\n?[\\]}])\\)?;`))?.[1];
        const path = here ? null : text.match(new RegExp(`import \\{[^}]*\\b${name}\\b[^}]*\\} from '(\\.[^']+)'`))?.[1];
        if (!path) return here ?? '';
        const next = join(dirname(from), path);

        return declared(name, next, readFileSync(next, 'utf8'));
    };

    for (const [, key] of source.matchAll(/\btn\(\s*'([A-Za-z]\w*(?:\.\w+)+)'/g)) need(key);

    // `const say = (key) => t(`legal.x.${key}`)`, and every word it is then called with.
    for (const found of source.matchAll(/(?:const (\w+) = |function (\w+)\s*)\(\s*(\w+)[^)]*\)\s*(?:=>|\{\s*return)\s*(?:\(\s*)?tn?\(\s*`([\w.]+)\$\{(\w+)\}([\w.]*)`/g)) {
        const [, arrow, plain, given, before, used, after] = found;
        if (given !== used) continue;
        const name = arrow ?? plain;
        // One file may define the same name again further down, for another family.
        const next = [...source.matchAll(new RegExp(`(?:const ${name} = |function ${name}\\b)`, 'g'))].map(({ index }) => index).find((index) => index > found.index);
        const first = source.search(new RegExp(`(?:const ${name} = |function ${name}\\b)`)) === found.index;

        for (const [, word] of source.slice(first && next === undefined ? 0 : found.index, next).matchAll(new RegExp(`(?<![\\w.])${name}\\(\\s*'([\\w.:]+)'`, 'g'))) need(before + word + after);
    }

    // `legal.x.${a ? 'one' : 'other'}`, and `legal.x.${NAMES[a]}` with the map beside it.
    for (const [, before, choice, after] of source.matchAll(/`((?:[a-z]\w*\.)+[\w.]*)\$\{([^`{}]*)\}([\w.]*)`/g)) {
        if (!(before.split('.')[0] in en)) continue;
        for (const [, word] of choice.matchAll(/[?:]\s*'([\w.]*)'(?!\s*[\])])/g)) need(before + word + after);
        for (const [, name] of choice.matchAll(/\b([A-Z][A-Z_]+)\[/g)) for (const [, word] of declared(name).matchAll(/:\s*'([\w.]+)'/g)) need(before + word + after);
    }

    // `['a', 'b'].map((one) => … `legal.x.${one}``, or the list by its name.
    for (const found of source.matchAll(/(?:(\[(?:'[\w.]+',?\s*)+\])|\b([A-Z][A-Z_]+))\s*\.(?:map|flatMap)\(\(?(\w+)\)?\s*=>/g)) {
        const [whole, spelled, name, one] = found;
        const within = source.slice(found.index + whole.length, found.index + whole.length + 260).split(new RegExp(`\\(${one}\\)\\s*=>`))[0];
        for (const [, before, after] of within.matchAll(new RegExp(`\`((?:[a-z]\\w*\\.)+[\\w.]*)\\$\\{${one}\\}([\\w.]*)\``, 'g'))) if (before.split('.')[0] in en) for (const word of names(spelled ?? (declared(name).startsWith('[') ? declared(name) : ''))) need(before + word + after);
    }

    return asked;
}

test('every phrase a page puts together from its own words exists in both languages', () => {
    const read = (dictionary, key) => key.split('.').reduce((value, part) => value?.[part], dictionary);
    const asked = sourceFiles(SOURCE_ROOT)
        // The router puts the names of its routes together the same way, and they are not words.
        .filter((file) => !/\/(i18n|testing)\/|\/router\.js$/.test(file))
        .flatMap((file) => askedInPieces(file, readFileSync(file, 'utf8')));

    assert.ok(asked.length > 800, `only ${asked.length} were found, so the shapes are no longer the ones the pages use`);

    const missing = asked.flatMap(([key, where]) => Object.entries({ en, ar })
        .filter(([, dictionary]) => read(dictionary, key) === undefined)
        .map(([language]) => `${key} (${language}, ${where})`));

    assert.deepEqual([...new Set(missing)], [], 'these would print as a raw dotted key on the page');
});

test('every family of keys a page puts together is in both dictionaries', () => {
    const read = (dictionary, key) => key.split('.').reduce((value, part) => value?.[part], dictionary);
    const missing = [];

    for (const file of sourceFiles(SOURCE_ROOT).filter((path) => !/\/(i18n|testing)\/|\/router\.js$/.test(path))) {
        for (const [, family] of readFileSync(file, 'utf8').matchAll(/`((?:legal|metric|notifications)(?:\.\w+)*)\.\w*\$\{/g)) {
            for (const [language, dictionary] of Object.entries({ en, ar })) {
                if (typeof read(dictionary, family) !== 'object') missing.push(`${family} (${language}, ${file.slice(SOURCE_ROOT.length)})`);
            }
        }
    }

    assert.deepEqual([...new Set(missing)], [], 'nothing under these would be found');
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
    // to it. The reasons are a closed set (ExportController::noLongerPermitted), and
    // `LegalExportScopeTest` holds what the server can answer to what is named here.
    const read = (dictionary, key) => key.split('.').reduce((value, part) => value?.[part], dictionary);

    for (const reason of ['company_revoked', 'entity_revoked', 'combined_not_permitted', 'not_permitted']) {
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
        'books_in_several_accounts',
        'not_said_by_own_entries',
        'months_without_entries',
        'no_accounts_connected',
        'no_source_tells_it',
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

test('a name that ends in a stop closes the sentence it stands at the end of, where both are read one way', async () => {
    const i18n = await tab(null, 'en'), company = '\u2068Cedarline Trading Company W.L.L.\u2069';
    assert.equal(i18n.t('legal.outside.recordedBy', { name: company }), `Recorded by ${company}`);
    assert.equal(i18n.t('legal.outside.recordedBy', { name: 'Cedarline Trading' }), 'Recorded by Cedarline Trading.');
    // In the middle of a sentence nothing changes, and a name in the other script leaves the sentence its own stop.
    assert.equal(i18n.t('legal.frame.everyCompanyNotYours', { company: 'خط الأرز ش.م.ك.م.' }), 'Reading several companies at once takes a permission you do not have. This shows خط الأرز ش.م.ك.م..');

    i18n.useI18n().setLocale('ar');
    assert.equal(i18n.t('legal.outside.recordedBy', { name: company }), `سجّله ${company}.`);
    assert.equal(i18n.t('legal.outside.recordedBy', { name: 'خط الأرز ش.م.ك.م.' }), 'سجّله خط الأرز ش.م.ك.م.');
});

test('a name of the other script keeps to itself where a figure comes after it', async () => {
    const i18n = await tab(null, 'ar');
    assert.equal(i18n.t('enterprise.plan.approvedBy', { name: 'Example Owner', day: '10 ديسمبر 2026' }), 'اعتمدها \u2068Example Owner\u2069، 10 ديسمبر 2026');
    assert.equal(i18n.t('enterprise.plan.approvedBy', { name: 'سارة', day: '10 ديسمبر 2026' }), 'اعتمدها سارة، 10 ديسمبر 2026');
});

test('a stored value that is not a language is ignored', async () => {
    const i18n = await tab('klingon', 'en');
    assert.equal(i18n.locale.value, 'en');
});

/* ── Words a page builds from a code of the legal centre ───────────────────────────────── */

const APP = join(dirname(fileURLToPath(import.meta.url)), '../../../app');

/** The codes in a list constant of a PHP class, with `self::NAME` followed to the word it holds. */
function codesOf(file, constant) {
    const source = readFileSync(join(APP, file), 'utf8');
    const list = source.match(new RegExp(`const ${constant} = \\[([\\s\\S]*?)\\];`))?.[1];
    assert.ok(list, `${file} has no list called ${constant}`);

    return [...list.matchAll(/self::(\w+)|'([a-z_]+)'/g)].map(([, name, word]) => (
        word ?? source.match(new RegExp(`const ${name} = '([^']+)'`))[1]
    ));
}

test('the seven compliance statuses are worded as the server words them', () => {
    const statuses = ['compliant', 'pending', 'at_risk', 'non_compliant', 'unknown', 'not_applicable', 'under_review'];
    const source = readFileSync(join(APP, 'Models/LegalObligation.php'), 'utf8');
    const labels = Object.fromEntries([...source.matchAll(/self::(\w+) => \['en' => '([^']+)', 'ar' => '([^']+)'\]/g)]
        .map(([, name, english, arabic]) => [source.match(new RegExp(`const ${name} = '([^']+)'`))[1], { en: english, ar: arabic }]));

    assert.deepEqual(Object.keys(en.legal.status).sort(), [...statuses].sort());
    assert.deepEqual(Object.keys(ar.legal.status).sort(), [...statuses].sort());

    for (const status of statuses) {
        assert.equal(en.legal.status[status], labels[status].en, `legal.status.${status}`);
        assert.equal(ar.legal.status[status], labels[status].ar, `legal.status.${status}`);
    }
});

test('every code the legal pages spell out is one the server has, and no more', () => {
    const FAMILIES = [
        ['legal.topic', 'Models/CountryPack.php', 'TOPICS'],
        ['legal.duty.stages', 'Models/LegalObligation.php', 'LIFECYCLE_STATES'],
        ['legal.duty.evidenceKind', 'Models/LegalObligationEvidence.php', 'KINDS'],
        ['legal.duty.evidenceShows', 'Models/LegalObligationEvidence.php', 'SHOWS'],
        ['legal.duty.provenance', 'Models/LegalObligationEvidence.php', 'PROVENANCES'],
        ['legal.duty.judgement.state', 'Models/LegalObligationOverride.php', 'STATES'],
        ['legal.duty.history.cause', 'Models/LegalObligationEvaluation.php', 'CAUSES'],
        ['legal.duty.applicability', 'Domain/Legal/Obligations/ApplicabilityMatrix.php', 'ANSWERS'],
        // What somebody decides about a source. That nobody has yet, or that it was only found, is no decision.
        ['legal.source.review', 'Models/LegalSource.php', 'REVIEW_STATES', ['proposed', 'observed']],
        ['legal.inbox.count', 'Domain/Legal/Work/Inbox.php', 'DUE'],
    ];
    const at = (dictionary, key) => key.split('.').reduce((value, part) => value?.[part], dictionary);

    for (const [family, file, constant, except = []] of FAMILIES) {
        const codes = codesOf(file, constant).filter((code) => !except.includes(code)).sort();
        assert.deepEqual(Object.keys(at(en, family) ?? {}).sort(), codes, `${family} in English`);
        assert.deepEqual(Object.keys(at(ar, family) ?? {}).sort(), codes, `${family} in Arabic`);
    }
});
