import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import assert from 'node:assert/strict';
import test from 'node:test';

/*
 * One account's verification is never drawn under another account's name.
 *
 * The defect: `ladder` was a page-level ref set by a test run on this screen and never cleared
 * when the account selection changed. Testing a healthy account and then switching to a failing
 * one drew the healthy account's eight green rungs — its field count, its company count, its
 * record count — under the failing account's name. The owner's screenshot shows precisely that: a
 * degraded account whose every dataset was failing on an HTTP 303, presented as having verified
 * everything it needed, with the other database's figures beside the ticks.
 *
 * It is both halves of what P2 forbids in one render: a connection presented as healthy without
 * its capabilities having been verified, and one Odoo account's figures shown under another's.
 *
 * Read from the real file rather than from a mounted component, which is how `helperImports`
 * checks the same class of thing: there is no component harness here, and the property that
 * matters is a property of the source — the template must reach the ladder through the guard,
 * never past it.
 */
const page = readFileSync(
    fileURLToPath(new URL('./OdooPage.vue', import.meta.url)),
    'utf8',
);

const template = page.slice(page.indexOf('<template>'));

test('the template never reads the raw ladder ref', () => {
    // `shownLadder` is `ladderFor === selectedId ? ladder : null`. A template binding that reached
    // `ladder` directly would bypass it, which is the regression.
    for (const binding of ['v-if="ladder"', 'in ladder"', '"ladderVerified ', '{{ ladder ']) {
        assert.ok(
            !template.includes(binding),
            `the template binds ${binding}, which is not keyed to the selected account`,
        );
    }

    assert.ok(template.includes('v-if="shownLadder"'), 'the panel is drawn through the guard');
    assert.ok(template.includes('in shownLadder"'), 'and so are its rungs');
    assert.ok(template.includes(':subtitle="ladderSays"'), 'the verdict stands above them');
    assert.match(page, /const ladderSays = computed\(\(\) => \{[^}]*shownLadderVerified\.value \?/, 'and is read through the guard as well');
    assert.ok(!template.includes('ladderVerified'), 'the template does not read the raw one');
});

test('the guard compares the ladder owner with the selected account', () => {
    const script = page.slice(0, page.indexOf('<template>'));

    assert.match(
        script,
        /shownLadder\s*=\s*computed\(\(\)\s*=>\s*\(ladderFor\.value === selectedId\.value/,
        'the ladder is shown only when it belongs to the selected account',
    );
});

test('changing account clears the ladder before anything is fetched', () => {
    const script = page.slice(0, page.indexOf('<template>'));
    const watcher = script.slice(script.indexOf('watch(selectedId'), script.indexOf('async function loadStoredLadder'));

    for (const cleared of ['ladder.value = null', 'ladderVerified.value = null', 'ladderFor.value = null']) {
        assert.ok(watcher.includes(cleared), `the watcher does not clear: ${cleared}`);
    }

    // Cleared before the fetch, so there is no frame in which the previous account's rungs sit
    // under this one's name while a request is in flight.
    assert.ok(
        watcher.indexOf('ladderFor.value = null') < watcher.indexOf('loadStoredLadder'),
        'the ladder is cleared before the stored one is asked for',
    );
});

test('a late reply is dropped when the reader has moved on', () => {
    const script = page.slice(0, page.indexOf('<template>'));
    const loader = script.slice(script.indexOf('async function loadStoredLadder'));

    assert.ok(
        loader.includes('if (selectedId.value !== id) return;'),
        'a reply arriving after the reader switched account must not be shown',
    );
});

test('a test run on this screen stamps the account it was run against', () => {
    const script = page.slice(0, page.indexOf('<template>'));

    assert.match(
        script,
        /ladder\.value = result\.meta\?\.capabilities \?\? null;[\s\S]{0,400}ladderFor\.value = ladder\.value \? selectedId\.value : null;/,
        'a ladder set by a test must record which account it is about',
    );
});

test('an answer that arrives after another account was chosen is kept for neither', () => {
    const script = page.slice(0, page.indexOf('<template>'));
    const keeper = script.slice(script.indexOf('function keepLadder(asked, result)'));

    // The account is named before the question is sent, and compared when the answer is there. The
    // stamp alone would put the first account's rungs under whichever account is open by then.
    assert.ok(keeper.indexOf('if (selectedId.value !== asked) return;') < keeper.indexOf('ladder.value ='));
    assert.match(script, /const asked = selectedId\.value;[\s\S]{0,200}await admin\.testOdoo\(asked\)/);
    assert.match(script, /if \(selectedId\.value === asked\) testFailure\.value = meta\.failure;/);
});
