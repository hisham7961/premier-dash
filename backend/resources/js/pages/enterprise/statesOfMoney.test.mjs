/*
 * What the pages of cases, money, budgets, plans, agreements and trust say in the states a tour does not meet: a list that does not
 * come over what it is narrowed by, one half beside the other, and a record nobody approved.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../testing/openPage.mjs';
import { enterpriseCenter } from '../../testing/enterprise.mjs';
import { plain } from '../../testing/enterpriseViews.mjs';

const at = '/enterprise/companies/7';
const wrong = () => { throw new Error('this does not answer'); };
const said = (text, key = 'x') => ({ key, text, text_ar: `ع ${text}` });
const word = (key, title) => ({ key, title: said(title) });
const valued = (value, title) => ({ value, title: said(title) });
const sum = (value, currency = 'KWD') => ({ state: 'ok', value, currency, decimals: 3 });
const open = (path, answers, rest = {}) => openPage(path, { answers: { '/enterprise/center': enterpriseCenter(), ...answers }, ...rest });
const read = async (path, answers, rest) => { const page = await open(path, answers, rest); const text = plain(page.text()); page.close(); return text; };

const states = [['unsettled', 'Not settled'], ['settled', 'Settled before']].map(([key, title]) => ({ key, title: said(title) }));
const cases = { page: 1, last_page: 1, total: 0, kinds: [], open: [], explained: 0, states };

test('cases that do not come keep what they are narrowed by', async () => {
    const text = await read('/enterprise/cases?entity=7&currency=SAR', { [`${at}/cases`]: wrong });
    assert.match(text, /SAR/);
    assert.match(text, /Try again|Retry/i);
});

test('where no case is open those that were settled can still be asked for', async () => {
    const text = await read('/enterprise/cases?entity=7', { [`${at}/cases`]: { data: [], meta: cases } });
    assert.match(text, /Nothing is open\./);
    assert.match(text, /Settled before/);
});

const side = (kind, key, over = {}) => ({ kind: word(kind, kind === 'payout' ? 'Payout' : 'Bank movement'), place: 'Store of invention', hidden: false, gone: false, origin: 'source:4', key, name: `#${key}`, day: '2026-12-01', amount: sum('300.000'), ...over });

test('a record that is asked to be tied to a case says what it is, where and when it stands, and the rate its amount is at', async () => {
    const movement = side('movement', '91', { origin: 'source:9', name: 'REF 5512', place: 'Bank of invention', day: '2026-12-03' });
    const tie = { id: 31, state: word('proposed', 'Waits for an answer'), from: side('payout', 'P1'), to: movement, amount: sum('294.000'), rate: { value: '0.082', on: '2026-12-02' }, for: [], against: [], decided_by: null, why: null };
    const one = {
        id: 5, lock_version: 2, kind: word('payout_bank', 'Payout and bank'), state: word('open', 'Open'), reason: word('fee', 'A fee'), about: { ...side('payout', 'P1'), number: 1 }, expected: sum('300.000'), observed: sum('294.000'), difference: sum('6.000'), days: 3, due_on: null,
        side: side('payout', 'P1'), tolerance: sum('0.001'), tolerance_version: null, parts: [], way: [], gross: null, notes: [], closes: said('A movement'), ties: [tie], more_ties: false, rests: [], choices: [], steps: [], accepted: null, request: null, may: { decide: true },
    };
    const text = await read('/enterprise/cases/5?entity=7', { [`${at}/cases/5`]: { data: one } });
    for (const words of [/Bank movement/, /Bank of invention/, /Dec 3, 2026/, /At a rate of 0\.082 on Dec 2, 2026/]) assert.match(text, words);
});

test('a number is looked for while what hangs together does not answer, and where nothing was told of these days', async () => {
    for (const answer of [wrong, { data: [], meta: { from: '2026-11-01', to: '2026-12-01' } }]) {
        const answers = { [`${at}/money/agreed`]: answer, [`${at}/money/find`]: { data: [side('payout', 'P1')] } };
        assert.match(await read('/enterprise/money?entity=7', answers), /Follow one number/);
        assert.match(await read('/enterprise/money?entity=7&number=P1', answers), /#P1/);
    }
});

const person = { proposed_by: 'Invented Person', proposed_at: '2026-12-01T08:00:00Z', decided_by: null, decided_at: null };

test('a plan nobody approved yet says which of its items nothing would show', async () => {
    const item = { id: 1, code: 'A-1', title: 'The first page', needs: valued('merged', 'Merged'), weight: 1, shown_by: [], is_done: false, seen: null, steps: [{ ...valued('merged', 'Merged'), key: 'merged', is_shown: false, is_inferred: false }] };
    const plan = { id: 4, name: 'Shop plan', project: { id: 2, name: 'shop' }, state: valued('proposed', 'Waits'), version: 1, why: 'Because', since: null, until: null, approval_id: 9, progress: { state: 'ok', value: '0', unit: 'percent' }, items: [item], ...person };
    assert.match(await read('/enterprise/technology/plans/4?entity=7', { [`${at}/project-plans/4`]: { data: plan, meta: { may_propose: true } } }), /Nothing was named that would show: A-1/);
});

const conflict = { id: 5, kind_title: said('One source says two things'), state: 'open', state_title: said('Open'), dataset_title: said('Orders of a store'), key: '1001', day: '2026-05-04', is_material: true, weight: said('A figure rests on it'), source: 'Store of invention', other_source: null };

test('a contradiction is there while the changes do not answer', async () => {
    const text = await read('/enterprise/questions?entity=7', { [`${at}/trust/conflicts`]: { data: [conflict], meta: { page: 1, last_page: 1, total: 1, datasets: [] } }, [`${at}/trust/drifts`]: wrong });
    assert.match(text, /1001/);
    assert.match(text, /A figure rests on it/);
    assert.match(text, /Try again|Retry/i);
});

test('what is expected of the data is there while who is believed does not answer', async () => {
    const target = { id: 3, title: said('Orders of a store'), because: 'The store is small', state: 'stands', state_title: said('In force'), whole_from: null, fresh_minutes: null, tolerance_percent: '2', decided_by: 'Invented Person' };
    const text = await read('/enterprise/authority?entity=7', { [`${at}/trust/authorities`]: wrong, [`${at}/trust/targets`]: { data: [target], meta: { datasets: [] } } });
    assert.match(text, /The store is small/);
    assert.match(text, /Try again|Retry/i);
});
