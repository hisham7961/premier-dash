/*
 * A company from the decision to form it to the day it is struck off, opened and read.
 *
 * None of this work forms or closes a company: its registrar does. So a page never says that a step
 * finished here is a company that exists, and never that work given up is work undone.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { act, proof, recordOf, registration } from '../../testing/company.mjs';
import { inOrder, press, times, visit, written } from '../../testing/visit.mjs';

const LIFE = '/legal/entities/1/lifecycle';
const READER = ['legal.view'];
const named = (key, name, name_ar = `${name} بالعربية`) => ({ key, name, name_ar });
const NEEDS = {
    paper: ['A document that shows it was done', 'مستند يثبت إتمامها', []], registered_decision: ['A decision the registrar entered', 'قرار قيَّده السجل', ['incorporation']],
    ended_registration: ['A registration that was ended', 'تسجيل انتهى', []], open_account: ['The account the bank opened', 'الحساب الذي فتحه البنك', []],
    registration: ['A registration that stands', 'تسجيل قائم', []],
};
const STATUS = {
    waiting: ['Not started', 'لم تبدأ'], in_progress: ['Under way', 'قيد التنفيذ'], blocked: ['Held up', 'متوقفة'], awaiting_proof: ['Waiting for its paper', 'بانتظار مستندها'],
    done: ['Done', 'تمت'], not_needed: ['Not needed', 'غير لازمة'], refused: ['Refused', 'مرفوضة'],
};
let id = 0;
function stage(name, status = 'waiting', needs = 'paper', over = {}) {
    const [text, text_ar, decisions] = NEEDS[needs];

    return {
        id: (id += 1), key: name, ...named(name, name), status, status_name: named(status, ...STATUS[status]), is_settled: ['done', 'not_needed', 'refused'].includes(status),
        needs: { key: needs, text, text_ar, decisions }, may_be_left_out: true, waits_for: [], task: null, outcome: null, settled_on: null, settled_by: null, note: null,
        evidence: null, decision: null, registration: null, bank_opening: null, ...over,
    };
}
const work = (kind, stages, over = {}) => ({
    id: 8, kind, ...named(kind, kind === 'incorporation' ? 'Forming the company' : 'Closing the company'), state: 'open', state_name: named('open', 'Under way', 'قيد التنفيذ'), opened_on: '2026-11-12',
    opened_by: 'Test clerk', note: null, closed_on: null, closed_by: null, closing_note: null, finished: stages.filter(({ is_settled: settled }) => settled).length, stages,
    next: stages.find(({ is_settled: settled }) => !settled)?.id ?? null, ...over,
});
const PLANS = [
    { kind: 'incorporation', ...named('x', 'Forming the company'), steps: [{ ...named('name_reservation', 'Name reserved') }, { ...named('capital_deposit', 'Capital deposited') }] },
    { kind: 'dissolution', ...named('x', 'Closing the company'), steps: [{ ...named('end_registrations', 'Registrations ended') }] },
];
const NOTE = { text: 'A step finished here forms no company. The registrar does.', text_ar: 'إنهاء خطوة هنا لا يؤسس شركة. السجل هو من يؤسسها.' };
const lifecycle = (data = {}) => ({ data: { kind: 'registered', status: 'active', formation: null, closing: null, cases: [], bank_openings: [], ...data }, meta: { plans: PLANS, note: NOTE } });
const planned = { kind: 'planned', source: 'planned', company_links: [] };
const forming = { ready: false, decision: null, proof: null, problems: ['no_incorporation_act'], reasons: [{ key: 'no_incorporation_act', text: 'There is no decision on record to form this company.', text_ar: 'لا يوجد قرار مدوَّن بتأسيس هذه الشركة.' }] };

/* ── Forming one ─────────────────────────────────────────────────────────────────────── */

