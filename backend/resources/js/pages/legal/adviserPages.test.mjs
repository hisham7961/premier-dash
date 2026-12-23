/*
 * What passes between a business and its advisers from outside: the questions on both sides of the
 * door, and what is said of one that ended with its engagement.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../testing/openPage.mjs';
import { fromOutside, legalEntities } from '../../testing/legal.mjs';
import { aroundPapers } from '../../testing/legalPapers.mjs';

const PORTAL = '/legal/portal/entities/1';
const DESK = '/legal/entities/1';
const ENDED = { text: 'The engagement this was asked under has ended.', text_ar: 'انتهى التكليف الذي سُئلت عن هذا بموجبه.' };
const NOT_OPENED = { text: 'Taken back because the engagement that stands now does not open this record.', text_ar: 'سُحب لأن التكليف الساري الآن لا يفتح هذا السجل.' };
const OUTSIDE = { text: 'Nothing opened this record to the adviser when this was answered.', text_ar: 'لم يكن شيء يفتح هذا السجل للمستشار حين أجاب.' };

/** A question to an adviser about a return, waiting for its answer unless told otherwise. */
const question = (over = {}) => ({
    id: 7,
    engagement_id: 4,
    state: 'open',
    state_label: { name: 'Waits for an answer', name_ar: 'بانتظار الجواب' },
    subject: { kind: 'filing', kind_label: { name: 'A return', name_ar: 'إقرار' }, id: 31, title: 'Value added tax', title_ar: 'ضريبة القيمة المضافة', gone: false, version: 2 },
    question: 'Is the tax on the two imports treated as it should be?',
    wanted_by: '2026-12-28',
    asked_by: 'Reem Example',
    asked_at: '2026-12-20T08:00:00Z',
    adviser: { id: 41, name: 'Salem Example' },
    needs_a_signature: false,
    verdict: null,
    verdict_label: null,
    remarks: null,
    answered_at: null,
    signed_as: null,
    given_outside: null,
    taken_back_because: null,
    may_answer: true,
    cannot_answer: [],
    has_a_file: false,
    versions: { asked: '1a'.repeat(32), answered: null, now: '1a'.repeat(32), moved_since_asked: false, moved_since_answered: false },
    ...over,
});
const answered = (over = {}) => question({
    state: 'answered',
    state_label: { name: 'Answered', name_ar: 'أُجيب عنه' },
    verdict: 'accepted',
    verdict_label: { name: 'Accepted as it stands', name_ar: 'مقبول كما هو' },
    answered_at: '2026-12-21T08:00:00Z',
    may_answer: false,
    ...over,
});
const withdrawn = (over = {}) => question({ state: 'withdrawn', state_label: { name: 'No longer asked', name_ar: 'لم يعد مطلوباً' }, may_answer: false, ...over });
const VERDICTS = { text: 'A verdict is an opinion.', text_ar: 'الحكم رأي.' };

/** The question as the adviser's own page asks for it. */
async function theirs(asked, look = () => {}, options = {}) {
    const page = await openPage('/legal/portal/reviews/7', {
        ...options,
        answers: { '/auth/me': fromOutside(['tax', 'filings']), [`${PORTAL}/reviews/7`]: { data: asked, meta: { verdicts: VERDICTS, signs_as: null, cannot_sign: [] } } },
    });
    try {
        await look(page);

        return page.text();
    } finally {
        page.close();
    }
}

/* ── The adviser's side ───────────────────────────────────────────────────────────────── */

test('a question that can be answered offers its answers, and says nothing stands in the way', async () => {
    const text = await theirs(question(), (page) => assert.equal(page.all('form').length, 1));

    assert.match(text, /Waits for you/);
    assert.doesNotMatch(text, /You can no longer answer this/);
});

test('a question whose engagement is over says why, and has nothing to answer it with', async () => {
    const text = await theirs(question({ may_answer: false, cannot_answer: [ENDED] }), (page) => assert.equal(page.all('form').length, 0));

    assert.match(text, /You can no longer answer this\nThe engagement this was asked under has ended\./);
    assert.doesNotMatch(text, /Waits for you/);
});

