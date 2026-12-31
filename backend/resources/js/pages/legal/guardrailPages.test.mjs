/*
 * The pages about the guardrails, opened, read and used.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../testing/openPage.mjs';
import { legalEntities } from '../../testing/legal.mjs';
import {
    decision, decisions, holds, meets, nothingCovered, policies, policy, policyAnswer, policyForm, proposal, request, standing, trial, version, vocabulary, waiting,
} from '../../testing/guardrails.mjs';

const lines = (text) => text.split('\n');
const times = (text, sentence) => text.split(sentence).length - 1;
const refused = (status, body) => new Response(JSON.stringify(body), { status });

const everyday = () => ({
    '/legal/entities': legalEntities(),
    '/legal/guardrail-vocabulary': vocabulary(),
    '/legal/entities/1/guardrails': standing(),
    '/legal/guardrails/holds': holds(),
    '/legal/guardrails/policies': policies(),
    '/legal/guardrails/decisions': decisions(),
});

/** Opens one of the pages with these answers beside the everyday ones, uses it, and closes it. */
async function using(path, answers, options, use) {
    const page = await openPage(path, { ...options, answers: { ...everyday(), ...answers } });
    try {
        return await use(page);
    } finally {
        page.close();
    }
}

const read = (path, answers = {}, options = {}) => using(path, answers, options, (page) => page.text());
const sent = (page) => page.asked.filter(({ method }) => method === 'POST');
/** The radio of a list of choices that says this. */
const choice = (page, name) => page.all('label').find((label) => label.text().startsWith(name))?.all('input')[0];
const choose = (page, name) => page.fire(Object.assign(choice(page, name), { checked: true }), 'change');
const button = (page, name) => page.all('button').find((one) => one.text() === name);
/** Whether this sits in a dialog: a dialog's own button often says what the button that opened it said. */
const inADialog = (piece) => piece !== null && (piece.props.role === 'dialog' || inADialog(piece.parent));
/** Presses a dialog's own button as a browser would: one that is disabled hears nothing. */
async function confirm(page, name) {
    const found = page.all('button').find((one) => one.text() === name && inADialog(one));
    if (!found.props.disabled) await page.fire(found, 'click');
}

/* ── What waits, and what would happen now ────────────────────────────────────────────── */

test('the page opens on what waits, and gives the reason for it once', async () => {
    const more = waiting({ id: 4, what: { en: 'Receivables ageing', ar: 'أعمار الذمم المدينة' }, decided_at: '2026-12-20T09:00:00Z' });
    const text = await read('/legal/guardrails', { '/legal/entities/1/guardrails': standing({ waiting: 2 }), '/legal/guardrails/holds': holds([waiting(), more]) });

    assert.match(text, /Operations waiting for a person\n2\nThe oldest has waited since Dec 18, 2026, 14:38\./);
    assert.match(text, /Waiting for an answer\nInvoice register ?\n?Producing a file from a report\nExample clerk\nSince Dec 18[\s\S]*?The policy “Files wait” holds this/);
    assert.match(text, /Receivables ageing\nExample clerk\nSince Dec 20/);
    assert.equal(times(text, 'holds this while an established breach'), 1);
});

test('each operation says what would happen to it now, under which policy, and why', async () => {
    await using('/legal/guardrails', {}, {}, async (page) => {
        assert.match(page.text(), /If each operation were tried now\n?Producing a file from a report[\s\S]*Would wait for a person\n?Why\?\n?Files wait/);
        assert.match(page.text(), /Producing a file from a report ?In the last 30 days: Held 5, Released 2/);
        assert.match(page.text(), /Moving a closing period forward\n?Would go ahead\n?No policy/);

        await page.click('Why?');
        const why = page.text();
        assert.match(why, /Put right what it names and close it with proof\.\nPolicy\nFiles wait\nIt is the closest of the policies that cover this\./);
        assert.match(why, /How severe\nHigh or worse\nHigh/);
        assert.match(why, /Which operation\nAny\nProducing a file from a report/);
        assert.match(why, /Say so ?Warns ?Does not speak here, because the other one is closer to this entity\./);
        assert.match(why, /Incomplete records ?Risk register ?Kuwait ?records\.example 2026\.01\.13\nAn established breach\nHigh\nNov 26, 2026/);
    });
});

