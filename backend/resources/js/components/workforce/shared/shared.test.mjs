/* What the shared parts of the center say of what they are given, and above all of what they are not given. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../../testing/openPage.mjs';
import { routes } from '../../../router.js';
import { STATES } from '../../../lib/workforce/states.js';
import { isMark } from '../../../lib/icons.js';
import { initialsOf } from '../../../lib/workforce/people.js';
import { NOT_THERE_YET, holderOf, workforceOffices } from '../../../testing/workforce.mjs';
import en from '../../../i18n/workforce/parts.en.js';

const { h, shallowRef } = await import('vue');
const part = async (name) => (await import(`./${name}.vue`)).default;
const drawn = shallowRef(() => null);
routes.find(({ path }) => path === '/workforce').children.push({ path: '/workforce/probe-parts', name: 'probe.parts', component: { render: () => h('div', drawn.value()) }, meta: { page: { of: 'center', takes: [] } } });

async function shown(render, locale = 'en') {
    drawn.value = render;

    return openPage('/workforce/probe-parts', { locale, answers: { '/auth/me': holderOf(['probe.parts', 'workforce.settings'], { locale }), '/workforce/center/offices': workforceOffices() }, invented: NOT_THERE_YET });
}
/** One part by itself, as text. */
async function told(name, props, locale) {
    const component = await part(name);
    const page = await shown(() => h(component, props), locale);
    const text = page.text().split('\n').filter((line) => !['Search this office', 'Governance and Control', 'All sections'].includes(line)).join('\n');
    assert.deepEqual(page.driftingFigures(), []);
    page.close();

    return text;
}

const nura = { id: 'd12', being: 'ai', name: 'Nura Salem', name_ar: 'نورة السالم', title: 'Financial analyst', title_ar: 'محللة مالية', department: 'Finance', department_ar: 'المالية', state: 'working', to: '/workforce/nowhere/12' };
const sami = { id: 'u7', being: 'human', name: 'Sami Hadi', title: 'Reviewer', state: 'available' };

test('every state has a mark that is declared and a word of its own', () => {
    for (const [of, states] of Object.entries(STATES)) {
        assert.deepEqual(Object.keys(states).sort(), Object.keys(en.states[of]).sort(), of);
        for (const [, icon] of Object.values(states)) assert.ok(isMark(icon), `${icon} is not declared`);
        const words = Object.values(en.states[of]);
        assert.equal(new Set(words).size, words.length, `two states of ${of} are called the same`);
    }
});

test('the states of an order and of somebody in the office are those of the design, and no other', () => {
    assert.deepEqual(Object.keys(STATES.figure), ['working', 'meeting', 'reviewing', 'waiting_answer', 'waiting_approval', 'queued', 'available', 'paused', 'stopping', 'blocked', 'failed', 'done', 'off', 'unknown']);
    assert.deepEqual(Object.keys(STATES.order).sort(), ['blocked', 'cancelled', 'closed', 'completed', 'draft', 'failed', 'in_review', 'needs_answer', 'needs_approval', 'paused', 'planned', 'queued', 'reopened', 'requested', 'retry_scheduled', 'running', 'stopping', 'unknown', 'waiting']);
});

test('a state this client does not know is said to be not known, and never as another', async () => {
    assert.equal(await told('StateMark', { state: 'dreaming' }), 'Not known');
    assert.equal(await told('StateMark', { state: 'toString', of: 'order' }), 'Not known');
    assert.equal(await told('StateMark', { state: 'waiting_answer', why: { text: 'It asked which year.', text_ar: 'سأل عن السنة.' } }), 'Waits for an answer It asked which year.');
});

test('whether somebody is an AI employee or a colleague stands in words beside the name', async () => {
    assert.match(await told('WhoLine', { who: nura }), /Nura Salem\s*AI employee\s*Financial analyst\s*Finance/);
    assert.match(await told('WhoLine', { who: sami }), /Sami Hadi\s*Colleague\s*Reviewer/);
    assert.match(await told('WhoLine', { who: nura }, 'ar'), /نورة السالم\s*موظف ذكاء اصطناعي/);
    assert.equal(await told('WhoLine', { who: null }), 'Nobody is named');
});

test('initials come of the first word and the last, in either language', () => {
    assert.deepEqual(['Nura bint Salem', 'Dune', '  ', null].map(initialsOf), ['NS', 'D', '', '']);
    assert.equal(initialsOf('نورة السالم'), 'ن\u200cس', 'without the article, and not joined into a word');
});

