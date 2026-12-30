/*
 * The charts the pages ask for by their old names are drawn by the kit of `charts/`. Here is what the pages rely on: they
 * take what they took, and say what they said.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { show } from '../testing/drawings.mjs';

const { h } = await import('vue');
const part = async (path) => (await import(`./${path}.vue`)).default;
const metric = (value, more = {}) => ({ state: 'ok', value, currency: 'KWD', decimals: 3, ...more });
const off = { state: 'unavailable', value: null, reason: 'not_synced' };
const sales = { id: 'net_sales', label: 'Net sales', value_type: 'money', aggregation: 'additive' };
const months = ['2026-09-01', '2026-10-01', '2026-11-01', '2026-12-01'];
const rows = (figures) => months.map((bucket, at) => ({ bucket, keys: {}, metrics: { net_sales: figures[at] } }));
const split = months.flatMap((bucket, at) => ['Skin care', 'Perfume', 'Hair'].map((name, order) => ({ bucket, keys: { category: name }, labels: { category: name }, metrics: { net_sales: order === 2 && at === 1 ? off : metric(String(100 * (order + 1) + at), order === 1 && at === 3 ? { state: 'estimated' } : {}) } })));
const analysis = { metric: 'net_sales', definition: sales, currency: 'KWD', currencyDecimals: 3, label: 'Net sales', grain: 'month' };
const chart = (props, options) => part('AnalysisChart').then((one) => show(one, { ...analysis, ...props }, options));

const TAKES = {
    TrendChart: ['points', 'currency', 'decimals', 'height', 'label', 'grain', 'partialFrom'],
    AnalysisChart: ['kind', 'rows', 'metric', 'definition', 'currency', 'currencyDecimals', 'label', 'height', 'grain', 'meta', 'dimension', 'complete'],
    ForecastChart: ['history', 'points', 'label', 'currency', 'currencyDecimals', 'grain', 'height', 'anomalies', 'saysEnd'],
    WaterfallChart: ['steps', 'currency', 'decimals', 'height', 'label'],
    StepGraph: ['columns', 'edges', 'label'],
    'enterprise/CourseChart': ['steps', 'every', 'lines', 'marks', 'band', 'begins', 'label', 'height'],
    'strategy/ScatterPlot': ['points', 'across', 'up', 'groups', 'extra', 'label', 'height', 'named'],
};

test('each takes what it took, and is drawn by the kit', async () => {
    for (const [name, props] of Object.entries(TAKES)) {
        assert.deepEqual(Object.keys((await part(name)).props).sort(), [...props].sort(), name);
        const source = readFileSync(new URL(`${name}.vue`, import.meta.url), 'utf8');
        assert.match(source, /from '\.{1,2}\/charts\/\w+\.vue'/, name);
        assert.doesNotMatch(source, /<svg\b|<canvas\b|echarts/, name);
    }
    for (const name of ['CalendarHeatmap', 'RankingPanel']) assert.match(readFileSync(new URL(`${name}.vue`, import.meta.url), 'utf8'), /from '\.\/charts\/\w+\.vue'/, name);
});

test('a trend names a month as a month, and one nobody measured as that', async () => {
    const page = await show(await part('TrendChart'), { points: months.map((bucket, at) => ({ bucket, value: at === 1 ? null : `${at + 1}00.250` })), currency: 'KWD', decimals: 3, grain: 'month', label: 'Net sales', partialFrom: 3 });
    assert.deepEqual(page.tables(), [[['Period', 'Value'], ['September 2026', '100.250 KWD'], ['October 2026', 'Not available'], ['November 2026', '300.250 KWD'], ['December 2026', '400.250 KWD']]]);
    assert.match(page.slider().props['aria-label'], /Net sales/);
    page.close();
    const none = await show(await part('TrendChart'), { points: [], label: 'Net sales' });
    assert.equal(none.plain().length > 0, true, 'nothing to draw is said in words');
    none.close();
});

test('an estimate and a period that is not over are named under the chart, and each figure says which it is', async () => {
    for (const kind of ['bar', 'line', 'area']) {
        const page = await chart({ kind, rows: rows([metric('100.000'), off, metric('300.000', { state: 'estimated' }), metric('90.000')]), meta: { partial_buckets: ['2026-12-01'] } });
        assert.match(page.plain(), /covers only part of its period/, kind);
        assert.match(page.plain(), /are estimates and not measured figures/, kind);
        assert.deepEqual(page.tables()[0].slice(1).map(([, figure]) => figure), ['100.000 KWD', 'Not available', '300.000 KWD (Estimate)', '90.000 KWD'], kind);
        page.close();
    }
});

test('a split answer has a column for each group, and a pile of which one is not known has no total', async () => {
    const page = await chart({ kind: 'bar', rows: split, dimension: 'category' });
    const [head, ...lines] = page.tables()[0];
    assert.deepEqual([...head].sort(), ['Hair', 'Perfume', 'Row', 'Skin care'].sort());
    assert.match(lines[1].join(' '), /Not available/);
    assert.match(lines[3].join(' '), /203\.000 KWD \(Estimate\)/);
    const spoken = async (key) => { await page.press(key); return page.slider().props['aria-valuetext'].replace(/[\u2060\u2066-\u2069]/g, ''); };
    assert.match(await spoken('End'), /Total.*609\.000 KWD.*Estimate/);
    await spoken('Home');
    assert.doesNotMatch(await spoken('ArrowRight'), /Total/, 'what one of the groups sold is not known, so nobody knows the sum');
    // Beside the pile, each on its own.
    assert.match(page.plain(), /Each series on its own|Dec 1, 2026/);
    page.close();
});

test('what cannot be added up is drawn side by side and has no total', async () => {
    const margin = { id: 'margin', label: 'Margin', value_type: 'percent', aggregation: 'ratio' };
    const page = await chart({ kind: 'bar', rows: split.map((row) => ({ ...row, metrics: { margin: { state: 'ok', value: '31.5' } } })), metric: 'margin', definition: margin, dimension: 'category', label: 'Margin' });
    await page.press('End');
    assert.doesNotMatch(page.slider().props['aria-valuetext'], /Total/);
    assert.match(page.tables()[0][1].join(' '), /31\.50%/);
    page.close();
});

test('parts of a whole leave off what has no figure, and say how many', async () => {
    const groups = [['Skin care', metric('300.000')], ['Perfume', off], ['Hair', metric('100.000', { state: 'estimated' })]].map(([name, figure]) => ({ keys: { category: name }, labels: { category: name }, metrics: { net_sales: figure } }));
    const page = await chart({ kind: 'donut', rows: groups, grain: null });
    assert.match(page.plain(), /1 of the groups have no figure for this measure/);
    assert.deepEqual(page.tables()[0].slice(1).map(([name]) => name), ['Skin care', 'Perfume', 'Hair'], 'the table names all of them');
    assert.match(page.plain(), /Hair \(Estimate\)/);
    assert.ok(page.marks('is-ahead').length >= 2, 'an estimate is hatched in the strip and in its key');
    assert.doesNotMatch(page.plain(), /\d%/, 'a share of a whole that is not known is no share');
    page.close();
    const nothing = await chart({ rows: groups.map((row) => ({ ...row, metrics: { net_sales: off } })), grain: null });
    assert.equal(nothing.plain(), 'No results.');
    nothing.close();
});

test('a forecast says of each period what it rests on, and draws no width nobody worked out', async () => {
    const props = { history: [{ bucket: '2026-11-01', value: '100.000' }, { bucket: '2026-12-01', value: '120.000', state: 'estimated' }], points: [{ bucket: '2027-01-01', value: '130.000', lower: null, upper: null }, { bucket: '2027-02-01', value: '140.000', lower: '110.000', upper: '170.000' }], label: 'Net sales', currency: 'KWD', currencyDecimals: 3, anomalies: [{ bucket: '2026-11-01' }] };
    const page = await show(await part('ForecastChart'), props);
    assert.deepEqual(page.tables()[0].slice(1).map((row) => row.at(-1)), ['Measured', 'Estimate', 'Projected', 'Projected']);
    assert.equal(page.marks('course__pill').length, 1);
    assert.equal(page.marks('course__flag').length, 1);
    const spoken = async (key) => { await page.press(key); return page.slider().props['aria-valuetext'].replace(/[\u2060\u2066-\u2069]/g, ''); };
    assert.match(await spoken('End'), /110\.000 KWD – 170\.000 KWD/);
    assert.match(await spoken('Home'), /100\.000 KWD/);
    page.close();
});

test('a step of a waterfall keeps its sign in its name, and a step without a figure is said and not drawn', async () => {
    const page = await show(await part('WaterfallChart'), { steps: [{ id: 1, label: 'Revenue', value: '1000.000', sign: 0 }, { id: 2, label: 'Refunds', value: '40.000', sign: -1 }, { id: 3, label: 'Fees', value: null, sign: -1 }, { id: 4, label: 'Other', value: '5.000', sign: 1 }, { id: 5, label: 'Net', value: '900.000', sign: 0 }], currency: 'KWD', decimals: 3, label: 'Where it went' });
    assert.deepEqual(page.tables()[0].map(([name]) => name), ['Revenue', '− Refunds', '− Fees', '+ Other', 'Net']);
    assert.equal(page.tables()[0][2][1], '—');
    assert.match(page.plain(), /The steps come to 965\.000 KWD/);
    page.close();
});

test('steps that wait for others keep their columns and whatever the page puts in them', async () => {
    const page = await show(await part('StepGraph'), { columns: [{ key: 1, title: 'At once', nodes: [{ key: 'market' }] }, { key: 2, title: 'After that', nodes: [{ key: 'fit' }] }], edges: [['market', 'fit']], label: 'The steps' }, { slots: { default: ({ node }) => h('p', `Step ${node.key}`) } });
    assert.match(page.plain(), /At once Step market After that Step fit/);
    assert.equal(page.root.props['aria-label'], 'The steps');
    page.close();
});

test('lines over weeks are broken where a week was not read, and an estimated one is hollow', async () => {
    const steps = ['2026-12-07', '2026-12-14', '2026-12-21'];
    const page = await show(await part('enterprise/CourseChart'), { steps, every: 'week', lines: [{ key: 'a', name: 'Tasks', values: [{ state: 'ok', value: '40' }, { state: 'unavailable', value: null }, { state: 'estimated', value: '44' }] }], marks: [{ at: 1, number: 1 }], band: steps.map(() => ({ low: '30', high: '50' })), label: 'Tasks in a week' });
    assert.equal(page.marks('is-ring').length, 1);
    assert.equal(page.all('table').length, 0, 'the block around it has the table');
    await page.press('Home');
    assert.match(page.slider().props['aria-valuetext'], /Tasks.*40/);
    assert.match(page.slider().props['aria-valuetext'].replace(/[\u2060\u2066-\u2069]/g, ''), /30.*50/);
    page.close();
});

test('many parts of a whole are tiles, and a share is said only where all of them are there', async () => {
    const groups = Array.from({ length: 9 }, (_, n) => ({ keys: { category: `Shelf ${n}` }, labels: { category: `Shelf ${n}` }, metrics: { net_sales: metric(`${900 - n * 90}.000`) } }));
    const whole = await chart({ kind: 'donut', rows: groups, grain: null });
    assert.equal(whole.marks('land__tile').length, 9);
    whole.close();
    const three = await chart({ kind: 'donut', rows: groups.slice(0, 3), grain: null });
    assert.match(three.plain(), /\d%/);
    three.close();
    const page = await chart({ kind: 'donut', rows: groups, grain: null, complete: false });
    assert.equal(page.marks('land__tile').length, 9);
    assert.doesNotMatch(page.plain(), /\d%/, 'twenty of fifty-five are no whole');
    page.close();
    const few = await chart({ kind: 'donut', rows: groups.slice(0, 3), grain: null, complete: false });
    assert.doesNotMatch(few.plain(), /\d%/, 'nor on a strip');
    few.close();
});

test('the area of several groups that add up is one body of currents, and lines where a figure is withheld or estimated', async () => {
    const rows = (last) => ['2026-10-01', '2026-11-01', '2026-12-01'].flatMap((bucket, n) => ['Skin care', 'Hair'].flatMap((name, k) => (n === 0 && k === 1 ? [] : [{ bucket, keys: { category: name }, labels: { category: name }, metrics: { net_sales: n === 2 && k === 1 ? last : metric(`${100 + n * 10 + k}.000`) } }])));
    const page = await chart({ kind: 'area', rows: rows(metric('50.000')), grain: 'month', dimension: 'category' });
    assert.equal(page.marks('streams').length, 1);
    assert.equal(page.marks('streams__gap').length, 0, 'a group that was not there traded nothing');
    assert.match(page.plain(), /Hair/);
    assert.equal(page.tables().length, 1, 'the exact figures stay a press away');
    page.close();
    for (const last of [off, metric('50.000', { state: 'estimated' }), metric('-50.000')]) {
        const other = await chart({ kind: 'area', rows: rows(last), grain: 'month', dimension: 'category' });
        assert.equal(other.marks('streams').length, 0);
        other.close();
    }
});
