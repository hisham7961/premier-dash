/*
 * The questions of the enterprise center on the what-if page: what the facts say, what was moved, and what is sent of it.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { bodyOf, formOf, mayCompare, missingIn, typed, withPart } from '../lib/enterprise/whatif.js';
import { enterpriseCenter } from '../testing/enterprise.mjs';
import { openPage } from '../testing/openPage.mjs';

const say = (text, ar = text) => ({ key: 'x', text, text_ar: ar });
const lever = (key, unit, over = {}) => ({ key, title: say(key), unit, least: '0', most: '100', usual: null, is_needed: true, now: null, ...over });
const read = (value) => ({ value, state: 'read', from: '2026-05-01', to: '2026-05-31', why: null });
const question = {
    key: 'marketing_budget', version: 1, title: say('What does another advertising budget bring?', 'ماذا تجلب ميزانية أخرى؟'), about: say('Spend and margin.'), takes_several: true, part: say('Channel'), adds_parts: true, takes_scenarios: false,
    currency: 'KWD', days: {}, ground: 'g'.repeat(64), levers: [lever('margin', 'percent', { title: say('Margin'), now: read('45') }), lever('cash', 'money', { title: say('Cash'), is_needed: false, now: { value: null, state: 'not_known', from: null, to: null, why: null } })],
    levers_of_a_part: [lever('spend', 'money', { title: say('Spend') })], lines: [], parts: [{ key: 'p1', name: 'Invented account', values: { spend: read('50000') } }], choices: [], notes: [say('Learned from May.')], companies: [], left_out: [],
};
const figure = (value) => ({ state: 'estimated', value, currency: 'KWD', decimals: 3, basis: 'Tried', basis_ar: 'تجربة' });
const cases = { kind: 'beside', key: 'cases', title: say('Three cases'), says: null, things: ['careful', 'middle', 'hopeful'].map((key) => ({ key, title: say(key), link: null })), questions: [{ key: 'after_ads', title: say('Left after advertising'), values: { careful: figure('20000'), middle: figure('30000'), hopeful: figure('41000') }, better: null }] };
const scenario = (id, over = {}) => ({ id, name: `Kept ${id}`, description: null, model: 'marketing_budget', model_version: 1, question: question.title, companies: [7], currency: 'KWD', starts_on: '2026-06-03', ends_on: '2026-06-30', shared: false, is_mine: true, author: 'Amal', created_at: '2026-06-02T06:00:00Z', is_open: true, closed: null, follows: null, ...over });
const at = '/enterprise/views/what-if';
const answers = (over = {}) => ({
    '/enterprise/center': enterpriseCenter(), '/analytics/what-if/levers': { data: [{ lever: 'sales_volume', modelled: true, en: 'Sales volume', ar: 'حجم المبيعات', reason: null, reason_ar: null }], meta: { limit_percent: 500, requires_volume: [] } }, [at]: { data: { models: [question], scenarios: [scenario(5), scenario(6)], companies: [], left_out: [] } },
    [`${at}/models/marketing_budget`]: { data: question }, ...over,
});

test('only what was moved is sent, in digits of any keyboard, and an empty field keeps the facts', () => {
    assert.deepEqual(['١٢٬٥٠٠٫٥', ' 1,200 ', '', null].map(typed), ['12500.5', '1200', '', '']);
    const form = withPart(formOf(question), 'Radio');
    form.whole.margin = '٤٠';
    form.whole.cash = ' ';
    form.careful.whole.margin = '35';
    form.bounds.p1 = { least: '', most: '900' };
    assert.deepEqual(bodyOf(form, { range: 'this_month' }), { range: 'this_month', whole: { margin: '40' }, parts: [{ key: 'new1', name: 'Radio', values: {} }], careful: { whole: { margin: '35' } }, bounds: { p1: { most: '900' } } });
    assert.deepEqual(missingIn(question.levers, {}, {}), ['margin'], 'what may stay open is not asked for');
});

test('another try begins with what was moved in the kept one, and only those of one question are compared', () => {
    const its = (value, was, by = 'person') => ({ value, was, by });
    const form = formOf(question, { supposed: { middle: { whole: { margin: its('40', '45'), cash: its('0', null, 'usual') }, parts: { p1: { name: 'Invented account', values: { spend: its('50000', '50000', 'read') } }, new1: { name: 'Radio', values: { spend: its('10', null) } } } } } });
    assert.deepEqual([form.whole, form.parts.map(({ key, isOwn, values }) => [key, isOwn, values])], [{ margin: '40' }, [['p1', false, {}], ['new1', true, { spend: '10' }]]]);
    const all = [scenario(1), scenario(2), scenario(3, { model: 'commerce' }), scenario(4, { is_open: false })];
    assert.deepEqual([[1], [1, 2], [1, 3], [1, 4]].map((these) => mayCompare(these, all)), [false, true, false, false]);
});

test('a question is tried and its three cases stand beside each other, and it is kept with the figures that were seen', async () => {
    const sent = [];
    const page = await openPage('/what-if?model=marketing_budget&companies=7', { answers: answers({
        [`POST ${at}/models/marketing_budget/run`]: (request) => { sent.push(request); return { data: { model: 'marketing_budget', version: 1, currency: 'KWD', ground: 'g'.repeat(64), digest: 'd', starts_on: '2026-06-03', ends_on: '2026-06-30', blocks: [cases], method: say('Version 1.') } }; },
    }) });
    try {
        for (const words of ['What does another advertising budget bring?', 'Margin', '45 %', 'Not known', 'Invented account', '50,000 KWD', 'Kept 5']) assert.ok(page.text().includes(words), words);
        assert.doesNotMatch(page.text(), /Run the scenario/, 'the question of the books waits while another is asked');
        await page.click('Try it');
        assert.equal(sent.length, 1);
        for (const words of ['Three cases', 'Left after advertising', '30,000', 'Keep it']) assert.ok(page.text().includes(words), words);
        await page.click('Keep it');
        assert.match(page.text(), /It stays as it is now/);
    } finally {
        page.close();
    }
});

test('a refusal is what the server said, in the language of the reader', async () => {
    const refused = () => new Response(JSON.stringify({ message: 'x', details: [{ field: 'margin', code: 'above', en: 'Margin has to be between 0 and 100.', ar: 'الهامش بين 0 و100.' }] }), { status: 422 });
    const page = await openPage('/what-if?model=marketing_budget&companies=7', { locale: 'ar', answers: answers({ [`POST ${at}/models/marketing_budget/run`]: refused }) });
    try {
        await page.click('جرّب');
        assert.ok(page.text().includes('الهامش بين 0 و100.'));
    } finally {
        page.close();
    }
});

test('a kept one shows what came of it, and one that is closed says only that it is there', async () => {
    const came = { kind: 'said', key: 'came', title: say('What came of it'), says: null, sentences: [{ said: say('The days end on 30 June.'), tone: null, link: null }] };
    const page = await openPage('/what-if?scenario=5&companies=7', { answers: answers({ [`${at}/scenarios/5`]: { data: scenario(5, { came: [came], blocks: [cases], method: say('Version 1.'), digest: 'd', asked: { start: '2026-05-01', end: '2026-05-31', currency: 'KWD', of: {}, from: [] }, supposed: { middle: { whole: {}, parts: {} }, cases: {} }, decisions: [] }) } }) });
    try {
        for (const words of ['Kept 5', 'What came of it', 'The days end on 30 June.', 'Three cases', 'Try another from this', 'Lay before the board']) assert.ok(page.text().includes(words), words);
    } finally {
        page.close();
    }

    const closed = await openPage('/what-if?scenario=6&companies=7', { answers: answers({ [`${at}/scenarios/6`]: { data: scenario(6, { is_open: false, closed: say('It rests on figures you may not see.'), is_mine: false }) } }) });
    try {
        assert.ok(closed.text().includes('It rests on figures you may not see.'));
        assert.doesNotMatch(closed.text(), /Lay before the board/);
    } finally {
        closed.close();
    }
});

test('without the right to try, the page is the one of the books', async () => {
    const page = await openPage('/what-if', { answers: answers(), permissions: ['dashboard.view', 'finance.view', 'finance.view_simulations'] });
    try {
        assert.doesNotMatch(page.text(), /What do you want to try/);
        assert.match(page.text(), /Choose a lever and say how far it moves/);
        await page.click('Sales volume');
        assert.match(page.text(), /Run the scenario/);
    } finally {
        page.close();
    }
});
