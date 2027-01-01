/*
 * The closing of the books, opened and read: the list of periods, and one period with everything
 * it stands on.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { LEGAL_MODULES } from '../../lib/legalModules.js';
import { estimate, legalEntities, money, unavailable } from '../../testing/legal.mjs';
import { inOrder, offers, times, visit, written } from '../../testing/visit.mjs';

/** The button of the form that is open. The page behind it may have one that says the same. */
async function press(page, label) {
    const form = page.all('div').find((piece) => piece.props.role === 'dialog');
    const button = form?.all('button').find((piece) => piece.text().trim() === label);
    assert.ok(button, `no open form has a button that says "${label}"`);
    await page.fire(button, 'click');
}

const DISCLAIMER = { en: 'A finished checklist is not a filing.', ar: 'القائمة المكتملة ليست إقراراً.' };
const filing = { due_on: '2099-01-30', obligation_id: 7, title: 'Example tax return', title_ar: 'إقرار ضريبي مثال' };

const period = (id, name, name_ar, over = {}) => ({
    id, company_id: 1, company: 'First Trading', scope: 'month', label: `M${id}`, name, name_ar,
    period_start: `2026-${String(id).padStart(2, '0')}-01`, period_end: `2026-${String(id).padStart(2, '0')}-28`,
    status: 'in_progress', status_label: 'In progress', status_label_ar: 'قيد العمل',
    opened_by: 'Example accountant', opened_at: '2026-12-11T06:00:00Z', reopened_at: null, reopen_reason: null,
    next_filing: null, open_work: { steps: 0, missing: 0 }, waiting: null, version: 1, approved: null, ...over,
});

const october = period(10, 'October 2026', 'أكتوبر 2026', { next_filing: filing });
const november = period(11, 'November 2026', 'نوفمبر 2026', { next_filing: filing, open_work: { steps: 3, missing: 1 } });
const september = period(9, 'September 2026', 'سبتمبر 2026', {
    status: 'approved', status_label: 'Approved', status_label_ar: 'معتمدة', open_work: null, approved: { by: 'Example owner', with: null, at: '2026-10-12T06:00:00Z' },
});

const list = (periods, meta = {}) => ({ data: { periods }, meta: { total: periods.length, may_open_for: [1, 2], disclaimer: DISCLAIMER, ...meta } });

/* ── The list ─────────────────────────────────────────────────────────────────────────── */

test('the next filing leads, then what each period still needs, then who signed the rest', async () => {
    const answers = { '/legal/closing/periods': list([september, november, october]) };

    inOrder(await visit('/legal/closing', answers),
        'Next filing from books not closed yet', 'Jan 30, 2099', 'Example tax return', 'October 2026, November 2026',
        'Not finished', 'October 2026', 'Every step is done', 'November 2026', '3 steps, 1 answer missing',
        'Approved', 'Approved by Example owner', 'September 2026', 'Oct 12, 2026', DISCLAIMER.en);

    inOrder(await visit('/legal/closing', answers, { locale: 'ar' }, (page) => assert.deepEqual(page.driftingFigures(), [])),
        'أقرب إقرار من دفاتر لم تُقفَل بعد', 'إقرار ضريبي مثال', 'أكتوبر 2026 ونوفمبر 2026',
        'لم تكتمل', '3 خطوات وإجابة واحدة ناقصة', 'معتمدة', 'سبتمبر 2026', DISCLAIMER.ar);
});

test('with nothing due the page leads with how many periods are left, and with none left it says so', async () => {
    inOrder(await visit('/legal/closing', { '/legal/closing/periods': list([period(11, 'November 2026', 'نوفمبر 2026'), september]) }), 'Periods not finished', '1', 'None on record');

    const done = await visit('/legal/closing', { '/legal/closing/periods': list([september]) });
    assert.match(done, /Every period opened here is approved/);
    assert.ok(!done.includes('Not finished'));
});

test('a period says its stage, what is still to be done while it waits for an answer, and which filing is drawn from it or that none is', async () => {
    const waiting = period(11, 'November 2026', 'نوفمبر 2026', { next_filing: { due_on: '2099-02-28', obligation_id: 8, title: 'Second example return', title_ar: 'إقرار ثانٍ' }, status: 'in_review', status_label: 'In review', waiting: { stage: 'review' }, open_work: { steps: 2, missing: 0 } });
    const text = await visit('/legal/closing', { '/legal/closing/periods': list([october, waiting, period(12, 'December 2026', 'ديسمبر 2026')]) });

    inOrder(text, 'Not finished', 'October 2026', 'In progress', 'Every step is done');
    inOrder(text, 'November 2026', 'Waiting for its review, 2 steps', 'In review, filing due Feb 28, 2099, Second example return');
    inOrder(text, 'December 2026', 'In progress, Next filing: None on record');
});

test('a period is opened from the list by somebody who may, for the books they are looking at', async () => {
    const opening = {
        '/legal/closing/periods': list([]),
        '/legal/closing/catalogue': { data: { scopes: [{ scope: 'month', label: 'Month', label_ar: 'شهر' }, { scope: 'quarter', label: 'Quarter', label_ar: 'ربع سنة' }] }, meta: {} },
        'POST /legal/closing/periods': { data: { id: 12 } },
        '/legal/closing/periods/12': whole(period(12, 'December 2026', 'ديسمبر 2026')),
    };

    await visit('/legal/closing', opening, {}, async (page) => {
        assert.match(page.text(), /No period has been opened yet/);
        await page.click('Open a period');
        assert.ok(!page.text().includes('Company'), 'one company is not a choice');
        await page.fill('Length', 'quarter');
        await page.fill('A day inside it', '2026-11-15');
        await press(page, 'Open the period');

        assert.deepEqual(written(page), [['POST /legal/closing/periods', { company_id: 1, scope: 'quarter', as_of: '2026-11-15' }]]);
        assert.equal(page.where().path, '/legal/closing/12');
    });

    // The server says for whose books: a permission for one company is no permission of the person.
    const reader = await visit('/legal/closing', { '/legal/closing/periods': list([november], { may_open_for: [] }) }, { permissions: ['legal.view'] });
    assert.ok(!reader.includes('Open a period'));
    const elsewhere = await visit('/legal/closing', { '/legal/closing/periods': list([november], { may_open_for: [3] }) }, { permissions: ['legal.view'] });
    assert.ok(!elsewhere.includes('Open a period'), 'they prepare the books of a company they are not looking at');
});

