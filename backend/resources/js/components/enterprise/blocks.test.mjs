/*
 * Every block and every state of a view, drawn from the answers the server's own classes wrote. What is not known is
 * said and never a nought, a tone is a word besides its colour, and nothing of the server is left out in silence.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage, NOT_YET } from '../../testing/openPage.mjs';
import { answerOf, names, plain } from '../../testing/enterpriseViews.mjs';
import { KINDS } from '../../lib/enterprise/blocks.js';
import { layersOf } from '../../lib/enterprise/layers.js';
import { routes } from '../../router.js';

const { h, defineComponent } = await import('vue');
const ViewPage = (await import('./ViewPage.vue')).default;

/** The view alone, on a page of its own. */
let props = {};
routes.find(({ path }) => path === '/strategy').children.push({ path: '/strategy/probe-view', component: defineComponent({ setup: () => () => h(ViewPage, props) }), meta: { page: { of: 'center', takes: [] } } });
const AT = '/enterprise/views/example.sales';
async function open(answer, { at = '', view = 'example.sales', companies = '3', ...over } = {}) {
    props = { view, companies };
    const page = await openPage(`/strategy/probe-view${at}`, { invented: /^\/enterprise\//, answers: { '/strategy/center/companies': { data: [] }, [AT]: answer, ...over.answers }, ...over, ...(over.answers ? { answers: { '/strategy/center/companies': { data: [] }, [AT]: answer, ...over.answers } } : {}) });

    return { ...page, read: () => plain(page.text()), views: () => page.asked.filter(({ path }) => path === AT) };
}
const shown = async (name, over) => { const page = await open(answerOf(name), over); const text = page.read(); page.close(); return text; };

test('every kind of block and every state has its answer, and each is drawn in both languages', async () => {
    assert.deepEqual(KINDS.filter((kind) => !names.includes(kind)), []);

    for (const name of names) {
        for (const locale of ['en', 'ar']) {
            const { data } = answerOf(name);
            const text = await shown(name, { locale });

            for (const { title } of data.blocks) assert.ok(text.includes(locale === 'ar' ? title.text_ar : title.text), `${name}, ${locale}: ${text.slice(0, 200)}`);
            assert.doesNotMatch(text, /enterprise\.ground|strategy\.guard|undefined|NaN|\[object|null/, `${name}, ${locale}`);
        }
    }
});

test('a figure says what it was, whether that is good news, and why it is missing', async () => {
    const text = await shown('figures');

    assert.match(text, /184,250\.750\s*KWD/);
    assert.match(text, /\+15\.09%/);
    assert.match(text, /Before: 160,100\.000 KWD/);
    assert.match(text, /Contribution\s*Not available/);
    assert.match(text, /Contribution\s*:?\s*212 of the 1,482 orders/);
    assert.match(text, /171,000\.000 KWD to 198,000\.000 KWD/);
    assert.match(text, /4\.95%[\s\S]*\+0\.51 pts/);
});

test('a movement is written in its own unit', async () => {
    const answer = answerOf('figures');
    const { tiles } = answer.data.blocks[0];
    tiles[1].change = { state: 'ok', value: '2010.400', currency: 'KWD', decimals: 3 };
    tiles[2].change = { state: 'ok', value: 91 };
    const page = await open(answer);
    const text = page.read();
    page.close();

    assert.match(text, /\+2,010\.400 KWD/);
    assert.match(text, /\+91(?![\d.%])/);
    assert.doesNotMatch(text, /2,010\.40+%/);
});

test('two names beside one another are held apart as Arabic does', async () => {
    assert.match(await shown('beside', { locale: 'ar' }), /لم يصل، /);
});

test('activities that follow the same one stand in the same step', () => {
    const { activities, ways } = answerOf('paths').data.blocks[0];

    assert.deepEqual(layersOf(activities, ways).columns.map((column) => column.map(({ key }) => key)), [['placed'], ['packed', 'called_off'], ['sent'], ['delivered']]);
});

test('a line is broken where a week was not read, and the table says so', async () => {
    const page = await open(answerOf('course'));
    const text = page.read();

    assert.match(text, /November 2/);
    assert.match(text, /Not available/);
    assert.match(text, /The shop was not read in this week/);
    assert.match(text, /Sale of the season/);
    assert.doesNotMatch(text, /\s0\.000 KWD/);
    page.close();
});

test('a bar below nought keeps its sign, and one without a figure has no bar', async () => {
    const text = await shown('bars');

    assert.match(text, /−1,320\.500\s*KWD/);
    assert.match(text, /Example Cleanser[\s\S]*?Not available/);
    assert.match(text, /38 more products are not shown/);
});

test('a step of a funnel that nobody measures says so, and no share is given over it', async () => {
    const text = await shown('funnel');

    assert.match(text, /Put in the basket\s*Not available/);
    assert.match(text, /51\.03% of the step before/);
    assert.equal(text.match(/of the step before/g).length, 1);
});

test('a cohort tells a month that has not come from one nobody measured', async () => {
    const text = await shown('cohorts');

    assert.match(text, /Not come yet/);
    assert.match(text, /Not known/);
});

test('a cohort of which it is not known who stayed says from how many to how many', async () => {
    const answer = answerOf('cohorts');
    const { rows } = Object.values(answer.data.blocks ?? answer.data.view.blocks).find(({ kind }) => kind === 'cohorts');
    const at = rows[0].values.findLastIndex((one) => one !== null);
    rows[0].values[at] = { state: 'range', value: null, low: '40.000000', high: '60.000000', basis: 'Nobody tells of some.', meta: { unit: 'percent' } };
    const page = await open(answer);

    assert.match(page.read(), /40\D+60/);
    page.close();
});

test('a table writes each cell by its kind, and asks the server for another order and another page', async () => {
    const page = await open(answerOf('table'), { at: '?sort=amount' });

    assert.match(page.read(), /1,048,576\.125\s*KWD/);
    assert.match(page.read(), /Waits for payment/);
    assert.match(page.read(), /Sum\s+1,048,618\.625/);
    assert.equal(page.views()[0].query.get('sort'), 'amount');

    await page.click(page.read().match(/^Amount.*$/m)[0]);
    assert.equal(page.views().at(-1).query.get('sort'), '-amount');

    await page.click('Next');
    assert.equal(page.views().at(-1).query.get('page'), '2');
    assert.equal(page.views().at(-1).query.get('sort'), '-amount');
    page.close();
});

test('a column that says the same thing on every row is said once under the table, and leaves the grid', async () => {
    const answer = answerOf('table');
    const block = answer.data.blocks[0];
    for (const row of block.rows) row.cells.read_at = '2026-12-21T03:00:00+00:00';
    const page = await open(answer);
    const text = page.read();
    page.close();

    assert.match(text, /Read at: Dec 21, 2026, \d{1,2}:\d\d( [AP]M)?, on every row here\./);
    // The column is gone from the head of the table, and no row prints the moment again.
    const table = text.slice(text.indexOf('Order'), text.indexOf('Read at:'));
    assert.doesNotMatch(table, /^Read at$/m);
    assert.doesNotMatch(table, /Dec 21, 2026/);
});

test('a column that says one thing on most rows says it once, and only the rows that differ print theirs', async () => {
    const answer = answerOf('table');
    const block = answer.data.blocks[0];
    const paid = block.rows[0].cells.state;
    const waits = block.rows[1].cells.state;
    block.rows = [0, 1, 2, 3, 4].map((at) => ({
        key: `o${at}`, link: null, tone: null,
        cells: { ...block.rows[0].cells, order: `100${at}`, state: at === 4 ? waits : paid },
    }));
    const page = await open(answer);
    const text = page.read();
    page.close();

    // Said once, with its column's own name, and the column stays because one row differs.
    assert.match(text, /State: Paid, where a row does not say otherwise\./);
    assert.match(text, /Waits for payment/);
    // The four rows that agree no longer print it; the one that differs does.
    assert.equal(text.match(/Waits for payment/g).length, 1);
});

test('a table of one row is read as what it says, with every word and figure of it', async () => {
    const answer = answerOf('table');
    const block = answer.data.blocks[0];
    Object.assign(block, { rows: block.rows.slice(0, 1), all: 1, page: 1, pages: 1, sums: {} });
    const page = await open(answer);
    const text = page.read();
    page.close();

    for (const { key, title } of block.columns) if (block.rows[0].cells[key]) assert.ok(text.includes(title.text), title.text);
    assert.match(text, /42\.500\s*KWD/);
});

test('rows of which there is nothing are named once under the table, and stay rows where only one is so', async () => {
    const answer = answerOf('table');
    const block = answer.data.blocks[0];
    const [figure] = block.columns.filter(({ type }) => type === 'figure');
    const nought = (order) => ({ key: order, link: null, tone: null, cells: { ...Object.fromEntries(block.columns.map(({ key }) => [key, null])), order, [figure.key]: { ...block.rows[0].cells[figure.key], value: '0.000' } } });
    const read = async (rows) => { Object.assign(block, { rows, all: rows.length, page: 1, pages: 1, sums: {} }); const page = await open(answer); const text = page.read(); page.close(); return text; };
    const own = block.rows.slice(0, 2);

    assert.match(await read([...own, nought('empty 1'), nought('empty 2')]), /None in: empty 1, empty 2\./);
    assert.doesNotMatch(await read([...own, nought('empty 1')]), /None in/);
});

test('ways that were not planned are told in words, and the better of two things only where the server says which', async () => {
    // What nobody planned stands first, the word beside its name and its number after it; that the others went as planned is said once.
    const paths = await shown('paths');
    assert.match(paths, /Handed over, then Packed\s+Not planned\s+47/);
    assert.equal(paths.match(/All others were gone as planned/g)?.length, 1);
    assert.ok(paths.lastIndexOf('Not planned') < paths.indexOf('All others were gone as planned'));
    assert.equal((await shown('beside')).match(/Better/g).length, 2);
});

test('nothing there, nothing connected, partly there and old are four things', async () => {
    assert.match(await shown('state_empty'), /Nothing happened in these days/);
    assert.match(await shown('state_unavailable'), /Nothing is connected for this yet[\s\S]*No shop is connected to this company yet[\s\S]*Connect a shop|Nothing is connected for this yet[\s\S]*No shop is connected/);
    // The state of the data is a word in the command bar, with how many things there are to know; each of them is one press away.
    const page = await open(answerOf('state_partial'));
    assert.match(page.read(), /Partly there[\s\S]*5 things to know/);
    await page.click('Partly there, 5 things to know');
    const partial = page.read();
    page.close();
    assert.match(partial, /The bank has sent nothing for 23 days/);
    assert.match(partial, /Sales at the counter are not in these figures/);
    assert.match(partial, /for somebody with further access:\s*Margin by product/);
    assert.match(partial, /Example Retail: The center is off for this company/);
    assert.match(await shown('state_stale'), /Out of date/);
});

test('a page of no days does not send its reader to other days, but says what is not there yet and where it is made', async () => {
    const { data } = answerOf('state_empty');
    const none = { ...data, gaps: [{ key: 'enterprise_trust.report.none', text: 'No report has been made yet.', text_ar: 'لم يُعد بعد تقرير.', block: null }] };
    const told = { data: { ...none, view: { ...data.view, is_of_days: false } } };

    const own = await shown('state_empty', { answers: { [AT]: told } });
    assert.match(own, /No report has been made yet/);
    assert.doesNotMatch(own, /other days|these days/);
    const page = await open(told, { view: 'data.report_made', answers: { '/enterprise/views/data.report_made': told } });
    assert.match(page.read(), /No report has been made yet[\s\S]*made on the page of reports[\s\S]*Open the reports/);
    page.close();
});

test('nothing that fits is not nothing there, and the choice can be taken back', async () => {
    const page = await open(answerOf('state_empty'), { at: '?source=5' });
    assert.match(page.read(), /Nothing fits what is chosen/);

    await page.click('Clear what is chosen');
    assert.equal(page.views().at(-1).query.get('source'), null);
    assert.match(page.read(), /Nothing happened in these days/);
    page.close();
});

test('what is chosen goes to the server with the companies of the center, and stands in the address', async () => {
    const page = await open(answerOf('figures'), { companies: '3,5' });
    assert.equal(page.views()[0].query.get('companies'), '3,5');

    await page.fill('Compare', 'last_year');
    await page.fill('Days', 'last_7_days');
    const asked = page.views().at(-1).query;
    assert.deepEqual([asked.get('against'), asked.get('range'), asked.get('companies')], ['last_year', 'last_7_days', '3,5']);
    page.close();
});

test('a closed view says so and is no error, one that broke can be asked again, and one being read is a skeleton', async () => {
    const closed = await open(() => new Response(JSON.stringify({ error: 'forbidden', message: 'This needs a further permission.' }), { status: 403 }));
    assert.doesNotMatch(closed.read(), /Try again/);
    closed.close();

    const broken = await open(() => new Response(JSON.stringify({ message: 'x' }), { status: 500 }));
    await broken.click('Try again');
    assert.equal(broken.views().length, 2);
    broken.close();

    const strange = await open(() => new Response(JSON.stringify({ message: 'x' }), { status: 422 }), { at: '?brand=9' });
    assert.match(strange.read(), /This address asks for something this page does not have/);
    await strange.click('Show the page without it');
    assert.equal(strange.views().at(-1).query.get('brand'), null);
    strange.close();

    const waits = await open(NOT_YET);
    assert.doesNotMatch(waits.read(), /Not available|Days|Complete/);
    waits.close();
});

test('a block of a newer server is named and not left out', async () => {
    const answer = answerOf('leads');
    answer.data.blocks[0] = { ...answer.data.blocks[0], kind: 'a_kind_to_come' };

    const text = await shown('leads').then(() => open(answer).then((page) => { const read = page.read(); page.close(); return read; }));
    assert.match(text, /From here[\s\S]*needs a newer version/);
});

const failing = (status, message = 'x') => new Response(JSON.stringify({ error: 'x', message }), { status });
/** Those of the question: the kind of a file belongs to the answer. */
const selects = (page) => page.all('select').filter((one) => one.props['aria-label'] !== 'Kind of file').length;

test('what there is to choose stays while another period is read and where it fails, and goes with its companies and with the right', async () => {
    let answer = answerOf('figures');
    const page = await open(() => answer);
    const before = selects(page);
    assert.ok(before >= 3);

    answer = NOT_YET;
    await page.fill('Days', 'this_year');
    assert.equal(selects(page), before);
    assert.doesNotMatch(page.read(), /184,250\.750/, 'no figure of the days before stands under these');

    answer = failing(500);
    await page.fill('Days', 'last_year');
    assert.match(page.read(), /Try again/);
    answer = answerOf('figures');
    await page.fill('Days', 'last_7_days');
    assert.match(page.read(), /184,250\.750/);

    answer = failing(403);
    await page.fill('Days', 'last_14_days');
    assert.doesNotMatch(page.read(), /Compare/);
    page.close();
});

test('the address says everything that was asked, also what was chosen on another page', async () => {
    const page = await open(answerOf('figures'));
    assert.deepEqual({ ...page.where().query }, { view: 'example.sales', range: 'last_30_days', currency: 'own', tax_basis: 'excluding_tax' });
    assert.equal(page.views().length, 1, 'saying it asks nothing again');
    assert.equal(page.views()[0].query.get('currency'), null, 'the server is not asked for a currency of that name');

    await page.fill('Days', 'this_year');
    await page.fill('Tax', 'including_tax');
    await page.fill('Currency', 'KWD');
    const { range, currency, tax_basis: tax } = page.where().query;
    assert.deepEqual([range, currency, tax], ['this_year', 'KWD', 'including_tax']);
    await page.fill('Tax', 'excluding_tax');
    assert.equal(page.where().query.tax_basis, 'excluding_tax');
    page.close();
});

test('an address outweighs what its reader chose before, each amount in its own currency and without tax among it', async () => {
    const page = await open(answerOf('figures'));
    await page.fill('Tax', 'including_tax');
    await page.fill('Currency', 'KWD');
    assert.equal(page.views().at(-1).query.get('currency'), 'KWD');

    await page.go('/strategy/probe-view?range=last_7_days&currency=own&tax_basis=excluding_tax');
    const asked = page.views().at(-1).query;
    page.close();
    assert.deepEqual([asked.get('range'), asked.get('currency'), asked.get('tax_basis')], ['last_7_days', null, 'excluding_tax']);
});

test('a choice that is not there for its reader is told as that and taken back at once, and so is a page', async () => {
    const page = await open((request) => (request?.query?.get('brand') ? failing(404) : answerOf('figures')), { at: '?brand=9' });
    assert.match(page.read(), /What this link chose is not here for you/);
    assert.doesNotMatch(page.read(), /Try again|Something went wrong/);
    await page.click('Clear what is chosen');
    assert.match(page.read(), /184,250\.750/);
    page.close();

    const none = await open(() => failing(404), { at: '?view=example.sales' });
    assert.match(none.read(), /This page is not here for you[\s\S]*Open the first page here/);
    none.close();
});

test('rows that end before the page that is asked are no empty table, and the last page there is stays in reach', async () => {
    const answer = answerOf('table');
    answer.data.blocks[0] = { ...answer.data.blocks[0], rows: [], page: 9, pages: 3 };
    const page = await open(answer, { at: '?page=9' });
    assert.match(page.read(), /These rows end before this page/);
    assert.doesNotMatch(page.read(), /There is nothing to show here/);

    await page.click('Previous');
    assert.equal(page.views().at(-1).query.get('page'), '3');
    page.close();
});

test('a page of which nothing is open to its reader names the further right, and what was chosen in vain can be cleared', async () => {
    const closed = await shown('state_withheld');
    assert.match(closed, /Not open to you[\s\S]*This page needs further access[\s\S]*Margin by product/);
    assert.doesNotMatch(closed, /CompleteRests|Nothing happened|Make a file/);
    assert.match(await shown('state_unavailable', { at: '?source=5' }), /Nothing has come in yet from what you chose[\s\S]*Clear what is chosen/);
});

test('of what is known by its day alone no hour is told', async () => {
    const text = await shown('timeline');
    assert.match(text, /December 20, 2026\s*The bank sent a paper|Dec 20, 2026\s*The bank sent a paper/);
    assert.match(text, /2026\s*\d{1,2}:\d{2}[^\n]*\s*(?:Act|Needs|A payout)/);
});

test('an axis says what it is counted in, and a second measure that is missing says why', async () => {
    const units = async (name) => { const page = await open(answerOf(name), { locale: 'ar' }); const said = page.all('p').filter((one) => one.props.class?.includes('unit')).map((one) => plain(one.text()).trim()); page.close(); return said; };
    assert.deepEqual([await units('course'), await units('steps')], [['KWD'], ['KWD']]);
    assert.match(await shown('points'), /Spent, KWD/);

    const answer = answerOf('bars');
    answer.data.blocks[0].bars[0].beside = { state: 'unavailable', value: null, reason: 'data_not_available', detail: 'Nobody told the net sales of it.', detail_ar: 'لم تُذكر مبيعاته الصافية.' };
    const page = await open(answer);
    assert.match(page.read(), /Of net sales:?\s*Nobody told the net sales of it/);
    page.close();
});

test('where there is little room the choices stand behind one line that says what is set, and the file at the end', async () => {
    const first = await open(answerOf('figures'));
    const piece = Object.getPrototypeOf(first.all('div')[0]);
    first.close();
    Object.defineProperty(piece, 'clientWidth', { configurable: true, get: () => 343 });
    try {
        const page = await open(answerOf('figures'), { at: '?range=this_year&against=previous&tax_basis=including_tax' });
        const line = page.all('button').find((one) => one.props['aria-expanded'] !== undefined && /Filters/.test(one.text()));
        assert.match(plain(line.text()), /This year, 2 filters set/);
        assert.equal(line.props['aria-expanded'], 'false');
        await page.fire(line, 'click');
        assert.equal(line.props['aria-expanded'], 'true');
        const text = page.read();
        assert.ok(text.indexOf('Make a file') > text.indexOf('184,250.750'));
        page.close();
    } finally {
        delete piece.clientWidth;
    }
});

test('a sentence of the page with the names of others in it runs the way the page does', async () => {
    const answer = answerOf('trust');
    answer.data.blocks[0].sources[0].name = { key: 'x', text: 'Odoo, Example Retail', text_ar: 'Odoo، شركة المثال' };
    const page = await open(answer, { locale: 'ar' });
    assert.match(page.read(), /Odoo، شركة المثال/);
    assert.ok(!page.all('bdi').some((one) => plain(one.text()).includes('Odoo،')), 'a fence of its own would take its way from its first letter');
    page.close();
});

test('where the books alone are connected and the view tells something of them, that leads, and what is not connected stands under it', async () => {
    const answer = answerOf('figures');
    const missing = answerOf('state_unavailable').data;
    answer.data.state = 'unavailable';
    answer.data.gaps = missing.gaps;
    answer.data.coverage = missing.coverage;
    const page = await open(answer);
    const text = page.read();
    assert.equal(page.all('.no-answer').length, 0);
    const label = answer.data.blocks.find(({ tiles }) => tiles?.length > 0).tiles[0].title.text;
    assert.ok(text.includes(label) && text.indexOf(label) < text.indexOf('Nothing is connected for this yet'), 'what is known is said first');
    assert.match(text, /Nothing is connected for this yet[\s\S]*No shop is connected/);
    assert.ok(page.all('.on-signal').length <= 1);
    page.close();
});

test('a sentence that stands alone is said where the page has nothing, is withheld or is not connected as well', async () => {
    for (const name of ['state_unavailable', 'state_empty', 'state_withheld']) {
        const answer = answerOf('said');
        const { state, coverage, gaps } = answerOf(name).data;
        Object.assign(answer.data, { state, coverage, gaps });
        answer.data.blocks = answer.data.blocks.filter(({ kind }) => kind === 'said').slice(0, 1);
        const page = await open(answer);
        const text = page.read();
        page.close();
        for (const { said } of answer.data.blocks[0].sentences) assert.ok(text.includes(plain(said.text)), `${state}: ${said.text}`);
    }
});

test('what one row does not know is named under it', async () => {
    const answer = answerOf('table');
    const block = answer.data.blocks[0];
    Object.assign(block, { rows: [structuredClone(block.rows[0])], all: 1, page: 1, pages: 1, sums: {} });
    const column = block.columns.slice(1).find(({ type }) => type !== 'figure');
    block.rows[0].cells[column.key] = null;
    const page = await open(answer);
    const text = page.read();
    page.close();
    assert.match(text, new RegExp(`Not known:[^.]*${column.title.text}`));
});

test('the lime says what each way is for, and why a figure of a table it tells whole is missing or what it rests on', async () => {
    const Needs = (await import('./opening/OpeningNeeds.vue')).default;
    const { show } = await import('../../testing/drawings.mjs');
    const say = (text) => ({ key: 'invented', text, text_ar: text });
    const row = (key, metric) => ({ key, link: null, tone: null, cells: { name: say(key), amount: metric } });
    const columns = [{ key: 'name', type: 'words', title: say('What') }, { key: 'amount', type: 'figure', title: say('Amount') }];
    const rows = [row('Invented bill', { state: 'unavailable', value: null, reason: 'x', detail: 'Nobody told the rate.', detail_ar: 'لم يذكر أحد السعر.' }), row('Other bill', { state: 'ok', value: '3', unit: 'count' })];
    const text = plain((await show(Needs, { block: { key: 'asks', kind: 'rows', title: say('Waits'), name: 'name', columns, says: null, beside: null, rows, isWhole: true } })).text());
    assert.match(text, /Nobody told the rate/);
    const leads = ['First way', 'Second way'].map((title) => ({ key: title, title: say(title), says: say(`${title} brings the days.`), link: '/strategy' }));
    const ways = plain((await show(Needs, { block: { key: 'begin', kind: 'leads', title: say('Begin'), says: null, leads } })).text());
    assert.match(ways, /First way brings the days/);
    assert.match(ways, /Second way brings the days/);
});

test('a part that is drawn whole at the head says why a figure of it is missing and what an estimate rests on', async () => {
    const Drawing = (await import('./opening/OpeningDrawing.vue')).default;
    const { show } = await import('../../testing/drawings.mjs');
    const say = (text) => ({ key: 'invented', text, text_ar: text });
    const stage = (key, value) => ({ key, title: say(key), value, share: null, link: null });
    const block = { key: 'way', kind: 'funnel', title: say('The way'), says: null, stages: [stage('Seen', { state: 'ok', value: '9', unit: 'count' }), stage('Asked', { state: 'unavailable', value: null, reason: 'x', detail: 'Nobody counts who asked.' }), stage('Bought', { state: 'ok', value: '2', unit: 'count' })] };
    const text = plain((await show(Drawing, { drawing: { kind: 'funnel', block, isWhole: true }, lead: { key: 'seen', value: null }, hue: 'teal' })).text());
    assert.match(text, /Nobody counts who asked/);
});

test('where figures are nought and one is not known, the page does not say that none of it is there, and says what is said of them', async () => {
    const answer = (last) => {
        const given = answerOf('figures');
        const block = given.data.blocks.find(({ kind }) => kind === 'figures');
        const nought = { state: 'ok', value: '0', unit: 'count' };
        block.tiles = block.tiles.slice(0, 3).map((tile, at) => ({ ...tile, value: at === 2 ? last : nought, before: null, change: null, course: [], says: null }));
        block.says = { key: 'invented', text: 'Only the paid orders are in it.', text_ar: 'فيها الطلبات المدفوعة وحدها.' };
        given.data.blocks = [block];

        return given;
    };
    const read = async (last) => { const page = await open(answer(last), { locale: 'en' }); const text = page.read(); page.close(); return text; };
    const [partly, whole] = [await read({ state: 'unavailable', value: null, reason: 'x', detail: 'Nobody counts them.', detail_ar: 'لا يعدّها أحد.' }), await read({ state: 'ok', value: '0', unit: 'count' })];

    assert.match(partly, /None of this, as far as it is known/);
    assert.match(partly, /Nobody counts them/);
    assert.match(whole, /None of this (?:now|in these days)/);
    for (const text of [partly, whole]) assert.match(text, /Only the paid orders are in it/);
});
