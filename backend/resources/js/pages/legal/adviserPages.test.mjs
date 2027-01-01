/*
 * What passes between a business and its advisers from outside: the questions on both sides of the
 * door, what is said of one that ended with its engagement, and whose word a signature rests on. And a
 * room of papers for somebody with no account here.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import en from '../../i18n/en.js';
import { openPage } from '../../testing/openPage.mjs';
import { fromOutside, legalEntities } from '../../testing/legal.mjs';
import { aroundPapers } from '../../testing/legalPapers.mjs';

const PORTAL = '/legal/portal/entities/1';
const DESK = '/legal/entities/1';
const ENDED = { text: 'The engagement this was asked under has ended.', text_ar: 'انتهى التكليف الذي سُئلت عن هذا بموجبه.' };
const NOT_OPENED = { text: 'Taken back because the engagement that stands now does not open this record.', text_ar: 'سُحب لأن التكليف الساري الآن لا يفتح هذا السجل.' };
const NOBODY = { key: 'nobody_vouches', text: 'Nobody has confirmed yet that this account is theirs.', text_ar: 'لم يؤكد أحد بعد أن هذا الحساب له.' };
const NOT_YET = { key: 'your_account_is_not_vouched_for', text: 'Somebody at the business has to confirm that this account is yours.', text_ar: 'يجب أن يؤكد أحد في المنشأة أن هذا الحساب لك.' };
const EARLIER = { text: 'Signed before this was asked.', text_ar: 'وُقّع قبل أن يُطلب ذلك.' };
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
    vouched: null,
    signed_before_vouching: null,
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
async function theirs(asked, look = () => {}, meta = {}) {
    const page = await openPage('/legal/portal/reviews/7', {
        answers: { '/auth/me': fromOutside(['tax', 'filings']), [`${PORTAL}/reviews/7`]: { data: asked, meta: { verdicts: VERDICTS, signs_as: null, cannot_sign: [], ...meta } } },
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

test('a question taken back says so with its reason, also where more stands in the way of an answer', async () => {
    const text = await theirs(withdrawn({ taken_back_because: NOT_OPENED, cannot_answer: [NOT_YET] }));

    for (const said of ['No longer asked', NOT_OPENED.text, 'You can no longer answer this', NOT_YET.text]) assert.ok(text.includes(said), `"${said}" is not said in:\n${text}`);
});

test('whoever signs an answer reads what a signature rests on and what a verdict is', async () => {
    await theirs(question({ needs_a_signature: true }), async (page) => {
        await page.fire(page.all('input').find(({ props }) => props.type === 'radio' && props.value === 'accepted'), 'change', { target: { value: 'accepted', checked: true } });
        assert.ok(page.text().includes(en.legal.portal.review.signNote) && page.text().includes(VERDICTS.text), page.text());
    });
});

test('the reports an adviser draws up do not wait for what was handed to them', async () => {
    const who = fromOutside(['tax', 'reports'], 'page:report:requirements');
    const page = await openPage('/legal/portal/reports', {
        answers: {
            '/auth/me': who, '/legal/entities': legalEntities(), [PORTAL]: () => new Response('{}', { status: 500 }),
            '/legal/jurisdictions': { data: [] },
            [`${DESK}/compliance-reports/requirements`]: { data: { dataset: 'requirements', columns: [], rows: [] }, meta: { legal_entity_id: 1, total: 0, page: 1, per_page: 50, pages: 1, withheld: 0, undated: 0 } },
            [`${DESK}/compliance-reports`]: {
                data: { reports: [{ key: 'requirements', label: 'Requirements', label_ar: 'المتطلبات', about: 'What is required.', about_ar: 'ما هو مطلوب.', columns: [], statuses: [], period: null, period_ar: null, counts_documents: false }], saved: [] },
                meta: { formats: ['csv'], entities: [], documents: [] },
            },
        },
    });
    try {
        assert.match(page.text(), /What is required\.[\s\S]*Something went wrong/);
    } finally {
        page.close();
    }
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

/** One of the adviser's own pages, with what it asked for. */
async function portal(path, answers, look) {
    const me = fromOutside(['tax', 'filings']);
    const page = await openPage(`/legal/portal/${path}`, { answers: { '/auth/me': me, ...answers } });
    try {
        await look(page, me.user);
    } finally {
        page.close();
    }
}

