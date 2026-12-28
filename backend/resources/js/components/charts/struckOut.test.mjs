/*
 * The owner struck out the drawing of a flow on 28 December: a balance is drawn as the columns of its days, and what
 * passes between systems or workers as a network. The two parts that draw a flow are KEPT -- `Flow.vue` is also where
 * "what has no figure is named under the picture" is written and tested, and a drawing is not deleted in a hurry --
 * so what stops one being used again is this test, in the suite where an engineer meets it, not a line in a document.
 * If a screen ever needs a flow again, it is the owner's word that moves first, and then this test with it.
 */
import assert from 'node:assert/strict';
import { readdirSync, readFileSync, statSync } from 'node:fs';
import { dirname, join } from 'node:path';
import test from 'node:test';
import { fileURLToPath } from 'node:url';

const HERE = dirname(fileURLToPath(import.meta.url));
const WEB = join(HERE, '../..');
const PHONE = join(HERE, '../../../../../mobile/lib');

function files(root, end) {
    const out = [];
    for (const entry of readdirSync(root)) {
        const path = join(root, entry);
        if (statSync(path).isDirectory()) out.push(...files(path, end));
        else if (entry.endsWith(end)) out.push(path);
    }

    return out;
}

const reaching = (paths, pattern, root) => paths
    .filter((path) => pattern.test(readFileSync(path, 'utf8')))
    .map((path) => path.slice(root.length));

test('no page and no part of the web draws a flow', () => {
    const web = files(WEB, '.vue').filter((path) => !path.endsWith('charts/Flow.vue'));

    assert.deepEqual(reaching(web, /charts\/Flow\.vue/, WEB), [], 'a flow was struck out: draw Balance or Network');
});

test('no screen of the handset draws a flow', () => {
    const phone = files(PHONE, '.dart').filter((path) => !path.endsWith('draw/flow.dart'));

    assert.deepEqual(reaching(phone, /\bFlowDown\b|draw\/flow\.dart/, PHONE), [], 'a flow was struck out: draw Balance');
});

test('the two parts this test is about are still where it thinks they are', () => {
    // A search for a file that has been renamed finds nothing and passes for ever.
    assert.ok(files(WEB, '.vue').some((path) => path.endsWith('charts/Flow.vue')));
    assert.ok(files(PHONE, '.dart').some((path) => path.endsWith('draw/flow.dart')));
});