test('each step of forming a company says where it stands, who has it and what shows it, in either language', async () => {
    const stages = [
        stage('Name reserved', 'done', 'paper', { settled_on: '2026-11-20', settled_by: 'Test clerk', evidence: { id: 4, title: 'Reservation letter', title_ar: 'خطاب الحجز', title_masked: false } }),
        stage('Capital deposited', 'blocked', 'paper', { task: { id: 2, state: 'blocked', owner_id: 5, owner: 'Second clerk', due_on: '2026-12-19', is_late: true, blocked_reason: 'The bank asked for more' } }),
        stage('Commercial register', 'waiting', 'registered_decision', { waits_for: [named('capital', 'Capital deposited')], task: { id: 3, state: 'open', owner_id: null, owner: null, due_on: '2027-01-15', is_late: false, blocked_reason: null } }),
        stage('Licence issued', 'waiting', 'paper', { task: { id: 4, state: 'open', owner_id: 5, owner: 'Second clerk', due_on: '2026-12-20', is_late: true, blocked_reason: null } }),
        stage('Chamber of commerce', 'not_needed', 'paper', { settled_on: '2026-11-21', note: 'Not asked for here' }),
    ];
    const answers = recordOf({ company: planned, '/lifecycle': lifecycle({ kind: 'planned', formation: forming, cases: [work('incorporation', stages)] }) });

    const text = await visit(LIFE, answers);
    inOrder(text,
        // The work that is open leads: how far it has come, the step it waits at beside it, then every step, and last what the company still lacks to be registered.
        'Forming the company', 'Steps finished', 'of 5', 'started on Nov 12, 2026', 'Held up', 'Capital deposited', 'Second clerk, was due on Dec 19, 2026', 'The steps',
        'Name reserved', 'Ended on Nov 20, 2026', 'Done', 'Reservation letter', 'Capital deposited', 'Second clerk, was due on Dec 19, 2026', 'Held up', 'What it needs', 'A document that shows it was done', 'The bank asked for more',
        'Commercial register', 'Nobody has it, due on Jan 15, 2027', 'Not started', 'A decision the registrar entered', 'Waits for', 'Capital deposited', 'Licence issued', 'Second clerk, was due on Dec 20, 2026', 'Late', 'Chamber of commerce', 'Not needed', 'Not asked for here',
        'Becoming a registered company', NOTE.text, 'There is no decision on record to form this company.');
    assert.match(text, /Steps finished\s*2\s*of 5/);
    assert.doesNotMatch(text, /Its standing|Closing the company|Mergers and takeovers/, 'a company that does not exist has no standing to change and nothing to close');

    const arabic = await visit(LIFE, answers, { locale: 'ar' }, (page) => assert.deepEqual(page.driftingFigures(), []));
    for (const [, said] of ['done', 'blocked', 'waiting', 'not_needed'].map((key) => STATUS[key])) assert.ok(arabic.includes(said), `${said} is not said`);
    assert.match(arabic, /مستند يثبت إتمامها/);
    assert.doesNotMatch(arabic, /Not started|A document that shows it|legal\.lifecycle/);
});

test('it is entered as registered only once the registrar has it, with the number they gave', async () => {
    const answers = (formation) => recordOf({ company: planned, '/lifecycle': lifecycle({ kind: 'planned', formation }), 'POST /legal/entities/1/promotion': { data: {} } });
    const label = 'Enter as registered';

    await visit(LIFE, answers(forming), {}, (page) => {
        const buttons = page.all('button').map((button) => button.text());
        assert.ok(buttons.includes('Write the decision to form it') && !buttons.includes(label), 'there is nothing to enter yet');
    });

    const ready = { ready: true, decision: act({ kind: 'incorporation', effect: 'registered' }), proof: proof({ registered_on: '2026-12-10' }), problems: [], reasons: [] };
    await visit(LIFE, answers(ready), {}, async (page) => {
        await page.click(label);
        await page.fill('Registration number', 'EXAMPLE-CR-90');
        await press(page, label);
        const [[where, body]] = written(page);
        assert.equal(where, 'POST /legal/entities/1/promotion');
        assert.deepEqual([body.registration_number, body.formation_date], ['EXAMPLE-CR-90', '2026-12-10'], 'the day is the one on the proof until somebody says otherwise');
    });
});

test('work is opened with the steps this company needs, and one left out is not sent', async () => {
    const answers = recordOf({ company: planned, '/lifecycle': lifecycle({ kind: 'planned', formation: forming }), 'POST /legal/entities/1/lifecycle/cases': { data: {} } });
    await visit(LIFE, answers, {}, async (page) => {
        await page.click('Start');
        await page.fill('Capital deposited', false);
        await press(page, 'Start');
        assert.deepEqual(written(page), [['POST /legal/entities/1/lifecycle/cases', { opened_on: '2026-12-22', steps: ['name_reservation'], kind: 'incorporation' }]]);
    });
});