test('of many records the first four are shown, each opening where it is kept, and the rest are asked for', async () => {
    const [record] = meets().considered;
    const considered = Array.from({ length: 6 }, (_, at) => ({ ...record, id: 41 + at, source: at === 1 ? 'obligation' : 'risk' }));

    await using('/legal/guardrails', { '/legal/entities/1/guardrails': standing({ operations: [{ operation: 'export.produce', answers: [meets({ considered, considered_total: 9 })], decided: {} }] }) }, {}, async (page) => {
        await page.click('Why?');
        assert.equal(times(page.text(), 'An established breach\nHigh'), 4);
        assert.ok(!page.text().includes('more records were read'), 'what is not shown yet is not said to be missing');

        const links = page.all('a').map((link) => link.props.href ?? '').filter((address) => /\/(risks|status)\/\d/.test(address));
        assert.deepEqual(links, ['/legal/risks/41?entity=1', '/legal/status/42?entity=1', '/legal/risks/43?entity=1', '/legal/risks/44?entity=1']);

        await page.click('Show all 6');
        assert.equal(times(page.text(), 'An established breach\nHigh'), 6);
        assert.match(page.text(), /3 more records were read\./);
    });
});

test('where no policy has been written, the page says that nothing is stopped', async () => {
    const text = await read('/legal/guardrails', {
        '/legal/entities/1/guardrails': nothingCovered(), '/legal/guardrails/holds': holds([]), '/legal/guardrails/policies': policies([]), '/legal/guardrails/decisions': decisions([]),
    });

    assert.match(text, /Operations waiting for a person\n0/);
    assert.match(text, /Where no policy is written the platform only advises\./);
    assert.match(text, /No policy has been written, so the platform only advises and never stops anything\./);
    assert.match(text, /Nothing has been recorded for this entity yet\./);
    assert.ok(!text.includes('Waiting for an answer'));
    assert.ok(!text.includes('Why?'), 'there is nothing to explain where nothing was said');
});

test('a breach over which nobody wrote a policy is advised about, and the page says why', async () => {
    const advised = meets({ effect: 'warned', posture: 'warn', policy: null, because: 'no_policy_covers_this', dimensions: [], overruled: [] });

    await using('/legal/guardrails', { '/legal/entities/1/guardrails': standing({ waiting: 0, operations: [{ operation: 'export.produce', answers: [advised], decided: {} }] }) }, {}, async (page) => {
        assert.match(page.text(), /Would go ahead with a warning\n?Why\?\n?No policy/);
        await page.click('Why?');
        assert.match(page.text(), /No policy covers this, so the platform advises and stops nothing\./);
        assert.match(page.text(), /Put right what it names and close it with proof\./);
    });
});

test('a policy that is not applied and a company with no legal entity are both said', async () => {
    const answers = {
        '/legal/entities/1/guardrails': standing({ policies_not_applied: [{ policy_id: 8, version_number: 1, title: 'An older one', title_ar: 'سياسة أقدم', reason: { en: 'It was written in words this version does not read.', ar: 'كُتبت بكلمات لا تقرؤها هذه النسخة.' } }] }),
        '/legal/guardrails/holds': holds([], { companies_without_an_entity: [{ id: 9, name: 'Unmatched Co', name_ar: 'Unmatched Co' }] }),
    };
    const text = await read('/legal/guardrails', answers);

    assert.match(text, /An older one is not being applied\nIt was written in words this version does not read\./);
    assert.match(text, /A company matched to no legal entity is watched only\. Unmatched Co/);
    assert.match(await read('/legal/guardrails', answers, { locale: 'ar' }), /السياسة سياسة أقدم لا تُطبَّق\nكُتبت بكلمات لا تقرؤها هذه النسخة\./);
});

