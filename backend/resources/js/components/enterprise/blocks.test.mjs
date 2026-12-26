/*
 * Every block and every state of a view, drawn from the answers the server's own classes wrote. What is not known is
 * said and never a nought, a tone is a word besides its colour, and nothing of the server is left out in silence.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage, NOT_YET } from '../../testing/openPage.mjs';
import { answerOf, names, plain } from '../../testing/enterpriseViews.mjs';
import { KINDS } from '../../lib/enterprise/blocks.js';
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

test('ways that were not planned are told in words, and the better of two things only where the server says which', async () => {
    assert.match(await shown('paths'), /Handed over, then Packed[\s\S]*?47[\s\S]*?Not planned/);
    assert.equal((await shown('beside')).match(/Better/g).length, 2);
});

test('nothing there, nothing connected, partly there and old are four things', async () => {
    assert.match(await shown('state_empty'), /Nothing happened in these days/);
    assert.match(await shown('state_unavailable'), /Nothing is connected for this yet[\s\S]*No shop is connected to this company yet[\s\S]*Connect a shop|Nothing is connected for this yet[\s\S]*No shop is connected/);
    const partial = await shown('state_partial');
    assert.match(partial, /Partly there/);
    assert.match(partial, /The bank has sent nothing for 23 days/);
    assert.match(partial, /Sales at the counter are not in these figures/);
    assert.match(partial, /for somebody with further access:\s*Margin by product/);
    assert.match(partial, /Example Retail: The center is off for this company/);
    assert.match(await shown('state_stale'), /Out of date/);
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
