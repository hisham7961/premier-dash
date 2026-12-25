import assert from 'node:assert/strict';
import { test } from 'node:test';
import { directionOf } from './bilingual.js';

test('a line of ours runs as its reader reads, whichever name it begins with or holds', () => {
    assert.equal(directionOf('old.cedarline.example: لم يستجب الموقع عند 11 ديسمبر', 'ar'), 'rtl');
    assert.equal(directionOf('قرار ينتظر جوابك: Do we begin in Oman with one distributor?', 'ar'), 'rtl');
    assert.equal(directionOf('شركة خط الأرز: the site did not answer for three days', 'en'), 'ltr');
});

test('a name or a sentence of the other language keeps its own direction', () => {
    assert.equal(directionOf('Cedar Line Trading', 'ar'), null);
    assert.equal(directionOf('خط الأرز للتجارة', 'en'), null);
    assert.equal(directionOf('', 'ar'), null);
    assert.equal(directionOf(null, 'en'), null);
});
