/* What a company says of its projects and their costs: what holds, what waits, how one is proposed, ended and seen at work, and who may. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../../testing/openPage.mjs';
import { enterpriseCenter } from '../../../testing/enterprise.mjs';
import { plain } from '../../../testing/enterpriseViews.mjs';
import { shownBy } from '../../../lib/enterprise/technology.js';

const said = (text) => ({ key: 'x', text, text_ar: `ع ${text}` });
const word = (value, title) => ({ value, title: said(title) });
const by = { proposed_by: 'First Person', proposed_at: '2026-12-01T08:00:00Z', decided_by: 'Second Person', decided_at: '2026-12-02T08:00:00Z', approval_id: null };
const waiting = { state: word('proposed', 'Waits for a second person'), decided_by: null, decided_at: null, approval_id: 5 };
const half = { state: 'ok', value: '50', meta: { unit: 'percent' } };
const plans = '/enterprise/companies/7/project-plans';
const costs = '/enterprise/companies/7/cost-rules';
const plan = (id, over = {}) => ({ id, project: { id: 4, name: 'Lantern' }, name: 'Second generation', why: 'What was agreed', version: 1, state: word('holds', 'Holds'), ...by, progress: half, ...over });
const steps = (shown) => ['committed', 'merged', 'tested', 'released', 'seen'].map((key, at) => ({ key, title: said(key), is_shown: shown[at], is_inferred: key === 'committed' }));
const items = [
    { id: 1, code: 'A-1', title: 'The first part', weight: 2, needs: word('merged', 'merged'), shown_by: ['change:12'], is_done: true, steps: steps([true, true, null, false, false]), seen: null },
    { id: 2, code: 'A-2', title: 'The second part', weight: 1, needs: word('seen', 'seen'), shown_by: [], is_done: null, steps: steps([null, null, null, null, null]), seen: { by: 'Third Person', at: '2026-12-03T08:00:00Z', how: 'Opened it with a customer' } },
];
const projects = [{ value: 4, title: 'Lantern' }, { value: 9, title: 'Compass' }];
const planMeta = { may_propose: true, projects, needs: [word('merged', 'Merged'), word('released', 'Released')] };
const rule = (id, over = {}) => ({ id, kind: word('label', 'Whose a cost is'), about: said('Costs labelled team = light'), project: { id: 4, name: 'Lantern' }, state: word('holds', 'Holds'), version: 1, grows: word('variable', 'Grows with use'), divided_by: null, measure: null, shares: null, from_day: '2026-12-01', until_day: null, why: 'So the team keeps them', ...by, ...over });
const costMeta = { may_propose: true, projects, labels: [{ value: 'team\nlight', title: 'team = light' }], services: [{ value: 'Invented hosting', title: 'Invented hosting' }], categories: [word('network', 'Network')], measures: [{ value: 'calls', title: 'calls' }], grows: [word('fixed', 'Comes anyway')], divided_by: [word('use', 'What each uses'), word('named', 'Shares written down')] };
const open = (address, answers, rest = {}) => openPage(`/enterprise/technology/${address}${address.includes('?') ? '&' : '?'}entity=7`, { answers: { '/enterprise/center': enterpriseCenter(), ...answers }, ...rest });
const read = (page) => plain(page.text());
const says = (page, ...words) => { for (const one of words) assert.ok(read(page).includes(one), `${one} in ${read(page).slice(-900)}`); };

test('what shows an item is told by its kind and its number', () => {
    assert.deepEqual(['change 12', 'Release  v2.0', 'run:8', 'feature monthly reports', 'somebody said so', 'change'].map(shownBy), ['change:12', 'release:v2.0', 'run:8', 'feature:monthly reports', null, null]);
});

test('plans that wait, hold and held stand apart, and one that holds says how far it is', async () => {
    const page = await open('plans', { [plans]: { data: [plan(1, { ...waiting, progress: null }), plan(2), plan(3, { state: word('replaced', 'Replaced by a later one'), progress: null, version: 2 })], meta: planMeta } });
    says(page, 'How far each project is', 'Waits for a second person', 'Lantern', 'Second generation', '50%', 'Second Person', 'No longer in force', 'Replaced by a later one', 'Lantern, version 2', 'Open the software work');
    page.close();
});

test('a plan is written item by item, each with what shows it, and goes to a second person', async () => {
    const sent = [];
    const page = await open('plans', { [plans]: { data: [], meta: planMeta }, [`POST ${plans}`]: ({ body }) => { sent.push(body); return { data: plan(4) }; } });
    says(page, 'No plan yet', 'How far a project is needs a plan');
    await page.click('Write a plan');
    says(page, 'once somebody else has approved it');
    await page.fill('Project', 4);
    await page.fill('Name of the plan', 'Second generation');
    await page.fill('Code', 'A-1');
    await page.fill('What is to be there', 'The first part');
    await page.fill('Done when', 'merged');
    await page.fill('Weight', '2');
    await page.fill('Why', 'What was agreed with the owner');
    await page.click('Propose');
    page.close();
    assert.equal(sent.length, 1);
    assert.deepEqual([Number(sent[0].project), sent[0].name, sent[0].items], [4, 'Second generation', [{ code: 'A-1', title: 'The first part', needs: 'merged', weight: '2', shown_by: [] }]]);
});

test('one plan tells each step of each item, and who saw it at work signs for it', async () => {
    const sent = [];
    const page = await open('plans/2', { [`${plans}/2`]: { data: plan(2, { items }), meta: { may_propose: true } }, [`POST ${plans}/2/items/1/seen`]: ({ body }) => { sent.push(body); return { data: plan(2) }; } });
    says(page, 'Second generation', 'A-1 The first part', 'Shown by: change 12', 'Shown: merged', 'Follows from the days: committed', 'Not told: tested', 'Not yet: released', 'Nothing was named that would show', 'Seen by Third Person', 'Not told');
    await page.click('Say it was seen: A-1');
    await page.fill('How it was seen', 'Opened it with a customer');
    await page.click('Say it was seen');
    page.close();
    assert.deepEqual(sent, [{ how: 'Opened it with a customer' }]);
});

test('whose a cost is and how shared ones are divided is proposed, and ended by one person', async () => {
    const sent = [];
    const page = await open('cost-rules', {
        [costs]: { data: [rule(1, waiting), rule(2, { kind: word('driver', 'Divided'), about: said('Shared costs: Network'), project: null, grows: null, divided_by: word('named', 'Shares written down'), shares: [{ name: 'Lantern', weight: '2' }, { name: 'Compass', weight: '1' }] })], meta: costMeta },
        [`POST ${costs}`]: ({ body }) => { sent.push(body); return { data: rule(3) }; }, [`POST ${costs}/2/end`]: () => { sent.push('ended'); return { data: rule(2) }; },
    });
    says(page, 'Costs labelled team = light, Lantern', 'Grows with use', 'Divided by: Shares written down', 'Lantern: 2, Compass: 1', 'Waits for a second person');
    await page.click('End it: Shared costs: Network');
    await page.click('End it');
    await page.click('Say whose a cost is');
    await page.fill('Project', 9);
    await page.fill('Label', 'team\nlight');
    assert.ok(!read(page).includes('Instead of a label'), 'a rule is about a label or a service, never both');
    await page.fill('From', '2026-12-01');
    await page.fill('Why', 'So the team keeps them');
    await page.click('Propose');
    page.close();
    assert.equal(sent[0], 'ended');
    assert.deepEqual({ ...sent[1], project: Number(sent[1].project) }, { kind: 'label', project: 9, label: 'team\nlight', from_day: '2026-12-01', why: 'So the team keeps them' });
});

test('whoever only reads is offered nothing to press, and both pages speak Arabic', async () => {
    for (const [address, at, data, meta, acts, arabic] of [['plans', plans, [plan(2)], planMeta, ['Write a plan'], 'خطط المشاريع'], ['cost-rules', costs, [rule(2)], costMeta, ['Say whose a cost is', 'End it'], 'أصحاب التكاليف']]) {
        const reader = await open(address, { [at]: { data, meta: { ...meta, may_propose: false } } });
        for (const act of acts) assert.ok(!read(reader).includes(act), act);
        reader.close();

        const page = await open(address, { [at]: { data, meta } }, { locale: 'ar' });
        says(page, arabic, 'ع Holds');
        page.close();
    }
});

test('a plan that holds is ended by whoever proposes them, and the request goes to that plan', async () => {
    let asked = 0;
    const page = await open('plans/2', { [`${plans}/2`]: { data: plan(2, { items }), meta: { may_propose: true } }, [`POST ${plans}/2/end`]: () => { asked += 1; return { data: plan(2) }; } });
    await page.click('More: Second generation');
    await page.click('End it');
    await page.click('End it');
    page.close();
    assert.equal(asked, 1);
});