test('steps are told as counted, and never as a share nobody counted', async () => {
    assert.equal(await told('StepsDone', { done: 3, known: 7 }), '3 of 7 steps');
    assert.equal(await told('StepsDone', { done: 3, known: null }), '3 steps done, how many follow is not known');
    assert.equal(await told('StepsDone', {}), 'Steps not known yet');
    assert.equal(await told('StepsDone', { done: 0, known: 0 }), 'Steps not known yet');
});

test('a limit tells what is not known from nought, and no limit from one that is used up', async () => {
    assert.match(await told('LimitLine', { label: 'Pages', used: 0, limit: 20 }), /^Pages\n0\s*of\s*20$/);
    assert.match(await told('LimitLine', { label: 'Pages', used: null, limit: 20 }), /Not known/);
    assert.match(await told('LimitLine', { label: 'Pages', used: 5, limit: null }), /No limit set/);
    assert.match(await told('LimitLine', { label: 'Today', used: '1.500', limit: '1.500', currency: 'KWD' }), /Used up[\s\S]*1\.500[\s\S]*of[\s\S]*1\.500/);
});

test('since when, heard when and as of when are told where they are known', async () => {
    assert.equal(await told('SinceWhen', {}), 'When is not known');
    assert.match(await told('SinceWhen', { since: '2026-12-22T07:00:00Z', heard: '2026-12-22T08:30:00Z', stale: true }), /Since Dec 22, 2026, 10:00 Last heard of Dec 22, 2026, 11:30 Older than it should be/);
});

test('work in a line says who has it, where it stands and that it is late', async () => {
    const text = await told('OrderRow', { order: { id: 4, title: 'Cash plan for March', who: nura, stage: 'needs_answer', steps_done: 1, steps_known: 4, due: '2026-12-20', is_overdue: true, priority: 'urgent' } });
    for (const words of [/Cash plan for March/, /Needs an answer/, /Urgent/, /Overdue since Dec 20, 2026/, /Nura Salem/, /1 of 4 steps/]) assert.match(text, words);
});

test('a table is called by the heading it stands under', async () => {
    const [region, table] = [(await import('../WorkforceRegion.vue')).default, (await import('../../DataTable.vue')).default];
    const page = await shown(() => h(region, { title: 'Who waits' }, () => h(table, { columns: [{ key: 'name', label: 'Name' }], rows: [{ id: 1, name: 'Nura' }] })));
    const by = page.all('table')[0].props['aria-labelledby'];
    assert.equal(page.all('h2').find((one) => one.props.id === by)?.text().trim(), 'Who waits');
    page.close();
});

test('the steps of work that has not begun and was not counted are not told', async () => {
    const order = { id: 4, title: 'Cash plan', who: nura, stage: 'in_review', steps_done: null, steps_known: null };
    assert.doesNotMatch(await told('OrderRow', { order }), /[Ss]teps/);
    assert.match(await told('OrderRow', { order: { ...order, stage: 'running' } }), /Steps not known yet/);
});

test('a day that is over says so in words, and no day says what was given for it', async () => {
    assert.equal(await told('DueDay', { on: '2026-12-20', alone: true }), 'Dec 20, 2026');
    assert.equal(await told('DueDay', { on: '2026-12-20', late: true, alone: true }), 'Overdue since Dec 20, 2026');
    assert.equal(await told('DueDay', { on: null, none: 'No day' }), 'No day');
});

test('a result that nobody reviewed and whose coverage is not known says both', async () => {
    const text = await told('ResultCard', { result: { title: 'Cash plan', by: nura, made_at: '2026-12-21T08:00:00Z', version: 2, coverage: null, unknown: [{ key: 'x', text: 'The rent of March is not on record.', text_ar: 'إيجار مارس غير مسجل.' }], review: null, evidence: { rows: [], withheld: false } } });
    for (const words of [/Cash plan/, /Version 2/, /Not reviewed yet/, /rent of March is not on record/]) assert.match(text, words);
    assert.doesNotMatch(text, /Passed|100/);
});

