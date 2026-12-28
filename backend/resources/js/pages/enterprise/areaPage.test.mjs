/* An area with pages the server tells: its contents, which one opens, what goes along, and what does not. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../testing/openPage.mjs';
import { enterpriseCenter } from '../../testing/enterprise.mjs';
import { answerOf, plain } from '../../testing/enterpriseViews.mjs';

const VIEWS = ['sales', 'orders', 'makers'].map((name) => ({ ...answerOf('figures').data.view, key: `commerce.${name}`, title: { key: 'x', text: `Page of ${name}`, text_ar: `صفحة ${name}` }, fits: name !== 'makers' }));
const INVENTED = /^\/enterprise\/views|^\/reports\/schedules/;
async function open(path, { views = VIEWS, over = {}, ...rest } = {}) {
    const answer = (key) => { const told = answerOf('figures'); told.data.view = { ...told.data.view, ...views.find((one) => one.key === key) }; told.data.view.key = key; return told; };
    const page = await openPage(path, {
        invented: INVENTED, ...rest,
        answers: {
            '/enterprise/center': enterpriseCenter({ areas: { commerce: { state: views.length ? 'ready' : 'empty', views } } }), '/enterprise/views': { data: { views, companies: [], left_out: [] } },
            ...Object.fromEntries(['commerce.sales', 'commerce.orders', 'commerce.makers'].map((key) => [`/enterprise/views/${key}`, answer(key)])), ...over,
        },
    });
    const links = () => page.all('nav').filter((one) => String(one.props.class).includes('pages__row') && one.props['aria-label'] === 'Pages of this area').flatMap((one) => one.all('a'));

    return { ...page, links, read: () => plain(page.text()), shown: () => page.asked.filter(({ path: at }) => at.startsWith('/enterprise/views/')) };
}

test('the first page opens, the others stand beside it, and one unusual for the business stands apart under more', async () => {
    const page = await open('/enterprise/commerce?entity=7');
    const row = page.links().map((one) => plain(one.text()));
    await page.click('More');
    const text = page.read();
    page.close();

    assert.deepEqual(row.slice(0, 3), ['Page of sales', 'Page of orders', 'What is meant about prices']);
    assert.match(text, /Unusual for this kind of business\s*Page of makers/);
    assert.deepEqual(page.shown().map(({ path }) => path), ['/enterprise/views/commerce.sales']);
    assert.equal(page.shown()[0].query.get('companies'), '7');
});

test('an address opens its page, two companies are asked together, and one page alone needs no contents', async () => {
    const page = await open('/enterprise/commerce?entities=7,8&view=commerce.orders&range=last_7_days', { locale: 'ar' });
    page.close();
    assert.deepEqual(page.shown().map(({ path, query }) => [path, query.get('companies'), query.get('range')]), [['/enterprise/views/commerce.orders', '7,8', 'last_7_days']]);

    const alone = await open('/enterprise/commerce?entity=7', { views: VIEWS.slice(0, 1) });
    const text = alone.read();
    alone.close();
    assert.doesNotMatch(text, /Page of sales\s*Page of|Pages of this area/);
});

test('a page of its own stands beside the views of its area, also where there is none yet, and only for whoever may open it', async () => {
    const beside = async (permissions) => {
        const page = await open('/enterprise/integrations?entity=7', { views: [], permissions });
        const links = page.links().map((one) => [plain(one.text()), one.getAttribute('href')]);
        page.close();

        return links;
    };

    assert.deepEqual(await beside(['enterprise.view', 'enterprise.connect']), [['Connectors of your own', '/enterprise/connectors/written'], ['Connect a system', '/enterprise/integrations/catalogue'], ['Servers of our own', '/enterprise/integrations/hosts'], ['Statements and tables', '/enterprise/integrations/files'], ['What happened', '/enterprise/events'], ['Messages of providers', '/enterprise/messages']]);
    // Whoever looks at the center sees which messages came and which connectors were written here, and only who connects sources brings files.
    assert.deepEqual(await beside(['enterprise.view']), [['Connectors of your own', '/enterprise/connectors/written'], ['Connect a system', '/enterprise/integrations/catalogue'], ['Servers of our own', '/enterprise/integrations/hosts'], ['What happened', '/enterprise/events'], ['Messages of providers', '/enterprise/messages']]);
});

test('what a page was narrowed to is not taken to another page, and the days are', async () => {
    const page = await open('/enterprise/commerce?entity=7&brand=brand:4&range=last_7_days');
    const [, orders] = page.links();
    const href = orders.getAttribute('href');
    page.close();

    assert.match(href, /view=commerce\.orders/);
    assert.match(href, /range=last_7_days/);
    assert.doesNotMatch(href, /brand/);
});

test('a page is planned as it was asked, and shown among the planned files under its own name', async () => {
    const page = await open('/enterprise/commerce?entity=7&view=commerce.orders&brand=brand:4&range=last_7_days', { over: { 'POST /reports/schedules': { data: { id: 1 } } } });
    await page.click('Make it regularly');
    await page.click('Save');
    const sent = page.asked.find(({ path, method }) => path === '/reports/schedules' && method === 'POST');
    page.close();

    assert.equal(sent.body.report, 'enterprise_view');
    assert.equal(sent.body.view, 'commerce.orders');
    assert.equal(sent.body.name, 'Page of orders');
    assert.deepEqual(sent.body.question, { range: 'last_7_days', tax_basis: 'excluding_tax', brand: 'brand:4' });
    assert.equal(sent.body.cadence, 'monthly');
});
