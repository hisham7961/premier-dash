/* One improvement and one amount that seems to be missing, as a person reads and works on them. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../../testing/openPage.mjs';
import { enterpriseCenter } from '../../../testing/enterprise.mjs';
import { plain } from '../../../testing/enterpriseViews.mjs';
import { awaits, besideNext, nextOf, notLateBefore, roadOf } from '../../../lib/enterprise/improvements.js';

const said = (text) => ({ key: 'enterprise_assure.x', text, text_ar: `ع ${text}` });
const at = '/enterprise/companies/7';
const money = (value) => ({ state: 'ok', value, currency: 'KWD', unit: 'money', decimals: 3 });
const none = { state: 'unavailable', value: null, reason: { code: 'nobody_recorded_it' } };
const words = ['estimated', 'approved', 'carried_out', 'measured', 'verified'];
const amount = (kind, value, over = {}) => ({ kind, version: 1, amount: money(value), cost: none, net: none, from: value, to: value, cost_said: null, from_day: '2026-04-01', until_day: '2026-04-30', ground: { by: 'person' }, beside: null, note: null, by: 'First Person', at: '2026-04-02T09:00:00Z', moved: null, ...over });
const improvement = (over = {}, values = []) => ({ data: {
    id: 3, kind: 'saving', cause: 'paid_without_use', about: 'Example seats', title: said('Seats nobody opens'), stage: 'discovered', areas: ['technology'], from_day: '2026-04-01', until_day: '2026-04-30', found: null, options: null, recommended: null, measure: null, currency: 'KWD',
    owner: { id: 1, name: 'First Person' }, assignee: null, asked: null, approved_by: null, approved_at: null, done_on: null, done_by: null, done_note: null, look_on: null, outcome: null, values: words.map((kind) => values.find((one) => one.kind === kind) ?? { kind, amount: null }), earlier: [],
    links: [], overlaps: [], steps: [{ what: 'opened', stage: 'discovered', by: 'First Person', why: null, at: '2026-04-02T09:00:00Z' }], lesson: null, before: [], joined_to: null, ended_at: null, ended_why: null, may: [], lock_version: 4, ...over,
} });
const leak = (over = {}) => ({ data: {
    id: 9, kind: 'bill_unpaid', title: said('Bill not paid'), place: 'collected', about: { kind: 'bill', key: 'B-1', source: 'Example books', period: null }, state: 'open', reason: 'suspected', expected: money('100.000'), observed: money('0.000'), exposure: money('100.000'), suspected: money('100.000'), recovered: money('0.000'),
    evidence: [{ label: said('Bill'), value: said('B-1') }, { label: said('Reduced by'), value: money('5.000') }], on_day: '2026-04-01', due_on: '2026-05-01', suspected_at: null, moved_at: '2026-05-02T00:00:00Z', closed_at: null, followed: null, waits: null, accepted_by: null, why: null, lock_version: 2, may: [], ...over,
} });
const choices = { data: { causes: ['slow', 'other'], areas: ['excellence', 'treasury'], kinds: ['saving', 'revenue', 'leak'], currency: 'KWD', figures: [], people: [{ id: 1, name: 'First Person' }, { id: 2, name: 'Second Person' }], others: [{ id: 3, title: said('Seats nobody opens'), stage: 'discovered' }, { id: 4, title: said('Fewer seats'), stage: 'approved' }] } };
const open = (path, answers) => openPage(`/enterprise/${path}${path.includes('?') ? '&' : '?'}entity=7`, { answers: { '/enterprise/center': enterpriseCenter(), ...answers } });
const read = (page) => plain(page.text());
const has = (page, some) => { for (const one of some) assert.ok(read(page).includes(one), one); };
const hasNot = (page, some) => { for (const one of some) assert.ok(!read(page).includes(one), one); };
const its = 'excellence/improvements/3';

test('the five words stand beside each other, a cost nobody knows is not nought, and a moved ground is said', async () => {
    const page = await open(its, { [`${at}/improvements/3`]: improvement({ stage: 'verified', outcome: 'lost' }, [amount('estimated', '50.000'), amount('verified', '-20.000', { by: 'Second Person', note: 'Bills compared', beside: 'A holiday', moved: { at: '2026-05-04T00:00:00Z', amount: money('-25.000') } })]) });
    has(page, ['Estimated', 'Approved', 'Carried out', 'Verified', 'not known', '50', '20', 'Second Person', 'A loss', 'Why: Bills compared', 'What else happened: A holiday', 'The figure behind it says something else now', '25', 'They are never added.']);
    // A word nobody said yet is no amount: it has neither a bar nor a row.
    hasNot(page, ['Measured']);
    assert.equal(page.all('li').filter((one) => /^(Estimated|Approved|Carried out|Measured|Verified)\s*[−-]?\d/.test(plain(one.text()))).length, 2);
    page.close();
});

test('whoever may only read is offered nothing to press', async () => {
    const page = await open(its, { [`${at}/improvements/3`]: improvement() });
    assert.deepEqual(page.all('button').map((one) => plain(one.text())).filter((one) => ['Write down what was found', 'Drop it', 'Recommend', 'Add a record', 'Verify the result', 'More'].includes(one)), []);
    hasNot(page, ['Write down what was found', 'Drop it', 'Add a record', 'Verify the result']);
    has(page, ['Seats nobody opens', 'Discovered', 'It hangs on no record yet.']);
    page.close();
});

test('an estimate goes with the options and with the version that was read, and an empty cost stays unknown', async () => {
    const sent = [];
    const page = await open(its, { [`${at}/improvements/3`]: improvement({ stage: 'investigated', found: 'Half of them never sign in.', may: ['find', 'recommend'] }), [`POST ${at}/improvements/3/recommend`]: ({ body }) => { sent.push(body); return improvement({ stage: 'recommended' }); } });
    await page.click('Recommend');
    await page.fill('Option 1', 'Give back ten');
    await page.fill('What it means', 'Ten fewer from June');
    await page.fill('Which one do you recommend?', '0');
    await page.fill('At least', '40');
    await page.fill('At most', '60');
    await page.click('Recommend');
    page.close();
    assert.deepEqual(sent, [{ lock_version: 4, options: [{ name: 'Give back ten', says: 'Ten fewer from June' }], recommended: 0, worth: { from: '40', to: '60', currency: 'KWD' } }]);
});

test('two that share a part are said by a person, and one is not compared with itself', async () => {
    const sent = [];
    const page = await open(its, { [`${at}/improvements/3`]: improvement({ may: ['say_overlap'], overlaps: [{ with: { id: 4, title: said('Fewer seats'), stage: 'approved' }, state: 'asked', share: null, is_later: false, seen_by: 'same_thing', why: null, by: null }] }), [`${at}/improvements/choices`]: choices, [`POST ${at}/improvements/3/overlap`]: ({ body }) => { sent.push(body); return improvement(); } });
    has(page, ['Fewer seats', 'Nobody said yet', 'Both are about the same thing.']);
    await page.click('Compare with another one');
    await page.fill('Other improvement', '4');
    await page.fill('How much is the same money?', 'shared');
    await page.fill('How much of the later one is in the earlier one', '50');
    await page.fill('Why', 'Half of the seats are in both');
    await page.click('Compare with another one');
    page.close();
    assert.deepEqual(sent, [{ lock_version: 4, with: '4', is: 'shared', share: '50', why: 'Half of the seats are in both' }]);
});

test('a record this reader may not open is there without its name', async () => {
    const page = await open(its, { [`${at}/improvements/3`]: improvement({ links: [{ id: 1, kind: 'decision', record_id: null, name: null, link: null }] }) });
    has(page, ['A record you may not open', 'Decision']);
    page.close();
});

test('what the center saw comes filled in, and nothing begins before it is sent', async () => {
    const sent = [];
    const page = await open('excellence/improvements/new?cause=slow&about=returns&area=excellence&title=Returns%20wait', { [`${at}/improvements/choices`]: choices, [`POST ${at}/improvements`]: ({ body }) => { sent.push(body); return improvement(); }, [`${at}/improvements/3`]: improvement() });
    assert.deepEqual(sent, []);
    hasNot(page, ['At least']);
    await page.fill('First day', '2026-05-01');
    await page.fill('Last day', '2026-05-31');
    await page.fire(page.all('form')[0], 'submit');
    page.close();
    assert.deepEqual(sent, [{ title: 'Returns wait', kind: 'saving', cause: 'slow', about: 'returns', area: 'excellence', from_day: '2026-05-01', until_day: '2026-05-31' }]);
});

test('missing money is suspected and not proven, says what it rests on, and is followed by one improvement', async () => {
    const sent = [];
    const page = await open('leaks/9', { [`${at}/leaks/9`]: leak({ may: ['follow', 'accept'] }), [`POST ${at}/leaks/follow`]: ({ body }) => { sent.push(body); return improvement(); }, [`${at}/improvements/3`]: improvement() });
    has(page, ['Suspected and not proven', 'Bill not paid', 'Example books', 'Reduced by', 'Nothing is claimed from anybody here', 'Let it go']);
    await page.click('Follow it');
    await page.click('Follow it');
    page.close();
    assert.deepEqual(sent, [{ kind: 'leak', id: 9, area: 'treasury' }]);
});

test('what is explained is not called suspected, and that somebody follows it is told without what', async () => {
    const page = await open('leaks/9', { [`${at}/leaks/9`]: leak({ state: 'explained', reason: 'grace', suspected: null, recovered: null, followed: { title: null, stage: null, link: null } }) });
    has(page, ['Within the days that were agreed', 'Somebody follows it.']);
    hasNot(page, ['Suspected', 'Follow it', 'Let it go']);
    page.close();
});

test('the act offered first is the one that brings it on', () => {
    const one = (over) => ({ stage: 'discovered', found: null, values: [], may: [], ...over });
    assert.equal(nextOf(one({})), null);
    assert.equal(nextOf(one({ may: ['find', 'recommend'] })), 'find');
    assert.equal(nextOf(one({ found: 'x', may: ['find', 'recommend'] })), 'recommend');
    assert.equal(nextOf(one({ stage: 'carried_out', may: ['measure'] })), 'measure');
    assert.equal(nextOf(one({ stage: 'carried_out', values: [{ kind: 'measured', version: 1 }], may: ['measure', 'verify'] })), 'verify');
});

test('the road says what was passed, where it stands and what is ahead, and a dropped one ends where it was dropped', () => {
    const step = (what, at) => ({ what, by: 'First Person', at });
    const road = (over) => roadOf({ ended_at: null, done_on: null, steps: [step('assigned', '2026-04-04'), step('approved', '2026-04-03'), step('recommended', '2026-04-02'), step('opened', '2026-04-01')], ...over }).map(({ stage, state, day }) => [stage, state, day]);
    assert.deepEqual(road({ stage: 'assigned' }), [['discovered', 'done', '2026-04-01'], ['investigated', 'done', null], ['recommended', 'done', '2026-04-02'], ['approved', 'done', '2026-04-03'], ['assigned', 'now', '2026-04-04'], ['carried_out', 'ahead', null], ['verified', 'ahead', null], ['learned', 'ahead', null]]);
    assert.deepEqual(road({ stage: 'dropped', steps: [step('dropped', '2026-04-05'), step('opened', '2026-04-01')] }), [['discovered', 'done', '2026-04-01'], ['dropped', 'done', '2026-04-05']]);
});

test('what it waits for is told to whoever may not do it, and the other way to the same end stands beside the step', () => {
    const one = (over) => ({ stage: 'discovered', found: null, values: [], may: [], lesson: null, ...over });
    assert.equal(awaits(one({ stage: 'carried_out' })), 'measure');
    assert.equal(awaits(one({ stage: 'carried_out', values: [{ kind: 'measured', version: 1 }] })), 'verify');
    assert.equal(awaits(one({ stage: 'verified', lesson: { state: 'proposed' } })), 'read_lesson');
    assert.deepEqual(besideNext(one({ stage: 'recommended', found: 'x', may: ['ask', 'to_board', 'drop'] })), ['to_board']);
    assert.equal(notLateBefore({ state: 'explained', reason: 'grace', due_on: '2026-05-01' }), '2026-05-01');
    assert.equal(notLateBefore({ state: 'explained', reason: 'too_little_evidence', due_on: '2026-05-01' }), null);
});

test('an improvement says what it is judged by before anybody said its worth, what came of it while a step waits, and that nobody wrote what is behind it', async () => {
    const page = await open(its, { [`${at}/improvements/3`]: improvement({ stage: 'verified', outcome: 'won', measure: { key: 'seats', name: said('Seats in use') }, may: ['write_lesson', 'look_into'] }) });
    has(page, ['Seats in use', 'What came of it', 'Nobody wrote down yet what is behind it.']);
    page.close();
});
