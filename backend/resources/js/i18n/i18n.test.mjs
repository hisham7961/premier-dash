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

test('the audit log can name the actions the backend records', () => {
    // Not every action, but the ones a reader meets most: a sign-in, an export, a key change.
    for (const key of ['auth.login', 'export.created', 'odoo.key_installed']) {
        const [family, rest] = key.split('.');
        assert.ok(ar.admin.audit.actions[family][rest], `no Arabic name for ${key}`);
        assert.ok(en.admin.audit.actions[family][rest], `no English name for ${key}`);
    }
});
