/*
 * The shared parts of the strategic center, drawn with invented answers of the server. What nobody
 * knows is said and never a nought, what a reader may not see is named as missing, and an act that needs
 * an approval is never called done.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../testing/openPage.mjs';
import { routes } from '../../router.js';
import { strategyCompanies } from '../../testing/strategy.mjs';
import { cards, compared, entries, evidence, figures, law, noScore, points, said, score, statements } from '../../testing/strategyParts.mjs';

const { h, defineComponent } = await import('vue');
const { useStrategyList } = await import('../../composables/useStrategyList.js');
const { useStrategyResource } = await import('../../composables/useStrategyView.js');
const part = async (name) => (await import(`./${name}.vue`)).default;

/** What the probe page draws. It is a page of the center, so that a part stands where it always stands. */
let drawn = () => null;
routes.find(({ path }) => path === '/strategy').children.push({ path: '/strategy/probe-parts', component: defineComponent({ setup: () => drawn() }), meta: { page: { id: undefined, of: 'company', takes: ['brand'] } } });
const companies = [{ id: 1, name: 'First Trading' }, { id: 2, name: 'Second Trading' }];
const choices = { data: { activity: [], product: [], category: [], market: [], brand: [{ value: 'brand:1', name: 'Rosalie', name_ar: 'روزالي' }] } };
const open = (setup, { answers = {}, at = '?entity=7', ...over } = {}) => {
    drawn = setup;

    return openPage(`/strategy/probe-parts${at}`, { companies, selected: [1], answers: { '/strategy/center/companies': strategyCompanies(), '/strategy/companies/7/choices': choices, ...answers }, invented: /\/(things|parties|brands\/3\/evidence(\/name)?)$/, ...over });
};
const show = async (name, props, over) => { const one = await part(name); return open(() => () => h(one, props), over); };

test('a figure stands with its days, and one that cannot be added up says why and shows each of its companies', async () => {
    const page = await show('CenterFigure', { label: 'Net sales', figure: figures.twoBooks, source: said('the books of the company', 'دفاتر الشركة') });

    assert.match(page.text(), /Net sales\nNot available\nIts books stand in more than one Odoo account/);
    assert.match(page.text(), /Oct 1 – Dec 22, 2026/);
    assert.match(page.text(), /Rosalie Kuwait\n120,400\.250\s*KWD/);
    assert.match(page.text(), /63,850\.250\s*OMR/);
    page.close();
});

test('a share is drawn as a share, and an estimate says so and what it rests on', async () => {
    const [share, estimate] = [await show('CenterFigure', { label: 'Margin', figure: figures.margin }), await show('CenterFigure', { label: 'Sales', figure: figures.estimated, lead: true })];

    assert.match(share.text(), /31\.40?%/);
    assert.match(estimate.text(), /92,000\.000\s*KWD\s*estimate/i);
    assert.match(estimate.text(), /Two of the three months are known/);
    share.close();
    estimate.close();
});

test('a fact nobody knows is said to be unknown, and nought is nought', async () => {
    const one = await part('FactValue');
    const page = await open(() => () => h('div', [null, { count: 0 }, { value: null, why_none: said('Too little is known.', '') }].map((fact) => h('section', h(one, { fact })))));

    // Beneath whatever a page of the center holds stand its sections.
    assert.match(page.text(), /\nNot known\n0\nNot known\nToo little is known\.\nAll sections$/);
    page.close();
});

test('evidence stands for and against, a page’s address opens outside, and what is withheld is named', async () => {
    const page = await show('EvidenceList', { evidence });
    const links = page.all('a').filter((one) => one.props.target === '_blank');

    assert.match(page.text(), /What speaks for it[\s\S]*A jar is offered at 12\.500 OMR[\s\S]*What speaks against it[\s\S]*Sara Example/);
    assert.match(page.text(), /As of Dec 2, 2026, out of date/);
    assert.match(page.text(), /corrected since/);
    assert.match(page.text(), /Part of what it rests on is not open to you/);
    assert.deepEqual(links.map((one) => [one.props.href, one.props.rel]), [['https://shop.example/rose-cream', 'noopener noreferrer']], 'an address that is none of the web is no link');
    page.close();
});

