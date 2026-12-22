import test from 'node:test';
import assert from 'node:assert/strict';

// The formatting module reads the page's time zone as it loads.
globalThis.window = {};

const { answerBy, counted, daysTo, endsIn, inLanguage, placeOf, problemText, refusalsOf, titleOf, valueText, viewOf } = await import('./legalWords.js');

/** Says which sentence was asked for and with what, so a test reads the choice and not the wording. */
const known = ['legal.problem.duplicate:file', 'legal.problem.integrity', 'legal.problem.unknown', 'legal.problem.offline', 'legal.problem.forbidden'];
const t = (key, values = {}, fallback = key) => (key.startsWith('legal.problem.') && !known.includes(key)
    ? fallback
    : [key, ...Object.values(values)].join(' '));
const tn = (key, count) => `${key} ${count}`;
const say = { t, tn, locale: 'en' };
const days = (value) => ({ state: 'ok', value: String(value) });
const none = { state: 'unavailable', value: null, reason: 'not_yet_measured' };

test('a name is given in the other language rather than left out', () => {
    assert.equal(inLanguage('ar', 'Registry', 'السجل'), 'السجل');
    assert.equal(inLanguage('ar', 'Registry', null), 'Registry');
    assert.equal(inLanguage('en', '', 'السجل'), 'السجل');
    assert.equal(inLanguage('en', null, ''), null);
});

test('a withheld title is no title, whatever mark it was sent with', () => {
    assert.equal(titleOf({ masked: true, title: '•••', title_ar: '•••' }, 'en'), null);
    assert.equal(titleOf({ masked: false, title: 'Licence', title_ar: 'رخصة' }, 'ar'), 'رخصة');
});

test('a count that did not arrive is not nought', () => {
    assert.deepEqual(counted(0), { state: 'ok', value: 0 });
    assert.equal(counted(undefined), null);
    assert.equal(daysTo(none), null);
    assert.equal(daysTo(days(-3)), -3);
});

test('a paper says how long it has left, how long ago it ended, or that nobody has confirmed the day', () => {
    const ending = (position, metric, over = {}) => endsIn({ expires_on: '2027-01-31', position, days_remaining: metric, ...over }, say);

    assert.deepEqual(ending('current', days(165)), { text: 'legal.document.ends.in 165', tone: null });
    assert.deepEqual(ending('lapsing', days(40)), { text: 'legal.document.ends.in 40', tone: 'warning' });
    assert.deepEqual(ending('lapsed', days(-12)), { text: 'legal.document.ends.ago 12', tone: 'danger' });
    assert.deepEqual(ending('lapsing', days(0)), { text: 'legal.document.ends.today', tone: 'warning' });
    // Read off the paper and confirmed by nobody: no number of days, however near the date looks.
    assert.deepEqual(ending('lapsing', none, { proposed: true }), { text: 'legal.document.ends.unconfirmed', tone: 'warning' });
    assert.deepEqual(endsIn({ expires_on: null }, say), { text: 'legal.document.ends.none', tone: null });
});

test('a letter counts days only to a confirmed day, and says what stands in the way of one', () => {
    const answer = (position, metric = none) => answerBy({ position, days_remaining: metric }, say);

    assert.deepEqual(answer('overdue', days(-4)), { text: 'legal.letter.position.overdue 4', tone: 'danger' });
    assert.deepEqual(answer('due', days(0)), { text: 'legal.letter.position.today', tone: 'warning' });
    assert.deepEqual(answer('due', days(14)), { text: 'legal.letter.position.due 14', tone: 'warning' });
    assert.deepEqual(answer('due', days(15)), { text: 'legal.letter.position.due 15', tone: null });
    for (const open of ['unconfirmed', 'not_counted', 'not_read', 'none_found']) {
        assert.deepEqual(answer(open), { text: `legal.letter.position.${open}`, tone: 'warning' });
    }
    for (const settled of ['none_stated', 'answered', 'closed', 'not_ours']) {
        assert.deepEqual(answer(settled), { text: `legal.letter.position.${settled}`, tone: null });
    }
});

test('a figure above a list is on when the filters are the ones it asked for, however many it needs', () => {
    const views = { active: { state: 'active' }, lapsed: { state: 'active', expiry: 'lapsed' } };

    assert.equal(viewOf(views, { state: 'active', expiry: 'lapsed' }), 'lapsed');
    assert.equal(viewOf(views, { state: 'active', expiry: '' }), 'active');
    assert.equal(viewOf(views, { state: '', expiry: 'lapsed' }), null);
});

test('a value is said as what it is, and a place as far as it is known', () => {
    assert.equal(valueText(null, say), null);
    assert.equal(valueText({ number: 'EX-1' }, say), 'EX-1');
    assert.equal(valueText({ days: 21, day_type: 'calendar', runs_from: 'receipt' }, say), 'legal.document.period.calendar 21 legal.document.runsFrom.receipt');
    assert.equal(valueText({ days: 21 }, say), 'legal.document.period.unstated 21 legal.document.runsFrom.unstated');

    assert.equal(placeOf({ cited_page: 2, cited_line: 4, cited_section: '2.1' }, t), 'legal.document.place.section 2.1 legal.document.place.line 2 4');
    assert.equal(placeOf({ cited_page: null, cited_line: 4, cited_section: null }, t), 'legal.document.place.onlyLine 4');
    assert.equal(placeOf({ cited_page: null, cited_line: null, cited_section: '2.1' }, t), null);
});

test('a refusal is one sentence for each reason, and never the name the server uses for it', () => {
    assert.equal(problemText('duplicate:file', t), 'legal.problem.duplicate:file');
    assert.equal(problemText('integrity:bytes_discarded', t), 'legal.problem.integrity');
    assert.equal(problemText('something_new', t), 'legal.problem.unknown');

    const refused = (payload, status = 422, errors = {}) => refusalsOf({ status, payload, errors }, t);
    assert.deepEqual(refused({ problems: ['duplicate:file', 'integrity:x', 'integrity:y'] }), ['legal.problem.duplicate:file', 'legal.problem.integrity']);
    assert.deepEqual(refused({}, 422, { title: ['The title is too long.'] }), ['The title is too long.']);
    assert.deepEqual(refused({}, 403), ['legal.problem.forbidden']);
    assert.deepEqual(refused(null, 500), ['legal.problem.unknown']);
    assert.deepEqual(refusalsOf({ status: 0 }, t), ['legal.problem.offline']);
});
