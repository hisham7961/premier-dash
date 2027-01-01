/* What a company hangs on, its plans and its procedures, as a person sees and changes them. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../../testing/openPage.mjs';
import { enterpriseCenter } from '../../../testing/enterprise.mjs';
import { plain } from '../../../testing/enterpriseViews.mjs';

const said = (text) => ({ key: 'enterprise_keep.x', text, text_ar: `ع ${text}` });
const at = '/enterprise/companies/7';
const thing = (id, name, over = {}) => ({ id, lock_version: 1, kind: 'service', kind_title: said('Service'), name: said(name), is_usual_work: false, state: 'stands', told_by: 'person', weight: null, weight_title: null, share: null, share_of: null, share_of_title: null, share_to: null, bears_minutes: null, bears_said_by: null, note: null, risk: null, has_risk: false, plan: null, is_single: false, weak: [], hangs: [], ...over });
const told = (things, ties = [], meta = {}) => ({ data: { things, ties }, meta: { may_keep: true, may_open_a_risk: true, ...meta } });
const version = (id, standing, over = {}) => ({ id, version: id, lock_version: 3, standing, standing_title: said(standing), says: 'Take orders by phone.', steps: [{ text: 'Call the carrier', who: 'Store lead', within_minutes: 30 }], papers: [], because: 'The first one', back_within_minutes: 240, loses_at_most_minutes: null, from: standing === 'draft' ? null : '2026-05-01', to: null, review_on: standing === 'draft' ? null : '2026-11-01', written_by: 'First Person', decided_by: null, approval: null, ...over });
const plan = (over = {}) => ({ id: 5, name: 'Without the gateway', for: said('Payment gateway'), owner: 'First Person', owner_id: 1, is_over: false, version: 1, has_draft: false, waits: false, back_within_minutes: 240, loses_at_most_minutes: null, review_on: '2026-11-01', is_due: false, last_tried: null, last_outcome: null, is_tried: false, state: 'never_tried', state_title: said('Never tried'), today: '2026-05-15', essential_id: 3, versions: [version(1, 'in_force')], exercises: [], may_keep: true, ...over });
const says = (id, standing, over = {}) => ({ id, version: id, lock_version: 2, standing, standing_title: said(standing), title: 'Take back an order', summary: 'How a return is taken.', text: 'Look at the parcel.', paper: null, paper_has_words: null, steps: [], because: 'The first one', from: '2026-01-01', to: null, review_on: '2026-11-01', is_due: false, written_by: 'First Person', drafted_with: 'person', drafted_by_name: null, decided_by: 'Second Person', forgotten_on: null, approval: null, ...over });
const procedure = (over = {}) => ({ data: { id: 9, number: 4, kind: 'procedure', kind_title: said('Procedure'), area: null, area_title: null, process: 'return', needs: [], owner_id: 1, owner: 'First Person', keeps_months: null, today: '2026-05-15', on_day: '2026-05-15', title: 'Take back an order', holds: 2, versions: [says(2, 'in_force'), says(1, 'replaced', { to: '2025-12-31', from: '2025-01-01', text: 'The old way.' })], followed: { from: '2026-02-15', to: '2026-05-15', is_known: false, why: said('No source tells of cases of this process.') }, may_keep: true, ...over } });
const open = (path, answers) => openPage(`/enterprise/excellence/${path}${path.includes('?') ? '&' : '?'}entity=7`, { answers: { '/enterprise/center': enterpriseCenter(), ...answers } });
const read = (page) => plain(page.text());

test('what was found is asked about, and what stands says what hangs on it and that nothing could take over', async () => {
    const sent = [];
    const page = await open('hangs-on', {
        [`${at}/continuity/things`]: told([thing(1, 'Wallet', { state: 'proposed', told_by: 'center' }), thing(3, 'Payment gateway', { weight: 'critical', weight_title: said('Critical'), share: { state: 'ok', value: '80', unit: 'percent' }, share_of: 'payments', share_of_title: said('of payments taken'), hangs: [{ id: 4, name: said('Being paid') }], weak: [{ kind: 'single', says: said('Nothing is named that could take over.') }] })]),
        [`POST ${at}/continuity/decide`]: ({ body }) => { sent.push(body); return told([]); },
    });
    for (const words of ['Found, and not confirmed', 'Wallet', 'Payment gateway', '80', 'of payments taken', 'What hangs on it: Being paid', 'Nothing is named that could take over.', 'Write a plan']) assert.ok(read(page).includes(words), words);
    await page.click('Confirm: Wallet');
    page.close();
    assert.deepEqual(sent, [{ is_yes: true, things: [{ id: 1, lock_version: 1 }], ties: [] }]);
});

test('whoever only reads is offered nothing to press', async () => {
    const page = await open('hangs-on', { [`${at}/continuity/things`]: told([thing(3, 'Payment gateway')], [], { may_keep: false, may_open_a_risk: false }) });
    for (const words of ['Add something', 'Look again', 'Connect', 'Open a risk', 'Write a plan']) assert.ok(!read(page).includes(words), words);
    page.close();
});

test('what could take over is said with how ready it is, and a thing is connected with nothing left open', async () => {
    const sent = [];
    const page = await open('hangs-on', { [`${at}/continuity/things`]: told([thing(3, 'Payment gateway'), thing(4, 'Wallet')], [{ id: 8, lock_version: 1, thing: 3, on: 4, how: 'instead', state: 'stands', readiness: 'named', readiness_title: said('Only named'), because: null }]), [`POST ${at}/continuity/ties`]: ({ body }) => { sent.push(body); return { data: { id: 9 } }; } });
    assert.ok(read(page).includes('Could take over: Wallet (Only named)'));
    await page.click('More: Payment gateway');
    await page.click('Connect');
    await page.fill('The other', '4');
    await page.click('Connect them');
    page.close();
    assert.deepEqual(sent, [{ how: 'needs', on: '4', thing: 3 }]);
});

test('a plan nobody tried says so, tells what is not agreed, and starts nothing', async () => {
    const page = await open('plans/5', { [`${at}/continuity/plans/5`]: { data: plan() } });
    for (const words of ['Nobody has tried this plan.', '4 hours', 'not agreed', 'Call the carrier', 'within 30 minutes', 'Nothing of it is started from here.', 'Never tried']) assert.ok(read(page).includes(words), words);
    page.close();
});

test('a time that is no whole number of hours says both', async () => {
    const page = await open('plans/5', { [`${at}/continuity/plans/5`]: { data: plan({ back_within_minutes: 190, versions: [version(1, 'in_force', { back_within_minutes: 190, loses_at_most_minutes: 1500 })] }) } });
    for (const words of ['3 hours, 10 minutes', '1 day, 1 hour']) assert.ok(read(page).includes(words), words);
    assert.ok(!read(page).includes('190 minutes'));
    page.close();
});

test('a trial is written down with what was found, and one at a table is not asked how long it took', async () => {
    const sent = [];
    const page = await open('plans/5', { [`${at}/continuity/plans/5`]: { data: plan() }, [`${at}/continuity/choices`]: { data: { people: [{ id: 1, name: 'First Person' }], papers: [] } }, [`POST ${at}/continuity/plans/5/exercises`]: ({ body }) => { sent.push(body); return { data: plan() }; } });
    await page.click('Write down a trial');
    await page.fill('How it was tried', 'tabletop');
    assert.ok(!read(page).includes('It took (minutes)'));
    await page.fill('What was played through', 'Gone at noon');
    await page.fill('What was found', 'Nobody had the number');
    await page.fill('How the plan did', 'partly');
    await page.click('Write down a trial', 1);
    page.close();
    assert.deepEqual(sent, [{ kind: 'tabletop', on_day: '2026-05-15', played: 'Gone at noon', found: 'Nobody had the number', outcome: 'partly' }]);
});

test('a draft is asked for approval with its first day and the day to look at it again', async () => {
    const sent = [];
    const page = await open('plans/5', { [`${at}/continuity/plans/5`]: { data: plan({ versions: [version(2, 'draft'), version(1, 'in_force')], has_draft: true }) }, [`POST ${at}/continuity/plans/5/approval`]: ({ body }) => { sent.push(body); return { data: plan() }; } });
    assert.ok(read(page).includes('A draft rules nothing.'));
    await page.click('Ask for approval');
    await page.fill('Look at it again on', '2026-11-20');
    await page.click('Ask for approval', 1);
    page.close();
    assert.deepEqual(sent, [{ from: '2026-05-15', review_on: '2026-11-20', lock_version: 3 }]);
});

test('without a thing to plan for, the way to say one is shown', async () => {
    const page = await open('plans', { [`${at}/continuity/plans`]: { data: [], meta: { may_keep: true } }, [`${at}/continuity/things`]: told([]) });
    assert.ok(read(page).includes('Say first what that is.'));
    page.close();
});

test('a procedure shows what holds, and for a day of last year what held then, named as such', async () => {
    const asked = [];
    const page = await open('procedures/9', { [`${at}/procedures/9`]: ({ query }) => { const on = query.get('on_day'); asked.push(on); return procedure(on ? { on_day: on, holds: 1 } : {}); } });
    for (const words of ['In force: version 2', 'Look at the parcel.', 'No source tells of cases of this process.']) assert.ok(read(page).includes(words), words);
    await page.fill('As it was on', '2025-06-01');
    assert.ok(read(page).includes('version 1'));
    assert.ok(read(page).includes('The old way.'));
    assert.ok(read(page).includes('It may not be what holds today.'));
    page.close();
    assert.equal(asked.at(-1), '2025-06-01');
});

test('how it was followed names the step that was left out and the case', async () => {
    const followed = { from: '2026-02-15', to: '2026-05-15', is_known: true, cases: 3, is_all: true, before: 1, counts: [{ key: 'as_written', title: said('As written'), count: 2 }, { key: 'skipped', title: said('A step was left out'), count: 1 }], steps: [{ activity: 'inspect', how: 'skipped', title: said('A step was left out'), count: 1 }], otherwise: [{ key: 'R-77', began: '2026-04-02', version: 2, how: 'skipped', title: said('A step was left out'), steps: ['inspect'], link: null }], not_measured: ['Thank the customer'] };
    const page = await open('procedures/9', { [`${at}/procedures/9`]: procedure({ followed }) });
    for (const words of ['As written', 'inspect', 'Began before any version held: 1', 'not measured: Thank the customer', 'Write a better version', 'R-77']) assert.ok(read(page).includes(words), words);
    page.close();
});

test('a procedure is written as a draft, with its steps, and nothing that was typed is lost on the way', async () => {
    const sent = [];
    const page = await open('procedures/new', { [`${at}/procedures/choices`]: { data: { people: [{ id: 1, name: 'First Person' }], papers: [], processes: [{ key: 'return', steps: ['inspect'] }], rights: [] } }, [`POST ${at}/procedures`]: ({ body }) => { sent.push(body); return { data: procedure().data }; }, [`${at}/procedures/9`]: procedure() });
    await page.fill('Title', 'Take back an order');
    await page.fill('Text', 'Send the file to the address below.');
    await page.fill('Why this version is written', 'The first one');
    await page.fill('Who answers for it', '1');
    await page.fire(page.all('form')[0], 'submit');
    page.close();
    assert.deepEqual(sent, [{ kind: 'procedure', title: 'Take back an order', text: 'Send the file to the address below.', because: 'The first one', owner_id: '1', needs: [], steps: [] }]);
});

test('a day that is over is left again by one press, and what held then is an outline of its own', async () => {
    const asked = [];
    const page = await open('procedures/9', { [`${at}/procedures/9`]: ({ query }) => { const on = query.get('on_day'); asked.push(on); return procedure(on ? { on_day: on, holds: 1 } : {}); } });
    await page.click('Version 1');
    assert.equal(asked.at(-1), '2025-01-01');
    assert.ok(read(page).includes('In force on Jan 1, 2025: version 1'));
    await page.click('Back to today');
    page.close();
    assert.equal(asked.at(-1), null);
});

test('the steps are said once, each with how often it was left out, and one no source tells of says so', async () => {
    const steps = [{ text: 'Look at the parcel.', is_must: true, activity: 'inspect' }, { text: 'Thank the customer.', is_must: false, activity: null }];
    const followed = { from: '2026-02-15', to: '2026-05-15', is_known: true, cases: 4, is_all: true, before: 0, counts: [{ key: 'as_written', title: said('As written'), count: 3 }, { key: 'skipped', title: said('A step was left out'), count: 1 }], steps: [{ activity: 'inspect', how: 'skipped', title: said('A step was left out'), count: 1 }], otherwise: [], not_measured: ['Thank the customer.'] };
    const page = await open('procedures/9', { [`${at}/procedures/9`]: procedure({ followed, versions: [says(2, 'in_force', { steps, summary: 'Look at the parcel.', text: '1. Look at the parcel.\n2. Thank the customer.' })] }) });
    const words = read(page);
    for (const one of ['A step was left out: 1', 'May be left out', 'No source tells of it', 'of 4 cases']) assert.ok(words.includes(one), one);
    assert.equal(words.split('Look at the parcel.').length, 2);
    page.close();
});

test('a draft shows what it would change of the version in force, and whoever only reads is offered no step', async () => {
    const steps = [{ text: 'Look at the parcel.', is_must: true, activity: null }];
    const versions = [says(3, 'draft', { from: null, review_on: null, decided_by: null, steps: [{ text: 'Weigh it.', is_must: true, activity: null }] }), says(2, 'in_force', { steps })];
    const page = await open('procedures/9', { [`${at}/procedures/9`]: procedure({ versions, may_keep: false }) });
    for (const one of ['What it would change', 'Weigh it.', 'New', 'Left out', 'A draft rules nothing.']) assert.ok(read(page).includes(one), one);
    for (const one of ['Ask for approval', 'Change the draft', 'More']) assert.ok(!page.all('main button, main a').some((its) => its.textContent.trim() === one), one);
    page.close();
});

test('its words stand here or in a paper, and only the one that is chosen is sent', async () => {
    const sent = [];
    const page = await open('procedures/9/writing', { [`${at}/procedures/choices`]: { data: { people: [], papers: [{ id: 5, title: 'Terms for carriers' }], processes: [], rights: [] } }, [`${at}/procedures/9`]: procedure(), [`POST ${at}/procedures/9/versions`]: ({ body }) => { sent.push(body); return { data: procedure().data }; } });
    assert.ok(read(page).includes('Nothing differs from the version in force yet.'));
    await page.fill('Where its words stand', 'paper');
    await page.fill('Paper', '5');
    await page.fill('Why this version is written', 'The paper says it');
    assert.ok(read(page).includes('Terms for carriers'));
    await page.fire(page.all('form')[0], 'submit');
    page.close();
    assert.equal(sent.length, 1);
    assert.equal(String(sent[0].legal_document_id), '5');
    assert.equal(sent[0].text ?? null, null);
    assert.ok(!('says_in' in sent[0]));
});

test('a plan whose day has come and that nobody tried says both while another version of it waits', async () => {
    const page = await open('plans/5', { [`${at}/continuity/plans/5`]: { data: plan({ is_due: true, waits: true, versions: [version(2, 'waiting'), version(1, 'in_force')] }) } });
    for (const words of ['Version 2 waits for approval.', 'The day to look at this plan again has come.', 'Nobody has tried this plan. Whether it works is not known.']) assert.ok(read(page).includes(words), words);
    page.close();
});

test('each plan says how soon work goes on, past those that are drawn too, and that nobody tried it where its state says another thing', async () => {
    const many = [1, 2, 3, 4, 5, 6, 7, 8].map((id) => plan({ id, name: `Plan ${id}`, back_within_minutes: id * 60 }));
    const page = await open('plans', { [`${at}/continuity/plans`]: { data: [...many, plan({ id: 9, name: 'Plan 9', is_over: true, state: 'over', state_title: said('Ended'), back_within_minutes: 600 })], meta: { may_keep: true } }, [`${at}/continuity/things`]: told([]) });
    assert.match(read(page), /Back within: 8 hours/);
    assert.doesNotMatch(read(page), /Back within: 7 hours/);
    assert.match(read(page), /Back within: 10 hours/);
    page.close();
    const due = await open('plans', { [`${at}/continuity/plans`]: { data: [plan({ state: 'due', state_title: said('To be looked at'), is_due: true })], meta: { may_keep: true } }, [`${at}/continuity/things`]: told([]) });
    assert.match(read(due), /Nobody has tried it yet\./);
    due.close();
});

test('that nothing is there to plan for is not said where the things did not answer', async () => {
    const page = await open('plans', { [`${at}/continuity/plans`]: { data: [], meta: { may_keep: true } }, [`${at}/continuity/things`]: () => { throw new Error('this does not answer'); } });
    assert.match(read(page), /No plan is written yet\./);
    assert.doesNotMatch(read(page), /Say first what that is/);
    assert.match(read(page), /Try again|Retry/i);
    page.close();
});

test('a procedure whose day has come says so while its next version waits, and a draft is there to be read where nothing that holds may be', async () => {
    const page = await open('procedures/9', { [`${at}/procedures/9`]: procedure({ versions: [says(3, 'waiting', { from: null }), says(2, 'in_force', { is_due: true })] }) });
    for (const words of ['Version 3 waits for approval.', 'The day to look at this again has come.']) assert.ok(read(page).includes(words), words);
    page.close();
    const closed = await open('procedures/9', { [`${at}/procedures/9`]: procedure({ holds: null, is_withheld: true, versions: [says(3, 'draft', { from: null, title: 'Take back two orders', text: 'Look at both parcels.' })] }) });
    await closed.click('Other versions');
    assert.match(read(closed), /Take back two orders/);
    closed.close();
});
