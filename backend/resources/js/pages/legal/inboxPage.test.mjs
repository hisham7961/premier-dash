/*
 * One's own work: read, narrowed, moved along, and set to come round.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../testing/openPage.mjs';
import { fromTheOfficer, legalEntities } from '../../testing/legal.mjs';
import { comesRound, inbox, roundList, toDecide, toStepIn, work } from '../../testing/legalWork.mjs';

const TWO = { '/legal/entities': legalEntities({ name: 'First Trading' }, { name: 'Second Trading' }) };
const MANAGER = { permissions: ['legal.view', 'legal.manage_obligations'] };
const refused = (status, body = {}) => () => new Response(JSON.stringify({ message: 'Refused', ...body }), { status });

async function read(answer, { answers = {}, look = () => {}, path = '/legal/inbox', ...options } = {}) {
    const page = await openPage(path, {
        // The list of the server is written once for the whole center, and this address goes with it.
        permissions: ['legal.view'], ...options,
        answers: { '/legal/entities': legalEntities(), '/legal/inbox': answer, '/legal/standing-tasks': roundList(), '/workforce/mine/work-behind': { data: [] }, ...answers },
    });
    try {
        await look(page);

        return page.text();
    } finally {
        page.close();
    }
}

/** The button of the open dialog that says this. */
const press = (page, label) => page.fire(page.all('footer').flatMap((footer) => footer.all('button')).find((button) => button.text() === label), 'click');
const sent = (page) => page.asked.filter(({ method }) => method !== 'GET').at(-1);
const reads = (page, path) => page.asked.filter((request) => request.method === 'GET' && request.path === path);

/* ── What waits ────────────────────────────────────────────────────────────────────────── */

test('what waits is listed by when, the late ones first, and says what is asked, for what and by whom', async () => {
    const text = await read(inbox([toDecide(), work(), toStepIn()]), { answers: TWO });

    assert.match(text, /Waiting for you\n3\nIn the next 7 days\n1\n1\s*Work given to you\n1\s*Waits for your decision\n1\s*You were asked to step in\nEach bead is one of them\nOverdue\s*1\nAny time\nOverdue\nIn the next 7 days\nNo date\s*1\n/);
    assert.match(text, /\nOverdue\nSales tax return \(example\)\nYou were asked to step in, Q3 2026, First Trading\nNobody has started it\.\nFrom Example manager, Dec 20, 2026\nOct 30, 2026\n53 days ago/);
    assert.match(text, /\nIn the next 7 days\nPrepare the return\nPrepare a filing, for Sales tax return \(example\), Q4 2026, First Trading\nFrom Example manager, Dec 20, 2026\nDec 27, 2026\nIn 5 days\nThe law gives until Jan 30, 2027\nNot started/);
    assert.match(text, /\nNo date\nAccept evidence that a duty was met\nWaits for your decision, First Trading\nFrom/);
    assert.ok(text.indexOf('53 days ago') < text.indexOf('In 5 days'));
});

test('what is overdue is never put behind a press, and the rest of a long list says how many there are', async () => {
    const late = Array.from({ length: 8 }, (_, at) => toStepIn({ key: `step_in:${at + 100}`, id: at + 100 }));
    const open = Array.from({ length: 9 }, (_, at) => toDecide({ key: `decision:${at + 200}`, id: at + 200 }));
    const rows = (page) => page.all('li').filter((row) => /^(step_in|decision):/.test(row.props?.id ?? '')).length;

    await read(inbox([...late, ...open]), {
        look: async (page) => {
            assert.equal(rows(page), 14, 'all eight that are late, and six of the nine others');
            await page.click('Show all 9');
            assert.equal(rows(page), 17);
            await page.click('Show fewer');
            assert.equal(rows(page), 14);
        },
    });
});

