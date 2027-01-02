/* What contracts promise: the list and its contract, one term beside its passage, what it came to, and who may do what. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../../testing/openPage.mjs';
import { enterpriseCenter } from '../../../testing/enterprise.mjs';
import { plain } from '../../../testing/enterpriseViews.mjs';

const said = (text) => ({ key: 'x', text, text_ar: `ع ${text}` });
const word = (value, title) => ({ value, title: said(title) });
const kwd = (value) => ({ state: 'ok', value, currency: 'KWD', decimals: 3 });
const at = '/enterprise/companies/7/terms';
const paper = { id: 3, title: 'Invented supply agreement', link: null };
const short = (id, over = {}) => ({
    id, kind: word('rebate', 'Rebate'), state: word('verified', 'In force'), of: 'supply', partner: 'Invented mill', paper, section: '4.1', from: '2026-01-01', last_day: '2026-12-31', body: { steps: [{ from: '100000', percent: '5', is_over: true }], currency: 'KWD', measure: 'amount', by: 'year' },
    lacks: [], read_how: word('rules', 'By rules'), version: 2, approval_id: null, ...over,
});
const meta = { may_keep: true, kinds: [word('rebate', 'Rebate'), word('payment', 'Payment')], states: [], papers: [paper, { ...paper, id: 4, title: 'Invented carriage agreement' }], is_whole: true };
const field = (key, title, type, over = {}) => ({ key, title: said(title), type, choices: null, is_needed: false, ...over });
const forms = { rebate: [field('steps', 'Steps', 'steps', { is_needed: true }), field('measure', 'Measured by', 'choice', { choices: [word('amount', 'Amount'), word('pieces', 'Pieces')], is_needed: true }), field('by', 'Counted over', 'choice', { choices: [word('year', 'A year'), word('quarter', 'A quarter')] }), field('currency', 'Currency', 'currency')], payment: [field('days', 'Days', 'number', { is_needed: true })] };
const choices = { data: { forms, currency: 'KWD', owes: [word('they', 'The other side'), word('we', 'We')], tables: [] } };
const line = (number, over = {}) => ({ number, on: '2026-04-10', name: 'Rose soap', is_back: false, pieces: '50000', amount: kwd('50000'), link: null, ...over });
const period = (over = {}) => ({
    from: '2026-01-01', to: '2026-12-31', measure: 'amount', amount: kwd('108000'), pieces: '108000', worked_out: kwd('5400'), credited: kwd('1000'), open: kwd('4400'), beyond: kwd('0'), missing: null, missing_pieces: null, then: null, least: null, short: null, short_pieces: null,
    because: [said('The year still runs.')], orders: 2, rests: [line('PO-1'), line('PO-2', { is_back: true })], rests_number: 2, out: [{ why: word('cancelled', 'Cancelled'), number: 1, lines: [line('PO-3')] }], ...over,
});
const whole = (over = {}) => ({
    ...short(1), supplier: { value: 8, title: 'Invented mill' }, source: null, service: null, partner_name: null, owes: word('they', 'The other side'), to: '2026-12-31', notice_days: 30, claim_days: 60, fields: forms.rebate, passage: { words: 'An annual rebate of 5% once purchases exceed KWD 100,000.', line: 12, page: 2, section: '4.1' },
    not_in_passage: [], credit_tax: word('net', 'before tax'), open: [], prices: null, read_by: 'First Person', read_at: '2026-01-02T08:00:00Z', verified_by: 'Second Person', verified_at: '2026-01-03T08:00:00Z', replaces: null, replaced_by: null, reckoning: { why: null, periods: [period()] }, days: { from: '2026-01-01', to: '2026-06-01' },
    beside: [{ key: 'b1', kind: word('not_credited', 'Not credited'), said: said('For 2025 less was credited than follows from the clause.'), could_ask: said('Ask for the rest.'), on: '2025-12-31', worth: kwd('6000'), ask_until: '2026-07-19', link: null, follows_from: null }], gaps: [{ key: 'g', text: 'For 1 orders nobody says the country.', text_ar: 'ع g' }],
    credits: [{ id: 5, on: '2026-05-20', for: '2025-12-31', amount: kwd('4000'), number: 'CN-1', tax: word('net', 'before tax'), is_of_the_books: false }], credit_notes: [], could_replace: [], may_keep: true, ...over,
});
const draft = (over = {}) => whole({ state: word('draft', 'Draft'), verified_by: null, verified_at: null, reckoning: null, beside: [], gaps: [], credits: [], ...over });
const open = (address, answers, rest = {}) => openPage(address, { answers: { '/enterprise/center': enterpriseCenter(), [`${at}/choices`]: choices, ...answers }, ...rest });
const list = (answers, rest) => open('/enterprise/agreements?entity=7', answers, rest);
const one = (term, answers = {}, rest = {}) => open('/enterprise/agreements/1?entity=7', { [`${at}/1`]: { data: term }, ...answers }, rest);
const read = (page) => plain(page.text());

test('drafts, what holds and what held stand apart, and a draft says what it still needs', async () => {
    const page = await list({ [at]: { data: [short(2, { state: word('draft', 'Draft'), lacks: [{ key: 'owes', title: said('Which side owes it') }] }), short(1), short(3, { state: word('replaced', 'Replaced'), partner: 'Older mill' })], meta } });
    const text = read(page);
    for (const words of ['Drafts', 'They count nowhere', 'Still open: Which side owes it', 'In force', 'Rebate: Invented mill', 'Invented supply agreement, 4.1', 'No longer in force', 'Older mill']) assert.ok(text.includes(words), words);
    page.close();
});

test('a contract is read, and what was found is told in numbers', async () => {
    const sent = [];
    const page = await list({ [at]: { data: [], meta }, [`POST ${at}/papers/3/read`]: () => { sent.push(3); return { data: { made: 2, known: 1, thrown_away: 1 } }; }, [`${at}/papers/3`]: { data: { ...paper, why_not: null, sentences: [{ at: 40, words: 'Goods are delivered within ten days.', line: 4, page: 1, section: null }] } } });
    assert.match(read(page), /No term of a contract was written down yet/);
    await page.click('Read a contract');
    await page.fill('Contract', 3);
    await page.click('Read a contract', 1);
    const text = read(page);
    assert.deepEqual(sent, [3]);
    for (const words of ['New drafts: 2.', 'kept as they were: 1.', 'not in the passage: 1.']) assert.ok(text.includes(words), words);
    page.close();
});

test('a draft is made of a sentence the rules did not find', async () => {
    const sent = [];
    const page = await open('/enterprise/agreements?entity=7&paper=3', { [at]: { data: [], meta }, [`${at}/papers/3`]: { data: { ...paper, why_not: null, sentences: [{ at: 40, words: 'Goods are delivered within ten days.', line: 4, page: 1, section: null }] } }, [`POST ${at}/papers/3/write`]: ({ body }) => { sent.push(body); return { data: short(9) }; }, [`${at}/9`]: { data: draft({ id: 9 }) } });
    assert.ok(!read(page).includes('Goods are delivered'), 'All of the text is read when somebody asks for it.');
    await page.click('Show the whole text');
    assert.match(read(page), /Goods are delivered within ten days/);
    await page.click('Make a draft');
    await page.fill('What it is about', 'payment');
    await page.click('Make it');
    page.close();
    assert.deepEqual(sent, [{ at: 40, kind: 'payment' }]);
});

test('a term stands beside its passage, with what it came to and every order under it', async () => {
    const text = read(await one(whole()));
    for (const words of [
        'An annual rebate of 5% once purchases exceed KWD 100,000.', 'page 2, line 12', 'Above 100,000 KWD: 5%', 'A year', 'Second Person', 'Worked out', '5,400', 'Credited', '4,400', 'The year still runs.', 'PO-1', 'PO-2 ', '(went back)', 'Cancelled: 1', 'PO-3',
        'For 2025 less was credited', 'Ask for the rest.', 'Ask until', 'somebody qualified', 'Nobody was written to', 'For 1 orders nobody says the country.', 'CN-1',
    ]) assert.ok(text.includes(words.trim()), words);
});

test('what was credited stands also where nothing could be worked out, and the other way round', async () => {
    const of = async (over) => read(await one(whole({ beside: [], credits: [], reckoning: { why: null, periods: [period({ open: null, ...over })] } })));
    assert.match(await of({ worked_out: null, credited: kwd('1000') }), /Credited\s*1,000/);
    assert.match(await of({ worked_out: kwd('5400'), credited: null }), /Worked out\s*5,400/);
});

test('a draft is changed field by field, and what was cleared is said to be open', async () => {
    const sent = [];
    const page = await one(draft(), { [`PUT ${at}/1`]: ({ body }) => { sent.push(body); return { data: draft({ version: 3 }) }; } });
    assert.ok(!read(page).includes('What it has come to'));
    await page.click('Change');
    await page.fill('Percent', '6');
    // A step says one thing of three, so the boxes of the other two are gone.
    assert.ok(!page.text().includes('Fixed amount') && !page.text().includes('For each piece'));
    await page.fill('Counted over', 'quarter');
    await page.fill('Days to ask afterwards', '');
    await page.click('Save the draft');
    page.close();
    assert.equal(sent.length, 1);
    assert.deepEqual(sent[0].body, { steps: [{ from: '100000', percent: '6', is_over: true }], measure: 'amount', by: 'quarter', currency: 'KWD' });
    assert.deepEqual([sent[0].version, sent[0].supplier, sent[0].claim_days, sent[0].notice_days, sent[0].owes], [2, 8, null, '30', 'they']);
});

test('a number that is not in the passage is named before somebody asks for the second look', async () => {
    const sent = [];
    const page = await one(draft({ not_in_passage: ['7'] }), { [`POST ${at}/1/ask`]: ({ body }) => { sent.push(body); return { data: draft({ approval_id: 6, state: word('asked', 'Waits') }) }; } });
    assert.match(read(page), /not in the passage: 7\. Look again/);
    await page.click('Ask for a second look');
    assert.match(read(page), /Whoever verifies is told so/);
    await page.click('Ask for a second look', 1);
    page.close();
    assert.deepEqual(sent, [{ version: 2 }]);

    const lacking = await one(draft({ lacks: [{ key: 'owes', title: said('Which side owes it') }] }));
    assert.ok(!read(lacking).includes('Ask for a second look'), 'What is not whole is not asked about.');
    lacking.close();
});

test('a draft whose words are gone says so and is not asked about', async () => {
    const page = await one(draft({ not_in_passage: null, passage: { words: null, line: 12, page: 2, section: '4.1' } }));
    assert.match(read(page), /words of the contract are not kept any more/);
    assert.ok(!read(page).includes('Ask for a second look'));
    page.close();
});

test('what the other side credited is entered from its paper and never worked out', async () => {
    const sent = [];
    const page = await one(whole(), { [`POST ${at}/1/credits`]: ({ body }) => { sent.push(body); return { data: whole() }; } });
    await page.click('Enter a credit');
    await page.fill('Number of the paper', 'CN-2');
    await page.fill('Its day', '2026-05-30');
    await page.fill('Amount before tax', '400');
    await page.click('Enter a credit', 1);
    page.close();
    assert.deepEqual(sent, [{ for: '2026-06-01', number: 'CN-2', on: '2026-05-30', amount: '400', currency: 'KWD', tax: 'net' }]);
});

test('whoever only reads is offered nothing to do, and is told of no draft', async () => {
    const page = await one(whole({ may_keep: false }));
    for (const words of ['Enter a credit', 'End it', 'Take back', 'Change']) assert.ok(!read(page).includes(words), words);
    page.close();
    const all = await list({ [at]: { data: [short(1)], meta: { ...meta, may_keep: false, papers: [] } } });
    assert.ok(!read(all).includes('Read a contract'));
    all.close();
});

test('both pages speak Arabic too', async () => {
    const all = await list({ [at]: { data: [short(1)], meta } }, { locale: 'ar' });
    for (const words of ['ما تعد به العقود', 'سارية', 'ع Rebate']) assert.ok(read(all).includes(words), words);
    all.close();
    const page = await one(whole(), {}, { locale: 'ar' });
    for (const words of ['ما يقوله العقد', 'المحسوب', 'المضاف إلى الحساب', 'ينظر فيه شخص مؤهل', 'ع Cancelled']) assert.ok(read(page).includes(words), words);
    page.close();
});

test('a supplier is looked for by the words typed, and the articles a term names by their numbers', async () => {
    const [partners, articles] = [[], []];
    const page = await one(draft({ supplier: null, body: { articles: [5, 9] } }), {
        [`${at}/choices`]: { data: { ...choices.data, forms: { rebate: [field('articles', 'Articles', 'articles')] } } },
        [`${at}/partners`]: ({ query }) => { partners.push(query.get('search')); return { data: { suppliers: [{ value: 8, title: 'Second mill' }], sources: [] } }; },
        [`${at}/articles`]: ({ query }) => { articles.push(query.getAll('ids[]').join()); return { data: [{ value: 5, title: 'Rose soap' }, { value: 9, title: 'Zinc cream' }] }; },
    });
    await page.click('Change');
    assert.deepEqual(articles, ['5,9']);
    assert.ok(page.text().includes('Zinc cream'));
    await page.fill('Supplier', 'mill');
    await page.until(() => partners.length > 0);
    assert.deepEqual(partners, ['mill']);
    assert.ok(page.text().includes('Second mill'));
    page.close();
});

test('with no term at all a reader is told what is so for them, and whoever writes them gets the next step', async () => {
    const may = await list({ [at]: { data: [], meta: { ...meta, papers: [] } } });
    assert.match(read(may), /A contract has to stand in the archive of the company first/);
    may.close();
    const reader = await list({ [at]: { data: [], meta: { ...meta, may_keep: false, papers: [] } } });
    assert.match(read(reader), /There is no term of a contract here that you may read/);
    assert.doesNotMatch(read(reader), /was written down yet|archive/);
    reader.close();
});

test('a term that waits for a second person is told as that, with its contract and its days, where none holds yet', async () => {
    const page = await list({ [at]: { data: [short(2, { state: word('asked', 'Waits for a second person'), approval_id: 4 })], meta } });
    const text = read(page);
    page.close();
    for (const words of ['Waits for a second person', 'Invented supply agreement, 4.1', 'Jan 1, 2026 to Dec 31, 2026']) assert.ok(text.includes(words), words);
    assert.ok(!text.includes('ask somebody else for a second look'), text);
});

test('a draft that lacks something and whose words are gone says both', async () => {
    const page = await one(draft({ lacks: [{ key: 'owes', title: said('Which side owes it') }], not_in_passage: null }));
    const text = read(page);
    page.close();
    for (const words of ['Still open: Which side owes it', 'The words of the contract are not kept any more']) assert.ok(text.includes(words), words);
});
