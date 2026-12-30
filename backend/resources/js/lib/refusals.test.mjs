import test from 'node:test';
import assert from 'node:assert/strict';
import { readdirSync, readFileSync } from 'node:fs';
import { reasonOf, refusalsOf, whyClosed } from './refusals.js';

const words = {
    'legal.problem.duplicate:file': 'This file is already here.',
    'legal.problem.stale': 'This changed after you opened it.',
};
const t = (key, values = {}, fallback = key) => words[key] ?? fallback;
const refused = (payload, over = {}, locale = 'en') => refusalsOf({ status: 422, payload, errors: {}, ...over }, t, locale);

test('a problem is said in words, by its exact name or by its family, and once', () => {
    assert.deepEqual(refused({ problems: ['duplicate:file', 'stale:value', 'stale:draft'] }), [
        'This file is already here.', 'This changed after you opened it.',
    ]);
});

test('a problem nobody wrote words for leaves the server to say it, and its name is never shown', () => {
    const payload = { problems: ['something_new:x'], message: 'The letter was not recorded.', message_ar: 'لم تُسجَّل الرسالة.' };

    assert.deepEqual(refused(payload), ['The letter was not recorded.']);
    assert.deepEqual(refused(payload, {}, 'ar'), ['لم تُسجَّل الرسالة.']);
    assert.deepEqual(refused({ problems: ['something_new:x'] }), ['legal.frame.refusedUnknown']);
});

test('a sentence the server wrote for each problem comes before any of ours', () => {
    const details = [{ en: 'It is closed.', ar: 'أُغلقت.' }, { en: 'It is closed.', ar: 'أُغلقت.' }];

    assert.deepEqual(refused({ details, problems: ['stale:value'] }), ['It is closed.']);
    assert.deepEqual(refused({ details }, {}, 'ar'), ['أُغلقت.']);

    const reasons = [{ key: 'the_date_is_missing', text: 'Give the date.', text_ar: 'اكتب التاريخ.' }];

    assert.deepEqual(refused({ reasons, message: 'Not saved.', message_ar: 'لم يُحفظ.' }), ['Give the date.']);
    assert.deepEqual(refused({ reasons, message: 'Not saved.', message_ar: 'لم يُحفظ.' }, {}, 'ar'), ['اكتب التاريخ.']);
});

test('a field, a missing permission and a lost connection each say so', () => {
    assert.deepEqual(refused({}, { errors: { title: ['The title is too long.'] } }), ['The title is too long.']);
    assert.deepEqual(refused({}, { status: 403 }), ['legal.frame.refusedForbidden']);
    assert.deepEqual(refused(null, { status: 0 }), ['legal.frame.refusedOffline']);
    assert.deepEqual(refused(null, { status: 500 }), ['legal.frame.refusedUnknown']);
});

test('an act a policy stopped says which and why, in the language of the page', () => {
    const payload = { error: 'guardrail_held', message: 'In whichever language was asked in.', guardrail: { reason_en: 'The policy holds this.', reason_ar: 'تعلّق السياسة هذه العملية.' } };

    assert.deepEqual(refused(payload, { status: 409 }), ['The policy holds this.']);
    assert.deepEqual(refused(payload, { status: 409 }, 'ar'), ['تعلّق السياسة هذه العملية.']);
});

test('one sentence is about the field where it is the field\u2019s fault, and the page\u2019s own where nothing was asked', () => {
    const error = { status: 422, message: 'Some of this was not accepted.', errors: { file: ['Macro files are not accepted.'] } };

    assert.equal(reasonOf(error, 'The file did not go up.', 'file'), 'Macro files are not accepted.');
    assert.equal(reasonOf(error, 'The file did not go up.', 'recording'), 'Some of this was not accepted.');
    assert.equal(reasonOf(new TypeError('x is undefined'), 'The file did not go up.'), 'The file did not go up.');
});

/* What the server answered is `payload`. Read as `body`, every reason it gave was lost and nothing said so. */
test('no page reads the answer of a failed request by a name it does not have', () => {
    const root = new URL('../', import.meta.url);
    const lost = readdirSync(root, { recursive: true })
        .filter((file) => /\.(vue|js)$/.test(file))
        .filter((file) => /\b(error|cause|failure|err|e)\?*\.body\b/.test(readFileSync(new URL(file, root), 'utf8')));

    assert.deepEqual(lost, []);
});

test('a page that is kept closed says the reasons where the server lists them, and its message where it lists none', () => {
    const listed = { payload: { message: 'This was not saved. The reasons are listed.', message_ar: 'لم يُحفظ هذا. الأسباب مذكورة أدناه.', details: [{ code: 'closed', en: 'This part of the books is closed.', ar: 'هذا الجزء من الدفاتر مغلق.' }] } };

    assert.equal(whyClosed(listed, 'ar'), 'هذا الجزء من الدفاتر مغلق.');
    assert.equal(whyClosed(listed, 'en'), 'This part of the books is closed.');
    assert.equal(whyClosed({ payload: { message: 'It needs a permission.', message_ar: 'يحتاج إلى صلاحية.' } }, 'ar'), 'يحتاج إلى صلاحية.');
    assert.equal(whyClosed({ payload: { message: 'Forbidden' } }, 'ar'), null);
});