test('the questions of an adviser open with the first that waits, and each settled one faces its answer', async () => {
    const asked = [question(), question({ id: 8, needs_a_signature: true }), answered({ id: 5, remarks: 'Both stand in the right box.' }), withdrawn({ id: 6, taken_back_because: NOT_OPENED })];
    await portal('reviews', { [`${PORTAL}/reviews`]: { data: asked, meta: { verdicts: VERDICTS } } }, (page) => {
        const text = page.text();
        assert.match(text, /Wanted from you first[\s\S]*Answer now[\s\S]*Then[\s\S]*Read and sign[\s\S]*Answered or taken back/);
        assert.match(text, /Accepted as it stands[\s\S]*Both stand in the right box\.[\s\S]*You answered on/);
        assert.match(text, new RegExp(NOT_OPENED.text));
        for (const id of [7, 8, 5, 6]) assert.ok(page.all('a').some(({ props }) => props.href === `/legal/portal/reviews/${id}?entity=1`), `question ${id} leads nowhere`);
    });
});

test('notes stand with whoever wrote them, and the mark is offered to those who may read marked ones', async () => {
    const note = (over) => ({ id: 1, body: 'The papers are on their way.', written_by: 'Reem Example', by_the_adviser: false, mine: false, written_at: '2026-12-15T06:20:00Z', privileged: false, ...over });
    const meta = (may) => ({ may_mark: may, privileged_notes: { text: 'Between you.', text_ar: 'بينكما.' } });
    const all = [1, 2, 3, 4].map((id) => note({ id, body: `Note ${id}.`, mine: id === 4, by_the_adviser: id === 4, written_by: id === 4 ? 'Salem Example' : 'Reem Example' }));
    await portal('notes', { [`${PORTAL}/notes`]: { data: all, meta: meta(true) } }, (page) => {
        assert.match(page.text(), /Written last[\s\S]*Note 1\.[\s\S]*Note 3\.[\s\S]*Written before[\s\S]*Note 4\./);
        assert.match(page.text(), /Salem Example, the adviser/);
        assert.equal(page.text().match(/Mark it privileged/g).length, 2, 'one by the box and one by the note of their own');
    });
    await portal('notes', { [`${PORTAL}/notes`]: { data: [], meta: meta(false) } }, (page) => {
        assert.match(page.text(), /Nothing has been written yet/);
        assert.doesNotMatch(page.text(), /Mark it privileged/);
        assert.equal(page.all('form').length, 1);
    });
});