test('a request is decided by whoever may, and read by everybody else', async () => {
    const approval = { id: 9, title: 'A new version of Nura Salem', status: 'pending', by: sami, on_behalf_of: 'Sami Hadi', risk: 'sensitive', asked_at: '2026-12-21T08:00:00Z', may_decide: true };
    const row = await part('ApprovalRow');
    // A request that waits is the usual case in a list of requests: what is said is how much hangs on it and what to do.
    assert.match(await told('ApprovalRow', { approval }), /Sensitive[\s\S]*Decide/);
    assert.match(await told('ApprovalRow', { approval: { ...approval, status: 'rejected' } }), /Turned down/);
    // To say nothing means that it waits, so every other state has its word.
    const { pending, ...others } = en.states.approval;
    assert.ok(pending && Object.keys(others).length > 1);
    for (const [status, word] of Object.entries(others)) assert.ok((await told('ApprovalRow', { approval: { ...approval, status } })).includes(word), `${status} is told as if it waited`);
    const dated = { ...approval, expires_at: '2026-12-28T08:00:00Z' };
    assert.match(await told('ApprovalRow', { approval: dated }), /Can be decided until Dec 28, 2026/);
    assert.doesNotMatch(await told('ApprovalRow', { approval: { ...dated, status: 'approved' } }), /Can be decided/, 'what was decided waits for nobody');
    const waiting = await told('ApprovalRow', { approval: { ...approval, may_decide: false } });
    for (const word of Object.values(others)) assert.ok(!waiting.includes(word), `one that waits is told as "${word}"`);
    assert.doesNotMatch(await told('ApprovalRow', { approval: { ...approval, may_decide: false } }), /Decide\b/);
    assert.doesNotMatch(await told('ApprovalRow', { approval: { ...approval, status: 'rejected' } }), /Decide\b/);
    assert.match(await told('ApprovalRow', { approval: { ...approval, may_decide: false, kind: 'Set or raise a budget', why_not: 'You prepared this yourself.' } }), /Set or raise a budget[\s\S]*You prepared this yourself\./);
    const elsewhere = { ...approval, may_decide: false, to: '/workforce/settings' };
    const page = await shown(() => h(row, { approval: elsewhere }));
    assert.ok(page.all('a').some((one) => one.text().startsWith('Open its page') && one.props.href.startsWith('/workforce/settings')));
    page.close();
});

test('every type of event has its words, and one from a later release is not hidden', async () => {
    const types = ['order.given', 'order.stage', 'run.began', 'run.step', 'run.ended', 'deliverable.made', 'check.failed', 'review.asked', 'review.given', 'approval.asked', 'approval.given', 'project.stage', 'meeting.opened', 'meeting.joined', 'meeting.ended', 'message.sent', 'deployment.stage', 'hold.placed', 'hold.lifted', 'schedule.missed', 'layout.changed', 'person.standing'];
    assert.deepEqual(types.filter((type) => !en.events[type.replace('.', '_')]), []);
    const at = '2026-12-22T07:00:00Z';
    const text = await told('EventLine', { events: [
        { seq: 3, type: 'order.stage', at, who: nura, about: { title: 'Cash plan' }, facts: { from: 'running', to: 'in_review', why: null } },
        { seq: 2, type: 'run.step', at, who: nura, about: null, facts: { step: 2, state: 'done', steps_done: 2, steps_known: 5 } },
        { seq: 1, type: 'device.joined', at, who: null, about: null, facts: {} },
    ] });
    for (const words of [/Nura Salem\s*Work moved on\s*In review/, /A step was done, step 2 of 5/, /Something was recorded/]) assert.match(text, words);
});

test('another place is told by what of it changed, and by nothing that stayed', async () => {
    const at = '2026-12-22T07:00:00Z';
    const says = async (facts, more = {}) => (await told('EventLine', { events: [{ seq: 1, type: 'deployment.placed', at, who: sami, about: null, facts, ...more }] })).replace(/[\u2060\u2066-\u2069]/g, '');
    const [finance, tax] = [{ id: 1, name: 'Finance', name_ar: 'المالية' }, { id: 2, name: 'Tax', name_ar: 'الضرائب' }];

    assert.match(await says({ responsible_changed: true, manager_changed: false, days_changed: true }), /changed, another person answers for it, other days of work\s*$/);
    assert.match(await says({ manager_changed: true, reviewer_changed: true, why: 'person_left' }), /another manager, another reviewer, because a colleague left the office/);
    assert.match(await says({ leads: true }, { department: finance }), /changed, leads Finance from now on\s*$/);
    assert.match(await says({ leads: false }, { department: finance }), /changed, no longer leads Finance\s*$/);
    assert.match(await says({ leads: false }, { department: tax, department_from: finance }), /from Finance, to Tax, no longer leads Finance/);
});