test('work the legal officer put there says so and names nobody, until somebody hands it on', async () => {
    const mark = fromTheOfficer({ stands_as: { code: 'open', en: 'Open task', ar: 'مهمة مفتوحة' }, because: { code: 'work', en: 'Work to put on the list', ar: 'أعمال تُضاف إلى القائمة' } });
    const text = await read(inbox([work({ from: null, from_the_officer: mark })]), {
        look: (page) => assert.equal(page.all('a').filter((a) => a.props.href === '/legal/officer/runs/5?entity=1').length, 1),
    });
    assert.match(text, /Made by the legal officer on Dec 20, 2026, while it went through: Work to put on the list\./);
    assert.doesNotMatch(text, /Example manager|Since Dec 20/, 'whoever let it work gave nobody this');

    const handedOn = await read(inbox([work({ from_the_officer: mark })]));
    assert.match(handedOn, /Made by the legal officer on Dec 20, 2026/);
    assert.match(handedOn, /From Example manager, Dec 20, 2026/);
});

test('a decision and a request to step in are answered where they can be read, and not ticked off here', async () => {
    await read(inbox([toDecide(), toStepIn(), work({ key: 'task:1', id: 1, closes_here: false, link: '/legal/sources/changes/1' })]), {
        look: (page) => {
            const links = page.all('a').map((a) => a.props?.href ?? a.getAttribute?.('href')).filter((href) => /^\/legal\/(approvals\?|status\/|sources\/changes)/.test(href ?? ''));
            assert.deepEqual(links.sort(), ['/legal/approvals?request=34&entity=1', '/legal/sources/changes/1', '/legal/status/16?entity=1']);
            assert.deepEqual(page.all('button').map((button) => button.text()).filter((label) => ['Start', 'Finish', 'Stop'].includes(label)), ['Start']);
        },
    });
});

test('a title that can name somebody is withheld, and the work is still there to be done', async () => {
    const text = await read(inbox([work({ title: null, is_title_withheld: true, about: null, period_key: null, what: { code: 'risk_corrective_action', en: 'Put a risk right', ar: 'معالجة خطر' }, link: '/legal/risks/2?entity=1' })]));

    assert.match(text, /Title withheld, because it can name somebody\nPut a risk right\n/);
    assert.match(text, /\nFinish/);
});

test('work in companies that are not selected is counted and not described', async () => {
    assert.match(await read(inbox([work()], { elsewhere: 2 })), /Waiting for you\n1\n2 wait in companies you have not selected\nAny time\nIn the next 7 days\s*1\n/);

    // An empty list says so before anybody takes it for having nothing to do.
    const none = await read(inbox([], { elsewhere: 1 }));
    assert.match(none, /Nothing waits for you in the selected companies\n1 waits in a company you have not selected/);
    assert.doesNotMatch(none, /Waiting for you/);
});

/* ── Narrowing it ──────────────────────────────────────────────────────────────────────── */

test('it is narrowed by entity, company, kind, day and state, and each of them is in the address', async () => {
    const companies = [{ id: 1, name: 'First company' }, { id: 2, name: 'Second company' }];

    await read(inbox([work(), toDecide()]), {
        answers: TWO, companies,
        // Without this, only one company can be selected at a time, and one is no choice.
        permissions: ['legal.view', 'reports.view_combined'],
        look: async (page) => {
            await page.fill('Legal entity', '2');
            await page.fill('What is asked of you', 'task');
            await page.fire(page.all('button').find((button) => button.text().startsWith('In the next 7 days')), 'click');
            await page.fill('State', 'open');
            await page.fill('Company', '2');
            await page.settle();

            const { entity, company, kind, due, state } = Object.fromEntries(reads(page, '/legal/inbox').at(-1).query);
            assert.deepEqual({ entity, company, kind, due, state }, { entity: '2', company: '2', kind: 'task', due: 'next_7_days', state: 'open' });
            assert.deepEqual(page.where().query, { entity: '2', company: '2', kind: 'task', due: 'next_7_days', state: 'open' });
            assert.equal(reads(page, '/legal/standing-tasks').at(-1).query.get('entity'), '2', 'recurring work follows the entity');

            await page.click('Clear filters');
            await page.settle();
            assert.deepEqual(page.where().query, {});
        },
    });
});