test('periods of several companies each say whose they are', async () => {
    const companies = [{ id: 1, name: 'First Trading' }, { id: 2, name: 'Second Trading' }];
    const text = await visit('/legal/closing', { '/legal/closing/periods': list([november, period(8, 'August 2026', 'أغسطس 2026', { company_id: 2, company: 'Second Trading' })]) }, { companies });

    inOrder(text, 'Not finished', 'November 2026', 'First Trading', 'August 2026', 'Second Trading');
});

/* ── One period ───────────────────────────────────────────────────────────────────────── */

const step = (key, label, over = {}) => ({
    key, label, label_ar: `${label} (ع)`, evidence: `What shows it: ${key}.`, evidence_ar: `ما يثبتها: ${key}.`, responsibility: 'accountant',
    blocking: true, complete: false, completed_by: null, completed_at: null, evidence_reference: null, note: null, ...over,
});

const bank = step('bank_and_cash_reconciled', 'Bank and cash accounts are reconciled');
const bills = step('supplier_documents_entered', 'Supplier bills are entered', { complete: true, completed_by: 'Example accountant', completed_at: '2026-12-12T06:00:00Z', evidence_reference: 'Folder 11' });

const asked = (over = {}) => ({
    id: 5, subject: 'Statement of the bank', subject_ar: 'كشف حساب البنك', affects: 'The closing balance', affects_ar: 'رصيد الإقفال', requested_from: 'Example Bank', asked_of: null,
    due_on: '2026-01-10', status: 'open', blocking: true, answered_by: null, answered_at: null, answer: null, work: null, may_answer: true, may_withdraw: true, why_not: null, ...over,
});

/** The same as a piece of work on somebody's list. */
const work = (over = {}) => ({
    id: 81, what: { code: 'closing_information', en: 'Information a closing waits for', ar: 'معلومة ينتظرها إقفال' }, title: { en: 'Statement of the bank', ar: 'كشف حساب البنك' }, is_title_withheld: false, detail: null,
    state: { code: 'open', en: 'Not started', ar: 'لم يبدأ' }, stopped_because: null, holder: 'Example colleague', asked_by: 'Example accountant', asked_at: '2026-12-11T06:00:00Z', target_on: null,
    done_by: null, done_at: null, done_note: null, hand_on: null, ...over,
});

/** What an adviser from outside asked for, which this period waits for. */
const advice = (over = {}) => ({
    id: 21, title: 'Lease of the warehouse', is_title_withheld: false, asked_by: 'Lantern Adviser', asked_at: '2026-12-11T06:00:00Z', needed_on: '2099-01-20', state: 'open',
    state_said: { en: 'Waiting for the business', ar: 'بانتظار المنشأة' }, answered_by: null, answered_at: null, work: work({ id: 82, holder: 'Example manager' }), link: '/legal/advisors/1/engagements/4', may_untie: false, ...over,
});

const clean = (key, label) => ({ key, label, label_ar: `${label} (ع)`, method: `How ${key} is checked.`, method_ar: `كيف يُفحص ${key}.`, status: 'clean', examined: 57, affected: 0, amount: null, currency: null, decimals: null, evidence: [], evidence_capped: false, finding_digest: null, explanation: null, explained_before: null });
const drafts = (over = {}) => ({
    ...clean('unposted_documents', 'Documents left in draft'), status: 'found', affected: 2, amount: '56305.767000', currency: 'KWD', decimals: 3, finding_digest: 'd'.repeat(64),
    evidence: [{ kind: 'invoice', reference: 'INV/2026/0007', date: '2026-11-23', total: '56305.767000', currency: 'KWD', decimals: 3 }], ...over,
});

const ledger = (over = {}) => ({ clean: true, checks_run: 1, findings: [clean('entries_balance', 'Journal entries balance')], not_checked: [], withheld: [], gaps: [], read_at: '2026-12-22T06:00:00Z', reason: null, reason_ar: null, ...over });
const NAMED = { review: ['Review', 'المراجعة'], approve: ['Final approval', 'الاعتماد النهائي'] };
const signature = ({ operation = 'legal.closing_period.review', ...over } = {}) => {
    const [label, label_ar] = NAMED[operation.split('.').at(-1)];

    return {
        id: 3, operation, label, label_ar, about: operation, beside: null, approvers: 1, status: 'approved', requested_by: 'Example accountant', requested_at: '2026-12-13T06:00:00Z',
        decided_by: 'Example reviewer', decided_at: '2026-12-14T06:00:00Z', qualification: 'Outside accountant', note: null, taken_back: null, binds_current_state: true, ...over,
    };
};

/** One of the three parts of a period: whose it is, and why this reader may not take it. */
const part = (name, state, over = {}) => ({ step: name, state, takes: 1, done_by: [], named: null, could: [], why_not: null, ...over });
const PARTS = [
    part('prepare', 'now', { done_by: [{ name: 'Example accountant', at: null, qualification: null }], could: ['Example accountant'] }),
    part('review', 'later', { could: ['Example reviewer'], why_not: { code: 'you_prepared_it', en: 'You prepared this period, so somebody else has to do this.', ar: 'أنت من أعدّ هذه الفترة، فيقوم بهذا شخص غيرك.' } }),
    part('approve', 'later', { could: ['Example owner'], why_not: { code: 'you_prepared_it', en: 'You prepared this period, so somebody else has to do this.', ar: 'أنت من أعدّ هذه الفترة، فيقوم بهذا شخص غيرك.' } }),
];

const whole = (one, { readiness = {}, may = {}, waiting = null } = {}) => ({
    data: {
        ...one, waiting, versions: [], steps: PARTS, next: { act: 'work', who: ['Example accountant'] },
        may: { work: true, steps: ['bank_and_cash_reconciled', 'supplier_documents_entered'], request_review: false, request_approval: false, ask_exception: false, reopen: false, take_back: [], ...may },
        readiness: {
            state: 'blocked', holding_the_close: [], accepted_as_missing: [], exceptions: [], noticed_since_approval: [], checklist: { items: [bank, bills], retired: [] }, missing_data: [], reconciliation: ledger(),
            adviser_requests: [], adviser_requests_to_tie: [],
            approval: { standing: null, invalidated: false, chain: [], reviewer: null }, disclaimer: DISCLAIMER, ...readiness,
        },
    },
    meta: {},
});

