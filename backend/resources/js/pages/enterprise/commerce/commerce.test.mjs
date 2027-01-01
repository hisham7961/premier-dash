/* What a company says of its prices: what holds, what waits, how one is proposed and ended, and who may. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../../testing/openPage.mjs';
import { enterpriseCenter } from '../../../testing/enterprise.mjs';
import { byStore, endsNext, reachOf } from '../../../lib/enterprise/priceRules.js';
import { plain } from '../../../testing/enterpriseViews.mjs';

const said = (text) => ({ key: 'x', text, text_ar: `ع ${text}` });
const word = (value, title) => ({ value, title: said(title) });
const at = '/enterprise/companies/7/price-rules';
const rule = (id, over = {}) => ({
    id, kind: word('floor', 'Least price'), state: word('holds', 'Holds'), version: 1, article: { id: 4, name: 'Rose soap' }, store: null, amount: { state: 'ok', value: '4.500', currency: 'KWD', decimals: 3 }, percent: null,
    reason: word('cost', 'Cost'), why: 'Below it nothing is left', until: null, proposed_by: 'First Person', proposed_at: '2026-12-01T08:00:00Z', decided_by: 'Second Person', decided_at: '2026-12-02T08:00:00Z', approval_id: null, ...over,
});
const meta = { may_propose: true, currency: 'KWD', kinds: [word('floor', 'Least price'), word('differs', 'Another price')], reasons: [word('cost', 'Cost'), word('country', 'The country')], stores: [{ value: 9, title: 'Second store' }] };
const open = (answers, rest = {}) => openPage('/enterprise/commerce/price-rules?entity=7', { answers: { '/enterprise/center': enterpriseCenter(), ...answers }, ...rest });
const read = (page) => plain(page.text());

test('what waits, what holds and what held stand apart, each with its reason and who answered', async () => {
    const page = await open({ [at]: { data: [
        rule(1, { state: word('proposed', 'Waits for a second person'), decided_by: null, decided_at: null, approval_id: 5 }), rule(2), rule(3, { kind: word('differs', 'Another price on purpose'), state: word('ended', 'Ended'), article: null, amount: null, percent: '12.5', store: { id: 9, name: 'Second store' } }),
    ], meta } });
    const text = read(page);
    for (const words of ['Waits for a second person', '4.500', 'Not below', 'Second Person', 'Every article', 'Second store', 'Up to 12.5%', 'No longer in force', 'Below it nothing is left', 'Open the audit of selling']) assert.ok(text.includes(words), words);
    page.close();
});

test('a difference that is meant is proposed with a reason, and it says that a second person answers', async () => {
    const sent = [];
    const page = await open({ [at]: { data: [], meta }, [`POST ${at}`]: ({ body }) => { sent.push(body); return { data: rule(4) }; } });
    assert.match(read(page), /Nothing was said about prices yet/);
    await page.click('Another price on purpose');
    assert.match(read(page), /once somebody else has approved it/);
    await page.fill('Up to this much of the price', '10');
    await page.fill('Store', 9);
    await page.fill('Reason', 'country');
    await page.fill('Why', 'Delivery costs more there');
    await page.click('Propose');
    page.close();
    assert.deepEqual(sent.map(({ kind, percent, reason, why }) => ({ kind, percent, reason, why })), [{ kind: 'differs', percent: '10', reason: 'country', why: 'Delivery costs more there' }]);
    assert.equal(Number(sent[0].store), 9);
});

test('one that holds is ended by one person, and whoever only reads is offered neither', async () => {
    const sent = [];
    const page = await open({ [at]: { data: [rule(2)], meta }, [`POST ${at}/2/end`]: () => { sent.push(2); return { data: rule(2) }; } });
    await page.click('End it: Rose soap');
    await page.click('End it');
    page.close();
    assert.deepEqual(sent, [2]);

    const reader = await open({ [at]: { data: [rule(2)], meta: { ...meta, may_propose: false } } });
    for (const words of ['End it', 'Another price on purpose']) assert.ok(!read(reader).includes(words), words);
    reader.close();
});

test('the page speaks Arabic too', async () => {
    const page = await open({ [at]: { data: [rule(2)], meta } }, { locale: 'ar' });
    for (const words of ['المقصود في الأسعار', 'لا يقل عن', 'ع Cost']) assert.ok(read(page).includes(words), words);
    page.close();
});

test('the words typed for an article are the ones it is looked for by', async () => {
    const asked = [];
    const all = [...Array.from({ length: 25 }, (_, nth) => ({ value: nth + 1, title: `Soap ${nth + 1}` })), { value: 99, title: 'Zinc cream' }];
    const page = await open({ [at]: { data: [], meta }, [`${at}/articles`]: ({ query }) => {
        asked.push(query.get('search'));

        return { data: all.filter(({ title }) => title.toLowerCase().includes((query.get('search') ?? '').toLowerCase())).slice(0, 20) };
    } });
    await page.click('Another price on purpose');
    await page.fill('Article', 'zinc');
    await page.until(() => asked.length > 0);
    assert.deepEqual(asked, ['zinc']);
    assert.ok(page.text().includes('Zinc cream'));
    page.close();
});

test('whoever may answer a request of the center is led to it, with the legal center and without', async () => {
    const waits = { [at]: { data: [rule(1, { state: word('proposed', 'Waits for a second person'), decided_by: null, decided_at: null, approval_id: 5 })], meta } };
    const ways = async (rest) => {
        const page = await open(waits, rest);
        const found = page.all('a').map((one) => one.props.href ?? '').filter((href) => /approvals|decisions/.test(href));
        page.close();

        return found;
    };
    assert.deepEqual(await ways(), ['/legal/approvals']);
    assert.deepEqual(await ways({ permissions: ['enterprise.view', 'enterprise.view_commerce', 'enterprise.approve_terms'] }), ['/enterprise?view=tower.decisions&entity=7']);
});

test('the drawing stands store by store on what holds and what waits, and one that is over is in none of it', () => {
    const differs = (id, percent, state) => rule(id, { kind: word('differs', 'Another price'), state: word(state, state), amount: null, percent, store: { id: 9, name: 'Second store' } });
    const lanes = byStore([differs(1, '12.5', 'proposed'), differs(2, '8', 'holds'), differs(3, '40', 'ended'), rule(4), rule(5, { state: word('proposed', 'Waits') })]);
    assert.deepEqual(lanes.map(({ name, floors, asked, differs: some }) => [name, floors, asked, some.map((one) => [one.percent, one.isAsked])]), [[null, 1, 1, []], ['Second store', 0, 0, [[8, false], [12.5, true]]]]);
    assert.equal(reachOf(lanes), 15);
    assert.equal(endsNext([rule(1, { until: '2026-12-31' }), rule(2, { until: '2026-12-01' }), rule(3, { until: '2027-02-01' })], '2026-12-30').id, 1);
    assert.equal(endsNext([rule(1)], '2026-12-30'), null);
});

/** What a page says of how its list opens, by the classes of its head. */
const headsOf = (page) => page.all('header').map((one) => JSON.stringify(one.props.class ?? '')).join(' ');

test('where no rule is in force and none waits the list carries its own count, and where one is, the stores lead over it', async () => {
    const over = await open({ [at]: { data: [rule(1, { state: word('ended', 'Ended') }), rule(2, { state: word('ended', 'Ended') })], meta } });
    assert.match(headsOf(over), /reg__head--band/);
    over.close();
    const held = await open({ [at]: { data: [rule(1)], meta } });
    assert.match(headsOf(held), /reg__line/);
    assert.doesNotMatch(headsOf(held), /reg__head--band/);
    held.close();
});