test('companies that a policy treats differently have a line each, by name', async () => {
    const other = { id: 2, name: 'Second Trading', name_ar: 'Second Trading' };
    const answers = [meets(), meets({ companies: [other], effect: 'proceeded', policy: null, dimensions: [], overruled: [], considered: [] })];
    const text = await read('/legal/guardrails', { '/legal/entities/1/guardrails': standing({ operations: [{ operation: 'export.produce', answers, decided: { held: 5 } }] }) });

    assert.match(text, /Producing a file from a report ?First Trading ?In the last 30 days: Held 5\n?Invoice register\n?Would wait/);
    assert.match(text, /Producing a file from a report ?Second Trading\n?Would go ahead/);
});

test('in Arabic every sentence is Arabic and no figure drifts', async () => {
    const [text, drifting] = await using('/legal/guardrails', {}, { locale: 'ar' }, (page) => [page.text(), page.driftingFigures()]);

    assert.match(text, /عمليات تنتظر موافقة شخص\n1\nأقدمها تنتظر منذ 18 ديسمبر 2026، 14:38\./);
    assert.match(text, /تعلّق سياسة «الملفات تنتظر» هذه العملية/);
    assert.match(text, /في آخر 30 يوماً: معلَّقة 5 وأُذن بها 2/);
    assert.deepEqual(drifting, []);
});

test('a register that cannot be read leaves the rest of the page standing', async () => {
    const text = await read('/legal/guardrails', { '/legal/entities/1/guardrails': () => refused(403, { message: 'No.' }) });

    assert.equal(times(text, 'Not available to your role'), 1, 'one refusal is said once');
    assert.match(text, /Waiting for an answer\nInvoice register\n?Producing a file from a report/);
    assert.match(text, /Files wait ?First Trading Company W\.L\.L\./);
});

/* ── Answering ────────────────────────────────────────────────────────────────────────── */

test('letting one operation go ahead sends back exactly what was looked at', async () => {
    await using('/legal/guardrails', { 'POST /legal/approvals/31/approval': { data: {} } }, {}, async (page) => {
        await page.click('Answer');
        await confirm(page, 'Choose an answer');
        assert.deepEqual(sent(page), [], 'nothing is chosen for the reader');

        await choose(page, 'Let it go ahead once');
        await confirm(page, 'Let it go ahead');

        assert.deepEqual(sent(page).map(({ path, body }) => [path, body]), [['/legal/approvals/31/approval', { seen_digest: 'digest-31' }]]);
        assert.ok(!page.text().includes('What should happen'), 'the dialog closes once it is done');
        assert.equal(page.asked.filter(({ path }) => path === '/legal/guardrails/holds').length, 2, 'what waits is read again');
    });
});

test('letting somebody through needs a reason and an end, and never offers one the server refuses', async () => {
    await using('/legal/guardrails', { 'POST /legal/guardrails/decisions/3/override': { data: {} } }, {}, async (page) => {
        await page.click('Answer');
        await choose(page, 'Let this person through for a time');
        await page.fill('Reason', 'Too short');
        await page.fill('Until when', 8);
        await confirm(page, 'Let them through');
        assert.deepEqual(sent(page), [], 'nine letters are not a reason');

        const hours = page.all('select').find(({ props }) => props.id === 'guardrail-hours').options.map((option) => Number(option._value ?? option.props.value)).filter(Boolean);
        assert.equal(Math.max(...hours), 168);

        await page.fill('Reason', 'The bank asked for it by Thursday.');
        await confirm(page, 'Let them through');
        assert.deepEqual(sent(page).map(({ path, body }) => [path, body]), [['/legal/guardrails/decisions/3/override', { reason: 'The bank asked for it by Thursday.', hours: 8 }]]);
    });
});

test('changing the answer asks for its end again', async () => {
    await using('/legal/guardrails', {}, {}, async (page) => {
        await page.click('Answer');
        await choose(page, 'The decision is wrong');
        await page.fill('Reason', 'The breach was closed last week.');
        await page.fill('Until when', 720);
        // A month is allowed for a correction and not for an override.
        await choose(page, 'Let this person through for a time');
        await confirm(page, 'Let them through');
        assert.deepEqual(sent(page), []);
    });
});