const at = '/legal/closing/periods/11';
const hold = (reason, subject, detail, detail_ar = detail) => ({ reason, subject, detail, detail_ar });
const held = {
    holding_the_close: [
        hold('books_not_read_since', 'ledger', 'The books have not been read since the period ended.', 'لم تُقرأ الدفاتر منذ انتهاء الفترة.'),
        hold('checklist_item_outstanding', 'bank_and_cash_reconciled', 'Nobody has recorded this step.'),
        hold('missing_data_unanswered', '5', 'An answer is missing.'),
    ],
    missing_data: [asked(), asked({ id: 6, subject: 'Rent agreement', subject_ar: 'عقد الإيجار', status: 'answered', answer: 'Paid in arrears.', answered_by: 'Example accountant', answered_at: '2026-12-15T06:00:00Z', may_answer: false, may_withdraw: false })],
};

test('a period says how it stands and what holds it: the books, a step, somebody who has not answered', async () => {
    const answers = { [at]: whole(november, { readiness: held }) };
    const text = await visit('/legal/closing/11', answers);

    inOrder(text, 'November 2026', 'Not ready for review', '3 things are holding it.', 'Jan 30, 2099', 'Example tax return',
        'Steps', '1 of 2 done', 'Bank and cash accounts are reconciled', 'What shows it: bank_and_cash_reconciled.', 'Supplier bills are entered', 'Done by Example accountant, Dec 12, 2026', 'Folder 11',
        'In the books', 'The books have not been read since the period ended.',
        'Information asked for', 'Statement of the bank', 'Example Bank', 'Late: it was needed by Jan 10, 2026', 'Holds the close', 'Rent agreement', 'Paid in arrears.', 'Answered', DISCLAIMER.en);
    assert.equal(times(text, 'Nobody has recorded this step.'), 0, 'a step is said once, as a step');

    inOrder(await visit('/legal/closing/11', answers, { locale: 'ar' }, (page) => assert.deepEqual(page.driftingFigures(), [])),
        'نوفمبر 2026', 'غير جاهزة للمراجعة', '3 أمور توقفها.', 'اكتمل 1 من 2', 'لم تُقرأ الدفاتر منذ انتهاء الفترة.', 'كشف حساب البنك', 'يوقف الإقفال', DISCLAIMER.ar);
});

test('a step is recorded and taken back by whoever may do that step, and by nobody else', async () => {
    const answers = {
        [at]: whole(november, { may: { steps: ['bank_and_cash_reconciled'] } }),
        [`PUT ${at}/checklist/bank_and_cash_reconciled`]: { data: {} },
    };

    await visit('/legal/closing/11', answers, {}, async (page) => {
        assert.ok(!page.text().includes('Undo'), 'the other step is not theirs');
        const before = page.asked.length;
        await page.click('Mark as done');
        await page.fill('Where the evidence is', 'Folder 12');
        await press(page, 'Mark as done');

        assert.deepEqual(written(page), [[`PUT ${at}/checklist/bank_and_cash_reconciled`, { evidence_reference: 'Folder 12' }]]);
        assert.ok(page.asked.slice(before + 1).some(({ method, path }) => method === 'GET' && path === at), 'the period is read again');
    });
});

/** What is asked for, in both languages, in the form that is open. */
async function sayWhat(page) {
    await page.fill('What is missing (In English)', 'A statement');
    await page.fill('What is missing (In Arabic)', 'كشف');
    await page.fill('What it is needed for (In English)', 'The balance');
    await page.fill('What it is needed for (In Arabic)', 'الرصيد');
}

test('information is asked for in both languages, and holds the close unless it may be done without', async () => {
    await visit('/legal/closing/11', { [at]: whole(november), [`${at}/missing-data/people`]: { data: [] }, [`POST ${at}/missing-data`]: { data: {} } }, {}, async (page) => {
        await page.click('Ask for something');
        assert.ok(!page.text().includes('Ask a colleague'), 'there is nobody it could be asked of here');
        await sayWhat(page);
        await press(page, 'Add to the list');

        assert.deepEqual(written(page), [[`POST ${at}/missing-data`, {
            subject: 'A statement', subject_ar: 'كشف', affects: 'The balance', affects_ar: 'الرصيد', blocking: true,
        }]]);
    });
});

test('a colleague is asked by name, and a bank is not asked for the same thing as well', async () => {
    const people = { data: [{ id: 2, name: 'Example colleague', sign_in: 'first@example.test' }, { id: 3, name: 'Example colleague', sign_in: 'second@example.test' }] };

    await visit('/legal/closing/11', { [at]: whole(november), [`${at}/missing-data/people`]: people, [`POST ${at}/missing-data`]: { data: {} } }, {}, async (page) => {
        await page.click('Ask for something');
        inOrder(page.text(), 'Ask a colleague', 'Example colleague (second@example.test)', 'Or who else has it');
        await page.fill('Ask a colleague', '3');
        assert.ok(!page.text().includes('Or who else has it'), 'one question is asked of one of them');
        await sayWhat(page);
        await page.fill('Needed by', '2099-01-10');
        await press(page, 'Add to the list');

        assert.deepEqual(written(page), [[`POST ${at}/missing-data`, {
            subject: 'A statement', subject_ar: 'كشف', affects: 'The balance', affects_ar: 'الرصيد', asked_of: '3', due_on: '2099-01-10', blocking: true,
        }]]);
    });
});

