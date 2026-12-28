/*
 * The letters are served by ourselves: no page, no style and no part of the program names a font of another server, each
 * file that a style asks for is there with its licence, and the page does not wait for one that never comes.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { existsSync, readFileSync, readdirSync } from 'node:fs';
import { FACE } from './designTokens.js';
import { lettersCome } from './letters.js';

const at = (path) => new URL(`../../${path}`, import.meta.url);
const read = (path) => readFileSync(at(path), 'utf8');

test('no page and no style asks another server for its letters', () => {
    for (const path of ['views/app.blade.php', 'views/outside.blade.php', 'css/app.css', 'css/fonts.css', 'css/tokens.css']) {
        assert.doesNotMatch(read(path), /(href|src|url|@import)(?!\("data:)[^;\n]*https?:/, `${path} names another server`);
    }
});

test('each font a style asks for is in the project, beside the licence it came with', () => {
    const files = [...read('css/fonts.css').matchAll(/url\('\.\.\/(fonts\/([^/]+)\/[^']+)'\)/g)];
    assert.ok(files.length >= 5);
    for (const [, path, family] of files) {
        assert.ok(existsSync(at(path)), `${path} is not there`);
        assert.ok(readdirSync(at(`fonts/${family}/`)).includes('OFL.txt'), `${family} has no licence beside it`);
    }
    assert.match(read('css/fonts.css'), new RegExp(`font-family: '${FACE}'`));
});

test('a page waits for both scripts, and not for letters that never come', async () => {
    const asked = [];
    await lettersCome({ load: (font, letter) => { asked.push([font, letter]); return Promise.resolve([]); } });
    assert.deepEqual(asked.map(([, letter]) => letter), ['ا', '0']);

    await lettersCome({ load: () => new Promise(() => {}) }, 5);
    await lettersCome({ load: () => Promise.reject(new Error('gone')) }, 5);
    await lettersCome(undefined);
});