test('an answer that is refused stays open and says why in the reader’s language', async () => {
    const no = () => refused(422, { error: 'unprocessable', message: 'Refused.', problems: ['nobody_releases_their_own'], details: [{ key: 'nobody_releases_their_own', en: 'Somebody else has to do this.', ar: 'لا بد أن يفعل ذلك غيرك.' }] });

    await using('/legal/guardrails', { 'POST /legal/approvals/31/approval': no }, { locale: 'ar' }, async (page) => {
        await page.click('الرد');
        await choose(page, 'السماح بها مرة واحدة');
        await confirm(page, 'السماح بها');
        assert.match(page.text(), /لا بد أن يفعل ذلك غيرك\./);
        assert.match(page.text(), /ما الذي ينبغي أن يحدث/);
    });
});

test('a reader who may answer nothing is offered nothing to answer', async () => {
    const none = { release: false, override: false, correct: false, emergency: false };
    const own = waiting({ id: 4, may: { ...none, own: true } });
    const reader = { permissions: ['legal.view'] };

    const looking = await read('/legal/guardrails', { '/legal/guardrails/holds': holds([waiting({ may: { ...none, own: false } })]), '/legal/guardrails/policies': policies([policy()], { may_write: false }) }, reader);
    assert.ok(!lines(looking).includes('Answer') && !looking.includes('Ask more people') && !looking.includes('Write a policy'));

    const mine = await read('/legal/guardrails', { '/legal/guardrails/holds': holds([own]) }, reader);
    assert.match(mine, /Somebody else has to answer your own request\./);
});

test('one who runs the duties may put an unanswered operation in front of more people, once', async () => {
    const none = { release: false, override: false, correct: false, emergency: false, own: false };
    let escalated = false;

    await using('/legal/guardrails', {
        '/legal/guardrails/holds': () => holds([waiting({ may: none, escalated })]),
        'POST /legal/guardrails/decisions/3/escalation': () => { escalated = true; return { data: { decision_id: 3, task_id: 8 } }; },
    }, { permissions: ['legal.view', 'legal.manage_obligations'] }, async (page) => {
        await page.click('Ask more people');
        assert.equal(sent(page).length, 1);
        assert.match(page.text(), /Put in front of more people\./);
        assert.ok(button(page, 'Ask more people') === undefined);
    });
});

test('a decision that waits says on its own page when more people are asked, and lets whoever may ask them now', async () => {
    let escalated = false;
    const answer = () => ({ data: { ...waiting({ escalates_at: '2099-01-01T00:00:00Z', escalated }), trace: meets(), approvals: [] } });
    const answers = { '/legal/guardrails/decisions/3': answer, 'POST /legal/guardrails/decisions/3/escalation': () => { escalated = true; return { data: {} }; } };

    assert.match(await read('/legal/guardrails/decisions/3', answers, { permissions: ['legal.view'] }), /Goes to more people at Jan 1, 2099, 03:00 if nobody answers\.(?![\s\S]*Ask more people)/);

    await using('/legal/guardrails/decisions/3', answers, { permissions: ['legal.view', 'legal.manage_obligations'] }, async (page) => {
        await page.click('Ask more people');
        assert.deepEqual(sent(page).map(({ path }) => path), ['/legal/guardrails/decisions/3/escalation']);
        assert.match(page.text(), /Put in front of more people\./);
        assert.ok(button(page, 'Ask more people') === undefined);
    });
});

/* ── What was decided ─────────────────────────────────────────────────────────────────── */

test('only what a decision can have found is offered to narrow the history by', async () => {
    const told = vocabulary();
    // What is only proposed is said where one tries it out, and no decision was ever taken on it.
    told.data.words.finding = { ...told.data.words.finding, proposed: { en: 'Proposed', ar: 'مقترح' } };

    await using('/legal/guardrails', { '/legal/guardrail-vocabulary': told }, {}, async (page) => {
        const [found] = page.all('select').filter((one) => one.props.id === 'guardrail-finding');
        assert.deepEqual(found.options.map((one) => one.props.value).filter(Boolean).sort(), ['none', 'violation']);
    });
});