test('a step ends with what shows it, and finishing one twice is a correction that says why', async () => {
    const open = stage('Commercial register', 'awaiting_proof', 'registered_decision');
    const over = stage('Name reserved', 'done', 'paper', { settled_on: '2026-11-20' });
    const of = (one) => recordOf({
        company: planned, '/lifecycle': lifecycle({ kind: 'planned', formation: forming, cases: [work('incorporation', [one])] }), [`POST /legal/entities/1/lifecycle/stages/${one.id}/outcome`]: { data: {} },
        '/governance-acts': { data: [act({ id: 71, kind: 'incorporation', title: 'Form the company' }), act({ id: 72, title: 'Raise the capital' })] },
    });

    await visit(LIFE, of(open), {}, async (page) => {
        await page.click('Finish this step');
        await page.fill('How it ended', 'done');
        await press(page, 'Save');
        assert.deepEqual(written(page), [], 'the decision that shows it is asked for');
        assert.doesNotMatch(page.text(), /Raise the capital/, 'and only one that could show it is offered');
        await page.fill('Decision', '71');
        await press(page, 'Save');
        assert.deepEqual(written(page), [[`POST /legal/entities/1/lifecycle/stages/${open.id}/outcome`, { outcome: 'done', settled_on: '2026-12-22', legal_governance_act_id: 71 }]]);
    });

    await visit(LIFE, of(over), {}, async (page) => {
        await page.click('Correct this step');
        await page.fill('How it ended', 'open');
        await page.fill('Why', 'It was the wrong letter');
        await press(page, 'Save');
        assert.deepEqual(written(page), [[`POST /legal/entities/1/lifecycle/stages/${over.id}/outcome`, { outcome: 'open', note: 'It was the wrong letter', correction: true }]]);
    });
});

test('a correction opens with what was said before, so that nothing is lost that nobody took back', async () => {
    const outcome = (one) => `POST /legal/entities/1/lifecycle/stages/${one.id}/outcome`;
    const of = (one, more = {}) => recordOf({ company: planned, '/lifecycle': lifecycle({ kind: 'planned', cases: [work('incorporation', [one])] }), [outcome(one)]: { data: {} }, ...more });
    const cited = { outcome: 'done', settled_on: '2026-12-02', evidence: { id: 12, title: 'Reservation letter', title_ar: 'خطاب الحجز', title_masked: false } };

    const decided = stage('Commercial register', 'done', 'registered_decision', { ...cited, decision: { id: 71, kind: 'incorporation', masked: true, title: null, title_ar: null, decided_on: '2026-11-28' } });
    await visit(LIFE, of(decided), {}, async (page) => {
        await page.click('Correct this step');
        assert.match(page.all('div').find(({ props }) => props.role === 'dialog').text(), /Title withheld[\s\S]*Reservation letter/);
        await page.fill('On', '2026-12-01');
        await press(page, 'Save');
        assert.deepEqual(written(page), [], 'a correction says why');
        await page.fill('Why', 'The letter carries another day');
        await press(page, 'Save');
        assert.deepEqual(written(page), [[outcome(decided), {
            outcome: 'done', settled_on: '2026-12-01', legal_governance_act_id: 71, evidence_document_id: 12, note: 'The letter carries another day', correction: true,
        }]], 'the decision and the paper stay, though this reader may not see what was decided');
    });

    const registered = stage('Registered for taxes', 'waiting', 'registration');
    const rows = [registration({ id: 41 }), registration({ id: 42, number: 'EXAMPLE-VAT-0', status: 'deregistered' }), registration({ id: 43, kind_name: named('chamber', 'Chamber of commerce'), is_tax: false })];
    await visit(LIFE, of(registered, { '/registrations': { data: rows } }), {}, async (page) => {
        await page.click('Finish this step');
        await page.fill('How it ended', 'done');
        const offered = page.all('option').map((option) => option.text()).filter((label) => /EXAMPLE-VAT|Chamber/.test(label));
        assert.equal(offered.length, 1, 'one that has ended, or is for no tax, shows no registration for a tax');
        assert.match(offered[0], /EXAMPLE-VAT-1/);
    });
});

