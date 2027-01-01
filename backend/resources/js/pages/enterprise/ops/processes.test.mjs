/* What is agreed on how work runs in a company, its targets, and what somebody thinks is behind something. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../../testing/openPage.mjs';
import { enterpriseCenter } from '../../../testing/enterprise.mjs';
import { plain } from '../../../testing/enterpriseViews.mjs';
import { asBoxes, asDefinition } from '../../../lib/enterprise/agreedWork.js';

const name = (key, text) => ({ key, text, text_ar: `ع ${text}` });
const step = (key, text) => ({ key, title: name(key, text) });
const version = (id, over = {}) => ({ id, version: 1, state: 'approved', name: null, definition: { agreed: [{ from: '*', to: '*', hours: '24', in: 'hours' }] }, why: 'Carriers promise a day', approval_id: 5, said: [{ label: 'Agreed times', lines: ['The whole case: 24 hours'] }], proposed_by: 'Invented Person', proposed_at: '2026-05-01T08:00:00Z', approved_by: 'Second Person', approved_at: '2026-05-02T08:00:00Z', ended_at: null, ...over });
const process = (over = {}) => ({ key: 'fulfilment', name: name('fulfilment', 'Delivery to customers'), is_told: false, steps: [step('sent', 'Sent'), step('delivered', 'Delivered')], stands: version(3), waits: null, before: [], ...over });
const target = (id, over = {}) => ({ id, process: 'fulfilment', measure: 'hours', version: 1, state: 'approved', value: '24', currency: null, says: 'At most 24 hours', was: '31 hours', was_from: '2026-02-01', was_to: '2026-05-01', owner: 'Invented Person', from_day: '2026-05-01', until_day: null, why: 'Invented reason', proposed_by: 'Invented Person', approved_by: 'Second Person', approval_id: 6, exceptions: [], ...over });
const told = (over = {}) => ({ data: { processes: [process()], closed: 0, targets: [target(9)], measures: [{ key: 'hours', title: name('hours', 'Usual hours'), is_at_least: false }, { key: 'cost_each', title: name('cost_each', 'Cost of one'), is_at_least: false }], people: [{ id: 2, name: 'Invented Person' }], currency: 'KWD', may_improve: true, least_people: 5, ...over } });
const thought = (id, over = {}) => ({ id, process: { key: 'fulfilment', name: name('fulfilment', 'Delivery to customers') }, state: 'open', thought: 'The late pickup makes it slow', test: 'Two weeks of an earlier pickup', result: null, tested_on: null, evidence: [{ side: 'against', said: 'Slow on Sundays as well', by: 'Second Person', at: '2026-05-04T08:00:00Z' }], said_by: 'Invented Person', said_at: '2026-05-03T08:00:00Z', decided_by: null, lock_version: 2, ...over });
const at = '/enterprise/companies/7/operations';
const open = (answers = {}, path = '', rest = {}) => openPage(`/enterprise/excellence/processes?entity=7${path}`, { answers: { '/enterprise/center': enterpriseCenter(), [`${at}/agreements`]: told(), [`${at}/hypotheses`]: { data: [thought(4)] }, ...answers }, ...rest });
const read = (page) => plain(page.text());

test('what is agreed says who proposed and who approved it, a target what it was before, a thought what speaks against it', async () => {
    const page = await open();
    for (const words of ['The whole case: 24 hours', 'Proposed by Invented Person, approved by Second Person', 'At most 24 hours', 'Before: 31 hours', 'Invented Person answers for it', 'The late pickup makes it slow', 'Against it: Slow on Sundays as well', 'Two weeks of an earlier pickup']) assert.ok(read(page).includes(words), words);
    page.close();
});

test('nothing agreed is said, and what waits can not be proposed over', async () => {
    const page = await open({ [`${at}/agreements`]: told({ processes: [process({ stands: null, waits: version(4, { state: 'proposed', approved_by: null, approved_at: null }) })], targets: [] }) });
    for (const words of ['Nothing is agreed on this process.', 'It waits for a second person.', 'No target.']) assert.ok(read(page).includes(words), words);
    assert.ok(!read(page).includes('Propose what is agreed'));
    page.close();
});

test('a reader who may not propose sees it and no button', async () => {
    const page = await open({ [`${at}/agreements`]: told({ may_improve: false, closed: 2 }) });
    assert.ok(read(page).includes('2 processes are not shown'));
    for (const words of ['Propose a change', 'Propose a target', 'Say what could be behind it', 'Drop it', 'End the target']) assert.ok(!read(page).includes(words), words);
    page.close();
});

test('no process, all of them closed, and one that is not there', async () => {
    const none = await open({ [`${at}/agreements`]: told({ processes: [], targets: [] }) });
    assert.ok(read(none).includes('No process of this company is on record yet.'));
    none.close();
    const closed = await open({ [`${at}/agreements`]: told({ processes: [], targets: [], closed: 3 }) });
    assert.ok(read(closed).includes('their records are not open to you'));
    closed.close();
    const other = await open({}, '&process=told:line');
    assert.ok(read(other).includes('This process is not among those'));
    assert.ok(!read(other).includes('At most 24 hours'), 'another process is shown in its place');
    other.close();
});

test('a time is proposed with its reason, a target in the money of the company, and a thought with how it is tried', async () => {
    const sent = [];
    const take = ({ body }) => { sent.push(body); return { data: {} }; };
    const page = await open({ [`POST ${at}/processes`]: take, [`POST ${at}/targets`]: take, [`POST ${at}/hypotheses`]: take, [`POST ${at}/hypotheses/4/result`]: take });
    await page.click('Propose a change');
    await page.fill('Hours', '36');
    await page.fill('Why', 'Carriers changed');
    await page.click('Propose what is agreed');
    await page.click('Propose a target');
    await page.fill('What is measured', 'cost_each');
    await page.fill('At most', '1.5');
    await page.fill('Who answers for it', '2');
    await page.fill('First day', '2026-06-01');
    await page.fill('Why', 'Agreed with the carrier');
    await page.click('Propose a target', 1);
    await page.click('Say what could be behind it');
    await page.fill('What you think', 'Too few cars');
    await page.fill('How it can be tried', 'One more car for a week');
    await page.click('Say what could be behind it', 1);
    await page.click('Say how it came out');
    await page.fill('It', 'refuted');
    await page.fill('What was seen', 'Nothing changed');
    await page.click('Say how it came out', 1);
    page.close();
    assert.deepEqual(sent, [
        { process: 'fulfilment', definition: { optional: [], agreed: [{ from: '*', to: '*', hours: '36', in: 'hours' }], is: {}, teams: {}, fixed: null }, why: 'Carriers changed' },
        { process: 'fulfilment', measure: 'cost_each', owner: 2, from_day: '2026-06-01', why: 'Agreed with the carrier', value: '1.5', currency: 'KWD' },
        { process: 'fulfilment', thought: 'Too few cars', test: 'One more car for a week' },
        { came: 'refuted', result: 'Nothing changed', lock_version: 2 },
    ]);
});

test('what a form does not ask for stays as it was', () => {
    const its = process({ is_told: true, stands: version(3, { definition: { steps: ['in', 'made', 'out'], starts: ['in'], ends: [['made', 'out']], agreed: [], is: { 'in>made': 'wait' }, teams: { Packing: 7 }, fixed: { amount: '900', currency: 'KWD' } } }) });
    const boxes = asBoxes(its, 'KWD');
    const again = asDefinition(its, boxes);
    assert.deepEqual([again.steps, again.starts, again.ends, again.is, again.teams, again.fixed], [['in', 'made', 'out'], ['in'], [['made', 'out']], { 'in>made': 'wait' }, { Packing: 7 }, { amount: '900', currency: 'KWD' }]);
    assert.deepEqual(asDefinition(its, { ...boxes, ends: ['out'] }).ends, [['out']]);
});

test('a thought can be written while the thoughts do not answer, and nothing is called unwritten for it', async () => {
    const page = await open({ [`${at}/hypotheses`]: () => { throw new Error('this does not answer'); }, [`${at}/agreements`]: told({ processes: [process(), process({ key: 'return', name: name('return', 'Taking back'), stands: null })] }) });
    assert.match(read(page), /Say what could be behind it/);
    assert.match(read(page), /Taking back/);
    assert.doesNotMatch(read(page), /Nothing was written about these yet/);
    page.close();
});