test('the history is narrowed in the address, and says when nothing matches', async () => {
    await using('/legal/guardrails', { '/legal/guardrails/decisions': ({ query }) => decisions(query.get('effect') === 'blocked' ? [] : [decision()]) }, {}, async (page) => {
        assert.match(page.text(), /What was decided[\s\S]*Invoice register ?Producing a file from a report\nExample clerk ?Dec 18, 2026, 14:38\nHeld\nFiles wait/);
        await page.fill('Outcome', 'blocked');

        const { query } = page.asked.findLast(({ path }) => path === '/legal/guardrails/decisions');
        assert.deepEqual([query.get('entity'), query.get('effect')], ['1', 'blocked']);
        assert.equal(page.where().query.effect, 'blocked');
        assert.match(page.text(), /Nothing matches these filters\./);
    });
});

const answered = (over = {}) => ({
    data: {
        ...decision(), trace: meets(), asked: null, may: { release: false, override: true, correct: true, emergency: false, own: false },
        approvals: [{ id: 31, operation: 'legal.guardrail.release', status: 'superseded', asked_by: { id: 6, name: 'Example clerk' }, asked_at: '2026-12-18T11:38:37Z', decided_by: { id: 1, name: 'Test reader' }, decided_at: '2026-12-18T12:00:00Z', needs: {} }],
        releases: [{ id: 9, kind: 'override', reason: 'The bank asked for it.', basis: null, granted_by: { id: 1, name: 'Test reader' }, granted_to: { id: 6, name: 'Example clerk' }, granted_at: '2026-12-18T12:00:00Z', expires_at: '2026-12-25T12:00:00Z', revoked_at: null, revoked_by: null, revoked_reason: null, standing: true }],
        ...over,
    },
});

test('a decision says what was tried, why it was stopped and what people did since', async () => {
    const text = await read('/legal/guardrails/decisions/3', { '/legal/guardrails/decisions/3': answered() });

    assert.match(text, /^[\s\S]*Invoice register[\s\S]*Held\nThe policy “Files wait” holds this .*\nPut right what it names and close it with proof\./);
    assert.match(text, /Period\nNov 1 – 30, 2026\nFormat\nXLSX\nWho\nExample clerk\nWhen\nDec 18, 2026, 14:38/);
    assert.match(text, /Override ?Still in effect\nThe bank asked for it\.\nGiven by Test reader to Example clerk on Dec 18, 2026, 15:00, until Dec 25, 2026, 15:00\./);
    assert.match(text, /It is the closest of the policies that cover this\./);

    const nothing = answered();
    Object.assign(nothing.data, { effect: 'proceeded', finding: 'none', releases: [] });
    assert.doesNotMatch(await read('/legal/guardrails/decisions/3', { '/legal/guardrails/decisions/3': nothing }), /Put right/, 'where nothing was found nobody is told to do anything');
});

test('a release that still stands can be taken back, with a reason, by somebody who may give one', async () => {
    const answers = { '/legal/guardrails/decisions/3': answered(), 'POST /legal/guardrails/releases/9/revocation': { data: {} } };

    await using('/legal/guardrails/decisions/3', answers, {}, async (page) => {
        await page.click('Take it back');
        await confirm(page, 'Take it back');
        assert.deepEqual(sent(page).map(({ body }) => body), [], 'a reason is asked for first');

        await page.fill('Reason', 'It was meant for one report only.');
        await confirm(page, 'Take it back');
        assert.deepEqual(sent(page).map(({ path, body }) => [path, body]), [['/legal/guardrails/releases/9/revocation', { reason: 'It was meant for one report only.' }]]);
    });

    const text = await read('/legal/guardrails/decisions/3', { '/legal/guardrails/decisions/3': answered({ may: { release: false, override: false, correct: false, emergency: false, own: false } }) }, { permissions: ['legal.view'] });
    assert.ok(!text.includes('Take it back') && !lines(text).includes('Answer'));
});

test('a decision opened from a notice is answered where it opens', async () => {
    const { asked, may } = waiting();

    await using('/legal/guardrails/decisions/3', { '/legal/guardrails/decisions/3': answered({ asked, may, releases: [], approvals: [] }), 'POST /legal/approvals/31/refusal': { data: {} } }, {}, async (page) => {
        assert.match(page.text(), /Nothing has happened since\./);
        await page.click('Answer');
        await choose(page, 'Do not let it go ahead');
        await page.fill('Note', 'Finish the ledger first.');
        await confirm(page, 'Do not allow it');
        assert.deepEqual(sent(page).map(({ path, body }) => [path, body]), [['/legal/approvals/31/refusal', { seen_digest: 'digest-31', note: 'Finish the ledger first.' }]]);
    });
});