test('a figure of several books stands with what each of them says, and one that is not known with its reason alone', async () => {
    const why = said('Muscat: read back to 10 May 2026 only.', 'Muscat: قُرئت حتى 10 مايو 2026 فقط.');
    const two = { ...evidence.rows[1], value: null, currency: null, limitations: [why], parts: [{ name: 'Rosalie Kuwait', value: '120400.250', currency: 'KWD', why: null }, { name: 'Rosalie Muscat', value: null, currency: null, why }] };
    const page = await show('EvidenceList', { evidence: { rows: [two], withheld: false } });

    assert.match(page.text(), /Rosalie Kuwait\s*120,400\.250\s*KWD/);
    assert.match(page.text(), /read back to 10 May 2026 only/);
    assert.doesNotMatch(page.text(), /Rosalie Muscat/);
    page.close();
});

test('nothing it rests on is said, and is not the same as evidence that is withheld', async () => {
    const [none, hidden] = [await show('EvidenceList', { evidence: { rows: [], withheld: false } }), await show('EvidenceList', { evidence: { rows: [], withheld: true } })];

    assert.match(none.text(), /Nothing is kept yet that it rests on/);
    assert.doesNotMatch(hidden.text(), /Nothing is kept yet/);
    none.close();
    hidden.close();
});

test('evidence of a record is asked for when it is opened, behind the door of the company', async () => {
    const page = await show('EvidenceDialog', { path: '/brands/3/evidence', what: 'Rosalie' }, { answers: { '/strategy/companies/7/brands/3/evidence': { data: evidence } } });

    assert.match(page.text(), /What it rests on: Rosalie[\s\S]*A jar is offered/);
    assert.equal(page.asked.filter(({ path }) => path.endsWith('/evidence')).length, 1);
    page.close();
    const shut = await show('EvidenceDialog', { path: null });
    assert.equal(shut.asked.filter(({ path }) => path.endsWith('/evidence')).length, 0);
    shut.close();
});

test('two sources that disagree stand beside each other, and a statement nobody made is not known', async () => {
    const shut = await show('StatementList', { rows: statements });
    assert.doesNotMatch(shut.text(), /What it rests on$/m);
    shut.close();

    const page = await show('StatementList', { rows: statements, evidenceAt: (row) => `/brands/3/evidence/${row.key}` }, { answers: { '/strategy/companies/7/brands/3/evidence/name': { data: evidence } } });

    assert.match(page.text(), /Sells in\nSources disagree\nKuwait and Oman[\s\S]*Kuwait only[\s\S]*Goal for next year\nNot known/);
    assert.equal(page.asked.filter(({ path }) => path.includes('/evidence')).length, 0);
    await page.click('What it rests on: Trade name');
    await page.settle();
    assert.deepEqual(page.asked.filter(({ path }) => path.includes('/evidence')).map(({ path }) => path), ['/strategy/companies/7/brands/3/evidence/name']);
    assert.match(page.text(), /A jar is offered/);
    page.close();
});

test('a score says its share, what stands in the way beside a high value, and leaves a missing part unknown', async () => {
    const page = await show('ScoreCard', { title: 'Fit', score, nameOf: (key) => `Part ${key}` });

    assert.match(page.text(), /72\.4 of 100/);
    // Four fifths and a little is not eighty-one.
    assert.match(page.text(), /80% of what counts is known/);
    assert.match(page.text(), /What stands in the way\nIt sells only against payment in advance/);
    assert.match(page.text(), /Part reach\s*Not known[\s\S]*What is not known yet\s*Part reach: Nothing is known about this part/);
    page.close();
});

test('without a score there is the reason and no nought', async () => {
    const page = await show('ScoreCard', { title: 'Fit', score: noScore, nameOf: (key) => key });

    assert.match(page.text(), /Only 20% of what counts is known, and at least 50% is needed/);
    assert.doesNotMatch(page.text(), /of 100/);
    page.close();
});

