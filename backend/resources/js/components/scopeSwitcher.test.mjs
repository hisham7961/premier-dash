/*
 * The global scope switcher, grouped by the Odoo account each company belongs to.
 *
 * V3 §7 describes the active scope as naming "one Odoo connection", then a company or a
 * combined set. The switcher stores companies and only companies — a company determines its
 * connection, so no figure was ever wrong — but a reader holding companies in two connected
 * Odoo accounts had nothing in the sheet saying which account a company sat in, and nothing on
 * the page saying which account the figures came out of. Two accounts can hold companies whose
 * names are close enough to read as one.
 *
 * So the account is a grouping of the companies already in the switcher, with a select-all per
 * group, and a name in the scope pill. Nothing is stored, no endpoint takes a connection, and
 * `ScopeSelection` is untouched.
 *
 * There is no DOM here — the web suite is `node --test` — so the grouping functions are tested
 * directly and the sheet's own handlers are lifted out of the single-file component and run,
 * rather than re-implemented in the test, which would only assert that the test agrees with
 * itself.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

// `stores/filters.js` reads the address bar and the session store when a store is created.
// Nothing here creates one, but the globals are set before the import all the same: the module
// is the switcher's own, and a test that only passes because of what it did not touch is not a
// test of the switcher.
globalThis.window = { location: { search: '' } };
globalThis.sessionStorage = {
    _v: null,
    getItem() { return this._v; },
    setItem(_key, value) { this._v = value; },
};

const { companyGroups, activeConnectionName, keptTwiceAmong } = await import('../stores/filters.js');

const COMPONENTS = dirname(fileURLToPath(import.meta.url));
const SHEET = readFileSync(join(COMPONENTS, 'DateFilterSheet.vue'), 'utf8');
const PILL = readFileSync(join(COMPONENTS, 'DateRangePill.vue'), 'utf8');

/** A company as `CompanySummaryResource` sends it, with only the fields in play here. */
function company(id, name, connectionId, connectionName) {
    return {
        id,
        name,
        odoo_connection: connectionId === undefined
            ? undefined
            : { id: connectionId, name: connectionName },
    };
}

const PREMIER = [
    company(1, 'Cedarline', 7, 'Premier Group'),
    company(2, 'Premier Logistics', 7, 'Premier Group'),
];
const NAHDA = [company(3, 'Nahda Trading', 9, 'Nahda Holding')];
const BOTH = [PREMIER[0], NAHDA[0], PREMIER[1]];

/*
 * The sheet's own handlers, exactly as the component ships them. `companies` is the sheet's
 * draft selection — a ref, so `.value` — and `auth` is stubbed down to what they ask it.
 */
function handlersOf({ selected = [], permissions = [] } = {}) {
    const from = SHEET.indexOf('const mayCombine = computed(');
    const to = SHEET.indexOf('function apply() {');
    assert.ok(from > 0, 'the sheet no longer declares mayCombine; this test is reading the wrong thing');
    assert.ok(to > from, 'the handlers are no longer where this test lifts them from');

    const build = new Function(
        'companies',
        'auth',
        'companyGroups',
        'computed',
        `${SHEET.slice(from, to)}\nreturn { mayTakeWhole, takeWhole, isWhole, toggleCompany, takeEvery, everyCompany };`,
    );
    const computed = (read) => ({ get value() { return read(); } });

    const companies = { value: [...selected] };
    return {
        companies,
        ...build(
            companies,
            { companies: BOTH, can: (permission) => permissions.includes(permission) },
            companyGroups,
            computed,
        ),
    };
}

test('companies are gathered under the Odoo account each belongs to', () => {
    const groups = companyGroups(BOTH);

    assert.equal(groups.length, 2);
    assert.deepEqual(
        groups.map((group) => [group.id, group.name, group.companies.map((c) => c.id)]),
        [
            // Group order follows the first company of each account, and the order inside a
            // group is the server's — the owner's own `sequence` — not a re-sort by name.
            [7, 'Premier Group', [1, 2]],
            [9, 'Nahda Holding', [3]],
        ],
    );
});

test('one account is one group, which is what draws no heading at all', () => {
    const groups = companyGroups(PREMIER);

    assert.equal(groups.length, 1, 'a heading that is always the same word is noise');
    assert.deepEqual(groups[0].companies.map((c) => c.id), [1, 2]);
});