test('nothing waiting, nothing that matches, a refusal and a failure are four different pages', async () => {
    assert.match(await read(inbox()), /Nothing waits for you\nWork given to you/);
    assert.match(await read(inbox([], { counts: { ...inbox([work()]).meta.counts } }), { path: '/legal/inbox?kind=step_in' }), /Nothing matches these filters\./);
    assert.match(await read(refused(403), { answers: { '/legal/standing-tasks': refused(403) } }), /permission/i);
    assert.match(await read(refused(500)), /Try again/);
});

test('a link to a piece of work marks it, or says that it is not on the list', async () => {
    assert.doesNotMatch(await read(inbox([work()]), { path: '/legal/inbox?task=3', look: (page) => {
        assert.equal(page.all('div').filter((div) => /work--named/.test(div.props?.class ?? '')).length, 1);
    } }), /not on your list/);
    assert.match(await read(inbox([work()]), { path: '/legal/inbox?task=77' }), /The work you followed is not on your list\. It is finished, or somebody else has it\./);
});

/* ── Moving it along ───────────────────────────────────────────────────────────────────── */

test('work is started at once, stopped only with a reason, and finished after a question', async () => {
    let state = 'open';
    const moves = ({ body }) => { state = body.state; return { data: { id: 3 } }; };

    await read(() => inbox(state === 'done' ? [] : [work({ state, blocked_reason: state === 'blocked' ? 'Waiting for the bank letter.' : null })]), {
        answers: { 'POST /legal/inbox/tasks/3/progress': moves },
        look: async (page) => {
            await page.click('Start: Prepare the return');
            await page.settle();
            assert.deepEqual(sent(page).body, { state: 'in_progress' });
            assert.match(page.text(), /In progress/);

            await page.click('Stop: Prepare the return');
            await page.fill('Reason', 'Waiting for the bank letter.');
            await press(page, 'Stop');
            await page.settle();
            assert.deepEqual(sent(page).body, { state: 'blocked', reason: 'Waiting for the bank letter.' });
            assert.match(page.text(), /Stopped: Waiting for the bank letter\./);

            await page.click('Finish: Prepare the return');
            assert.match(page.text(), /Is it finished\?\nPrepare the return\n[^]*It leaves your list, and finished work is not opened again\.\nCancel\nFinish/);
            await press(page, 'Finish');
            await page.settle();
            assert.deepEqual(sent(page).body, { state: 'done' });
            assert.match(page.text(), /Nothing waits for you/);
        },
    });
});

test('why something could not be done is said under the work it is about', async () => {
    const because = { refusals: [{ code: 'already_done', en: 'This work is already finished.', ar: 'هذا العمل منجز بالفعل.' }] };

    await read(inbox([work(), work({ key: 'task:4', id: 4, title: { en: 'Send the papers', ar: 'Send the papers' } })]), {
        answers: { 'POST /legal/inbox/tasks/4/progress': refused(422, because) },
        look: async (page) => {
            await page.click('Start: Send the papers');
            await page.settle();
            const text = page.text();
            assert.ok(text.indexOf('This work is already finished.') > text.indexOf('Send the papers'));
            assert.equal(text.match(/already finished/g).length, 1);
        },
    });
});

/* ── Work that comes round ─────────────────────────────────────────────────────────────── */