test('a region tells empty from narrowed, and says what is withheld and what is out of date', async () => {
    const region = await part('CenterRegion');
    const draw = () => {
        const rows = useStrategyResource((ask) => ask('/things'));

        return () => h(region, { title: 'Things', resource: rows, isEmpty: ({ data }) => data.length === 0, empty: 'A thing appears here once one is found.', withheld: ({ meta }) => meta.withheld, stale: ({ meta }) => meta.stale }, ({ answer }) => answer.data.map((one) => h('p', one)));
    };
    const answer = (data, meta = {}) => ({ answers: { '/strategy/companies/7/things': { data, meta } } });

    const empty = await open(draw, answer([]));
    assert.match(empty.text(), /A thing appears here once one is found/);
    const narrowed = await open(draw, { ...answer([]), at: '?entity=7&brand=brand:1' });
    assert.match(narrowed.text(), /Nothing fits what is chosen above/);
    const full = await open(draw, answer(['Rose'], { withheld: true, stale: true }));
    assert.match(full.text(), /Part of this is out of date[\s\S]*Rose[\s\S]*Part of this is not open to you/);
    const off = await open(draw, { answers: { '/strategy/companies/7/things': () => new Response(JSON.stringify({ code: 'strategy_is_off', message: 'Off' }), { status: 403 }) } });
    assert.doesNotMatch(off.text(), /A thing appears here|Rose/);
    [empty, narrowed, full, off].forEach((page) => page.close());
});

test('a point with one unknown value is in the list and not in the picture', async () => {
    const page = await show('ScatterPlot', { points, across: { label: 'Price', max: 100 }, up: { label: 'Fit', max: 100 }, groups: [{ key: 'ours', label: 'Ours' }, { key: 'theirs', label: 'Competitors' }, { key: 'partner', label: 'Partners' }] });

    assert.match(page.text(), /1 is not in the picture, because one of its two values is not known/);
    assert.match(page.text(), /Desert Rose[\s\S]*Not known/);
    // Nought is a place on an axis.
    assert.match(page.text(), /4\s+Northern Wholesale[\s\S]*100\s+0/);
    page.close();
    const none = await show('ScatterPlot', { points: [points[4]], across: { label: 'Price' }, up: { label: 'Fit' } });
    assert.match(none.text(), /Nothing here has both values yet/);
    none.close();
});

test('a cell of the grid says how many stand in it, brings them into the list, and lets go again', async () => {
    const page = await show('StepMatrix', { entries, across: 'Likelihood', up: 'Effect', acrossSteps: ['1', '2', '3', '4', '5'], upSteps: ['A', 'B', 'C', 'D', 'E'] });

    assert.ok(page.text().indexOf('A price war') < page.text().indexOf('Late deliveries'), 'what weighs most first');
    await page.click('E, 4: 2');
    assert.doesNotMatch(page.text(), /Late deliveries/);
    assert.match(page.text(), /One supplier for the best seller/);
    await page.click('Show all');
    assert.match(page.text(), /Late deliveries/);
    page.close();
});

test('things side by side: one that is not known says so in its own cell', async () => {
    const page = await show('CompareTable', { ...compared, caption: 'Three companies' });

    assert.match(page.text(), /Price of the same cream[\s\S]*11\.900 KWD[\s\S]*12\.500 OMR[\s\S]*out of date[\s\S]*Not known\nShops\n4\n0\n12\nAll sections$/);
    assert.match(page.text(), /It publishes no figures/);
    page.close();
});

test('a step says its place among the others, and a record that was stopped says where', async () => {
    const steps = ['Found', 'Studied', 'Approved'].map((label) => ({ key: label.toLowerCase(), label }));
    const [on, stopped] = [await show('StageBar', { steps, at: 'studied' }), await show('StageBar', { steps, at: 'studied', stopped: true })];

    assert.match(on.text(), /Studied, step 2 of 3/);
    assert.match(stopped.text(), /Stopped at: Studied/);
    on.close();
    stopped.close();
});