test('whoever was asked answers for themselves, knowing what it gives up, and is offered nothing else', async () => {
    const theirs = asked({ requested_from: null, asked_of: 'Test reader', work: work({ holder: 'Test reader' }), may_withdraw: false });
    const seen = (row) => {
        const one = whole(november, { readiness: { missing_data: [row] }, may: { work: false, steps: [] } });
        one.data.steps = PARTS.map((each) => ({ ...each, why_not: null }));

        return { [at]: one, 'POST /legal/closing/missing-data/5': { data: {} } };
    };

    await visit('/legal/closing/11', seen(theirs), { permissions: ['legal.view'] }, async (page) => {
        inOrder(page.text(), 'Statement of the bank', 'Asked of Test reader', 'Holds the close');
        assert.deepEqual(offers(page, 'Answer', 'Record the answer', 'No longer needed', 'Give to somebody else', 'Ask for something'), ['Answer']);
        await page.click('Answer');
        assert.match(page.text(), /Whoever answers has worked on the period, so you can then neither review nor approve it\./);
        await page.fill('The answer', 'It is in folder 12.');
        await press(page, 'Answer');
        assert.deepEqual(written(page), [['POST /legal/closing/missing-data/5', { status: 'answered', answer: 'It is in folder 12.' }]]);
    });

    const why = { code: 'you_are_to_review_it', en: 'You are named as the reviewer of this period, so the work on it is somebody else\'s.', ar: 'أنت المراجع المعيّن لهذه الفترة، فالعمل عليها لشخص غيرك.' };
    await visit('/legal/closing/11', seen({ ...theirs, may_answer: false, why_not: why }), { permissions: ['legal.view'] }, (page) => {
        assert.ok(page.text().includes(why.en), 'they have it, and are told why they cannot answer');
        assert.deepEqual(offers(page, 'Answer'), []);
    });
});

test('what an adviser asked for holds the period, and is answered where it was asked', async () => {
    const readiness = {
        holding_the_close: [hold('adviser_request_unanswered', 'request:21', 'What Lantern Adviser asked for has not been answered.')],
        adviser_requests: [
            advice(),
            advice({ id: 22, title: null, is_title_withheld: true, asked_by: 'Birch Adviser', work: null, link: null, may_untie: true }),
            advice({ id: 23, title: 'Letter of the bank', state: 'answered', state_said: { en: 'Answered', ar: 'رُدَّ عليه' }, answered_by: 'Example manager', answered_at: '2026-12-14T06:00:00Z', work: null }),
        ],
        adviser_requests_to_tie: [{ id: 24, title: 'Agreement of a loan', is_title_withheld: false, asked_by: 'Lantern Adviser', asked_at: '2026-12-12T06:00:00Z', needed_on: null }],
    };
    const answers = { [at]: whole(november, { readiness }), [`DELETE ${at}/adviser-requests/22`]: { data: {} }, [`PUT ${at}/adviser-requests/24`]: { data: {} } };

    await visit('/legal/closing/11', answers, {}, async (page) => {
        inOrder(page.text(), 'What advisers asked for',
            'Lease of the warehouse', 'Asked by Lantern Adviser on Dec 11, 2026', 'Needed by Jan 20, 2099', 'Example manager', 'Holds the close',
            'A request of Birch Adviser', 'You may not read what was asked for.', 'Letter of the bank', 'Answered by Example manager on Dec 14, 2026', 'The period is not approved before these are answered.');
        assert.equal(times(page.text(), 'What Lantern Adviser asked for has not been answered.'), 0, 'it is said once, as what was asked for');
        assert.ok(page.all('a').some((link) => link.props.href === '/legal/advisors/1/engagements/4'), 'it leads to where it is answered');

        assert.equal(offers(page, 'Do not wait for it').length, 1);
        await page.click('Do not wait for it');
        await press(page, 'Do not wait for it');
        await page.click('Add what an adviser asked for');
        await press(page, 'Wait for it');
        assert.deepEqual(written(page).map(([act]) => act), [`DELETE ${at}/adviser-requests/22`, `PUT ${at}/adviser-requests/24`]);
    });

    inOrder(await visit('/legal/closing/11', answers, { locale: 'ar' }, (page) => assert.deepEqual(page.driftingFigures(), [])), 'Lease of the warehouse', 'Letter of the bank', 'رُدَّ عليه');
});

/* ── Signing ──────────────────────────────────────────────────────────────────────────── */

const waiting = (over = {}) => ({
    id: 9, stage: 'approval', digest: 'a'.repeat(64), requested_by: 'Example accountant', requested_at: '2026-12-15T06:00:00Z', overtaken: false, because: null, first_signed: null,
    may_decide: true, may_send_back: true, why_not: null, ...over,
});
const reviewed = { state: 'review_recorded', approval: { standing: signature(), invalidated: false, chain: [signature()], reviewer: null } };

test('the approval signs what the page showed, and a refusal says why in the reader\'s language', async () => {
    const refusal = { message: 'The period changed.', error: 'conflict', problems: ['digest_mismatch'], details: [{ code: 'digest_mismatch', en: 'The period changed after you opened it.', ar: 'تغيّرت الفترة بعد أن فتحتها.' }] };
    const answers = { [at]: whole(november, { readiness: reviewed, waiting: waiting() }), [`POST ${at}/approval/decision`]: () => new Response(JSON.stringify(refusal), { status: 409 }) };

    await visit('/legal/closing/11', answers, {}, async (page) => {
        inOrder(page.text(), 'Reviewed', 'Example accountant asked for the final approval on Dec 15, 2026.');
        await page.click('Approve the period');
        await page.fill('You sign as', 'Finance manager');
        await press(page, 'Approve the period');

        assert.deepEqual(written(page), [[`POST ${at}/approval/decision`, { decision: 'approve', seen_digest: 'a'.repeat(64), qualification: 'Finance manager' }]]);
        assert.match(page.text(), /The period changed after you opened it\./);
    });
});

test('a period that moved since it was asked about can be sent back and not signed', async () => {
    const answers = { [at]: whole(november, { readiness: reviewed, waiting: waiting({ overtaken: true }) }), [`POST ${at}/approval/decision`]: { data: {} } };

    await visit('/legal/closing/11', answers, {}, async (page) => {
        assert.match(page.text(), /It has changed since then, so it can be sent back and not signed\./);
        assert.ok(!page.text().includes('Approve the period'));
        await page.click('Send it back');
        await page.fill('What has to change', 'The rent bill is missing.');
        await press(page, 'Send it back');

        assert.deepEqual(written(page), [[`POST ${at}/approval/decision`, { decision: 'refuse', seen_digest: 'a'.repeat(64), note: 'The rent bill is missing.' }]]);
    });

    const why = { code: 'not_an_approver', en: 'Approving this period takes a permission you do not have for this company.', ar: 'اعتماد هذه الفترة يحتاج صلاحية ليست لك في هذه الشركة.' };
    const other = await visit('/legal/closing/11', { [at]: whole(november, { readiness: reviewed, waiting: waiting({ may_decide: false, may_send_back: false, why_not: why }) }) });
    assert.ok(!other.includes('Send it back'), 'somebody else decides');
    assert.ok(other.includes(why.en), 'and they are told why it is not theirs');
});