test('two chosen companies that look like one business kept in two accounts are named, and no others', () => {
    const pairs = [{ company_id: 1, other_company_id: 3 }];

    assert.deepEqual(keptTwiceAmong(pairs, BOTH, [1, 2, 3]), [{ one: 'Cedarline', other: 'Nahda Trading' }]);
    assert.deepEqual(keptTwiceAmong(pairs, BOTH, [1, 2]), [], 'one of the two is not chosen');
    assert.deepEqual(keptTwiceAmong(pairs, PREMIER, [1, 3]), [], 'one of the two is not theirs to see');
    assert.deepEqual(keptTwiceAmong(undefined, BOTH, [1, 3]), [], 'a server of the release before says nothing of it');
    assert.match(SHEET, /v-if="companies\.length > 1"[^>]*>\{\{ t\('filters\.addedUp'\) \}\}/);
    assert.match(SHEET, /keptTwiceAmong\(auth\.user\?\.companies_kept_twice, auth\.companies, companies\.value\)/);
});

test('two accounts that happen to share a name stay two groups', () => {
    // Grouping is keyed on the account id. A pair of Odoo accounts both called "Premier" is
    // not one account, and collapsing them would tell the reader they were.
    const groups = companyGroups([
        company(1, 'First', 7, 'Premier'),
        company(2, 'Second', 9, 'Premier'),
    ]);

    assert.deepEqual(groups.map((group) => group.id), [7, 9]);
});

test('a server that names no account yields one unnamed group, not an invented heading', () => {
    const groups = companyGroups([company(1, 'First'), company(2, 'Second')]);

    assert.equal(groups.length, 1);
    assert.equal(groups[0].id, null);
    assert.equal(groups[0].name, null, 'no name was sent, so none may be shown');
});

test("a group's select-all yields exactly that account's companies", () => {
    const { companies, takeWhole } = handlersOf({
        selected: [3],
        permissions: ['reports.view_combined'],
    });

    takeWhole(companyGroups(BOTH)[0]);

    assert.deepEqual(
        companies.value,
        [1, 2],
        "selecting an account selects its companies and only its companies — the other account's "
            + 'company was chosen before and must not survive',
    );
});

test('select-all replaces the selection rather than adding to it', () => {
    const { companies, takeWhole } = handlersOf({
        selected: [1, 2],
        permissions: ['reports.view_combined'],
    });

    takeWhole(companyGroups(BOTH)[1]);

    assert.deepEqual(companies.value, [3]);
});

test('without the combined-report permission a multi-company account is a label, not a control', () => {
    const { mayTakeWhole } = handlersOf({ permissions: [] });
    const [premier, nahda] = companyGroups(BOTH);

    assert.equal(
        mayTakeWhole(premier),
        false,
        'two companies is a combination, and §8 makes that a permission the server enforces',
    );
    assert.equal(
        mayTakeWhole(nahda),
        true,
        'one company is not a combination, so that account stays selectable for everyone',
    );
});

test('with the permission every account is selectable', () => {
    const { mayTakeWhole } = handlersOf({ permissions: ['reports.view_combined'] });

    assert.deepEqual(companyGroups(BOTH).map(mayTakeWhole), [true, true]);
});

test('an account reads as chosen only when it is the whole of the selection', () => {
    const whole = handlersOf({ selected: [1, 2], permissions: ['reports.view_combined'] });
    const [premier] = companyGroups(BOTH);

    assert.equal(whole.isWhole(premier), true);

    const partial = handlersOf({ selected: [1], permissions: ['reports.view_combined'] });
    assert.equal(partial.isWhole(premier), false);

    const spilling = handlersOf({ selected: [1, 2, 3], permissions: ['reports.view_combined'] });
    assert.equal(
        spilling.isWhole(premier),
        false,
        'a selection that also holds the other account is not this account',
    );
});

/*
 * "All companies" used to be spelled as an empty selection, and the server answers a request
 * that names none for one company. So the switcher names what it means, whatever that is.
 */
const COMBINES = { permissions: ['reports.view_combined'] };

test('all companies is a selection of every one of them', () => {
    const { companies, takeEvery, everyCompany } = handlersOf({ selected: [1], ...COMBINES });

    takeEvery();

    assert.deepEqual([...companies.value].sort(), [1, 2, 3]);
    assert.equal(everyCompany.value, true);
});