test('an act asks for its reason first, and one that opens a request is not offered while the request waits', async () => {
    const sent = [];
    const acts = [{ key: 'drop', label: 'Drop it', reason: true, danger: true }, { key: 'advance', label: 'Ask for approval', approval: true, main: true }];
    const act = async (key, body) => { sent.push([key, body]); return { data: {}, meta: key === 'drop' ? {} : { waits: { text: 'Somebody has to approve it first.', text_ar: 'يحتاج إلى موافقة.' } } }; };
    const bar = await part('DecisionBar');

    const page = await open(() => () => h(bar, { acts, act }));
    await page.click('Drop it');
    assert.deepEqual(sent, [], 'nothing goes before the reason is given');
    await page.fill('Reason', 'Too dear');
    await page.click('Drop it');
    assert.deepEqual(sent, [['drop', { reason: 'Too dear' }]]);
    await page.click('Ask for approval');
    assert.deepEqual(sent.at(-1), ['advance', {}]);
    assert.deepEqual(page.toasts(), ['Done.', 'Somebody has to approve it first.']);
    page.close();

    const waiting = await open(() => () => h(bar, { acts, act, approval: { id: 5, status: 'pending', may_decide: true } }));
    assert.match(waiting.text(), /Waits for approval/);
    assert.doesNotMatch(waiting.text(), /Ask for approval/);
    waiting.close();
});

test('the window that asks names what is acted on: the record the acts stand under, or the row they belong to', async () => {
    const acts = [{ key: 'drop', label: 'Drop it', reason: true, danger: true }];
    const act = async () => ({ data: {}, meta: {} });
    const bar = await part('DecisionBar');
    const head = (await import('../layout/RecordHead.vue')).default;
    const asked = async (draw) => {
        const page = await open(() => draw);
        await page.click('Drop it');
        const said = page.text();
        page.close();

        return said;
    };

    const under = await asked(() => h(head, { name: 'Bright serum' }, { acts: () => h(bar, { acts, act }) }));
    assert.equal(under.match(/Bright serum/g).length, 2, 'once over the page, once in the window');
    const row = await asked(() => h(head, { name: 'Bright serum' }, { acts: () => h(bar, { acts, act, about: ['Page of the shop'] }) }));
    assert.match(row, /Page of the shop/);
    assert.equal(row.match(/Bright serum/g).length, 1);
    assert.match(await asked(() => h(bar, { acts, act })), /Reason/, 'without a name it asks all the same');
});

test('a card of the tower that knows nothing is no good news, and leads only where its reader may go', async () => {
    const one = await part('TowerCard');
    const page = await open(() => () => h('div', cards.map((card) => h(one, { card }))), { permissions: ['strategy.view', 'strategy.administer'] });

    assert.match(page.text(), /Waiting for a decision[\s\S]*Act\n3[\s\S]*Brand score\nNot known\nNobody has looked at the site yet/);
    assert.match(page.text(), /64% of what counts is known/);
    page.close();
});

test('the law is told as it stands, with what is known of its costs and never a total', async () => {
    const page = await show('LawCard', { standing: law });

    assert.match(page.text(), /Partly known[\s\S]*A registration is needed before the first sale[\s\S]*250\.000\s*OMR[\s\S]*As of Dec 1, 2026/);
    page.close();
});

test('a list keeps its filters in the address and begins again at the first page for another one', async () => {
    let list;
    const answers = { '/strategy/companies/7/parties': ({ query }) => ({ data: [{ id: 1, name: `${query.get('state') ?? 'any'} ${query.get('page') ?? 1}` }], meta: { page: 1, last_page: 4, total: 80 } }) };
    const page = await open(() => { list = useStrategyList((ask, params) => ask('/parties', params), ['state']); return () => h('p', list.rows.value.map(({ name }) => name).join()); }, { answers, at: '?entity=7&page=3&state=suggested' });

    assert.match(page.text(), /suggested 3/);
    await list.set({ state: 'confirmed' });
    await page.settle();
    assert.deepEqual([page.where().query.state, page.where().query.page, page.where().query.entity], ['confirmed', undefined, '7']);
    assert.match(page.text(), /confirmed 1/);
    page.close();
});

test('the same in Arabic, with the sentence of the server in its own words', async () => {
    const page = await show('ScoreCard', { title: 'الملاءمة', score, nameOf: (key) => key }, { locale: 'ar' });

    assert.match(page.text(), /72\.4 من 100/);
    assert.match(page.text(), /لا يبيع إلا بالدفع المسبق/);
    assert.doesNotMatch(page.text(), /payment|known/);
    page.close();
});