test('what a later change undid is named: a review, or the approval that came after it', async () => {
    const fallen = (...chain) => whole(november, { readiness: { state: 'approval_invalidated', approval: { standing: null, invalidated: true, chain, reviewer: null } } });
    const review = signature();
    const approval = signature({ operation: 'legal.closing_period.approve', decided_by: 'Example owner' });

    const reviewOnly = await visit('/legal/closing/11', { [at]: fallen(review) });
    inOrder(reviewOnly, 'The review no longer stands', `Something changed after ${review.decided_by} reviewed it`);
    assert.ok(!reviewOnly.includes('approval no longer stands'), 'nobody had approved it');

    inOrder(await visit('/legal/closing/11', { [at]: fallen(approval, review) }), 'The approval no longer stands', 'Something changed after Example owner approved it');
});

test('what holds a period does not take the place of who asked, or of what a later change undid', async () => {
    const theirs = { ...waiting({ may_decide: false, may_send_back: false }), why_not: null };
    const asked = await visit('/legal/closing/11', { [at]: whole(november, { readiness: held, waiting: theirs }) });

    inOrder(asked, 'Example accountant asked for the final approval on Dec 15, 2026.', '3 things are holding it.');
    assert.equal(times(asked, '3 things are holding it.'), 1);

    const given = signature({ operation: 'legal.closing_period.approve', decided_by: 'Example owner', binds_current_state: false });
    const undone = { ...held, state: 'approval_invalidated', approval: { standing: null, invalidated: true, chain: [given], reviewer: null } };
    inOrder(await visit('/legal/closing/11', { [at]: whole(november, { readiness: undone }) }),
        'The approval no longer stands', 'Something changed after Example owner approved it', '3 things are holding it.');
});

test('a review is asked for once nothing holds the period, and not before', async () => {
    const ready = { readiness: { state: 'ready_for_review' }, may: { request_review: true } };

    await visit('/legal/closing/11', { [at]: whole(november, ready), [`POST ${at}/review`]: { data: {} } }, {}, async (page) => {
        await page.click('Ask for a review');
        await press(page, 'Ask for a review');
        assert.deepEqual(written(page), [[`POST ${at}/review`, {}]]);
    });

    assert.ok(!(await visit('/legal/closing/11', { [at]: whole(november, { readiness: held, may: { request_review: true } }) })).includes('Ask for a review'));
});

test('an approved period names who approved it, and is opened again with a reason', async () => {
    const approved = { readiness: { state: 'approval_recorded', approval: { standing: signature({ operation: 'legal.closing_period.approve', decided_by: 'Example owner' }), invalidated: false, chain: [], reviewer: null } }, may: { reopen: true, work: false, steps: [] } };

    await visit('/legal/closing/9', { '/legal/closing/periods/9': whole(september, approved), 'POST /legal/closing/periods/9/reopening': { data: {} } }, {}, async (page) => {
        assert.match(page.text(), /Approved\nExample owner approved it on Dec 14, 2026\./);
        await page.click('Open it again');
        await page.fill('Why it is opened again', 'A late supplier bill.');
        await press(page, 'Open it again');
        assert.deepEqual(written(page), [['POST /legal/closing/periods/9/reopening', { reason: 'A late supplier bill.' }]]);
    });
});

const kinds = [{ kind: 'audit_package', label: 'Audit package', label_ar: 'حزمة التدقيق', problems: [], details: [] }, { kind: 'annual_report', label: 'Annual report', label_ar: 'التقرير السنوي', problems: ['not_a_year'], details: [{ code: 'not_a_year', en: 'This is a month.', ar: 'هذا شهر.' }] }];
const made = (over = {}) => ({
    id: 4, kind: 'audit_package', label: 'Audit package', label_ar: 'حزمة التدقيق', language: 'en', made_by: 'Example accountant', made_at: '2026-12-16T06:00:00Z', made_from_approved_figures: true, stands: true,
    overtaken_because: null, overtaken_because_ar: null, bytes: 2048, kept: true, download_url: '/x', withheld: false, ...over,
});
const packages = (rows = [], may = kinds) => ({ data: { may_be_made: may, packages: rows, disclaimer: DISCLAIMER } });

test('the signatures say whether they still cover the period, and a package whether it was overtaken', async () => {
    const chain = [
        signature({ id: 8, operation: 'legal.closing_period.approve', status: 'pending', decided_by: null, decided_at: null, qualification: null, binds_current_state: true }),
        signature(),
        signature({ id: 2, status: 'rejected', note: 'The rent bill is missing.', qualification: null, binds_current_state: false }),
    ];
    const answers = {
        [at]: whole(november, { readiness: { ...reviewed, approval: { standing: signature(), invalidated: false, chain, reviewer: { id: 2, name: 'Example reviewer', assigned_by: 'Example accountant', assigned_at: '2026-12-11T06:00:00Z' } } } }),
        [`${at}/packages`]: packages([made({ stands: false, overtaken_because: 'The period was opened again.', overtaken_because_ar: 'أُعيد فتح الفترة.' })]),
    };
    const text = await visit('/legal/closing/11?view=signing', answers);

    inOrder(text, 'Who does what', 'Preparing', 'Worked on by Example accountant', 'Review', 'Example reviewer was named to review it, by Example accountant on Dec 11, 2026.', 'You prepared this period', 'Approval', 'Who can: Example owner',
        'What has been signed', 'Final approval', 'Waiting', 'Review', 'Signed by Example reviewer', 'Signed as Outside accountant', 'Covers the period as it stands now',
        'Sent back by Example reviewer', 'The rent bill is missing.', 'Evidence package', 'Audit package', 'English, 2 KB', 'The period was opened again.', 'Overtaken', 'Make the audit package');
    assert.ok(!text.includes('This is a month.'), 'a month is no annual report, and nobody has to be told so');

    inOrder(await visit('/legal/closing/11?view=signing', answers, { locale: 'ar' }, (page) => assert.deepEqual(page.driftingFigures(), [])), 'المراجع المسمّى', 'بتوقيع', 'أُعيد فتح الفترة.', 'إعداد حزمة التدقيق');
});

