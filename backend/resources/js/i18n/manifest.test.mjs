import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { dirname, join } from 'node:path';

import en from './en.js';
import ar from './ar.js';

const here = dirname(fileURLToPath(import.meta.url));
const manifest = JSON.parse(readFileSync(join(here, 'locale-keys.json'), 'utf8'));

/*
 * The manifest is the list of keys the server will accept a translation for, and it is generated
 * from this dictionary by `php artisan premier:locale-manifest`. Two lists of one fact is how they
 * come to disagree, and the disagreement has a shape the owner would meet:
 *
 *   - a key in the manifest and not here → they translate it and nothing reads it;
 *   - a key here and not in the manifest → they cannot translate it at all, and discover that as a
 *     label which never changes however many times they correct it.
 *
 * So this test is the contract between a PHP parser and a JS module, checked by the module itself.
 */
function flatten(dict, prefix = '') {
    const out = [];

    for (const [key, value] of Object.entries(dict)) {
        const path = prefix ? `${prefix}.${key}` : key;

        if (value && typeof value === 'object' && !Array.isArray(value)) {
            out.push(...flatten(value, path));
            continue;
        }

        out.push(path);
    }

    return out;
}

test('every key this dictionary holds is one the owner can translate', () => {
    /*
     * The manifest is the UNION of this dictionary and the handset's: the two surfaces overlap by
     * about half, because each has screens the other does not. So this asserts containment rather
     * than equality — a key here and not in the manifest is one the owner cannot translate at all
     * and would meet as `unknown_key` with nothing to say which client it belonged to.
     */
    const actual = flatten(en).sort();
    const claimed = new Set(manifest.keys);

    const missing = actual.filter((k) => !claimed.has(k));

    assert.deepEqual(
        missing,
        [],
        `keys the owner could not translate (run php artisan premier:locale-manifest): ${missing.slice(0, 10).join(', ')}`,
    );
    assert.equal(manifest.web_count, actual.length, 'the manifest miscounted this dictionary');
    assert.ok(manifest.count >= actual.length);
});

test('this dictionary contributes leaves to the manifest, never groups', () => {
    /*
     * A key whose value here is an OBJECT would be a group the parser mistook for a leaf, and the
     * owner would be asked to translate a heading that has no text of its own.
     *
     * Checked over THIS dictionary's flattened keys rather than over the whole manifest, because
     * the manifest is a union: the handset's table is flat, so it legitimately holds
     * `assistant.filePages` as one key while this dictionary nests it as a plural group of `one`
     * and `other`. Both are right for their own surface, and asserting over the union would be
     * asserting that two different clients name things the same way.
     */
    for (const key of flatten(en)) {
        const value = key.split('.').reduce((node, part) => (node ?? {})[part], en);

        assert.notEqual(typeof value, 'object', `${key} is a group in en.js, not a string`);
    }
});

test('Arabic is complete against the manifest, because it is the default language', () => {
    /*
     * Arabic is what an owner sees by default, so a key missing from it falls back to English on a
     * right-to-left screen. The fallback is deliberate and good; a GAP in the default language is
     * not, and this is the only place it would be noticed before a reader noticed it.
     */
    // Against this dictionary's own keys, not the manifest's: the handset's keys are not expected
    // to be in the web bundle at all.
    const missing = flatten(en).filter((key) => {
        const value = key.split('.').reduce((node, part) => (node ?? {})[part], ar);

        return typeof value !== 'string';
    });

    assert.deepEqual(
        missing,
        [],
        `untranslated in the default language: ${missing.slice(0, 10).join(', ')}`,
    );
});