test('a decision or a policy of a company that is not selected is not a fault to report', async () => {
    const gone = () => refused(404, { error: 'not_found', message: 'That does not exist.' });
    const answers = { '/legal/guardrails/decisions/8': gone, '/legal/guardrails/policies/8': gone, '/legal/guardrails/policy-form': policyForm() };

    for (const path of ['/legal/guardrails/decisions/8', '/legal/guardrails/policies/8', '/legal/guardrails/policies/8/write']) {
        const text = await read(path, answers);
        assert.match(text, /Not here\nIt may be about a company that is not among the ones you have selected\./, path);
        assert.ok(!text.includes('Something went wrong') && !text.includes('Try again'), path);
    }
});

/* ── One policy, and the way into force ───────────────────────────────────────────────── */

const waits = (over = {}) => policyAnswer({ proposed: proposal({ rationale: 'A longer look.', escalate_after_hours: 24, approval: { ...proposal().approval, needs: { second_person: true, qualification: true } } }), ...over });

test('whoever agrees sees every word that would change, and agrees to those words by name', async () => {
    const answers = { '/legal/guardrails/policies/2': waits(), '/legal/approvals/25': request({ needs_a_stated_qualification: true }), 'POST /legal/approvals/25/approval': { data: {} } };

    await using('/legal/guardrails/policies/2', answers, {}, async (page) => {
        const text = page.text();
        assert.match(text, /Turning a refusal on waits for a qualified second person\./);
        assert.match(text, /If nobody answers\nMore people are asked after 8 hours\nMore people are asked after 24 hours ?Changes/);
        assert.equal(times(text, 'Changes'), 2, 'only what differs is marked');

        await page.click('Agree');
        await confirm(page, 'Agree');
        assert.deepEqual(sent(page), [], 'the qualification is asked for first');

        await page.fill('Your qualification to decide this', 'Certified accountant');
        await confirm(page, 'Agree');
        assert.deepEqual(sent(page).map(({ path, body }) => [path, body]), [['/legal/approvals/25/approval', { seen_digest: 'digest-25', qualification: 'Certified accountant' }]]);
    });
});

test('the business a policy is about is said by its name, and by its code where no record names it', async () => {
    const about = (activity) => ({ ...policyAnswer().data.about, activity, activity_code: '46.30' });
    const named = await read('/legal/guardrails/policies/2', { '/legal/guardrails/policies/2': policyAnswer({ about: about('Wholesale of tea') }) });
    const unnamed = await read('/legal/guardrails/policies/2', { '/legal/guardrails/policies/2': policyAnswer({ about: about(null) }) });

    assert.match(named, /\nActivity\nWholesale of tea/);
    assert.ok(!named.includes('46.30'));
    assert.match(unnamed, /\nActivity\n46\.30/);
});

test('nobody is offered to agree to their own proposal', async () => {
    const text = await read('/legal/guardrails/policies/2', { '/legal/guardrails/policies/2': waits(), '/legal/approvals/25': request({ may_decide: false, is_mine: true }) });

    assert.match(text, /You proposed it, so somebody else has to agree\./);
    assert.ok(text.includes('Withdraw it'));
    assert.ok(!lines(text).includes('Agree') && !text.includes('Do not agree'));
});

test('what was agreed to takes effect only when somebody puts it in force', async () => {
    const agreed = proposal({ approval: { ...proposal().approval, status: 'approved', decided_by: { id: 1, name: 'Test reader' }, decided_at: '2026-12-21T09:00:00Z' } });
    const answers = { '/legal/guardrails/policies/2': policyAnswer({ in_force: null, proposed: agreed, state: 'approved_not_in_force' }), 'POST /legal/guardrails/versions/5/activation': { data: {} } };

    await using('/legal/guardrails/policies/2', answers, {}, async (page) => {
        assert.match(page.text(), /Written ?Dec 8, 2026, 18:00 ?Done ?Example officer\n?Agreed to ?Dec 21, 2026, 12:00 ?Done ?Test reader\n?Not in force yet ?Now/);
        assert.match(page.text(), /Nothing changes until somebody puts them in force\./);
        await page.click('Put it in force');
        await confirm(page, 'Put it in force');
        assert.deepEqual(sent(page).map(({ path }) => path), ['/legal/guardrails/versions/5/activation']);
    });

    const looking = await read('/legal/guardrails/policies/2', { ...answers, '/legal/guardrails/policies/2': policyAnswer({ in_force: null, proposed: agreed, state: 'approved_not_in_force' }, { may_write: false }) }, { permissions: ['legal.view'] });
    assert.ok(!looking.includes('Put it in force') && !looking.includes('Propose a change'));
});