test('a step nothing on record can show says what to enter first, and does not offer to be finished', async () => {
    const asks = async (needs, more = {}) => {
        const one = stage('Commercial register', 'waiting', needs);
        const answers = recordOf({ company: planned, '/lifecycle': lifecycle({ kind: 'planned', cases: [work('incorporation', [one])] }), ...more });
        let form = '';
        let offered = [];
        await visit(LIFE, answers, {}, async (page) => {
            await page.click('Finish this step');
            const open = page.all('div').find(({ props }) => props.role === 'dialog');
            form = open.text();
            offered = open.all('option').map((option) => option.text());
        });

        return [form, offered.includes('Done'), offered.includes('Refused')];
    };
    const other = { '/governance-acts': { data: [act({ id: 72, title: 'Raise the capital' })] } };

    for (const [needs, first] of [['registered_decision', /put it on record first/], ['ended_registration', /under Identity and places first/], ['open_account', /Enter the bank’s answer first/]]) {
        const [form, canFinish, canRefuse] = await asks(needs, other);
        assert.match(form, first);
        assert.deepEqual([canFinish, canRefuse], [false, true], needs);
    }
    assert.equal((await asks('paper'))[1], true, 'a document is looked for in the archive as the form is filled in');
});

test('somebody who may only read sees the work and nothing that changes it', async () => {
    const answers = recordOf({ company: planned, '/lifecycle': lifecycle({ kind: 'planned', formation: forming, cases: [work('incorporation', [stage('Name reserved')])] }) });
    await visit(LIFE, answers, { permissions: READER }, (page) => {
        assert.match(page.text(), /Name reserved/);
        const offered = page.all('button').map((button) => button.text());
        for (const verb of ['Finish this step', 'Give it to somebody', 'Give up this work', 'Write the decision to form it', 'Record a takeover or merger']) assert.ok(!offered.includes(verb), verb);
    });
});

/* ── Closing one ─────────────────────────────────────────────────────────────────────── */

test('closing a company names what still stands in the way, and only while it is being closed', async () => {
    const closing = { registrations: [{ id: 5, kind_name: named('vat', 'Value added tax'), number: 'EXAMPLE-VAT-1' }], stages: [named('settle_debts', 'Debts settled')] };
    const read = (data) => visit(LIFE, recordOf({ '/lifecycle': lifecycle(data) }));

    const under = await read({ closing, cases: [work('dissolution', [stage('Debts settled')])] });
    inOrder(under, 'Closing the company', 'Steps finished', 'of 1', 'Debts settled', 'The next step', 'Debts settled', 'The steps', 'Debts settled', 'Registrations to end first', 'Value added tax EXAMPLE-VAT-1', 'Its standing');
    assert.match(under, /Steps finished\s*0\s*of 1/);
    assert.equal(times(under, 'Debts settled'), 3, 'a step is drawn on the way, waits beside it and stands in the list of steps, and is not listed again as in the way');

    const quiet = await read({ closing });
    assert.doesNotMatch(quiet, /Registrations to end first/, 'nobody is closing it');
    inOrder(quiet, 'Everything that happened', 'Its standing');
    inOrder(quiet, 'Mergers and takeovers', 'Closing a company takes work with several authorities.');

    const over = await read({ status: 'dissolved', cases: [work('dissolution', [stage('Debts settled', 'done', 'paper', { settled_on: '2026-12-01' })], { state: 'finished', state_name: named('finished', 'Finished', 'انتهى'), closed_on: '2026-12-02' })] });
    inOrder(over, '1 of 1 steps finished', 'Finished Dec 2, 2026', 'Debts settled');
    assert.doesNotMatch(over, /Finish this step|Closing a company takes work/, 'what is over is read and not worked on');
    assert.match(over, /Correct this step/, 'what was said wrong of it can still be put right');

    const left = await read({ cases: [work('dissolution', [stage('Debts settled', 'done', 'paper', { settled_on: '2026-12-01' })], { state: 'given_up', state_name: named('given_up', 'Given up', 'تُرك'), closed_on: '2026-12-02' })] });
    assert.doesNotMatch(left, /Finish this step|Correct this step/, 'work given up stays as it was left');
});

/* ── What passed between companies, and everything that happened ─────────────────────── */

