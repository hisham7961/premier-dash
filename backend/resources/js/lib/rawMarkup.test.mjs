/*
 * Where this client inserts markup rather than text, and nowhere else.
 *
 * `SECURITY.md` states, without qualification, that "there is no `v-html` in the dashboard". For a
 * while there was one, the picture an authenticator app reads, and nothing in the codebase or in CI
 * contradicted the document. That picture is drawn as an image now (`QrPicture.vue`), so nothing in
 * it can run, and the sentence is true as it stands.
 *
 * This keeps it true: an allow-list holding exactly the occurrences that have been reviewed, each
 * with the reason it is safe, and none at present. A partner's name is attacker-controlled if a
 * hostile record reaches the ERP, so adding one fails this test until somebody writes down why.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readdirSync, readFileSync } from 'node:fs';

/**
 * Every reviewed insertion of raw markup: file, the line's shape, and why it is safe.
 *
 * Reviewed means somebody established that no attacker-controlled text can reach it. A new
 * entry here is a security review, not a formality.
 */
const ALLOWED = [];

const RAW = /\bv-html\b|\binnerHTML\b|\bdangerouslySetInnerHTML\b|\binsertAdjacentHTML\b/;

test('raw markup is inserted only where it has been reviewed', () => {
    const found = [];

    const walk = (dir) => {
        for (const entry of readdirSync(dir, { withFileTypes: true })) {
            const at = new URL(`${entry.name}${entry.isDirectory() ? '/' : ''}`, dir);
            if (entry.isDirectory()) { walk(at); continue; }
            if (!entry.name.endsWith('.vue') && !entry.name.endsWith('.js')) continue;
            if (entry.name.endsWith('.test.mjs')) continue;

            readFileSync(at, 'utf8').split('\n').forEach((line, index) => {
                const trimmed = line.trimStart();
                // A comment saying "there is no v-html here" is not a v-html.
                if (trimmed.startsWith('//') || trimmed.startsWith('*') || trimmed.startsWith('/*')) return;
                if (trimmed.startsWith('<!--')) return;
                if (!RAW.test(line)) return;

                found.push({ file: entry.name, line: index + 1, text: trimmed });
            });
        }
    };

    walk(new URL('../', import.meta.url));

    const unreviewed = found
        .filter((hit) => !ALLOWED.some((entry) => entry.file === hit.file && hit.text.includes(entry.match)))
        .map((hit) => `${hit.file}:${hit.line} ${hit.text.slice(0, 80)}`);

    assert.deepEqual(
        unreviewed,
        [],
        'these insert markup rather than text; add them to ALLOWED with the reason they are safe, '
        + 'or render the content as text',
    );

    // And the other direction: an allow-list entry whose occurrence has gone is a licence
    // nobody is using, which is how an allow-list rots into a blanket permission.
    const stale = ALLOWED.filter(
        (entry) => !found.some((hit) => hit.file === entry.file && hit.text.includes(entry.match)),
    ).map((entry) => `${entry.file}: ${entry.match}`);

    assert.deepEqual(stale, [], 'these entries allow something that is no longer in the tree');
});

test('every allowance says why, at length', () => {
    for (const entry of ALLOWED) {
        assert.ok(entry.why && entry.why.length > 60, `${entry.file} is allowed without a reason`);
    }
});

test('the document says how many there are', () => {
    // If the count moves, the sentence is wrong and somebody has to decide what it should say.
    assert.equal(ALLOWED.length, 0);
    assert.match(readFileSync(new URL('../../../../SECURITY.md', import.meta.url), 'utf8'), /there is no `v-html` in the dashboard/);
});
