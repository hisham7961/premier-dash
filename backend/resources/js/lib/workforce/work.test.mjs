import test from 'node:test';
import assert from 'node:assert/strict';
import { askedIn, noteOf } from './work.js';
import { inOffice } from './filters.js';

test('what an employee has to know first is said in the language of the reader, and what a person wrote stays whole', () => {
    const asked = { why: { key: 'say_first' }, note: 'ليتابع يحتاج أن يعرف: العنوان.\nTo go on it has to know: Title.' };
    assert.equal(noteOf(asked, 'ar'), 'ليتابع يحتاج أن يعرف: العنوان.');
    assert.equal(noteOf(asked, 'en'), 'To go on it has to know: Title.');
    assert.equal(askedIn(asked.note, 'en'), 'To go on it has to know: Title.');
    assert.equal(askedIn('أي شهر؟', 'en'), 'أي شهر؟');
    const written = { why: { key: 'paused_by_a_person' }, note: 'بعد الجرد\nAfter the count' };
    assert.equal(noteOf(written, 'ar'), written.note);
    assert.equal(noteOf({ why: null, note: null }, 'ar'), null);
});

test('an address names its office once', () => {
    assert.equal(inOffice('/workforce/work/3', 2), '/workforce/work/3?office=2');
    assert.equal(inOffice('/workforce/work/3?office=2', 2), '/workforce/work/3?office=2');
    assert.equal(inOffice('/workforce/work/3?part=steps', 2), '/workforce/work/3?part=steps&office=2');
    assert.equal(inOffice(null, 2), null);
});