test('a reviewer is named from the people who may review, two of one name told apart', async () => {
    const answers = {
        [at]: whole(november), [`${at}/packages`]: packages(),
        [`${at}/reviewers`]: { data: [{ id: 2, name: 'Example reviewer', sign_in: 'first@example.test' }, { id: 3, name: 'Example reviewer', sign_in: 'second@example.test' }] },
        [`PUT ${at}/reviewer`]: { data: {} },
    };

    await visit('/legal/closing/11?view=signing', answers, {}, async (page) => {
        // Nobody is named, so it is for whoever holds the permission for this company, by name.
        inOrder(page.text(), 'Review', 'Who can: Example reviewer');
        await page.click('Name a reviewer');
        assert.match(page.text(), /Example reviewer \(second@example\.test\)/);
        await page.fill('Reviewer', 3);
        await press(page, 'Name a reviewer');
        assert.deepEqual(written(page), [[`PUT ${at}/reviewer`, { reviewer_id: 3 }]]);
    });
});

test('a package is made on request, and what stands in its way is said where it cannot be', async () => {
    const stopped = [{ ...kinds[0], problems: ['books_never_read'], details: [{ code: 'books_never_read', en: 'The books were never read.', ar: 'لم تُقرأ الدفاتر قط.' }] }];
    const text = await visit('/legal/closing/11?view=signing', { [at]: whole(november), [`${at}/packages`]: packages([], stopped) });
    assert.match(text, /Audit package: The books were never read\./);
    assert.ok(!text.includes('Make the audit package'));

    await visit('/legal/closing/11?view=signing', { [at]: whole(november), [`${at}/packages`]: packages(), [`POST ${at}/packages`]: { data: {} } }, {}, async (page) => {
        await page.click('Make the audit package');
        assert.deepEqual(written(page), [[`POST ${at}/packages`, { kind: 'audit_package' }]]);
    });
});

/* ── The figures ──────────────────────────────────────────────────────────────────────── */

const what = { en: 'These are the balances the ledger records.', ar: 'هذه أرصدة دفتر الأستاذ.' };
const figures = {
    [`${at}/bank-and-cash`]: { data: { state: 'ok', currency: 'KWD', what_this_is: what, journals: [{ journal: 1, code: 'BNK1', name: 'Bank', name_ar: 'البنك', type: 'bank', opening: money('100.000'), money_in: money('50.000'), money_out: money('30.000'), recorded_balance: money('120.000'), not_matched_yet: money('0.000') }] } },
    [`${at}/tax`]: { data: { legal_entity: { id: 1 }, recorded: { charged: money('89.382'), collected: estimate('11.364'), recoverable: money('0.000'), paid: money('0.000'), outstanding: money('872.969') }, modelled: { output_tax: unavailable('no_rate_rule_in_force') }, difference: { output_tax: unavailable('nothing_to_compare') } } },
    [`${at}/tax-working-paper`]: {
        data: {
            state: 'ok', lines_agree_with_totals: true, register: { report: 'tax_working_paper', from: '2026-11-01', to: '2026-11-30' }, totals: { tax_net: money('79.382') },
            lines: [{ direction: 'collected', tax: 'VAT 5%', recorded_rate: '5%', base: money('1787.641'), amount: money('89.382'), postings: 9 }, { direction: 'paid', tax: 'VAT 5%', recorded_rate: '5%', base: money('200.000'), amount: money('10.000'), postings: 1 }],
        },
    },
};

test('a finding shows its records and who answered for it, and a check that was not made is never a clean one', async () => {
    const readiness = {
        reconciliation: ledger({
            findings: [drafts({ explanation: { id: 1, explanation: 'Drafts of a cancelled order.', explained_by: 'Example accountant', explained_at: '2026-12-16T06:00:00Z' } }), clean('entries_balance', 'Journal entries balance')],
            not_checked: [{ key: 'exchange_rates_present', label: 'Exchange rates cover the period', label_ar: 'أسعار الصرف', reason: 'No rate was ever read.', reason_ar: 'لم يُقرأ أي سعر.', nothing_to_check: false }],
        }),
    };
    const answers = { [at]: whole(november, { readiness }), ...figures, [`DELETE ${at}/findings/unposted_documents/explanation`]: { data: {} } };

    const text = await visit('/legal/closing/11?view=figures', answers, {}, async (page) => {
        await page.click('Withdraw it');
        await press(page, 'Withdraw it');
        assert.deepEqual(written(page), [[`DELETE ${at}/findings/unposted_documents/explanation`]]);
    });
    inOrder(text, 'Checks on the books', 'Exchange rates cover the period', 'No rate was ever read.', 'Not checked',
        'Documents left in draft', 'Explained by Example accountant, Dec 16, 2026', 'Together 56,305.767 KWD', 'Explained', 'Drafts of a cancelled order.', 'INV/2026/0007', 'Nov 23, 2026',
        'The other checks', '1 check', 'Nothing found');
});

test('a finding is explained as it was read, and the explanation carries which finding it was', async () => {
    const answers = { [at]: whole(november, { readiness: { reconciliation: ledger({ findings: [drafts({ explained_before: { id: 1, explanation: 'About one of them.', explained_by: 'Example accountant', explained_at: '2026-12-16T06:00:00Z' } })] }) } }), ...figures, [`PUT ${at}/findings/unposted_documents/explanation`]: { data: {} } };

    await visit('/legal/closing/11?view=figures', answers, {}, async (page) => {
        assert.match(page.text(), /An earlier explanation was for a different finding: About one of them\./);
        await page.click('Explain it');
        await page.fill('Explanation', 'Both are cancelled.');
        await press(page, 'Explain it');
        assert.deepEqual(written(page), [[`PUT ${at}/findings/unposted_documents/explanation`, { finding_digest: 'd'.repeat(64), explanation: 'Both are cancelled.' }]]);
    });
});

