import assert from 'node:assert/strict';
import test from 'node:test';
import { linesOfValue } from './valueLines.js';

const line = (key, text, lang = null) => ({ key, text, lang });

test('a word stays a word, and a number or a list of words is written as it is kept', () => {
    assert.deepEqual(linesOfValue('/parcels/{key}', 'en'), [line('', '/parcels/{key}')]);
    assert.deepEqual(linesOfValue(50, 'en'), [line('', '50')]);
    assert.deepEqual(linesOfValue(['a', 'b'], 'en'), [line('', '["a","b"]')]);
});

test('every key of a map has its line, and nothing of it is left out', () => {
    assert.deepEqual(linesOfValue({ since: '{since}', most: 50, says: {}, by: null }, 'en'), [line('since', '{since}'), line('most', '50'), line('says', '{}'), line('by', 'null')]);
    assert.deepEqual(linesOfValue([{ key: 'a' }, 'b'], 'en'), [line('1.key', 'a'), line('2', 'b')]);
});

test('words in both languages stand together, those of the reader first', () => {
    const value = { key: 'token', names: { en: 'Reading key', ar: 'مفتاح القراءة' } };
    assert.deepEqual(linesOfValue(value, 'ar'), [line('key', 'token'), line('names', 'مفتاح القراءة', 'ar'), line('names', 'Reading key', 'en')]);
    assert.deepEqual(linesOfValue(value, 'en').map(({ lang }) => lang), [null, 'en', 'ar']);
});

test('a map the server wrote as letters is opened, and what only looks like one stays as it was written', () => {
    assert.deepEqual(linesOfValue('{"since":"{since}","limit":"{size}"}', 'en'), [line('since', '{since}'), line('limit', '{size}')]);
    for (const same of ['{own:server}', '{"half', '["a", "b"]', '[1]']) assert.deepEqual(linesOfValue(same, 'en'), [line('', same)]);
});