test('a question that was taken back with its engagement says so in the language it is read in', async () => {
    assert.match(await theirs(withdrawn({ taken_back_because: NOT_OPENED })), new RegExp(NOT_OPENED.text));
    const arabic = { ...fromOutside(['tax', 'filings']) };
    arabic.user = { ...arabic.user, preferences: { ...arabic.user.preferences, locale: 'ar' } };
    const page = await openPage('/legal/portal/reviews/7', {
        locale: 'ar',
        answers: { '/auth/me': arabic, [`${PORTAL}/reviews/7`]: { data: withdrawn({ taken_back_because: NOT_OPENED }), meta: { verdicts: VERDICTS, signs_as: null, cannot_sign: [] } } },
    });
    try {
        assert.match(page.text(), new RegExp(NOT_OPENED.text_ar));
        assert.deepEqual(page.driftingFigures(), []);
    } finally {
        page.close();
    }
});

test('an answer that was given when nothing opened the record says so beside it', async () => {
    assert.match(await theirs(answered({ given_outside: OUTSIDE })), new RegExp(OUTSIDE.text));
    assert.doesNotMatch(await theirs(answered()), new RegExp(OUTSIDE.text));
});

/* ── The business's side ──────────────────────────────────────────────────────────────── */

const choices = {
    roles: [{ key: 'external_lawyer', name: 'External lawyer', name_ar: 'محامٍ خارجي' }],
    disciplines: [{ key: 'tax', name: 'Tax', name_ar: 'الضرائب', usual_areas: ['tax', 'filings'] }],
    areas: [
        { key: 'tax', name: 'Taxes', name_ar: 'الضرائب' },
        { key: 'filings', name: 'Returns', name_ar: 'الإقرارات' },
    ],
    categories: [{ key: 'accounting', name: 'The accounts', name_ar: 'الحسابات', means: 'The books.', means_ar: 'الدفاتر.' }],
};

/** `GET /legal/entities/1/engagements/4`. */
const engagement = (over = {}) => ({
    data: {
        id: 4, state: 'standing', state_label: { name: 'In force', name_ar: 'سارٍ' },
        discipline: 'tax', discipline_label: { name: 'Tax', name_ar: 'الضرائب' }, purpose: 'The return of the third quarter.',
        from: '2026-10-01', until: '2027-03-31', areas: ['tax', 'filings'], opens: [], copies: true, ended_at: null, ended_by: null, ended_because: null,
        entity: { id: 1, name: 'First Trading Company W.L.L.', name_ar: 'شركة الأولى للتجارة ذ.م.م' },
        adviser: { id: 41, name: 'Salem Example', signs_in_as: 'salem@adviser.test', role: { key: 'external_lawyer', name: 'External lawyer', name_ar: 'محامٍ خارجي' }, active: true },
        given_by: 'Reem Example', given_at: '2026-10-01T08:00:00Z', approval_id: null, waiting: { reviews: 0, requests: 0 },
        reviews: [], requests: [], notes: [], documents: [],
        ...over,
    },
    meta: { choices, verdicts: VERDICTS, privileged_notes: { text: 'Between you.', text_ar: 'بينكما.' }, today: '2026-12-22' },
});

async function ours(answer, look = () => {}) {
    const page = await openPage('/legal/advisors/1/engagements/4', {
        answers: { ...aroundPapers, '/legal/entities': legalEntities(), [`${DESK}/engagements/4`]: answer },
    });
    try {
        await look(page);

        return page.text();
    } finally {
        page.close();
    }
}

test('whoever engaged the adviser reads why a question ended, and offers no way to take back what has', async () => {
    const text = await ours(engagement({ reviews: [withdrawn({ taken_back_because: NOT_OPENED })] }), (page) => {
        assert.ok(!page.all('button').some((one) => one.text() === 'Take the question back'));
    });

    assert.match(text, new RegExp(NOT_OPENED.text));
});

test('an answer nothing opened the record for is marked where the business reads it', async () => {
    assert.match(await ours(engagement({ reviews: [answered({ given_outside: OUTSIDE })] })), new RegExp(OUTSIDE.text));
});
