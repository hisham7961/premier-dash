/*
 * A list screen says which refusal it met.
 *
 * `useResource` tells three states apart — `forbidden` for a 403, `offline` for a request
 * that never reached the server, `error` for everything else — and `DataTable` collapsed all
 * three into `error: Boolean` and rendered the most generic one. So:
 *
 *  - a dropped connection on any list screen told the reader the system had gone wrong and
 *    offered a "Try again" that cannot work without a network. Reachable by every reader on
 *    the default path, and the commoner of the two.
 *  - a reader arriving at a screen their role does not cover — by deep link or bookmark —
 *    was told to report a bug instead of being told which permission is missing.
 *
 * `StateBlock` has had all six states and the right wording for each since the beginning, and
 * /finance, /sales and /admin/thresholds already passed the state straight to it on their own
 * panels. The gap was one prop.
 *
 * The rendered half of this is in `tools/screens/check.mjs`, which drives the real screens at
 * a real 403 and a real dropped request and reads the icon back out of the DOM. This half is
 * the source rule, so a new page cannot reintroduce the boolean.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readdirSync, readFileSync } from 'node:fs';

const COMPONENTS = new URL('./', import.meta.url);
const dataTable = readFileSync(new URL('DataTable.vue', COMPONENTS), 'utf8');

/** Every `.vue` under resources/js, with its path relative to that root. */
function sources() {
    const found = [];
    const walk = (dir, prefix) => {
        for (const entry of readdirSync(dir, { withFileTypes: true })) {
            const at = new URL(`${entry.name}${entry.isDirectory() ? '/' : ''}`, dir);
            if (entry.isDirectory()) { walk(at, `${prefix}${entry.name}/`); continue; }
            if (!entry.name.endsWith('.vue')) continue;
            found.push([`${prefix}${entry.name}`, readFileSync(at, 'utf8')]);
        }
    };
    walk(new URL('../', COMPONENTS), '');

    return found;
}

test('the table renders the state it was given, not a hard-coded one', () => {
    assert.ok(
        !/<StateBlock[^>]*state="error"/.test(dataTable),
        'DataTable hard-codes state="error", so a 403 and a dropped connection look the same',
    );
    assert.match(dataTable, /state:\s*\{\s*type:\s*String/, 'DataTable takes no state prop');
    assert.match(dataTable, /<StateBlock v-else-if="refusal" :state="refusal"/);
});

test('only a refusal is rendered as a refusal', () => {
    /*
     * The prop carries `ready` and `loading` too, because a page passes the one state it has.
     * Those are not refusals and must not draw a StateBlock over a table that has rows.
     */
    const at = dataTable.indexOf('const refusal = computed(');
    assert.notEqual(at, -1, 'nothing resolves the refusal');
    const body = dataTable.slice(at, dataTable.indexOf('\n});', at) + '\n});'.length);

    const resolve = new Function('props', `const computed = (f) => f; ${body}\nreturn refusal();`);

    for (const state of ['forbidden', 'offline', 'error']) {
        assert.equal(resolve({ state, error: false }), state);
    }
    for (const state of ['ready', 'loading', 'idle', 'empty', null, undefined]) {
        assert.equal(resolve({ state, error: false }), null, `${state} was rendered as a refusal`);
    }

    // The deprecated boolean still means the generic error, which is what it always meant.
    assert.equal(resolve({ state: null, error: true }), 'error');
    // And `state` wins where a page passes both.
    assert.equal(resolve({ state: 'forbidden', error: true }), 'forbidden');
});

test('no page tells the table whether there was a refusal instead of which', () => {
    /*
     * The fifteen call sites, as a rule rather than as a list. `:error="blocked"` is the
     * shape that lost the distinction: `blocked` is `['error','forbidden','offline']
     * .includes(state)`, so the page threw away the answer on the way to the component.
     */
    const offenders = [];

    for (const [name, source] of sources()) {
        for (const [element] of source.matchAll(/<DataTable[\s\S]*?\/?>/g)) {
            if (/:error="/.test(element)) offenders.push(`${name}: <DataTable :error=…>`);
        }
    }

    assert.deepEqual(offenders, [], 'pass :state so the reader is told which refusal it was');
});

test('a table given a resource is given its state, not its blocked flag', () => {
    /*
     * The other direction. Many tables on the record pages render rows the page has already
     * loaded and have no resource of their own, which is why "every DataTable passes a state"
     * would be the wrong rule. The rule that holds is this one: wherever a page has a
     * `useResource`, the table gets the state and not the boolean derived from it.
     */
    const offenders = [];

    for (const [name, source] of sources()) {
        for (const [element] of source.matchAll(/<DataTable[\s\S]*?\/?>/g)) {
            if (/\.blocked\b/.test(element)) offenders.push(`${name}: a DataTable is given .blocked`);
        }
    }

    assert.deepEqual(offenders, []);
});

test('StateBlock still distinguishes the three, and withholds the retry that cannot work', () => {
    const block = readFileSync(new URL('StateBlock.vue', COMPONENTS), 'utf8');

    assert.match(block, /state__icon--\$\{state\}/);
    // Each of the three has a mark of its own, by name.
    const marks = Object.fromEntries([...block.slice(block.indexOf('const MARKS'), block.indexOf('};', block.indexOf('const MARKS'))).matchAll(/(\w+): '(\w+)'/g)].map(([, state, mark]) => [state, mark]));
    assert.equal(new Set([marks.forbidden, marks.offline, marks.empty]).size, 3);
    assert.deepEqual([marks.forbidden, marks.offline, marks.empty], ['locked', 'offline', 'nothing']);
    // "Try again" on a permission the reader has not been granted reads the refusal as a fault.
    assert.match(block, /v-if="retryable && \(state === 'error' \|\| state === 'offline' \|\| state === 'old'\)"/);
});

test('on a phone a cell of several parts goes on in a new line and never leaves its card', () => {
    const phone = dataTable.slice(dataTable.indexOf('@media (max-width: 640px)'));

    assert.match(phone, /\.table td:has\(> \* \+ \*\) \{\s*flex-wrap: wrap;/);
    assert.match(phone, /\.table td :deep\(\.chip\) \{\s*white-space: normal;/);
    assert.match(phone, /\.table td\.td--nowrap :deep\(small\) \{\s*white-space: normal;/);
});
