/* The costs of an office: what is told apart, what stands where nobody knows, and what each reader can press. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../../testing/openPage.mjs';
import { budgetSays, digitsFor, divisionSays, inBoxes, monthsOf } from '../../../lib/workforce/cost.js';
import { DIVISION, budgets, costAnswers, costOf, entries, load, nothingYet, overview } from '../../../testing/workforceCost.mjs';
import { GROUP, holderOf } from '../../../testing/workforce.mjs';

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
const open = (path, answers = {}, over = {}) => openPage(path, { answers: { ...costAnswers(21, answers), ...(over.beside ?? {}) }, permissions: over.permissions, locale: over.locale });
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
    assert.match(text, /What was used again had cost .?1\.24.? ?USD.? on bills and .?0\.06.? ?USD.? by estimate/);
    assert.match(text, /Of 1 use nobody knows/);
    assert.match(text, /While nothing happens no model is asked and nothing is paid/, 'the sentence of the server');
    page.close();
});

test('a limit says what is left and when it opens again, and one of a run counts nothing against it', async () => {
    const text = (await costs({ '/costs': overview({ waits_for_a_budget: [], waits_for_a_budget_in_all: 0 }) })).text();

    assert.match(text, /This month\s*Opens again on Apr 1, 2027/, 'said once over the limits of the month');
    assert.match(text, /3\.82 USD left\s*[\d.]+\s*of [\d.]+ USD\s*More than four fifths are used\./);
    assert.match(text, /Employee: Omar, Market Researcher[\s\S]*[\d.]+ USD of [\d.]+ USD\s*[\s\S]*Used up/);
    assert.match(text, /Nearest its end\s*Employee: Omar, Market Researcher[\s\S]*It opens again on Apr 1, 2027/, 'the one that stops work first leads beside them');
    assert.match(text, /0\.50 USD\s*Each run may take up to this/);
    assert.equal(text.match(/Used up/g).length, 1, 'and is told once');

    const waiting = (await costs()).text();
    assert.match(waiting, /Waits for a budget\s*2[\s\S]*Set a budget/, 'where a task waits for money it stands there');
    assert.doesNotMatch(waiting, /Nearest its end/);
    assert.match(waiting, /Employee: Omar, Market Researcher\s*Used up\s*[\d.]+\s*of [\d.]+ USD/, 'and the limit stands among the others');
});

test('while nothing is used no limit is called the nearest its end, and what the office has left leads', async () => {
    const fresh = overview().data?.limits ?? overview().limits;
    const limits = fresh.filter(({ window, share }) => window === 'month' && share !== null).map((one) => ({ ...one, taken: '0', estimated: '0', left: one.limit, share: '0', state: 'open' }));
    const text = (await costs({ '/costs': overview({ limits, waits_for_a_budget: [], waits_for_a_budget_in_all: 0 }) })).text();

    assert.doesNotMatch(text, /Nearest its end|0\.0 ?%/);
    assert.match(text, /What is left\s*The whole office[\s\S]*Nothing of it is used yet\.[\s\S]*[\d.]+ ?USD\s*left until Apr 1, 2027/);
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

test('the month is taken away as a file in the way it is told apart on the page, by whoever may', async () => {
    const page = await open('/workforce/costs?office=21&by=model', { '/costs': overview({ may: ['file'] }), 'POST /costs/files': { data: { id: 3, format: 'pdf', status: 'completed', download_url: '/api/v1/exports/download/abc' } } }, { beside: { '/exports/download/abc': new Blob(['x']) } });
    await page.click('Take it as a file');
    assert.match(page.text(), /March 2027: the whole, told apart by Model\. Your rights are asked again/);
    await page.fill('Format', 'xlsx');
    await page.click('Make the file');
    assert.deepEqual(sent(page, '/costs/files')[0].body, { format: 'xlsx', by: 'model', month: '2027-03' });
    page.close();
    const reads = await costs({ '/costs': overview({ may: [] }) });
    assert.doesNotMatch(reads.text(), /Take it as a file/);
    reads.close();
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

test('a budget in force opens under its bar, with what it allows and what can be done with it', async () => {
    const page = await open('/workforce/costs/budgets?office=21');
    const [office] = budgets().data.in_force;
    assert.doesNotMatch(page.text(), /Change/);
    const row = page.all('button').find((one) => String(one.getAttribute?.('aria-expanded')) === 'false' && one.text().includes(office.name));
    await page.fire(row, 'click');
    assert.match(page.text(), /Pays: [\s\S]*Asked for by [\s\S]*End\s*Change/);
    page.close();
});

test('the calls stand on the days of their month, and those with no bill are one press away', async () => {
    const page = await open('/workforce/costs/lines?office=21');
    assert.match(page.text(), /No bill yet\s*1/);
    assert.ok(page.all('button').some((one) => /^Mar \d+, 2027: /.test(one.getAttribute?.('aria-label') ?? '')), 'a day tells its calls to whoever cannot see it');
    await page.fire(page.all('button').find((one) => one.text().includes('No bill yet')), 'click');
    assert.equal(page.where().query.state, 'estimated');
    page.close();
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
    assert.equal(page.text().match(/Correct the bill/g).length, 1, 'one that was entered by hand can be entered again');
    await page.click('Enter the bill');
    await page.fill('Amount in US dollars', '1.75');
    await page.fill('Where the bill can be found', 'Bill 9');
    await page.click('Record the bill');
    assert.deepEqual(sent(page, '/entries/902/bill')[0].body, { amount: '1.75', receipt: 'Bill 9' });
    page.close();
});

test('a wrong bill is put right, and whoever is no owner reads first that less is for one', async () => {
    const page = await open('/workforce/costs/lines?office=21', { 'PUT /costs/entries/901/bill': { data: {} } });
    await page.click('Correct the bill');
    assert.match(page.text(), /Both stay on record\. An amount below the one that counts now is entered by an owner/);
    page.close();
    const owner = await open('/workforce/costs/lines?office=21', { '/costs/entries': entries({ may: ['bill', 'bill_less'] }) });
    await owner.click('Correct the bill');
    assert.doesNotMatch(owner.text(), /is entered by an owner/);
    owner.close();
});

test('a count that a list does not show in full says so, and that work may be left out of it', async () => {
    const more = { waits_for_a_budget_in_all: 1053, may_be_more: true };
    const page = await open('/workforce/costs/load?office=21', { '/costs/load': load(more) });
    assert.match(page.text(), /Wait for a budget\n?1,053/);
    assert.match(page.text(), /Tasks that need a permission you do not hold are not counted here/);
    page.close();
    const month = await costs({ '/costs': overview(more) });
    assert.match(month.text(), /The first 2 of 1,053 are shown/);
    assert.match(month.text(), /Tasks that need a permission you do not hold are not counted here/);
    month.close();
});

test('a budget whose last day is over stands with the earlier ones, and one that waits too long says why nobody can approve it', async () => {
    const all = budgets().data;
    const page = await open('/workforce/costs/budgets?office=21', { '/costs/budgets': budgets({
        in_force: [], before: [{ ...all.in_force[0], state: 'ran_out', until: '2027-03-19', standing: [], may: [] }],
        waiting: [{ ...all.waiting[0], may: ['refuse'], cannot_begin: { en: 'The last day of the budget is over. Choose a later one.', ar: 'انقضى آخر يوم للميزانية.' } }],
    }) });
    assert.match(page.text(), /No budget is in force/);
    assert.match(page.text(), /The last day of the budget is over/);
    assert.doesNotMatch(page.text(), /\nApprove\n/);
    await page.click('Earlier budgets');
    assert.match(page.text(), /Its last day is over/);
    page.close();
});

test('the workload says who has room and why something waits', async () => {
    const page = await open('/workforce/costs/load?office=21');
    const text = page.text();
    assert.match(text, /Open tasks\n9/);
    assert.match(text, /No room/);
    assert.match(text, /The budget of the employee has no room left for it/);
    assert.match(text, /Nobody is named/);
    assert.doesNotMatch(text, /Margins/);
    const layla = page.all('button').find((one) => one.text().includes('Layla'));
    await page.fire(layla, 'click');
    assert.match(page.text(), /Under way 3, Wait 2\s*Open the page of this employee\s*Skills\s*Margins/, 'what one can do opens under the name, with what is on the table');
    page.close();
    const empty = await open('/workforce/costs/load?office=21', { '/costs/load': load({ open: 0, by_stage: {}, waiting: 0, waiting_since: null, overdue: 0, employees: [], next: [], waits_for_a_budget: [] }) });
    assert.match(empty.text(), /No task is open/);
    assert.match(empty.text(), /No AI employee is at work in this office yet/);
    empty.close();
});

test('a group that spent nothing begins with its first budget and may still say how it divides', async () => {
    const shares = DIVISION.shares.map((one) => ({ ...one, amount: '0.000000' }));
    const page = await openPage(`/workforce/costs?office=${GROUP}`, { answers: costAnswers(GROUP, { '/costs': { data: { ...nothingYet().data, may: ['ask', 'divide'], division: { ...DIVISION, rule: null, shares, undivided: '0.000000', total: '0.000000' } } } }) });
    for (const said of [/Nothing is paid for in this office/, /The costs of this office are not divided/, /Rosalie Trading/, /Gulf Harbour/]) assert.match(page.text(), said);
    assert.doesNotMatch(page.text(), /0\.00/, 'no row of noughts');
    assert.ok(page.all('button').some((one) => /Change the division/.test(one.text())));
    page.close();
});

test('a group sees its division, and changes it from a day on', async () => {
    const answers = { ...costAnswers(GROUP, { '/costs': overview({ division: { ...DIVISION, ahead: [{ ...DIVISION.rule, how: 'equal', from_on: '2027-04-01' }] }, may: ['divide'] }), 'POST /costs/division': overview() }) };
    const page = await openPage(`/workforce/costs?office=${GROUP}`, { answers });
    assert.match(page.text(), /By parts you give, from Mar 15, 2027/);
    assert.match(page.text(), /Gulf Harbour\n2\n0\.83/);
    assert.match(page.text(), /Not divided\n?[\s\S]*1\.00/);
    assert.match(page.text(), /From Apr 1, 2027: in equal parts/);
    const weights = page.all('svg').filter((one) => one.style?.flexGrow !== undefined).map((one) => Number(one.style.flexGrow)).slice(-3); // the band of the division stands last on the page
    assert.equal(weights.length, 3);
    assert.ok(Math.abs(weights.reduce((sum, one) => sum + one, 0) - 100) < 0.01, 'the pieces fill the band however small the amounts are');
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

test('a task shows what limits it in money, in counts and for each run, and that the whole above it has a limit', async () => {
    const its = (window, unit, limit, taken, left, state) => ({ budget: null, scope: 'order', target: 39, provider: null, name: 'This task', name_ar: 'هذه المهمة', when_near: null, window, unit, limit, taken, left, share: null, estimated: unit === 'money' ? '0.250000' : null, state, begins_again: null });
    const page = await probe({ '/costs/of/order/39': costOf({ limits: [
        its('whole', 'money', '15.000000', '12.250000', '2.750000', 'near'), its('whole', 'pages', 40, 40, 0, 'used_up'), its('run', 'seconds', 900, null, null, 'for_each_run'),
        { ...its('whole', 'money', null, null, null, 'not_shown'), target: null, name: 'The task it is a part of' },
    ] }) });
    const text = page.text();
    assert.match(text, /This task, in all\n[\s\S]*12\.25[\s\S]*15\.00/);
    assert.match(text, /2\.75 USD\u2069? left\./);
    assert.match(text, /This task, in all, pages read[\s\S]*40\n?[\s\S]*Nothing is left of it/);
    assert.match(text, /This task, one run, time\n15 minutes\nEach run may take up to this/);
    assert.match(text, /The task it is a part of\nIt has limits of its own/);
    assert.doesNotMatch(text, /It has no limit of its own/);
    page.close();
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
    assert.deepEqual([digitsFor('0.045', '0.0246', '0.0153'), digitsFor('0.055'), digitsFor('0.50'), digitsFor('1.2345')], [4, 3, 2, 2], 'what stands in rows comes to the sum beside it');
    assert.deepEqual(monthsOf({ first: '2026-11', now: '2027-02' }), ['2027-02', '2027-01', '2026-12', '2026-11']);
    const [office] = budgets().data.in_force;
    const boxes = inBoxes(office);
    assert.deepEqual([boxes.month_money, boxes.day_money, boxes.run_money], ['7.675', '1.228', '']);
    assert.deepEqual(budgetSays({ scope: 'deployment', target: '13', limits: boxes.limits }), { scope: 'deployment', target: 13, paid_sources: [], limits: { tokens: { month: 5_000_000 }, seconds: { run: 900 }, at_once: 3 } });
    assert.equal(budgetSays({ scope: 'role', target: 'financial_analyst' }).target, 'financial_analyst');
    assert.deepEqual(divisionSays({ how: 'by_parts', part_7: '1', part_8: '2', from_on: '2027-03-15', because: 'x' }), { how: 'by_parts', from_on: '2027-03-15', because: 'x', parts: { 7: 1, 8: 2 } });
});

test('changing a budget begins with its amount, and whose it is stays unless somebody opens it', async () => {
    const page = await open('/workforce/costs/budgets?office=21', { 'POST /costs/budgets/now': { data: {} } });
    const office = page.all('button').find((one) => String(one.getAttribute?.('aria-expanded')) === 'false' && one.text().includes('The whole office'));
    await page.fire(office, 'click');
    await page.click('Change');
    assert.match(page.text(), /Change this budget\s*The whole office\s*Now [\s\S]*7\.675[\s\S]*a month[\s\S]*For a month/);
    assert.match(page.text(), /Written already: For \(The whole office\)/);
    await page.fill('For a month', '9');
    await page.fill('Why', 'More is read');
    await page.click('Set');
    const [{ body }] = sent(page, '/costs/budgets/now');
    assert.equal(body.scope, 'office');
    assert.equal(body.month_money, '9');
    page.close();
});

test('a day stands once over its calls, and a month with nothing in it leads to the one before', async () => {
    const page = await open('/workforce/costs/lines?office=21');
    const days = page.all('time').filter((one) => /^\d{4}-\d\d-\d\d$/.test(one.getAttribute?.('datetime') ?? '')).map((one) => one.getAttribute('datetime'));
    assert.ok(days.length > 0);
    assert.equal(new Set(days).size, days.length, 'no day is said twice');
    page.close();

    const empty = await open('/workforce/costs/lines?office=21', { '/costs/entries': { ...entries(), data: [], meta: { ...entries().meta, total: 0 } } });
    assert.match(empty.text(), /Nothing was paid for in this month/);
    await empty.click('Show February 2027');
    assert.equal(empty.where().query.month, '2027-02');
    empty.close();

    const held = await open('/workforce/costs/lines?office=21&state=held', { '/costs/entries': { ...entries(), data: [], meta: { ...entries().meta, total: 0 } } });
    assert.match(held.text(), /No call of this kind was paid for in this month/);
    held.close();
});
