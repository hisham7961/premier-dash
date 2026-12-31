/* A part of a page of the center on a dashboard: the same answer, the days of the dashboard, and whom it leaves out. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { openPage } from '../../../testing/openPage.mjs';
import { enterpriseCenter } from '../../../testing/enterprise.mjs';
import { answerOf, plain } from '../../../testing/enterpriseViews.mjs';

await Promise.all([import('./PartOfAView.vue'), import('./WhichPart.vue')]);
const app = (name) => JSON.parse(readFileSync(new URL(`../../../../../../tools/screens/fixtures/${name}.json`, import.meta.url)));
const drawn = app('dashboard-render');
const VIEW = answerOf('figures');
VIEW.data.view.area = 'commerce';
const BLOCK = VIEW.data.blocks[0];
const PANEL = { id: 'w1', kind: 'enterprise_view', title: 'Ours', title_ar: null, width: 2, height: 2, state: 'panel', source: 'enterprise.view', companies: [1], range: { start: '2026-12-01', end: '2026-12-15' }, view: VIEW.data.view.key, block: BLOCK.key };
const AT = `/enterprise/views/${VIEW.data.view.key}`;
const catalogue = app('dashboard-catalogue');
catalogue.data = (Array.isArray(catalogue.data) ? catalogue.data : catalogue.data.widgets).concat({ key: 'enterprise_view', shape: 'panel', label: 'Part of a page', label_ar: 'جزء من صفحة', description: 'A part', description_ar: 'جزء', permitted: true, size: { w: 2, h: 2 } });

async function open(panel = {}, center = enterpriseCenter(), more = {}, view = VIEW) {
    const page = await openPage('/dashboards', {
        invented: /^\/enterprise\/views/, ...more,
        answers: {
            '/analytics/metrics': { data: [] }, '/dashboards': app('dashboards'), '/dashboards/catalogue': catalogue, '/dashboards/1': app('dashboard-show'), '/enterprise/center': center, [AT]: view,
            '/enterprise/views': { data: { views: [VIEW.data.view], companies: [], left_out: [] } },
            '/dashboards/1/render': { ...drawn, data: { ...drawn.data, widgets: [{ ...PANEL, ...panel }] } },
        },
    });
    await page.settle();

    return { ...page, read: () => plain(page.text()), views: () => page.asked.filter(({ path }) => path === AT) };
}

test('it is the block of the page, asked for the companies and the days of the dashboard', async () => {
    const page = await open();
    const [asked] = page.views();
    const text = page.read();
    const links = page.all('a').map((one) => one.props.href);
    page.close();

    assert.deepEqual([asked.query.get('companies'), asked.query.get('range'), asked.query.get('start'), asked.query.get('end')], ['7', 'custom', '2026-12-01', '2026-12-15']);
    assert.match(text, /184,250\.750\s*KWD/);
    assert.ok(links.some((href) => href.includes('entity=7') && href.includes(`view=${VIEW.data.view.key}`)), links.join(' '));
});

test('a part that nobody gave a name is called as on its own page', async () => {
    const heads = async (panel) => {
        const page = await open(panel);
        const said = page.all('h2').map((one) => plain(one.text()).trim());
        page.close();

        return said;
    };
    assert.ok(!(await heads({})).includes('Part of a page') && (await heads({})).includes('Ours'));
    const [called, onItsPage] = await heads({ title: null });
    assert.equal(called, onItsPage);
});

test('a company of which the dashboard has only some of the books is left out and named', async () => {
    const center = enterpriseCenter();
    center.data.companies[1].books = [1, 2];
    const page = await open({}, center);
    assert.match(page.read(), /Left out, because this dashboard is not about all of their books: Gulf Harbour/);
    assert.equal(page.views()[0].query.get('companies'), '7');
    page.close();
});

test('nothing chosen, a part that is gone and a center that is off each say so', async () => {
    const say = async (...given) => { const page = await open(...given); const text = page.read(); const asked = page.views().length; page.close(); return [text, asked]; };

    const [chosen, none] = await say({ view: null, block: null });
    assert.match(chosen, /Nobody has chosen yet what this shows/);
    assert.equal(none, 0);
    assert.match((await say({ block: 'gone' }))[0], /no longer has this part/);
    const [off, asked] = await say({}, enterpriseCenter({ on: false }));
    assert.match(off, /not on for the companies/);
    assert.equal(asked, 0);
});

test('a table of which the first rows stand there says how many there are', async () => {
    const answer = answerOf('table');
    const table = Object.assign(answer.data.blocks[0], { all: 5173, pages: 207 });
    const page = await open({ block: table.key }, enterpriseCenter(), {}, answer);
    assert.match(page.read(), /Only the first rows stand here\.\s*5,173 in total/);
    page.close();
});

test('a part that is closed to its reader or failed just now is told as that, and nobody is sent to change the dashboard', async () => {
    const without = (more) => { const answer = structuredClone(VIEW); answer.data = { ...answer.data, blocks: [{ ...BLOCK, key: 'another' }], withheld: [], gaps: [], ...more }; return answer; };
    const say = async (more) => { const page = await open({}, enterpriseCenter(), {}, without(more)); const text = page.read(); page.close(); return text; };
    const named = { key: 'x', text: 'Sales', text_ar: 'المبيعات', block: BLOCK.key };

    const closed = await say({ withheld: [named] });
    assert.match(closed, /This part needs further access/);
    const failed = await say({ state: 'partial', gaps: [named] });
    assert.match(failed, /could not be worked out just now[\s\S]*Try again/);
    for (const text of [closed, failed]) assert.doesNotMatch(text, /no longer has this part/);
    assert.match(await say({ withheld: [{ ...named, block: 'a_third' }] }), /no longer has this part/);
});

test('whoever builds the dashboard chooses among the pages open to them and the parts that can stand on one', async () => {
    const { h, defineComponent } = await import('vue');
    const { routes } = await import('../../../router.js');
    const WhichPart = (await import('./WhichPart.vue')).default;
    const chosen = [];
    routes.find(({ path }) => path === '/strategy').children.push({ path: '/strategy/probe-which', component: defineComponent({ setup: () => () => h(WhichPart, { view: VIEW.data.view.key, block: null, onChoose: (one) => chosen.push(one) }) }), meta: { page: { of: 'center', takes: [] } } });
    const page = await openPage('/strategy/probe-which', {
        invented: /^\/enterprise\/views/,
        answers: { '/strategy/center/companies': { data: [] }, '/enterprise/center': enterpriseCenter(), [AT]: VIEW, '/enterprise/views': { data: { views: [VIEW.data.view], companies: [], left_out: [] } } },
    });
    const offered = page.all('option').map((one) => one.props.value);
    const parts = VIEW.data.blocks.filter(({ kind }) => ['figures', 'course', 'bars', 'table'].includes(kind)).map(({ key }) => key);
    page.close();

    assert.ok([VIEW.data.view.key, ...parts].every((value) => offered.includes(value)), offered.join(' '));
});
