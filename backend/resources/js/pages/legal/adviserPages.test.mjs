/*
 * What passes between a business and its advisers from outside: the questions on both sides of the
 * door, what is said of one that ended with its engagement, and whose word a signature rests on. And a
 * room of papers for somebody with no account here.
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
        assert.match(page.text(), /Whose account it is\nA signature waits for a second colleague\.\nConfirm the account\nNobody has confirmed the account yet/);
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
        assert.equal(list.text().match(/Not confirmed as theirs yet/g)?.length, 1);
    } finally {
        list.close();
    }

    const text = await ours(engagement({}, { cannot_sign: [NOBODY] }), (page) => {
        assert.ok(page.all('a').some((one) => one.text() === 'Open the adviser’s page' && one.props.href === ADVISER));
    });
    assert.match(text, new RegExp(`This adviser cannot sign yet\\n${NOBODY.text}`));
    assert.doesNotMatch(await ours(engagement()), /This adviser cannot sign yet/);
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
                    ...held, contacts: [], closings: [], cannot_sign: [NOT_YET],
                    signs_as: { id: 3, body: 'Synthetic Institute', body_ar: 'معهد تجريبي', number: 'SYN-1', valid_from: '2026-01-01', valid_until: null, attested_by: 'Reem Example', attested_at: '2026-10-01T08:00:00Z' },
                },
                meta: { choices, verdicts: VERDICTS, privileged_notes: { text: 'Between you.', text_ar: 'بينكما.' } },
            },
        },
    });
    try {
        assert.match(start.text(), new RegExp(`What you sign on\\n[^\\n]*\\n${NOT_YET.text}`));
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
        [`POST ${ROOM}/links/8/revocation`]: () => {
            answer = room(link(8, 'S. Marl', { state: 'revoked', state_label: { name: 'Taken back', name_ar: 'أُلغي' }, revoked_by: 'Huda Example', revoked_at: '2026-12-22T09:00:00Z' }), link(7, 'R. Cobble'));

            return answer;
        },
    };

    const page = await openPage('/legal/data-room/3', { answers });
    try {
        const [beside, below] = page.text().slice(page.text().indexOf('S. Marl')).split('R. Cobble');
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