test('from all companies, a tap on one means that one', () => {
    const { companies, toggleCompany } = handlersOf({ selected: [1, 2, 3], ...COMBINES });

    toggleCompany(2);

    assert.deepEqual(companies.value, [2]);
});

test('companies are added and taken away, and the last one stays', () => {
    const { companies, toggleCompany } = handlersOf({ selected: [1], ...COMBINES });

    toggleCompany(3);
    assert.deepEqual(companies.value, [1, 3]);

    toggleCompany(1);
    assert.deepEqual(companies.value, [3]);

    toggleCompany(3);
    assert.deepEqual(companies.value, [3], 'figures always belong to some company');
});

test('a reader who may not combine chooses between companies', () => {
    const { companies, toggleCompany } = handlersOf({ selected: [1] });

    toggleCompany(2);

    assert.deepEqual(companies.value, [2], 'the server refuses the pair on every read');
});

/*
 * The scope indicator. `DateRangePill` is the one control on every analytics page, so it is
 * where "whose figures am I reading" gets answered.
 */
test('the scope indicator names the account only when the reader holds more than one', () => {
    assert.equal(
        activeConnectionName(PREMIER, [1]),
        null,
        'one account: the name would be the same word on every page',
    );
    assert.equal(activeConnectionName(BOTH, [1]), 'Premier Group');
    assert.equal(activeConnectionName(BOTH, [1, 2]), 'Premier Group');
    assert.equal(activeConnectionName(BOTH, [3]), 'Nahda Holding');
});

test('a scope spanning two accounts names neither', () => {
    assert.equal(activeConnectionName(BOTH, [2, 3]), null);
    assert.equal(activeConnectionName(BOTH, []), null, 'nothing is known yet, so nothing is named');
});

test('an unnamed account is not named by the indicator either', () => {
    const mixed = [company(1, 'First', 7, 'Premier Group'), company(2, 'Second')];

    assert.equal(activeConnectionName(mixed, [2]), null);
});

/*
 * The template wiring. The handlers above are exercised directly, so these assertions exist to
 * catch the other half of the failure: handlers that are correct and a template that no longer
 * calls them, which no amount of unit testing of the functions would notice.
 */
test('the sheet renders the companies grouped, and gates the group control', () => {
    assert.match(SHEET, /v-for="group in groups"/, 'the company chips are drawn per group');
    assert.match(SHEET, /v-if="showAccounts && group\.name"/, 'the heading waits for a second account');
    assert.match(SHEET, /v-if="mayTakeWhole\(group\)"/, 'the select-all is behind the permission check');
    assert.match(SHEET, /@click="takeWhole\(group\)"/, 'the select-all is wired to the handler');
    assert.match(SHEET, /v-for="company in group\.companies"/, 'each chip comes from its own group');
});

test('with one account the chips keep the single row the sheet always drew', () => {
    // "All companies" is written twice on purpose: inside the row with one account, and above
    // the groups with several, where it means every company in every account. A regression here
    // costs the one-account reader a line of the sheet for nothing, which is how the handset's
    // copy of this was caught.
    const chip = /'filters\.allCompanies'/g;
    assert.equal((SHEET.match(chip) ?? []).length, 2, 'one for the flat row, one above the groups');
    assert.match(SHEET, /<div v-if="showAccounts && mayCombine" class="presets">/, 'the standalone row waits for a second account');
    assert.match(SHEET, /v-if="!showAccounts && mayCombine"/, 'the inline chip is dropped once there are groups');
});

test('the scope pill asks for the active account by name', () => {
    assert.match(PILL, /activeConnectionName\(auth\.companies, filters\.companies\)/);
    assert.match(PILL, /v-if="connection"/, 'nothing is drawn when no account can be named');
});

test('two accounts that share a name are not one account in the indicator either', () => {
    /*
     * The grouping keys on the account id and said so in a comment; the indicator keyed on the
     * name, so a selection spanning two accounts that happen to be called the same thing was
     * labelled with that name — the pill answering "whose figures am I reading" with one
     * account's name over figures that combine two. Both now key on the id, and the indicator
     * is built out of `companyGroups` so the two cannot drift apart again.
     */
    const colliding = [
        company(1, 'First', 7, 'Premier Group'),
        company(2, 'Second', 9, 'Premier Group'),
    ];

    assert.deepEqual(companyGroups(colliding).map((group) => group.id), [7, 9]);
    assert.equal(
        activeConnectionName(colliding, [1, 2]),
        null,
        'two accounts are two accounts, whatever they are called',
    );

    // Inside either one of them the name is still said: the silence is about the span, not
    // about the collision.
    assert.equal(activeConnectionName(colliding, [1]), 'Premier Group');
    assert.equal(activeConnectionName(colliding, [2]), 'Premier Group');
});

