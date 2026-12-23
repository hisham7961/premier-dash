/*
 * Finding a page by its name: either language, spelled the way people type, the closest first, and
 * only of the pages that were handed in, which are those the reader may open.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { pagesCalled } from './pagesByName.js';

const page = (to, arabic, english, [where, there] = ['', '']) => ({ to, names: [[arabic, where], [english, there]] });
const settings = page('/legal/tax', 'إعدادات الضرائب', 'Tax settings', ['الضرائب', 'Tax']);
const position = page('/legal/tax-position', 'الموقف الضريبي', 'Tax position', ['الضرائب', 'Tax']);
const controls = page('/legal/controls', 'الضوابط والسجلات', 'Controls & registers');
const work = page('/legal/inbox/everybody', 'أعمال الجميع', 'Everybody’s work');
const all = [settings, position, controls, work];

const found = (term, pages = all) => pagesCalled(pages, term).map(({ to }) => to);

test('a page is found by its name in either language, however it is spelled', () => {
    assert.deepEqual(found('tax settings'), ['/legal/tax']);
    assert.deepEqual(found('إعدادات الضرائب'), ['/legal/tax']);
    assert.deepEqual(found('اعدادات'), ['/legal/tax'], 'without the mark on the letter');
    assert.deepEqual(found('controls and reg'), ['/legal/controls']);
    assert.deepEqual(found('settings tax'), ['/legal/tax'], 'the words in another order');
    assert.deepEqual(found('الاعدادات'), ['/legal/tax'], 'with the article, where the name has none');
    assert.deepEqual(found('t'), [], 'one letter is in every name');
    assert.deepEqual(found('&'), []);
});

test('the closest name comes first, and one page is named once', () => {
    const tax = page('/legal/other-taxes', 'ضرائب أخرى', 'Other taxes');
    assert.deepEqual(found('tax', [tax, position]), ['/legal/tax-position', '/legal/other-taxes'], 'beginning with it before holding it');

    const twice = [settings, page('/legal/tax', 'مركز الشؤون القانونية والامتثال', 'Legal & Compliance Center')];
    assert.deepEqual(found('legal', twice), ['/legal/tax']);
    assert.deepEqual(found('ال', twice), ['/legal/tax']);
});

test('a page that was not handed in is not named', () => {
    assert.deepEqual(found('tax settings', all.filter((one) => one !== settings)), []);
});
