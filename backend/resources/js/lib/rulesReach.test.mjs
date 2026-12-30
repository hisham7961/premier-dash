/* How far the approved rules reach, in words. */
import assert from 'node:assert/strict';
import { test } from 'node:test';

globalThis.window ??= {};
const { whatIsLeftOut } = await import('./rulesReach.js');

const kuwait = { id: 1, name: 'Kuwait', name_ar: 'الكويت' };
const block = { missing: [{ state: 'uncovered', activity: 'import_export', label: 'Import and export', place: kuwait }, { state: 'uncovered', activity: null, label: 'Bookbinding', place: kuwait }] };
const plain = (said) => said.join(' ').replace(/[\u2066-\u2069\u200f]/g, '');
const t = (key, { what, place, names } = {}) => ({ 'legal.tower.inPlace': `${what} @ ${place}`, 'legal.tower.notCovered': `No rules: ${names}` })[key];

test('an activity is called by its name in the language of the reader where it is known, and by its own words otherwise', () => {
    const activity = (code) => ({ import_export: 'الاستيراد والتصدير' })[code] ?? null;

    const arabic = plain(whatIsLeftOut('activities', block, { t, locale: 'ar', activity }));
    const english = plain(whatIsLeftOut('activities', block, { t, locale: 'en' }));

    assert.match(arabic, /الاستيراد والتصدير @ الكويت/);
    assert.doesNotMatch(arabic, /Import/);
    assert.match(arabic, /Bookbinding @ الكويت/);
    assert.match(english, /Import and export @ Kuwait.*Bookbinding @ Kuwait/);
});