test('whoever cannot be chosen stays in the list with the reason', async () => {
    let chosen = null;
    const ChooseWho = await part('ChooseWho');
    const people = [nura, { ...nura, id: 'd13', name: 'Omar Said', state: 'active' }, { ...sami, held: { text: 'He asked for this work himself.', text_ar: 'طلب هذا العمل بنفسه.' } }];
    const page = await shown(() => h(ChooseWho, { legend: 'Who does it', people, modelValue: null, 'onUpdate:modelValue': (id) => { chosen = id; } }));
    const boxes = page.all('input').filter((piece) => piece.props.type === 'radio');
    assert.deepEqual(boxes.map((box) => Boolean(box.props.disabled)), [false, false, true]);
    assert.match(page.text(), /Omar Said.*Active/s);
    assert.doesNotMatch(page.text(), /Not known/);
    assert.match(page.text(), /He asked for this work himself/);
    await page.fire(boxes[0], 'change');
    assert.equal(chosen, 'd12');
    await page.click('Colleagues');
    assert.doesNotMatch(page.text(), /Nura Salem/);
    page.close();
});

test('stopping asks once more, wants a reason, and says nothing is stopped before the server has', async () => {
    const [StopDialog, sent, done] = [await part('StopDialog'), [], []];
    let refuses = true;
    const page = await shown(() => h(StopDialog, { kind: 'office', name: 'Northern Group', send: async (reason) => { sent.push(reason); if (refuses) throw Object.assign(new Error('no'), { status: 403, payload: {} }); return { data: 1 }; }, onDone: () => done.push(true), onClose() {} }));
    assert.match(page.text(), /Stop the office Northern Group\?/);
    await page.click('Stop');
    assert.deepEqual(sent, [], 'without a reason nothing is sent');
    await page.fill('Reason', 'Figures look wrong');
    await page.click('Stop');
    assert.deepEqual([sent, done], [['Figures look wrong'], []]);
    refuses = false;
    await page.click('Stop');
    assert.deepEqual(done, [true]);
    page.close();
});

test('a record that waits for its reader opens on the signal, and any other on a tile', async () => {
    const tile = await part('LeadTile');
    for (const asks of [true, false]) {
        const page = await shown(() => h(tile, { who: nura, over: 'Finance', asks }, { state: () => 'Waits for a decision', acts: () => h('button', 'Decide'), default: () => 'It is yours to decide.' }));
        assert.match(page.text(), /Finance[\s\S]*Waits for a decision[\s\S]*It is yours to decide\.[\s\S]*Decide/);
        assert.equal(page.all('section').some((one) => /\bon-signal\b/.test(String(one.props.class))), asks);
        page.close();
    }
});

test('how good the work was is told against its goal where a share is known, as so many of so many where it is not, and not at all where nothing was counted', async () => {
    const measure = { key: 'accepted_first_time', name: 'Accepted the first time', name_ar: 'قُبل من المرة الأولى', more_is_better: true, numerator: 7, denominator: 8, share: 87.5, target: 90 };
    const good = await part('HowGood');
    const page = await shown(() => h(good, { measures: [measure] }));
    assert.match(page.text(), /Accepted the first time, 87\.5%, Goal 90(\.0)?%/);
    assert.equal(page.all('path').some((one) => /gauge__goal/.test(String(one.props.class))), true, 'the goal is not marked');
    page.close();
    const few = await told('HowGood', { measures: [{ ...measure, numerator: 2, denominator: 3, share: null }] });
    assert.match(few, /2[\s\S]*3/);
    assert.doesNotMatch(few, /%/);
    assert.doesNotMatch(await told('HowGood', { measures: [{ ...measure, numerator: null, denominator: 0, share: null }] }), /Accepted/);
    // In a row, more than there is room for as dots are a line, and none of it stands for ten.
    const many = await told('HowGood', { measures: [{ ...measure, numerator: 22, denominator: 25, share: null }], short: true });
    assert.match(many, /22[\s\S]*25/);
    assert.doesNotMatch(many, /stands for/);
});

test('an act that is a way to another page is a link, and is not offered to whoever cannot open it', async () => {
    const way = await part('WayTo');
    const page = await shown(() => [h(way, { to: '/workforce/settings' }, () => 'Open the settings'), h(way, { to: '/workforce/tower' }, () => 'Open the tower')]);
    assert.ok(page.all('a').some((one) => one.text().trim() === 'Open the settings'));
    assert.doesNotMatch(page.text(), /Open the tower/);
    page.close();
});
