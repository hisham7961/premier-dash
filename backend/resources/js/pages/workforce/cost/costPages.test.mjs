/* The costs of an office: what is told apart, what stands where nobody knows, and what each reader can press. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../../testing/openPage.mjs';
import { budgetSays, digitsFor, divisionSays, inBoxes, monthsOf } from '../../../lib/workforce/cost.js';
import { DIVISION, budgets, costAnswers, costOf, entries, load, nothingYet, overview } from '../../../testing/workforceCost.mjs';
import { GROUP, NOT_THERE_YET, holderOf } from '../../../testing/workforce.mjs';

const { h, defineComponent } = await import('vue');
const { default: CostOf } = await import('../../../components/workforce/shared/CostOf.vue');
const { default: WorkforcePage } = await import('../../../components/workforce/WorkforcePage.vue');
const { routes } = await import('../../../router.js');

routes.find(({ path }) => path === '/workforce').children.push({
    path: '/workforce/probe-cost', name: 'probe.cost', meta: { page: { of: 'office', takes: [], drawn: false } },
    component: defineComponent({ setup: () => () => h(WorkforcePage, { title: 'A task' }, () => h(CostOf, { what: 'order', id: 39 })) }),
});

const READS = ['workforce.view', 'workforce.view_costs'];
// The addresses of the costs are the server's since this piece, and go from here once `docs/openapi.json` names them.
const invented = new RegExp(`${NOT_THERE_YET.source}|/costs`);
const open = (path, answers = {}, over = {}) => openPage(path, { invented, answers: { ...costAnswers(21, answers), ...(over.beside ?? {}) }, permissions: over.permissions, locale: over.locale });
const costs = (answers, over) => open('/workforce/costs?office=21', answers, over);
const sent = (page, end) => page.asked.filter(({ path, method }) => method !== 'GET' && path.endsWith(end));
const refusal = (status, body) => () => new Response(JSON.stringify(body), { status, headers: { 'content-type': 'application/json' } });

test('charged, estimated and held stand apart, with the currency of the company beside them', async () => {
    const page = await costs();
    const text = page.text();

    assert.match(text, /Spent in March 2027/);
    assert.match(text, /Charged\n?.*20\.43 ?USD/);
    assert.match(text, /Estimated\n?.*0\.25 ?USD/);
    assert.match(text, /Held for calls under way\n?.*0\.50 ?USD/);
    assert.match(text, /About 6\.503 KWD, at the rate of Mar 18, 2027/);
    assert.match(text, /1 call has no bill yet/);
    assert.match(text, /The bills of 2 calls came late/);
    assert.match(text, /What storage costs is not measured/);
    assert.match(text, /While nothing happens no model is asked and nothing is paid/, 'the sentence of the server');
    page.close();
});

test('a limit says what is left and when it opens again, and one of a run counts nothing against it', async () => {
    const text = (await costs()).text();

    assert.match(text, /More than four fifths are used\.[\s\S]*3\.82 USD left until Apr 1, 2027/);
    assert.match(text, /Employee: Omar, Market Researcher, This month\s*Used up[\s\S]*It opens again on Apr 1, 2027/);
    assert.match(text, /0\.50 USD\s*Each run may take up to this/);
});

test('the month is looked ahead to with what it rests on, or not at all', async () => {
    const page = await costs();
    assert.match(page.text(), /Between 33\.00 USD and 44\.00 USD/);
    assert.match(page.text(), /301 calls over 14 whole days, from Mar 6, 2027 to Mar 19, 2027/);
    page.close();

    const early = await costs({ '/costs': nothingYet() });
    assert.match(early.text(), /too little real use so far/);
    assert.match(early.text(), /at least 7 whole days with 10 calls/);
    assert.match(early.text(), /Nothing is paid for in this office/);
    assert.match(early.text(), /Nothing was spent/);
    assert.doesNotMatch(early.text(), /0\.00 ?USD/, 'no row of noughts');
    early.close();
});

test('it is told apart by one thing at a time, and an inner name is never shown', async () => {
    const page = await open('/workforce/costs?office=21&by=order');
    assert.match(page.text(), /Look at the margin/);
    assert.match(page.text(), /No task\n/, 'what belongs to no task is told as that');
    const row = page.all('tr').find((one) => one.text().includes('Look at the margin'));
    await page.fire(row, 'click');
    assert.deepEqual([page.where().path, page.where().query.of_order], ['/workforce/costs/lines', '39'], 'to its calls');
    page.close();

    const purposes = await open('/workforce/costs?office=21&by=purpose');
    assert.match(purposes.text(), /Another purpose/);
    assert.doesNotMatch(purposes.text(), /an_inner_name/);
    purposes.close();
});

test('another month is asked for by the address and shows no limit of today', async () => {
    const page = await open('/workforce/costs?office=21&month=2027-02', { '/costs': ({ query }) => overview({ period: { month: query.get('month'), from: '2027-02-01', to: '2027-02-28', zone: 'Asia/Kuwait', now: '2027-03', first: '2027-01' } }) });
    assert.ok(page.asked.filter(({ path }) => /\/costs(\/by\/department)?$/.test(path)).every(({ query }) => query.get('month') === '2027-02'));
    assert.match(page.text(), /Spent in February 2027/);
    assert.doesNotMatch(page.text(), /Limits in force|What this month may come to|Waits for a budget/);
    page.close();
});

test('whoever may only read is offered no act', async () => {
    const reads = { '/costs': overview({ may: [], pays_for_something: false }), '/costs/budgets': budgets({ may: [], waiting: [], in_force: budgets().data.in_force.map((one) => ({ ...one, may: [] })) }), '/costs/entries': entries({ may: [] }) };
    const page = await costs(reads, { permissions: READS });
    assert.doesNotMatch(page.text(), /Set a budget|Change the division/);
    assert.match(page.text(), /See the budgets/);
    page.close();
    const all = await open('/workforce/costs/budgets?office=21', reads, { permissions: READS });
    assert.doesNotMatch(all.text(), /Set a budget|Ask for a budget|Approve|\nEnd\n|\nChange\n/);
    all.close();
    const lines = await open('/workforce/costs/lines?office=21', reads, { permissions: READS });
    assert.doesNotMatch(lines.text(), /Enter the bill/);
    lines.close();
});

test('a budget is approved by the fingerprint of what was read, and read again where it was changed', async () => {
    let first = true;
    const page = await open('/workforce/costs/budgets?office=21', { 'POST /costs/budgets/9/approve': () => {
        if (!first) return { data: {} };
        first = false;

        return refusal(422, { message: 'The budget was changed since it was asked for. Look at it again.', message_ar: 'تغيرت', problems: ['state_moved'], details: [{ code: 'state_moved', en: 'The budget was changed since it was asked for. Look at it again.', ar: 'تغيرت' }] })();
    } });
    const read = () => page.asked.filter(({ path, method }) => method === 'GET' && path.endsWith('/costs/budgets')).length;
    assert.equal(read(), 1);
    await page.click('Approve');
    await page.click('Approve');
    assert.equal(sent(page, '/budgets/9/approve')[0].body.digest, 'a'.repeat(64));
    assert.match(page.text(), /was changed since it was asked for/);
    assert.equal(read(), 2, 'what stands now is read');
    page.close();
});

test('an owner sets a budget in one step and anybody else asks for one', async () => {
    const owner = await open('/workforce/costs/budgets?office=21', { 'POST /costs/budgets/now': { data: {} } });
    await owner.click('Set a budget');
    await owner.fill('For a month', '12.5');
    await owner.fill('Why', 'Reports of the month');
    await owner.click('Set');
    assert.deepEqual(sent(owner, '/costs/budgets/now')[0].body, { scope: 'office', month_money: '12.5', currency: 'USD', when_near: 'go_on', because: 'Reports of the month', paid_sources: [], limits: {} });
    owner.close();

    const other = await open('/workforce/costs/budgets?office=21', { '/costs/budgets': budgets({ may: ['ask', 'bill'], in_force: [], waiting: [] }) });
    assert.match(other.text(), /Nothing is paid for until one is approved/);
    await other.click('Ask for a budget');
    assert.match(other.text(), /Nothing is paid until somebody else approves it/);
    other.close();
});

test('the bill of an estimated call is entered, and of no other', async () => {
    const page = await open('/workforce/costs/lines?office=21&of_deployment=12', {
        '/costs/entries': entries({ narrowed: [{ what: 'deployment', of: 12, name: 'Layla, Financial Analyst', name_ar: 'ليلى' }] }), 'PUT /costs/entries/902/bill': { data: {} },
    });
    assert.equal(page.asked.find(({ path }) => path.endsWith('/entries')).query.get('deployment'), '12');
    assert.match(page.text(), /Only AI employee: Layla, Financial Analyst/);
    assert.match(page.text(), /0\.000001/, 'a call that cost less than a cent did cost something');
    assert.match(page.text(), /Tokens not known/);
    assert.equal(page.text().match(/Enter the bill/g).length, 1);
    await page.click('Enter the bill');
    await page.fill('Amount in US dollars', '1.75');
    await page.fill('Where the bill can be found', 'Bill 9');
    await page.click('Record the bill');
    assert.deepEqual(sent(page, '/entries/902/bill')[0].body, { amount: '1.75', receipt: 'Bill 9' });
    page.close();
});

test('the workload says who has room and why something waits', async () => {
    const page = await open('/workforce/costs/load?office=21');
    const text = page.text();
    assert.match(text, /Open tasks\n9/);
    assert.match(text, /No room/);
    assert.match(text, /The budget of the employee has no room left for it/);
    assert.match(text, /Margins/);
    assert.match(text, /Not given to anybody/);
    page.close();
    const empty = await open('/workforce/costs/load?office=21', { '/costs/load': load({ open: 0, by_stage: {}, waiting: 0, waiting_since: null, overdue: 0, employees: [], next: [], waits_for_a_budget: [] }) });
    assert.match(empty.text(), /No task is open/);
    assert.match(empty.text(), /No AI employee is at work in this office yet/);
    empty.close();
});

test('a group sees its division, and changes it from a day on', async () => {
    const answers = { ...costAnswers(GROUP, { '/costs': overview({ division: DIVISION, may: ['divide'] }), 'POST /costs/division': overview() }) };
    const page = await openPage(`/workforce/costs?office=${GROUP}`, { invented, answers });
    assert.match(page.text(), /By parts you give, from Mar 15, 2027/);
    assert.match(page.text(), /Gulf Harbour\n2\n0\.83/);
    assert.match(page.text(), /Not divided\n?[\s\S]*1\.00/);
    await page.click('Change the division');
    await page.fill('Why', 'Alike');
    await page.click('Divide');
    assert.deepEqual(sent(page, '/costs/division')[0].body, { how: 'equal', from_on: '2027-03-20', because: 'Alike' });
    page.close();
});

const probe = (answers = {}, permissions = READS) => open('/workforce/probe-cost?office=21', { ...answers }, { beside: { '/auth/me': holderOf(['probe.cost', 'workforce.costs.lines'], { permissions }) } });

test('a task shows its own cost, and nothing of it to whoever may not see costs', async () => {
    const page = await probe();
    assert.match(page.text(), /12\.25 ?USD/);
    assert.match(page.text(), /With everything that was cut from this task/);
    assert.match(page.text(), /It has no limit of its own/);
    page.close();
    const free = await probe({ '/costs/of/order/39': costOf({ spent: { charged: '0.000000', estimated: '0.000000', held: '0.000000', total: '0.000000', not_billed: 0, billed_late: 0 }, used: { calls: 0, tokens: 0, pages: 0, searches: 0, seconds: 0, runs: 0 } }) });
    assert.match(free.text(), /Nothing was paid for it/);
    free.close();
    const other = await probe({}, ['workforce.view']);
    assert.doesNotMatch(other.text(), /What it cost/);
    assert.equal(other.asked.some(({ path }) => path.includes('/costs')), false);
    other.close();
});

test('refused and failed are said, and no figure stands in their place', async () => {
    const failed = await costs({ '/costs': refusal(500, { message: 'x' }) });
    assert.doesNotMatch(failed.text(), /USD|Nothing was spent/);
    assert.match(failed.text(), /Try again/);
    failed.close();
    const refused = await costs({ '/costs': refusal(403, { message: 'Not permitted' }) });
    assert.doesNotMatch(refused.text(), /USD|Try again/);
    refused.close();
});

test('in Arabic every figure is kept where it stands, on each page', async () => {
    for (const path of ['', '/budgets', '/lines', '/load']) {
        const page = await open(`/workforce/costs${path}?office=21`, {}, { locale: 'ar' });
        assert.deepEqual(page.driftingFigures(), [], path);
        assert.doesNotMatch(page.text(), /workforce\.cost\./, 'every word is there');
        assert.match(page.text(), /التكاليف/);
        page.close();
    }
});

test('amounts are told in the digits they need, and what a form holds becomes what the server reads', () => {
    assert.deepEqual([digitsFor('20.433341', '0.000000'), digitsFor('0.004200'), digitsFor('1', '0.000001'), digitsFor('0'), digitsFor()], [2, 4, 6, 2, 2]);
    assert.deepEqual(monthsOf({ first: '2026-11', now: '2027-02' }), ['2027-02', '2027-01', '2026-12', '2026-11']);
    const [office] = budgets().data.in_force;
    const boxes = inBoxes(office);
    assert.deepEqual([boxes.month_money, boxes.day_money, boxes.run_money], ['7.675', '1.228', '']);
    assert.deepEqual(budgetSays({ scope: 'deployment', target: '13', limits: boxes.limits }), { scope: 'deployment', target: 13, paid_sources: [], limits: { tokens: { month: 5_000_000 }, seconds: { run: 900 }, at_once: 3 } });
    assert.equal(budgetSays({ scope: 'role', target: 'financial_analyst' }).target, 'financial_analyst');
    assert.deepEqual(divisionSays({ how: 'by_parts', part_7: '1', part_8: '2', from_on: '2027-03-15', because: 'x' }), { how: 'by_parts', from_on: '2027-03-15', because: 'x', parts: { 7: 1, 8: 2 } });
});