test('going back and ending are proposals too, and an ending says why', async () => {
    const older = version({ id: 2, version_number: 1, state: 'superseded', in_force_from: '2026-12-01T09:00:00Z', in_force_until: '2026-12-08T17:00:00Z' });
    const answers = {
        '/legal/guardrails/policies/2': policyAnswer({ versions: [version(), older] }),
        'POST /legal/guardrails/policies/2/rollback': { data: {} }, 'POST /legal/guardrails/policies/2/ending': { data: {} },
    };

    await using('/legal/guardrails/policies/2', answers, {}, async (page) => {
        assert.equal(page.all('button').filter((one) => one.text() === 'Go back to this').length, 1, 'only an earlier version is a way back');
        await page.click('Go back to this');
        assert.match(page.text(), /says what version 1 said\. Somebody has to agree to it first\./);
        await confirm(page, 'Go back to this');

        await page.click('End this policy');
        await confirm(page, 'End this policy');
        assert.equal(sent(page).length, 1);
        await page.fill('Reason', 'The ledger is complete now.');
        await confirm(page, 'End this policy');

        assert.deepEqual(sent(page).map(({ path, body }) => [path, body]), [
            ['/legal/guardrails/policies/2/rollback', { version_number: 1 }],
            ['/legal/guardrails/policies/2/ending', { reason: 'The ledger is complete now.' }],
        ]);
    });
});

test('a policy is tried on what was really done, over the days the reader chose', async () => {
    await using('/legal/guardrails/policies/2', { '/legal/guardrails/policies/2': policyAnswer(), '/legal/guardrails/versions/3/dry-run': trial() }, {}, async (page) => {
        assert.equal(page.asked.some(({ path }) => path.endsWith('/dry-run')), false, 'nothing is worked out until it is asked for');
        await page.click('Try it');
        assert.equal(page.asked.at(-1).query.get('days'), '90');
        assert.match(page.text(), /Sep 23 – Dec 22, 2026: 12 operations were done\./);
        assert.match(page.text(), /12\nWould wait for a person 2, Would go ahead 10/);
        assert.match(page.text(), /Nothing was decided\./);
    });
});

test('a policy that cannot be run says why, and is not offered to be tried', async () => {
    const why = { en: 'The rule it names is no longer active.', ar: 'القاعدة التي تسمّيها لم تعد سارية.' };
    const text = await read('/legal/guardrails/policies/2', { '/legal/guardrails/policies/2': policyAnswer({ state: 'cannot_run', cannot_run_because: why }) });

    assert.match(text, /This policy is not being applied\nThe rule it names is no longer active\./);
    assert.ok(!text.includes('Try it'));
});

/* ── Writing one ──────────────────────────────────────────────────────────────────────── */