test('work that comes round says when, for whom and what became of its last turn', async () => {
    const outcome = (code, en) => ({ code, en, ar: en });
    const text = await read(inbox(), { answers: { '/legal/standing-tasks': roundList(
        comesRound({ last: { at: '2026-12-01T06:00:00+00:00', outcome: outcome('opened', 'A task was opened'), why: null, task_id: 3 } }),
        comesRound({ id: 2, title: 'Read the gazette', cadence: 'weekly', weekday: 0, day_of_month: null, next_on: '2026-12-27', last: {
            at: '2026-12-20T06:00:00+00:00', outcome: outcome('refused', 'Nothing was opened'), why: outcome('x', 'Whoever it runs for may no longer give out work.'), task_id: null,
        } }),
        comesRound({ id: 3, title: 'Check the licences', cadence: 'annual', month: 1, day_of_month: 10, enabled: false, next_on: null }),
        comesRound({ id: 4, title: 'Read the accounts', cadence: 'quarterly', month: 2, day_of_month: 5 }),
    ) } });

    assert.match(text, /Reconcile the ledger\nOn day 1 of every month at 09:00, for Example clerk\nLast turn on Dec 1, 2026: A task was opened\nNext on Jan 1, 2027/);
    assert.match(text, /Read the gazette\nEvery Sunday at 09:00, for Example clerk\nLast turn on Dec 20, 2026: Whoever it runs for may no longer give out work\./);
    assert.match(text, /Check the licences\nOn January 10 every year at 09:00, for Example clerk\nSwitched off/);
    assert.match(text, /On day 5 of the second month of every quarter at 09:00/);
    assert.doesNotMatch(text, /Change|Remove|Add recurring work/, 'a reader is offered nothing that would be refused');
});

test('recurring work is given to somebody who may open it, for the entity it is about', async () => {
    const people = ({ query }) => (assert.equal(query.get('kind'), 'general'), { data: query.get('entity') === '2' ? [{ id: 5, name: 'Second clerk' }] : [{ id: 4, name: 'Example clerk' }] });

    await read(inbox(), {
        ...MANAGER, answers: { ...TWO, '/legal/tasks/people': people, 'POST /legal/standing-tasks': ({ body }) => ({ data: comesRound(body) }) },
        look: async (page) => {
            assert.match(page.text(), /Recurring work\nAdd recurring work\nNo recurring work is set up\./);
            await page.click('Add recurring work');
            await page.settle();
            assert.match(page.text(), /Example clerk/);

            await page.fill('Legal entity', '2');
            await page.settle();
            assert.match(page.text(), /Second clerk/);
            assert.doesNotMatch(page.text(), /Example clerk/);

            await page.fill('What is to be done', 'Read the gazette');
            await page.fill('How often', 'weekly');
            await page.fill('Day of the week', '0');
            await page.fill('Who does it', '5');
            await press(page, 'Add recurring work');
            assert.deepEqual(sent(page).body, { title: 'Read the gazette', cadence: 'weekly', weekday: '0', hour: '9', assigned_to: '5', entity_id: 2 });
        },
    });
});

test('changing it sends the whole of it and keeps the company it is for, and removing it asks first', async () => {
    const row = comesRound({ company: { id: 7, name: 'First company' } });
    let removed = false;

    await read(inbox(), {
        ...MANAGER, answers: {
            '/legal/standing-tasks': () => (removed ? roundList() : roundList(row)), '/legal/tasks/people': { data: [{ id: 4, name: 'Example clerk' }] },
            'PUT /legal/standing-tasks/1': { data: row }, 'DELETE /legal/standing-tasks/1': () => { removed = true; return { data: { id: 1 } }; },
        },
        look: async (page) => {
            await page.click('Change Reconcile the ledger');
            await page.settle();
            await page.fill('Day of the month', '12');
            await page.fill('Switched on', 'no');
            await press(page, 'Save');
            await page.settle();
            assert.deepEqual(sent(page).body, {
                title: 'Reconcile the ledger', cadence: 'monthly', day_of_month: '12', hour: '9', days_to_do_it: '5', assigned_to: '4', enabled: false, company_id: 7,
            });

            await page.click('Remove Reconcile the ledger');
            assert.match(page.text(), /Remove Reconcile the ledger\?\nIt opens no more work\. What it already opened stays\./);
            assert.equal(sent(page).method, 'PUT', 'nothing is removed by the first press');
            await press(page, 'Remove');
            await page.settle();
            assert.equal(sent(page).method, 'DELETE');
            assert.match(page.text(), /No recurring work is set up\./);
        },
    });
});