test('the balances are called the ledger\'s own, and tax recorded stands apart from what the rules give', async () => {
    const text = await visit('/legal/closing/11?view=figures', { [at]: whole(november), ...figures });

    inOrder(text, 'Bank and cash', 'Bank', '120.000 KWD', what.en, 'Tax recorded in the books', 'Charged to customers', '89.382 KWD', 'What approved rates would give', 'Not available',
        'Tax working paper', 'VAT 5%', 'On sales', 'On purchases', 'Sales less purchases', '79.382 KWD');
    assert.ok(!text.includes('Difference'), 'there is nothing to take the tax from');

    await visit('/legal/closing/11?view=figures', { [at]: whole(november), ...figures }, { locale: 'ar' }, (page) => assert.deepEqual(page.driftingFigures(), []));
});

test('what the bank states stands beside the books, and an account without a statement says so', async () => {
    const none = (detail, detailAr) => unavailable('nothing_to_compare', detail, detailAr);
    const silent = none('No statement of this account is entered in Odoo for this period.', 'لا كشف لهذا الحساب في أودو عن هذه الفترة.');
    const beside = (journal, name, name_ar, sides) => ({ journal, code: `BNK${journal}`, name, name_ar, on_date: '2026-11-30', ...sides });
    const rows = [
        beside(1, 'Main account', 'الحساب الرئيسي', { bank: money('70.000'), books: money('63.000'), difference: money('7.000'), arose: money('2.500') }),
        beside(2, 'Second account', 'الحساب الثاني', { bank: silent, books: money('15.000'), difference: silent, arose: silent }),
    ];
    const answers = (statements) => ({
        [at]: whole(november), ...figures,
        [`${at}/bank-and-cash`]: { data: { ...figures[`${at}/bank-and-cash`].data, statements } },
    });

    inOrder(await visit('/legal/closing/11?view=figures', answers({ state: 'ok', reason: null, reason_ar: null, rows })),
        'The bank statement beside the books', 'At the end of', 'According to the bank', 'In the books', 'Difference', 'Of which arose in that month',
        'Main account', 'Nov 30, 2026', '70.000 KWD', '63.000 KWD', '7.000 KWD', '2.500 KWD',
        'Second account', 'No statement of this account is entered in Odoo for this period.', 'Nov 30, 2026', '15.000 KWD', 'Tax recorded in the books');
    inOrder(await visit('/legal/closing/11?view=figures', answers({ state: 'ok', reason: null, reason_ar: null, rows }), { locale: 'ar' }, (page) => assert.deepEqual(page.driftingFigures(), [])),
        'كشف البنك إلى جانب الدفاتر', 'الحساب الثاني', 'لا كشف لهذا الحساب في أودو عن هذه الفترة.');

    // Where nothing was ever read there is one reason, and no table of empty places.
    const unread = await visit('/legal/closing/11?view=figures', answers({ state: 'unavailable', reason: 'Nobody has entered a bank statement in Odoo for this company.', reason_ar: 'لم يُدخِل أحد كشفاً بنكياً.', rows: [] }));
    inOrder(unread, 'The bank statement beside the books', 'Nobody has entered a bank statement in Odoo for this company.');
    assert.ok(!unread.includes('According to the bank'));
});

test('a step the books speak against leads to what was found and is not ticked', async () => {
    const against = { check: 'bank_statement_agreement', detail: 'The bank statement agrees with the books: 1 to look at.', detail_ar: 'كشف البنك يطابق الدفاتر: أمر واحد.' };
    const found = {
        ...drafts(), key: 'bank_statement_agreement', label: 'The bank statement agrees with the books', label_ar: 'كشف البنك يطابق الدفاتر', affected: 1, amount: null,
        evidence: [{ kind: 'account_month', reference: 'BNK1 2026-11', date: '2026-11-30', values: [
            { label: 'Balance according to the bank', label_ar: 'الرصيد حسب البنك', value: '70.000', kind: 'money', currency: 'KWD', decimals: 3 },
            { label: 'Difference', label_ar: 'الفرق', value: '7.000', kind: 'money', currency: 'KWD', decimals: 3 },
        ] }],
    };
    const readiness = {
        holding_the_close: [hold('reconciliation_finding', 'bank_statement_agreement', against.detail, against.detail_ar)],
        checklist: { items: [{ ...bank, held_by: against }, bills], retired: [] }, reconciliation: ledger({ findings: [found] }),
    };

    await visit('/legal/closing/11', { [at]: whole(november, { readiness }), ...figures }, {}, async (page) => {
        inOrder(page.text(), 'Steps', 'Bank and cash accounts are reconciled', `Still open in the books. ${against.detail}`, 'Supplier bills are entered');
        assert.ok(!page.all('button').some((button) => button.text().trim() === 'Mark as done'), 'the step cannot be ticked while the books speak against it');

        await page.click('See the checks');
        inOrder(page.text(), 'Checks on the books', 'The bank statement agrees with the books', 'BNK1 2026-11', 'Balance according to the bank', '70.000', 'Difference', '7.000', 'See this check in the audit');
        assert.ok(page.all('a').some((link) => link.props.href === '/legal/audit/checks/bank_statement_agreement?company=1&year=2026'), 'it leads to the same check in the audit of the same books');
    });
});

test('a check of what the business may not keep is said, and nobody waits for it', async () => {
    const readiness = { reconciliation: ledger({ not_checked: [{ key: 'bank_statement_agreement', label: 'The bank statement agrees with the books', label_ar: 'كشف البنك يطابق الدفاتر', reason: 'Nobody has entered a bank statement in Odoo.', reason_ar: 'لم يُدخِل أحد كشفاً بنكياً.', nothing_to_check: false, required: false }] }) };

    inOrder(await visit('/legal/closing/11?view=figures', { [at]: whole(november, { readiness }), ...figures }),
        'The bank statement agrees with the books', 'Nobody has entered a bank statement in Odoo.', 'It does not hold the close.', 'Not checked');
});