test('nothing may be stopped before its operation is named, nor refused without a rule that allows it', async () => {
    const saved = { '/legal/guardrails/policy-form': policyForm(), 'POST /legal/guardrails/policies': { data: policy({ id: 12 }) }, '/legal/guardrails/policies/12': policyAnswer({ id: 12 }) };

    await using('/legal/guardrails/policies/new/write', saved, {}, async (page) => {
        assert.equal(choice(page, 'Watches').props.disabled, undefined);
        assert.ok(choice(page, 'Asks for a person').props.disabled && choice(page, 'Refuses').props.disabled);
        assert.match(page.text(), /Choose one operation first\./);

        await page.fill('Whose operations', 'legal_entity:1');
        await page.fill('Operation', 'export.produce');
        await choose(page, 'Refuses');
        assert.match(page.text(), /Some rules cannot be chosen\. The rule is not in force\./);
        assert.ok(button(page, 'Propose it').props.disabled, 'a refusal rests on a rule');

        const rules = page.all('select').find(({ props }) => props.id === 'policy-rule').options;
        assert.deepEqual(rules.filter((option) => option.props.disabled).map((option) => option.text()), ['Not reviewed yet (draft.example 2026.01.14)']);

        await page.fill('The rule it rests on', '13');
        await page.fill('Name', 'No files');
        await page.fill('Why it is needed', 'Nothing leaves while the ledger is incomplete.');
        await page.click('Propose it');

        const { body } = sent(page).at(-1);
        assert.deepEqual([body.scope_kind, body.legal_entity_id, body.operation, body.mode, body.legal_rule_version_id], ['legal_entity', 1, 'export.produce', 'enforcement', 13]);
        assert.deepEqual([body.on_outage, body.on_stale_rule, body.on_missing_evidence], ['proceed', 'proceed', 'proceed']);
        assert.equal(page.where().name, 'legal.guardrail-policy');
        assert.equal(page.where().params.policy, '12');
    });
});

test('taking the operation back takes the stopping back with it', async () => {
    await using('/legal/guardrails/policies/new/write', { '/legal/guardrails/policy-form': policyForm() }, {}, async (page) => {
        await page.fill('Operation', 'export.produce');
        await choose(page, 'Asks for a person');
        await page.fill('When the registers cannot be read', 'hold');
        await page.fill('Operation', '');
        assert.equal(choice(page, 'Warns').checked, true);
        await page.fill('Operation', 'export.produce');
        await choose(page, 'Asks for a person');
        const outage = page.all('select').find(({ props }) => props.id === 'policy-on_outage');
        assert.equal(outage.value, 'proceed', 'a choice that stopped being possible does not come back unseen');
    });
});

test('the next words of a policy start from what it says, and what it is about is not up for change', async () => {
    const answers = {
        '/legal/guardrails/policy-form': policyForm(), '/legal/guardrails/policies/2': policyAnswer(),
        'POST /legal/guardrails/dry-run': () => refused(422, { error: 'unprocessable', message: 'Refused.', problems: ['x'], details: [{ key: 'x', en: 'This combination cannot be tried.', ar: 'لا يمكن تجربة هذا الجمع.' }] }),
        'POST /legal/guardrails/policies/2/versions': { data: policy() },
    };

    await using('/legal/guardrails/policies/2/write', answers, { locale: 'ar' }, async (page) => {
        assert.match(page.text(), /تعديل الملفات تنتظر/);
        assert.match(page.text(), /لمن العمليات\nشركة الأولى للتجارة ذ\.م\.م/);
        assert.match(page.text(), /لا تسمّي هذه السياسة قاعدة|هذه السياسة لا تسمّي/);
        assert.equal(choice(page, 'تطلب موافقة شخص').checked, true);
        assert.equal(page.all('textarea').find(({ props }) => props.id === 'policy-rationale').value, 'Somebody should look first.');
        assert.deepEqual(page.driftingFigures(), []);

        await page.click('جرّبها');
        assert.match(page.text(), /لا يمكن تجربة هذا الجمع\./);
        assert.deepEqual([sent(page)[0].body.policy_id, sent(page)[0].body.days, 'scope_kind' in sent(page)[0].body], [2, 90, false]);

        await page.click('تقديم الاقتراح');
        const { path, body } = sent(page).at(-1);
        assert.equal(path, '/legal/guardrails/policies/2/versions');
        assert.deepEqual([body.mode, body.on_outage, body.escalate_after_hours, 'operation' in body, 'severity' in body], ['approval', 'hold', 8, false, false]);
    });
});

test('a reader who may not write policies is not let onto the form', async () => {
    await using('/legal/guardrails/policies/new/write', {}, { permissions: ['legal.view'] }, async (page) => {
        assert.notEqual(page.where().name, 'legal.guardrail-policy-write');
        assert.ok(!page.asked.some(({ path }) => path.endsWith('/policy-form')));
    });
});