test('the log keeps every hour of what happened several times on a day, and names whoever acted for the business', async () => {
    const line = (id, at, by, action = 'advisor.read') => ({ id, action, by, at, area: null, area_label: null, about: null, why: null });
    const me = fromOutside(['tax', 'filings']).user.name;
    const rows = [line(5, '2026-12-21T09:10:00Z', me), line(4, '2026-12-21T08:05:00Z', me), line(3, '2026-12-20T08:00:00Z', 'Reem Example', 'advisor.assigned'), line(2, '2026-12-20T07:00:00Z', null, 'advisor.assigned')];
    await portal('log', { [`${PORTAL}/activity`]: { data: rows, meta: { total: 4, per_page: 25, current_page: 1, last_page: 1 } } }, (page) => {
        const text = page.text();
        assert.match(text, /From you[\s\S]*From the business/);
        assert.match(text, /2 times/);
        for (const hour of ['12:10', '11:05', '11:00', '10:00']) assert.ok(text.includes(hour), `${hour} is gone`);
        assert.match(text, /Reem Example/);
    });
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
const engagement = (over = {}, meta = {}) => ({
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
    meta: { choices, verdicts: VERDICTS, privileged_notes: { text: 'Between you.', text_ar: 'بينكما.' }, cannot_sign: [], today: '2026-12-22', ...meta },
});

/** A return, and a page about the whole entity, as `GET …/assignments` lists them. */
const given = (over = {}) => ({
    id: 21, kind: 'filing', kind_label: { name: 'A return', name_ar: 'إقرار' }, subject_id: 31, page: null, title: 'Value added tax', title_ar: 'ضريبة القيمة المضافة', to: '/legal/filings/31?entity=1',
    purpose: 'To check it before it is sent.', copies: false, from: '2026-12-20T08:00:00Z', until: '2027-01-31T20:59:59Z', state: 'standing', state_label: { name: 'Open to the adviser', name_ar: 'متاح للمستشار' },
    because: null, given_by: 'Reem Example', given_at: '2026-12-20T08:00:00Z', ended_at: null, ended_by: null, ended_because: null, ...over,
});
const assigned = (...rows) => ({
    data: rows,
    meta: {
        choices: {
            kinds: [{ key: 'filing', area: 'filings', name: 'A return', name_ar: 'إقرار' }, { key: 'case', area: 'cases', name: 'A case', name_ar: 'قضية' }],
            pages: [{ key: 'tax_position', area: 'tax', name: 'The tax position', name_ar: 'المركز الضريبي' }, { key: 'law', area: 'rules', name: 'The law in force', name_ar: 'القانون الساري' }],
        },
        may_be_given: ['tax', 'filings'], may_allow_copies: true,
    },
});

async function ours(answer, look = () => {}, more = {}) {
    const page = await openPage('/legal/advisors/1/engagements/4', {
        answers: { ...aroundPapers, '/legal/entities': legalEntities(), [`${DESK}/engagements/4`]: answer, [`${DESK}/engagements/4/assignments`]: assigned(), ...more },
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

/* ── What they were given to see ──────────────────────────────────────────────────────── */

test('the page of an engagement says what the adviser sees, and that it is nothing until something is assigned', async () => {
    assert.match(await ours(engagement()), /Nothing has been assigned, so the adviser sees no record of this entity\./);

    const over = given({ id: 22, title: 'Income tax', state: 'taken_back', state_label: { name: 'Taken back', name_ar: 'سُحب' }, to: null, ended_at: '2026-12-21T08:00:00Z', ended_by: 'Huda Example', ended_because: 'It was sent.' });
    const text = await ours(engagement(), (page) => {
        assert.equal(page.all('button').filter((one) => one.text() === 'Take back').length, 1);
        assert.ok(page.all('a').some((one) => one.text().includes('Value added tax')));
    }, { [`${DESK}/engagements/4/assignments`]: assigned(given(), over) });

    for (const said of ['To check it before it is sent.', 'A return. To be read only', '1 that is over']) assert.ok(text.includes(said), said);
});

test('a page about the whole entity is assigned by its name, from those the engagement names', async () => {
    await ours(engagement(), async (page) => {
        await page.click('Assign records');
        const kind = page.all('select').find((one) => one.text().includes('A page about the whole entity'));
        assert.ok(!kind.text().includes('A case'), 'a kind the engagement does not name was offered');
    });
});

test('an adviser starts at what was assigned to them, and is told when it is nothing', async () => {
    const starts = async (rows) => {
        const page = await openPage('/legal/portal', {
            answers: {
                '/auth/me': fromOutside(['tax', 'filings']),
                [PORTAL]: { data: { ...engagement().data, assigned: rows, contacts: [], closings: [], cannot_sign: [], signs_as: null }, meta: { choices, verdicts: VERDICTS, privileged_notes: { text: 'Between you.', text_ar: 'بينكما.' } } },
            },
        });
        try {
            return [page.text(), page.all('a').map((one) => one.props.href)];
        } finally {
            page.close();
        }
    };

    assert.match((await starts([]))[0], /Nothing has been assigned to you yet/);
    const [text, links] = await starts([given()]);
    assert.match(text, /What was assigned to you/);
    assert.ok(links.includes('/legal/filings/31?entity=1'));
    // The tax figures of the whole entity were not given by name, so nothing leads to them.
    assert.ok(!links.some((one) => one?.startsWith('/legal/tax-position')));
});

test('a page that was not assigned says so, and nothing of it is asked for', async () => {
    const page = await openPage('/legal/tax-position?entity=1', { answers: { '/auth/me': fromOutside(['tax']) } });
    try {
        assert.match(page.text(), /Nothing of this kind has been assigned to you\./);
        assert.ok(!page.asked.some(({ path }) => path?.includes('tax-position')));
    } finally {
        page.close();
    }
});

test('a room that was assigned is entered signed in, and offers a copy where one may be taken', async () => {
    const paper = { id: 11, title: 'Trade licence', title_ar: 'الرخصة التجارية', version: 1, issued_on: null, allows: 'download', allows_label: { name: 'Take a copy', name_ar: 'أخذ نسخة' }, download_limit: 2, downloads_left: 2, opens: true };
    const enters = async (takes) => {
        const page = await openPage('/legal/portal/rooms/3?entity=1', {
            answers: {
                '/auth/me': fromOutside(['documents']),
                [`${PORTAL}/rooms/3`]: { data: { name: 'Papers for a loan', shared_by: { name: 'First Trading', name_ar: 'الأولى للتجارة' }, purpose: 'To consider a loan', closes_at: '2027-01-20T20:59:59Z', may_take_copies: takes, documents: [paper] }, meta: { limits: { text: 'Whoever opens a paper can photograph it.', text_ar: 'من يفتح مستنداً يستطيع تصويره.' }, recorded: { text: 'Every opening is recorded.', text_ar: 'يُسجَّل كل فتح.' } } },
            },
        });
        try {
            assert.match(page.text(), /Whoever opens a paper can photograph it\./);
            return page.all('button').map((one) => one.text());
        } finally {
            page.close();
        }
    };

    assert.ok((await enters(false)).includes('Read'));
    assert.equal((await enters(true)).length, (await enters(false)).length + 1);
});

/* ── Whose account an adviser signs from ──────────────────────────────────────────────── */

const sent = (page) => page.asked.filter(({ method }) => method !== 'GET').at(-1);
const ADVISER = '/legal/advisors/41';

/** `GET /legal/advisors/41`: an account in use that nobody has confirmed, and that this reader may confirm. */
const adviser = (vouching = {}, meta = {}) => ({
    data: {
        id: 41, name: 'Salem Example', signs_in_as: 'salem@adviser.test', role: { key: 'external_lawyer', name: 'External lawyer', name_ar: 'محامٍ خارجي' }, active: true,
        invitation: { state: 'accepted', state_label: { name: 'Accepted', name_ar: 'قُبلت' }, invited_by: 'Reem Example', invited_at: '2026-09-28T08:00:00Z', expires_at: '2026-10-05T08:00:00Z', accepted_at: '2026-09-29T08:00:00Z' },
        engagements: [], standings: [], vouched: (vouching.given ?? []).length > 0, may_sign_in: [],
        vouching: { given: [], ended: null, linked: [], ...vouching },
    },
    meta: {
        choices, standing_note: { text: 'It is what we were shown.', text_ar: 'هو ما عُرض علينا.' }, vouching_note: { text: 'A signature waits for a second colleague.', text_ar: 'ينتظر التوقيع زميلاً ثانياً.' },
        cannot_vouch: [], today: '2026-12-22', ...meta,
    },
});
const WORD = { id: 9, by: 'Huda Example', at: '2026-12-21T08:00:00Z', how: 'I rang their office.' };

async function whose(answers, look, options = {}) {
    const page = await openPage(ADVISER, { ...options, answers: { '/legal/entities': legalEntities(), ...answers } });
    try {
        await look(page);
    } finally {
        page.close();
    }
}

test('a colleague confirms that the account is the adviser\'s own, and says how they know', async () => {
    let answer = adviser({ linked: [{ text: 'A linked account opens it as well.', text_ar: 'يفتحه حساب مربوط أيضاً.' }] });

    await whose({
        [ADVISER]: () => answer,
        [`POST ${ADVISER}/vouching`]: () => { answer = adviser({ given: [WORD] }, { cannot_vouch: [{ key: 'you_vouch_already', text: 'You have confirmed this already.', text_ar: 'أكّدت هذا من قبل.' }] }); return { data: answer.data.vouching }; },
        [`POST ${ADVISER}/vouching/withdrawal`]: () => { answer = adviser({ ended: { text: 'The confirmation was taken back.', text_ar: 'سُحب التأكيد.', by: 'Huda Example', at: '2026-12-22T08:00:00Z', why: 'A partner reads it too.' } }); return { data: answer.data.vouching }; },
    }, async (page) => {
        assert.match(page.text(), /Whose account it is\nNobody has confirmed the account yet[^\n]*\nA linked account opens it as well\.\nA signature waits for a second colleague\.\nConfirm the account/);
        assert.match(page.text(), /A linked account opens it as well\./);

        await page.click('Confirm the account');
        assert.match(page.text(), /does nobody else know its password\? A linked account opens it as well\./);
        await page.click('Confirm the account');
        assert.equal(sent(page), undefined, 'sent without how they know');
        await page.fill('How you know', 'I rang their office.');
        await page.click('Confirm the account');
        assert.deepEqual([sent(page).path, sent(page).body], [`${ADVISER}/vouching`, { how: 'I rang their office.' }]);

        assert.match(page.text(), /Confirmed by \u2068?Huda Example\u2069?\n.*Dec 21, 2026.*\nI rang their office\./);
        assert.doesNotMatch(page.text(), /Confirm the account|You have confirmed this already/);

        await page.click('Take the confirmation back');
        await page.fill('Why', 'A partner reads it too.');
        await page.click('Take the confirmation back');
        assert.deepEqual([sent(page).path, sent(page).body], [`${ADVISER}/vouching/withdrawal`, { reason: 'A partner reads it too.' }]);
        assert.match(page.text(), /The confirmation was taken back\.\n.*Huda Example.*\nA partner reads it too\./);
    });
});

test('a licence that ran out is named with why it does not hold, and none is said to be on record only where that is so', async () => {
    const shown = { id: 6, body: 'Bar of Example City', body_ar: 'نقابة المدينة المثال', number: 'X-104', discipline: 'legal', discipline_label: { name: 'Legal', name_ar: 'قانوني' }, place: { name: 'Example City', name_ar: 'المدينة المثال' }, valid_from: '2024-01-01', valid_until: '2026-06-30', attested_by: 'Reem Example', attested_at: '2026-01-05T08:00:00Z', attested_on: 'The card', state: 'ended', state_label: { name: 'Ran out', name_ar: 'انتهى' }, withdrawn_because: null };
    const answer = adviser({ given: [WORD] });
    answer.data.standings = [shown];
    await whose({ [ADVISER]: answer }, (page) => {
        assert.match(page.text(), /\nBar of Example City, ran out\n/i);
        assert.doesNotMatch(page.text(), /None is on record\. Without one/);
    });
    await whose({ [ADVISER]: adviser({ given: [WORD] }) }, (page) => assert.match(page.text(), /None is on record\. Without one/));
});

test('whoever let the adviser in is told that somebody else confirms it, and an account nobody opened is not asked about', async () => {
    const YOURS = { key: 'you_let_them_in', text: 'You made the link, so another colleague confirms it.', text_ar: 'أنت من أنشأ الرابط، فيؤكده زميل آخر.' };

    await whose({ [ADVISER]: adviser({}, { cannot_vouch: [YOURS] }) }, (page) => {
        assert.match(page.text(), new RegExp(YOURS.text));
        assert.ok(!page.all('button').some((one) => one.text() === 'Confirm the account'));
    });

    await whose({ [ADVISER]: adviser({}, { cannot_vouch: [YOURS] }) }, (page) => {
        assert.match(page.text(), new RegExp(YOURS.text_ar));
        assert.deepEqual(page.driftingFigures(), []);
    }, { locale: 'ar' });

    const unopened = adviser({}, { cannot_vouch: [{ key: 'account_not_opened', text: 'Not opened.', text_ar: 'لم يُفتح.' }] });
    unopened.data.invitation = { ...unopened.data.invitation, state: 'open', accepted_at: null };
    await whose({ [ADVISER]: unopened }, (page) => assert.doesNotMatch(page.text(), /Whose account it is/));
});

test('the list of advisers and the page of an engagement say where a signature still waits for that', async () => {
    const row = adviser().data;
    const list = await openPage('/legal/advisors', {
        answers: { '/legal/entities': legalEntities(), '/legal/advisors': { data: [row, { ...row, id: 42, name: 'Mona Example', vouched: true }], meta: { choices, invitation_days: 7 } } },
    });
    try {
        const unsure = list.text().split('Accounts to be confirmed')[1];
        assert.match(unsure, /Salem Example/);
        assert.doesNotMatch(unsure, /Mona Example/);
    } finally {
        list.close();
    }

    const text = await ours(engagement({}, { cannot_sign: [NOBODY] }), (page) => {
        assert.ok(page.all('a').some((one) => one.text() === 'Open the adviser’s page' && one.props.href === ADVISER));
    });
    assert.match(text, new RegExp(`This adviser cannot sign yet\\n${NOBODY.text}`));
    assert.doesNotMatch(await ours(engagement()), /This adviser cannot sign yet/);
});

test('an adviser who is engaged and cannot sign in yet says so in the list, beside what they are', async () => {
    const row = adviser().data;
    const held = { id: 4, state: 'standing', state_label: { name: 'In force', name_ar: 'سارٍ' }, discipline_label: { name: 'Tax', name_ar: 'الضرائب' }, from: '2026-10-01', until: '2027-03-31', entity: { id: 1, name: 'First Trading Company W.L.L.' }, waiting: { reviews: 0, requests: 0 } };
    const open = { ...row.invitation, state: 'expired', state_label: { name: 'The link ran out', name_ar: 'انتهت صلاحية الرابط' }, accepted_at: null };
    const list = await openPage('/legal/advisors', {
        answers: { '/legal/entities': legalEntities(), '/legal/advisors': { data: [{ ...row, vouched: true, engagements: [held] }, { ...row, id: 42, name: 'Mona Example', engagements: [{ ...held, id: 5 }], invitation: open }], meta: { choices, invitation_days: 7, today: '2026-12-22' } } },
    });
    try {
        assert.match(list.text(), /Mona Example[^]*External lawyer, the link ran out/i);
        assert.equal(list.text().match(/The link ran out/gi).length, 1);
    } finally {
        list.close();
    }
});

test('an engagement that has not begun says in how many days it does, and a single question says where its answer goes', async () => {
    const ahead = engagement({ state: 'not_begun', state_label: { name: 'Not begun', name_ar: 'لم يبدأ' }, from: '2027-01-01' });
    assert.match(await ours(ahead), /From\nJan 1, 2027, in 10 days/i);

    const asked = { id: 5, state: 'open', state_label: { name: 'Open', name_ar: 'مفتوح' }, title: 'The bank letters', detail: null, needed_on: null, asked_by: 'Salem Example', asked_at: '2026-12-20T08:00:00Z', answer: null, answered_at: null, answered_by: null, closed_at: null, document: null, file: null, is_for_a_closing: false };
    assert.match(await ours(engagement({ requests: [asked] })), /Your answer appears on their pages/);
});

test('a signature says who confirmed the account, or that it is older than the question', async () => {
    const signed = (over) => answered({ needs_a_signature: true, signed_as: 'Synthetic Institute, SYN-1', ...over });
    const confirmed = signed({ vouched: { by: 'Huda Example', at: '2026-12-21T08:00:00Z' } });

    for (const read of [await ours(engagement({ reviews: [confirmed] })), await theirs(confirmed)]) {
        assert.match(read, /Huda Example\u2069? confirmed on \u2068?Dec 21, 2026\u2069? that the account is the adviser’s own/);
    }
    for (const read of [await ours(engagement({ reviews: [signed({ signed_before_vouching: EARLIER })] })), await theirs(signed({ signed_before_vouching: EARLIER }))]) {
        assert.match(read, new RegExp(EARLIER.text));
    }
});

test('an adviser whose account nobody confirmed reads why they cannot sign, and can still ask back', async () => {
    const rule = question({ needs_a_signature: true, subject: { ...question().subject, kind: 'rule_version', kind_label: { name: 'A rule', name_ar: 'قاعدة' } } });
    await theirs(rule, (page) => {
        const answers = page.all('input').filter((one) => one.props.type === 'radio');
        assert.match(page.text(), new RegExp(NOT_YET.text));
        assert.deepEqual(answers.map((one) => Boolean(one.props.disabled)), [false, false, true]);
    }, { cannot_sign: [NOT_YET] });

    const held = engagement().data;
    const start = await openPage('/legal/portal', {
        answers: {
            '/auth/me': fromOutside(['tax', 'filings']),
            [PORTAL]: {
                data: {
                    ...held, assigned: [], contacts: [], closings: [], cannot_sign: [NOT_YET],
                    signs_as: { id: 3, body: 'Synthetic Institute', body_ar: 'معهد تجريبي', number: 'SYN-1', valid_from: '2026-01-01', valid_until: null, attested_by: 'Reem Example', attested_at: '2026-10-01T08:00:00Z' },
                },
                meta: { choices, verdicts: VERDICTS, privileged_notes: { text: 'Between you.', text_ar: 'بينكما.' } },
            },
        },
    });
    try {
        assert.match(start.text(), new RegExp(`Your signature cannot be taken yet\\n${NOT_YET.text}`));
        assert.match(start.text(), /What you sign on/);
    } finally {
        start.close();
    }
});

/* ── A room of papers behind links ────────────────────────────────────────────────────── */

const ROOM = `${DESK}/data-rooms/3`;
const TOO_MUCH = { key: 'link_opens_too_much', text: 'Nothing more goes out until the link is taken back.', text_ar: 'لن يخرج شيء آخر حتى يُلغى الرابط.' };

const kept = (id, over = {}) => ({
    id, document_id: id, title: 'Trade licence', title_ar: 'الرخصة التجارية', masked: false, version: 1, sha256: 'ab'.repeat(32),
    allows: 'view', allows_label: { name: 'Read on the screen', name_ar: 'القراءة على الشاشة' }, download_limit: null, downloads: 0,
    added_by: 'Reem Example', added_at: '2026-12-19T09:10:00Z', released: true, is_redacted_copy: false, newer: null, in_the_way: [], ...over,
});
const link = (id, holder, over = {}) => ({
    id, holder, state: 'standing', state_label: { name: 'Works', name_ar: 'يعمل' }, expires_at: '2027-01-20T20:59:59Z',
    issued_by: 'Salem Example', issued_at: '2026-12-20T10:00:00Z', first_opened_at: null, last_opened_at: null, revoked_at: null, revoked_by: null, in_the_way: [], ...over,
});

/** `GET /legal/entities/1/data-rooms/3`: open, with one paper let out and one that waits. */
const room = (...links) => ({
    data: {
        id: 3, name: 'Papers for a loan', recipient: 'Cobble Bank', purpose: 'To consider a loan', state: 'open', state_label: { name: 'Open', name_ar: 'مفتوحة' },
        from: '2026-12-20', until: '2027-01-20', zone: 'Asia/Kuwait', zone_label: { name: 'Kuwait Time', name_ar: 'توقيت الكويت' },
        made_by: 'Reem Example', made_at: '2026-12-19T09:00:00Z', released_at: '2026-12-20T09:00:00Z', ended_at: null, ended_by: null, ended_reason: null,
        documents: [kept(11), kept(12, { title: 'Bank statement', title_ar: 'كشف الحساب', released: false })], links, waiting: null,
    },
    meta: {
        limits: { text: 'Whoever opens a paper can photograph it.', text_ar: 'من يفتح مستنداً يستطيع تصويره.' }, today: '2026-12-22', latest_end: '2027-06-20',
        zone: 'Asia/Kuwait', zone_label: { name: 'Kuwait Time', name_ar: 'توقيت الكويت' }, agrees_alone: true, most_downloads: 100, can_be_shared: ['pdf'],
        choices: { allows: [{ key: 'view', name: 'Read on the screen', name_ar: 'القراءة على الشاشة' }] },
    },
});

test('a link that holds back what waits in the room says so beside it, and is taken back there', async () => {
    let answer = room(link(8, 'S. Marl', { in_the_way: [TOO_MUCH] }), link(7, 'R. Cobble'));
    const answers = {
        '/legal/entities': legalEntities(),
        [ROOM]: () => answer,
        // The room's own log, which the page reads to say who looked at what.
        [`${ROOM}/activity`]: {
            data: [
                { id: 2, action: 'dataroom.document_viewed', by: null, through: 'R. Cobble', document: { title: 'Trade licence', title_ar: 'الرخصة التجارية', masked: false, version: 1 }, why: null, copy_sha256: null, at: '2026-12-21T10:00:00Z' },
                { id: 1, action: 'dataroom.entered', by: null, through: 'R. Cobble', document: null, why: null, copy_sha256: null, at: '2026-12-21T09:59:00Z' },
            ],
            meta: { total: 2, per_page: 200, current_page: 1, last_page: 1 },
        },
        [`POST ${ROOM}/links/8/revocation`]: () => {
            answer = room(link(8, 'S. Marl', { state: 'revoked', state_label: { name: 'Taken back', name_ar: 'أُلغي' }, revoked_by: 'Huda Example', revoked_at: '2026-12-22T09:00:00Z' }), link(7, 'R. Cobble'));

            return answer;
        },
    };

    const page = await openPage('/legal/data-room/3', { answers });
    try {
        // Who saw what is a part of the page: a paper a row, whoever holds a link a column, and only what was let out is in it.
        const seen = page.text().slice(page.text().indexOf('Who saw what'));
        assert.match(seen, /Paper\s*S\. Marl\s*Never came in\s*R\. Cobble\s*Came in on Dec 21, 2026\s*Trade licence\s*Did not open it\s*Looked at it/);
        assert.doesNotMatch(seen.slice(0, seen.indexOf('Looked at it')), /Bank statement/);
        assert.deepEqual(page.asked.filter(({ path }) => path.endsWith('/activity')).map(({ query }) => query.get('per_page')), ['200']);

        // The links stand after it, each with what is in its way.
        const [beside, below] = page.text().slice(page.text().lastIndexOf('S. Marl')).split('R. Cobble');
        assert.match(beside, new RegExp(TOO_MUCH.text));
        assert.doesNotMatch(below, new RegExp(TOO_MUCH.text));

        await page.click('Take the link back');
        await page.click('Take the link back');
        assert.deepEqual([sent(page).method, sent(page).path], ['POST', `${ROOM}/links/8/revocation`]);
        assert.doesNotMatch(page.text(), new RegExp(TOO_MUCH.text));
        assert.match(page.text(), /Taken back/);
    } finally {
        page.close();
    }

    answer = room(link(8, 'S. Marl', { in_the_way: [TOO_MUCH] }));
    const read = await openPage('/legal/data-room/3', { answers, locale: 'ar' });
    try {
        assert.match(read.text(), new RegExp(TOO_MUCH.text_ar));
    } finally {
        read.close();
    }
});