test('a reader without the financial permissions is told so once for each part, and shown no figure', async () => {
    const shut = unavailable('not_permitted', 'It needs the permission “View tax”.', 'يحتاج إلى صلاحية «عرض الضريبة».');
    const kept = (en, ar) => ({ data: { state: 'withheld', reason: en, reason_ar: ar, journals: [], lines: [], what_this_is: what } });
    const text = await visit('/legal/closing/11?view=figures', {
        [at]: whole(november, { may: { work: false, steps: [] }, readiness: { reconciliation: ledger({ clean: null, findings: [], withheld: [{ key: 'entries_balance', label: 'Journal entries balance', label_ar: 'توازن القيود' }] }) } }),
        [`${at}/bank-and-cash`]: kept('Balances are for people who may see them.', 'الأرصدة لمن يحق له.'),
        [`${at}/tax`]: { data: { legal_entity: null, recorded: Object.fromEntries(['charged', 'collected', 'recoverable', 'paid', 'outstanding'].map((key) => [key, shut])), modelled: { output_tax: shut }, difference: { output_tax: shut } } },
        [`${at}/tax-working-paper`]: kept('The paper is for people who may see tax.', 'الورقة لمن يحق له.'),
    }, { permissions: ['legal.view'] });

    inOrder(text, 'These checks were run, and their answers are for people who may see the figures: Journal entries balance.', 'Balances are for people who may see them.', 'View tax', 'The paper is for people who may see tax.');
    assert.ok(!/\d ?KWD/.test(text));
    assert.ok(!text.includes('Charged to customers'), 'five figures nobody may see are one sentence');
});

/* ── The documents ────────────────────────────────────────────────────────────────────── */

test('a document is attached to a step, and one this reader may not open keeps its name to itself', async () => {
    const documents = [
        { id: 1, state: 'available', withheld: false, item_key: 'bank_and_cash_reconciled', name: 'statement.pdf', bytes: 1536000, attached_by: 'Example accountant', attached_at: '2026-12-16T06:00:00Z' },
        { id: 2, state: 'withheld', withheld: true, item_key: null, name: null, bytes: null, attached_by: null, attached_at: null },
        { id: 3, state: 'available', withheld: false, set_aside: true, item_key: null, name: 'count.xlsx', bytes: 2048, attached_by: 'Example accountant', attached_at: '2026-12-16T06:00:00Z' },
    ];

    await visit('/legal/closing/11?view=documents', { [at]: whole(november), [`${at}/documents`]: { data: documents }, [`POST ${at}/documents`]: { data: {} } }, {}, async (page) => {
        inOrder(page.text(), 'statement.pdf', 'Bank and cash accounts are reconciled', '1.5 MB, attached by Example accountant, Dec 16, 2026', 'Withheld from your role', 'The period as a whole');
        inOrder(page.text(), 'count.xlsx', 'A malware scan set it aside');
        assert.equal(times(page.text(), 'Download'), 1, 'neither the withheld one nor the one set aside');

        await page.click('Attach a document');
        const input = page.all('input').find((piece) => piece.props.type === 'file');
        await page.fire(input, 'change', { target: { files: [new File(['Counted.'], 'count.txt')] } });
        await page.fill('For which step', 'supplier_documents_entered');
        await press(page, 'Attach a document');

        const [[act, body]] = written(page);
        assert.equal(act, `POST ${at}/documents`);
        assert.equal(body.item_key, 'supplier_documents_entered');
        assert.equal(body.file.name, 'count.txt');
    });
});

test('documents that cannot be read again after one was taken away are not shown as they were', async () => {
    const document = { id: 1, state: 'available', withheld: false, item_key: null, name: 'statement.pdf', bytes: 1536000, attached_by: 'Example accountant', attached_at: '2026-12-16T06:00:00Z' };
    let isGone = false;
    const answers = {
        [at]: whole(november),
        [`${at}/documents`]: () => (isGone ? new Response('{}', { status: 500 }) : new Response(JSON.stringify({ data: [document] }), { status: 200 })),
        'DELETE /legal/closing/documents/1': () => { isGone = true; return new Response('{}', { status: 200 }); },
    };

    await visit('/legal/closing/11?view=documents', answers, {}, async (page) => {
        assert.match(page.text(), /statement\.pdf/);
        await page.click('Remove');
        await press(page, 'Remove');
        assert.doesNotMatch(page.text(), /statement\.pdf/);
        assert.match(page.text(), /Try again/);
    });
});

/* ── Where the closing is found ───────────────────────────────────────────────────────── */

test('a link to the closing of one company is read with that company in view, whichever others its entity has', async () => {
    const link = (id, name) => ({ id, company_id: id, company_name: name, link_state: 'verified' });
    const answers = {
        '/legal/entities': legalEntities({ company_links: [link(1, 'First Trading'), link(7, 'Second Trading')] }),
        [at]: ({ query }) => (query.getAll('companies[]').includes('7') ? whole(november) : new Response('{}', { status: 404 })),
    };
    const companies = [{ id: 1, name: 'First Trading' }, { id: 7, name: 'Second Trading' }];

    assert.match(await visit('/legal/closing/11?company=7&entity=1', answers, { companies, selected: [1] }, (page) => {
        assert.deepEqual(page.companies(), [7]);
    }), /November 2026/);
});

test('a period of a company not being looked at is said not to be here', async () => {
    const text = await visit('/legal/closing/11', { [at]: () => new Response('{}', { status: 404 }) });

    assert.match(text, /^Closing period\n(?:[\s\S]*\n)?Financial closing\nThis closing period is not here/);
});

test('the closing is reached through the one legal entry of the main menu', () => {
    const menu = readFileSync(new URL('../../lib/menu.js', import.meta.url), 'utf8');
    const entries = [...menu.matchAll(/\{ to: '([^']+)'/g)].map((found) => found[1]);

    assert.deepEqual(entries.filter((to) => to.startsWith('/legal')), ['/legal']);
    assert.deepEqual(entries.filter((to) => /closing|filing|tax/.test(to)), []);
    assert.deepEqual(LEGAL_MODULES.filter(({ key }) => key === 'closing').map(({ to, group }) => [to, group]), [['/legal/closing', 'audit']]);
});