/* ── Where a decision is opened, and the other language ────────────────────────────────── */

test('the approvals page opens on the request that a link names', async () => {
    const page = await openPage('/legal/approvals?request=34&entity=1', { permissions: ['legal.view'], answers: {
        '/legal/entities': legalEntities(), '/legal/approvals': { data: [], meta: { pending: 0, note: 'Approving carries nothing out.' } },
        '/legal/approvals/34': { data: {
            id: 34, operation: 'legal.evidence.accept', operation_label: 'Accept evidence that a duty was met', status: 'pending', payload: null, payload_withheld_because: 'the_operation_is_decided_by_somebody_else',
            requested_by: 'Example clerk', requested_at: '2026-12-20T08:00:00Z', payload_digest: 'example-digest', events: [], may_decide: false, is_mine: false, needs_a_stated_qualification: false,
        } },
    } });
    try {
        assert.equal(page.all('div').filter((piece) => piece.props.role === 'dialog').length, 1);
        assert.match(page.text(), /Accept evidence that a duty was met\n[^]*Asked by Example clerk[^]*This request is decided by somebody holding a permission you do not/);
    } finally {
        page.close();
    }
});

test('the history of a request says in words why an attempt was turned down', async () => {
    const tried = { action: 'refused', actor: 'Example clerk', note: null, at: '2026-12-20T09:00:00Z', because: [{ code: 'digest_mismatch', en: 'What you were shown has changed since.', ar: 'تغيّر ما عُرض عليك.' }] };
    const page = await openPage('/legal/approvals?request=34&entity=1', { permissions: ['legal.view'], answers: {
        '/legal/entities': legalEntities(), '/legal/approvals': { data: [], meta: { pending: 0, note: 'Approving carries nothing out.' } },
        '/legal/approvals/34': { data: {
            id: 34, operation: 'legal.evidence.accept', operation_label: 'Accept evidence that a duty was met', status: 'pending', payload: null, payload_withheld_because: 'the_operation_is_decided_by_somebody_else',
            requested_by: 'Example clerk', requested_at: '2026-12-20T08:00:00Z', payload_digest: 'example-digest', events: [tried], may_decide: false, is_mine: false, needs_a_stated_qualification: false,
        } },
    } });
    try {
        assert.match(page.text(), /Turned down\n[^]*What you were shown has changed since\./);
        assert.doesNotMatch(page.text(), /digest_mismatch/);
    } finally {
        page.close();
    }
});

test('in Arabic one\'s own work is Arabic, with Western digits that stay where they belong', async () => {
    const text = await read(inbox([work(), toDecide(), toStepIn()], { elsewhere: 3 }), {
        locale: 'ar', permissions: undefined, answers: { ...TWO, '/legal/standing-tasks': roundList(comesRound(), comesRound({ id: 2, cadence: 'weekly', weekday: 0, day_of_month: null }), comesRound({ id: 3, cadence: 'annual', month: 1, day_of_month: 10 })) },
        look: (page) => assert.deepEqual(page.driftingFigures(), []),
    });

    assert.match(text, /أعمالي[^]*بانتظارك\n3\n3 في شركات لم تخترها\nخلال 7 أيام\n1\n1\s*عمل أُسند إليك\n1\s*بانتظار قرارك\n1\s*طُلب منك التدخل\nكل نقطة واحدة منها\nمتأخر\s*1\nأي موعد\nمتأخر\nخلال 7 أيام\nبلا تاريخ\s*1\n/);
    assert.match(text, /يوم 1 من كل شهر الساعة 09:00، لدى Example clerk/);
    assert.match(text, /يوم الأحد من كل أسبوع الساعة 09:00/);
    assert.match(text, /10 يناير من كل سنة الساعة 09:00/);
    assert.doesNotMatch(text, /[٠-٩]|legal\.inbox\./);
});