test('a selection spanning a named and a same-named account names neither', () => {
    // Three companies, two accounts, and the third company sharing the second account's name
    // with the first's.
    const colliding = [
        company(1, 'First', 7, 'Premier Group'),
        company(2, 'Second', 9, 'Premier Group'),
        company(3, 'Third', 9, 'Premier Group'),
    ];

    assert.equal(activeConnectionName(colliding, [1, 2, 3]), null);
    assert.equal(activeConnectionName(colliding, [1, 3]), null);
    assert.equal(activeConnectionName(colliding, [2, 3]), 'Premier Group', 'both in account 9');
});

/*
 * The select-all's own ink.
 *
 * `lib/contrast.test.mjs` holds the palette — that `--brand-800` is readable on the brand
 * tints — but nothing held which token this control actually reads, and it shipped on
 * `--brand-600`: 3.88:1 on the dark `--surface` the sheet is drawn on and 3.58:1 on the
 * `--brand-50` behind it on hover, against the 4.5:1 that file's header sets. The measurement
 * is here rather than there because the assertion is about this component, and extending that
 * file would mean asserting things about the twenty others that share the chip pattern.
 */
const CSS = readFileSync(join(COMPONENTS, '..', '..', 'css', 'app.css'), 'utf8');

/** The custom properties declared in one block of `app.css`, by selector. */
function palette(selector) {
    const start = CSS.indexOf(selector);
    assert.notEqual(start, -1, `${selector} is not in app.css`);
    const open = CSS.indexOf('{', start);
    const body = CSS.slice(open, CSS.indexOf('\n}', open));
    const out = {};
    for (const [, name, value] of body.matchAll(/(--[a-z0-9-]+):\s*([^;]+);/g)) out[name] = value.trim();
    return out;
}

/** WCAG 2.1 relative luminance, and the ratio between two colours — as `contrast.test.mjs`. */
function luminance(hex) {
    const clean = hex.replace('#', '');
    assert.equal(clean.length, 6, `${hex} is not a six-digit hex colour`);
    const channels = [0, 2, 4]
        .map((i) => parseInt(clean.slice(i, i + 2), 16) / 255)
        .map((u) => (u <= 0.03928 ? u / 12.92 : ((u + 0.055) / 1.055) ** 2.4));
    return 0.2126 * channels[0] + 0.7152 * channels[1] + 0.0722 * channels[2];
}

function ratio(foreground, background) {
    const a = luminance(foreground);
    const b = luminance(background);
    const [hi, lo] = a > b ? [a, b] : [b, a];
    return (hi + 0.05) / (lo + 0.05);
}

test('the select-all is readable on the surfaces it is drawn on, in both themes', () => {
    // The token the component actually reads, not one this test chose.
    const declared = /\.group__all \{[^}]*?color:\s*var\((--[a-z0-9-]+)\)/s.exec(SHEET);
    assert.ok(declared, 'the select-all no longer declares a colour; this test is reading the wrong thing');

    const ink = declared[1];
    const light = palette(':root {');
    const dark = palette(":root[data-theme='dark'] {");

    for (const [theme, tokens] of [['light', light], ['dark', dark]]) {
        // At rest it sits on the sheet's own surface; on hover and while active, on --brand-50.
        for (const surface of ['--surface', '--brand-50']) {
            const measured = ratio(tokens[ink], tokens[surface] ?? light[surface]);
            assert.ok(
                measured >= 4.5,
                `${theme} ${ink} on ${surface} is ${measured.toFixed(2)}:1, below 4.5:1`,
            );
        }
    }
});

test('the select-all uses the house ink for brand tints', () => {
    // Which `lib/contrast.test.mjs` already holds against both tints, in both themes — so the
    // control inherits that guarantee instead of restating it.
    assert.match(SHEET, /\.group__all \{[^}]*?color:\s*var\(--brand-800\)/s);
});