test('a merger is said from this company’s side, and a company out of reach is not named', async () => {
    const row = { side: 'successor', withheld: false, company: { id: 2, name: 'Example Successor', name_ar: null }, structure: named('merger', 'Merger'), effective_on: '2026-06-30', decision: null, masked: false, consideration: { amount: '25000.000', currency: 'KWD', on: null }, conditions: [], effect: { text: 'Our own record.', text_ar: 'سجلنا نحن.' }, withdrawn_at: null, withdrawal_reason: null };
    const text = await visit(LIFE, recordOf({ '/lifecycle': lifecycle(), '/successions': { data: [{ ...row, id: 1 }, { ...row, id: 2, side: 'predecessor', withheld: true, company: null, consideration: null }], meta: { structures: [] } } }));

    inOrder(text, 'Each company keeps its own record.', 'Example Successor', 'Took this company over on Jun 30, 2026', 'Our own record.', '25,000 KWD', 'A company your account does not include', 'Taken over by this company on Jun 30, 2026');
});

test('everything that happened is listed with nothing taken off, and what was withdrawn says so', async () => {
    const event = (key, on, name, over = {}) => ({ key, on, event: 'x', name, name_ar: `${name} بالعربية`, about: { type: 'fact', id: 1 }, masked: false, title: null, title_ar: null, ...over });
    const events = [
        event('a', '2026-11-20', 'Decided', { about: { type: 'act', id: 7 }, title: 'Raise the capital', title_ar: 'زيادة رأس المال', record_state: 'withdrawn' }),
        event('b', '2026-10-01', 'Director recorded', { masked: true }),
        ...Array.from({ length: 16 }, (_, at) => event(`c${at}`, '2025-01-01', `Older ${at + 1}`)),
    ];
    const answers = recordOf({ '/lifecycle': lifecycle(), '/timeline': { data: { events, undated: [event('z', null, 'Formed')] }, meta: { total: 40, shown: 19 } } });

    await visit(LIFE, answers, {}, async (page) => {
        inOrder(page.text(), 'Everything that happened', 'Nov 20, 2026', 'Decided', 'Raise the capital', 'Taken back', 'Oct 1, 2026', 'Director recorded', 'Withheld', 'Older 1');
        assert.doesNotMatch(page.text(), /Older 14|Formed/);
        await page.click('Show 4 earlier events');
        inOrder(page.text(), 'Older 16', 'No date', 'Formed', 'The latest 19 of 40 are shown.');
    });
});

/* ── Asking a bank ───────────────────────────────────────────────────────────────────── */

test('a request to a bank is not an account, and only an answer that opened one sends what the account is', async () => {
    const one = {
        id: 3, masked: false, bank_name: 'Example Bank', purpose: 'Paying in the capital', currency: 'KWD', jurisdiction_id: 1, jurisdiction: { id: 1, ...named('KW', 'Kuwait') }, status: 'in_review',
        status_name: named('in_review', 'With the bank'), requested_on: '2026-12-10', review_started_on: '2026-12-14', decided_on: null, decision_reason: null,
        checklist: [{ what: 'Memorandum', sent_on: '2026-12-10', document_id: null, document: null }, { what: 'Proof of address', sent_on: null, document_id: null, document: null }],
        still_to_send: 1, account_fact_id: null, decision: null,
    };
    const answers = recordOf({ '/lifecycle': lifecycle({ bank_openings: [one] }), 'POST /legal/entities/1/bank-openings/3/answer': { data: {} } });

    await visit('/legal/entities/1/money', answers, {}, async (page) => {
        inOrder(page.text(), 'Requests to open an account', 'nothing is sent from here', 'Example Bank', '1 document still to send', 'With the bank', 'Memorandum', 'Sent on Dec 10, 2026', 'Proof of address', 'Not sent');
        await page.click('The bank answered');
        await page.fill('What happened', 'refused');
        await press(page, 'Save');
        assert.deepEqual(written(page), [], 'a refusal says why');
        await page.fill('Why', 'The file is not complete');
        await press(page, 'Save');
        assert.deepEqual(written(page), [['POST /legal/entities/1/bank-openings/3/answer', { status: 'refused', on: '2026-12-22', reason: 'The file is not complete' }]]);
    });

    const hidden = { ...one, masked: true, bank_name: null, purpose: null, checklist: [] };
    const text = await visit('/legal/entities/1/money', recordOf({ '/lifecycle': lifecycle({ bank_openings: [hidden] }) }), { permissions: READER });
    assert.match(text, /Bank withheld/);
    assert.doesNotMatch(text, /The bank answered|New request/);
});
