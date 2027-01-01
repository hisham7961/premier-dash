import assert from 'node:assert/strict';
import { test } from 'node:test';
import { calledBy, directionOf, drawsIn, endsItsWay, inOneLine, runs } from './bilingual.js';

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

test('a sentence that begins with a long name of the other script runs with its reader, and a name alone as it is written', () => {
    const said = 'Nakhla Marketplace example: الصلاحية لا تصل إلى هذا الحد.';

    assert.equal(directionOf(said, 'ar'), null, 'most of its letters are those of the name');
    assert.equal(runs(said, 'ar'), 'rtl');
    assert.equal(runs('New people 1', 'ar'), 'auto');
    assert.equal(runs('شركة خط الأرز للتجارة والمستلزمات: open', 'en'), 'ltr');
    assert.equal(runs('Shop example: عطل', 'en'), 'ltr');
    assert.equal(runs(null, 'ar'), 'auto');
});

test('a button is called by its phrase where the word on it stands in the phrase, and otherwise by the word and the name', () => {
    assert.equal(calledBy('Sign', 'Sign for Kuwait', 'Kuwait'), 'Sign for Kuwait');
    assert.equal(calledBy('وقّع', 'التوقيع على الكويت', 'الكويت'), 'وقّع: الكويت');
});

test('a Latin name keeps the mark it ends with, where only its text can be given', () => {
    assert.equal(endsItsWay('Example Holding K.S.C.C.'), 'Example Holding K.S.C.C.\u200e');
    assert.equal(endsItsWay('Example (Dubai)'), 'Example (Dubai)\u200e');
    assert.equal(endsItsWay('Example Trading'), 'Example Trading');
    assert.equal(endsItsWay('شركة Example W.L.L.'), 'شركة Example W.L.L.');
    assert.equal(endsItsWay('120.'), '120.');
    assert.equal(endsItsWay(null), null);
});

test('a figure after a name of the other script stays behind it, in a sentence and in a line', () => {
    assert.equal(drawsIn('Example Owner', '10 ديسمبر 2026', 'ar'), true);
    assert.equal(drawsIn('Example W.L.L.', '\u206810 ديسمبر\u2069', 'ar'), true);
    assert.equal(drawsIn('خط الأرز', '10 Dec 2026', 'en'), true);
    assert.equal(drawsIn('خط الأرز', '10 ديسمبر', 'ar'), false);
    assert.equal(drawsIn('Example Owner', 'ديسمبر', 'ar'), false);
    assert.equal(drawsIn('\u2068Example Owner\u2069', '10 ديسمبر', 'ar'), false);
    assert.equal(drawsIn(null, undefined, 'ar'), false);
    assert.equal(inOneLine(['كتبها Example', '10 ديسمبر'], 'ar'), 'كتبها Example\u200f، 10 ديسمبر');
    assert.equal(inOneLine(['Written by Example', null, '10 Dec'], 'en'), 'Written by Example, 10 Dec');
});
