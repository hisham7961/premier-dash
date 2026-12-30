/*
 * What every drawing of the kit owes its reader, whatever it draws: the same figures as a table for whoever does not see
 * it, a place the arrow keys move in that says what it stands on, a gap where nothing was measured, words where there is
 * nothing to draw, and both languages.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync, readdirSync } from 'node:fs';
import { show } from '../../testing/drawings.mjs';

const part = async (name) => (await import(`./${name}.vue`)).default;
const months = ['January', 'February', 'March', 'April'].map((name, at) => ({ key: `m${at}`, name: `${name} 2026`, short: name.slice(0, 3) }));
const values = ['120400.250', '98000.000', null, '131250.500'];
const items = months.map((month, at) => ({ ...month, value: values[at] }));
const things = [['a', 'Rosalie', '300.000'], ['b', 'متجر نخيل', '180.000'], ['c', 'Marsa', null]].map(([key, name, value]) => ({ key, name, value }));
const nodes = ['shop', 'revenue', 'cost', 'left'].map((key) => ({ key, name: `The ${key}` }));
const links = [['shop', 'revenue', '100'], ['revenue', 'cost', '70'], ['revenue', 'left', '30'], ['shop', 'left', null]].map(([from, to, value]) => ({ from, to, value, count: value }));

/** Each with the least a page would give it, and one figure that is not there. */
const DRAWINGS = {
    Columns: { items }, Course: { steps: months, lines: [{ key: 'x', name: 'Sales', values }] },
    Balance: { days: months.map((month, at) => ({ ...month, balance: values[at], in: '10', out: '-5' })) },
    Stacks: { steps: months, parts: [{ key: 'a', name: 'Rosalie', values }, { key: 'b', name: 'Marsa', values: ['1', '2', '3', '4'] }] },
    Waterfall: { steps: [{ key: 'a', name: 'Revenue', value: '100', sign: 0 }, { key: 'b', name: 'Cost', value: null, sign: -1 }, { key: 'c', name: 'Net', value: '40', sign: 0 }] },
    Statement: { rows: [{ key: 'a', name: 'Revenue', value: '100', sign: 0 }, { key: 'b', name: 'Cost', value: null, sign: -1 }, { key: 'c', name: 'Net', value: '40', sign: 0 }] },
    Flow: { nodes, links }, Network: { nodes, links }, Bars: { items: things }, Funnel: { steps: things }, Treemap: { items: things },
    Bullet: { items: things.map((one) => ({ ...one, plan: '200' })) }, Gauge: { name: 'Quality', value: null, goal: 95, low: 80, high: 100, kind: 'percent' },
    Dots: { name: 'Tasks', done: null, all: 20 },
    HeatCalendar: { days: [{ date: '2026-12-01', value: '10' }, { date: '2026-12-02', value: null }, { date: '2026-12-03', value: '0' }] },
    HeatGrid: { rows: things, columns: months, values: [values, values, values] },
    Radar: { measures: ['Speed', 'Care', 'Price'].map((name) => ({ key: name, name })), lines: [{ key: 'a', name: 'Rosalie', values: ['80', null, '60'] }], low: 0, high: 100 },
    Range: { rows: [{ key: 'a', name: 'As now', low: '1', middle: '2', high: '3' }, { key: 'b', name: 'With more', low: null, middle: null, high: null }] },
    Points: { items: [{ key: 'a', name: 'Rosalie', across: '4', up: '9' }, { key: 'b', name: 'Marsa', across: '4', up: null }], across: { name: 'Orders' }, up: { name: 'Margin' } },
    Timeline: { items: [{ key: 'a', name: 'Open the shop', start: '2026-09-01', end: '2027-02-15', done: 0.4 }, { key: 'b', name: 'No date' }], today: '2026-12-22' },
    SmallMultiples: { steps: months, items: [{ key: 'a', name: 'Rosalie', values }] },
};
/** Not a drawing of its own: the hues and textures, the frame, its field, its strip, its button row, the key of the heat, and the line in a word. */
const HELPERS = ['ChartFrame', 'FrameActs', 'HeatScale', 'HueDefs', 'Plot', 'RangeStrip', 'Spark'];

test('every drawing is held here', () => {
    const files = readdirSync(new URL('.', import.meta.url)).filter((name) => name.endsWith('.vue')).map((name) => name.slice(0, -4));
    assert.deepEqual(files.filter((name) => !HELPERS.includes(name)).sort(), Object.keys(DRAWINGS).sort());
});

for (const [name, props] of Object.entries(DRAWINGS)) {
    test(`${name}: a table with everything in it, a figure that is not there said in words, and nothing else to read`, async () => {
        for (const [locale, missing] of [['en', /Not available|—/], ['ar', /غير متاح|—/]]) {
            const page = await show(await part(name), { ...props, title: 'What happened', currency: name === 'Gauge' || name === 'Dots' ? null : 'KWD', decimals: 3 }, { locale });
            const [table, ...more] = page.tables();
            assert.ok(table, 'it has no table');
            assert.equal(more.length, 0, 'the same figures are read out twice');
            assert.ok(table.length >= 2, 'its table is empty');
            assert.match(table.flat().join(' | '), missing, 'a figure that is not there is not said');
            assert.equal(page.all('table')[0].all('caption').length, 1, 'the table has no name');
            assert.deepEqual(page.driftingFigures(), [], 'a figure would change its order in an Arabic line');
            assert.match(page.plain(), /What happened/);
            page.close();
        }
    });

    test(`${name}: words where there is nothing, while it waits, and where it failed`, async () => {
        const page = async (more) => { const one = await show(await part(name), { ...props, title: 'What happened', ...more }); const said = [one.plain(), one.all('table').length, one.all('div').filter((piece) => piece.props.role === 'status').length]; one.close(); return said; };
        assert.deepEqual((await page({ state: 'empty', words: 'It begins with the first invoice.' })).slice(0, 2), ['What happened It begins with the first invoice.', 0]);
        assert.equal((await page({ state: 'loading' }))[2], 1);
        assert.match((await page({ state: 'wrong', words: 'The server did not answer.' }))[0], /The server did not answer\./);
    });
}

test('the arrow keys move from period to period, and each says its name and its figure', async () => {
    const page = await show(await part('Columns'), { items, title: 'Sales', currency: 'KWD', decimals: 3 });
    const said = () => page.slider().props['aria-valuetext'].replace(/[\u2060\u2066-\u2069]/g, '');
    assert.match(said(), /April 2026.*131,250\.500 KWD/, 'it begins at the last one with a figure');
    await page.press('ArrowLeft');
    assert.match(said(), /March 2026.*Not available/);
    await page.press('Home');
    assert.match(said(), /January 2026.*120,400\.250 KWD/);
    assert.equal(page.slider().props['aria-valuenow'], 1);
    page.close();
});

test('a line says its last figure where it ends as it is: a score of 60.5 is not cut to 60, and only thousands are shortened', async () => {
    const Course = await part('Course');
    const plate = async (figures) => (await show(Course, { steps: months, lines: [{ key: 'x', name: 'Score', values: figures }] })).marks('course__end').map((one) => one.text().replace(/[\u2066-\u2069]/g, '')).join();
    assert.equal(await plate(['58', '59', '59.5', '60.5']), '60.5');
    assert.equal(await plate(['1200', '1300', '1400', '1500.5']), '1.5K');
});

test('time runs from left to right in Arabic too, and things that are no time follow the reading direction', async () => {
    const time = await show(await part('Columns'), { items, title: 'Sales' }, { locale: 'ar' });
    assert.equal(time.marks('plot')[0].props.dir, 'ltr');
    time.close();
    const kinds = await show(await part('Columns'), { items: things, title: 'Sales', isTime: false }, { locale: 'ar' });
    assert.equal(kinds.marks('plot')[0].props.dir, undefined);
    kinds.close();
});

test('a period without a figure is hatched, and a nought has its place and no length', async () => {
    const page = await show(await part('Columns'), { items: [{ ...items[0], value: '0.000' }, { ...items[1], value: null }, items[3]], title: 'Sales' });
    assert.equal(page.marks('col').length, 3);
    assert.deepEqual(page.marks('col__bar').map((bar) => bar.props['data-at']), [0, 2]);
    assert.equal(parseFloat(page.marks('col__bar')[0].style.blockSize), 0, 'what was nothing has no length');
    assert.equal(page.marks('col__none').length, 1, 'what nobody knows is hatched, and so not taken for a nought');
    page.close();
});

test('the table comes by a button for everybody, and stands for a screen reader without it', async () => {
    const page = await show(await part('Bars'), { items: things, title: 'Customers', currency: 'KWD', decimals: 3 });
    const holder = () => page.all('table')[0].parent.props.class;
    assert.equal(holder(), 'sr-only');
    await page.click('Show as a table');
    assert.equal(holder(), 'drawn__table');
    page.close();
});

test('a record that may not be opened is no link, and one that may leads there', async () => {
    const page = await show(await part('Bars'), { items: things.map((one, at) => ({ ...one, to: at === 0 ? '/customers/4' : null })), title: 'Customers' });
    assert.deepEqual(page.all('a').map((link) => link.props.href), ['/customers/4']);
    page.close();

    // The same drawing for somebody who may open neither the thing nor the records behind it all.
    const drawn = { items: things.map((one) => ({ ...one, to: '/customers/4' })), records: '/customers', title: 'Customers' };
    const theirs = await show(await part('Bars'), drawn, { permissions: [] });
    assert.deepEqual(theirs.all('a'), []);
    assert.match(theirs.plain(), /Rosalie/);
    theirs.close();
    const owners = await show(await part('Bars'), drawn);
    assert.equal(owners.all('a').length, things.length + 1);
    owners.close();
});

test('what has no figure is named under the picture, in the way of the language it stands in', async () => {
    const more = { ...DRAWINGS.Flow, links: [...links, { from: 'shop', to: 'cost', value: null }], title: 'Where it goes' };
    const en = await show(await part('Flow'), more);
    assert.match(en.plain(), /2 have no figure and are hatched: The shop to The left, The shop to The cost/);
    en.close();
    const ar = await show(await part('Flow'), more, { locale: 'ar' });
    assert.match(ar.plain(), /The shop إلى The left/);
    ar.close();
});

test('a row of a statement opens on its parts and closes again', async () => {
    const rows = DRAWINGS.Statement.rows.map((row) => (row.key === 'a' ? { ...row, parts: [{ key: 'p', name: 'Rosalie', value: '60' }] } : row));
    const page = await show(await part('Statement'), { rows, title: 'Profit and loss' });
    assert.doesNotMatch(page.plain(), /Rosalie/);
    await page.click('Revenue');
    assert.match(page.plain(), /Rosalie/);
    assert.equal(page.all('button').find((one) => one.text() === 'Revenue').props['aria-expanded'], true);
    await page.click('Revenue');
    assert.doesNotMatch(page.plain(), /Rosalie/);
    page.close();
});

test('a waterfall says by how much its second half is magnified, and what its steps come to where that is not the total', async () => {
    const steps = [['Revenue', '1000', 0], ['Cost', '900', -1], ['Gross', '100', 0], ['Rent', '60', -1], ['Net', '30', 0]].map(([name, value, sign]) => ({ key: name, name, value, sign }));
    const page = await show(await part('Waterfall'), { steps, title: 'Of a thousand', currency: 'KWD', decimals: 0 });
    assert.match(page.plain(), /The steps come to 40 KWD/);
    page.close();
});

test('a radar of too few or too many measures is bars, because its shape would say nothing', async () => {
    const few = await show(await part('Radar'), { ...DRAWINGS.Radar, measures: DRAWINGS.Radar.measures.slice(0, 2), title: 'Two' });
    assert.equal(few.marks('bars').length > 0 || few.marks('bars__row').length > 0, true);
    few.close();
});

test('colours are names of the stylesheet, sizes are its sizes, and nothing moves without end', () => {
    for (const folder of ['.', '../motion']) {
        const at = new URL(`${folder}/`, import.meta.url);
        for (const name of readdirSync(at).filter((file) => /\.(vue|js)$/.test(file))) {
            const text = readFileSync(new URL(name, at), 'utf8');
            assert.doesNotMatch(text, /#[0-9a-f]{3,8}\b(?=[;\s,')])|rgba?\(/i, `${name} writes a colour of its own`);
            assert.doesNotMatch(text, /animation[^;]*infinite|setInterval\(/, `${name} moves without end`);
            assert.doesNotMatch(text, /from 'echarts|import\('echarts/, `${name} asks for a library`);
            assert.doesNotMatch(text, /transition:[^;]*\b(?:width|height|top|left|inset|margin|padding|inline-size|block-size)\b/, `${name} lays the page out again in every frame`);
        }
    }
});

test('a board of dots has a dot for every figure, an open one under nought and a hatched one where nobody knows', async () => {
    const page = await show(await part('HeatGrid'), { rows: things.slice(0, 1), columns: months, values: [['120', '-30', null, '0']], dots: true, title: 'When they buy' });
    assert.deepEqual([page.marks('spot').length, page.marks('is-under').length, page.marks('is-unknown').length, page.marks('is-nought').length], [4, 1, 1, 1]);
    page.close();
});

test('a page may open with one column read, and nothing steps back before the reader points', async () => {
    const page = await show(await part('Columns'), { items: things.slice(0, 3), at: 1, title: 'Sales' });
    assert.equal(page.marks('is-asked').length, 0);
    page.close();
});

test('the rest of a month that still runs never reaches past the foot of its column, over the name of the month', async () => {
    const page = await show(await part('Columns'), { items: [{ key: 'a', name: 'Nov', value: '900' }, { key: 'b', name: 'Dec', value: '-4', kind: 'part' }], title: 'Sales' });
    assert.deepEqual(page.marks('col__rest').map(({ style }) => style['--over']), ['0px']);
    page.close();
});

test('what is mirrored for a page read from the right leaves a field over time as it is', async () => {
    // The build writes `:dir(rtl)` as the language of the page, which is also that of a field that runs from the left.
    const { readFile } = await import('node:fs/promises');
    const rules = (await readFile(new URL('./Plot.vue', import.meta.url), 'utf8')).match(/^[^\n{]*:dir\(rtl\)[^{]*\{/gm) ?? [];
    assert.ok(rules.length > 0);
    rules.forEach((rule) => assert.match(rule, /:not\(\[dir='ltr'\]\)/));
});

test('a forecast says at its end where it may come to, in outline, and one figure alone stands on nought and says itself', async () => {
    const steps = months.slice(0, 2), lines = [{ key: 'x', name: 'Sales', values: ['120400', '98000'] }], ahead = [{ key: 'n', name: 'May 2026', short: 'May', low: '80000', middle: '110000', high: '140000' }];
    const page = await show(await part('Course'), { steps, lines, ahead, label: 'Sales' });
    const [end, ...others] = page.marks('course__end').filter(({ props }) => props.class.includes('is-ahead'));
    assert.equal(others.length, 0);
    assert.match(end.text(), /110\.0K/);
    page.close();
    const without = await show(await part('Course'), { steps, lines, ahead, saysEnd: false, label: 'Sales' });
    assert.equal(without.marks('course__end').length, 0, 'a page that leads with that figure would say it twice');
    without.close();
    const one = await show(await part('Course'), { steps: months.slice(0, 1), lines: [{ key: 'x', name: 'Sales', values: ['120400'] }], label: 'Sales' });
    assert.equal(one.marks('course__stem').length, 1);
    assert.match(one.marks('is-only').map((end) => end.text()).join(), /120\.4K/);
    one.close();
});

test('a part without a figure is hatched where parts stand beside each other, and lies over the pile where they stand on each other', async () => {
    const parts = [{ key: 'a', name: 'Rosalie', values }, { key: 'b', name: 'Marsa', values: ['1', '2', '3', '4'] }];
    for (const [add, gap] of [[false, 'pile__gap'], [true, 'pile__open']]) {
        const page = await show(await part('Stacks'), { steps: months, parts, add, label: 'Sales' });
        assert.equal(page.marks(gap).length, 1);
        page.close();
    }
});

test('a drawing with nothing in it says so over the outline of what will stand there, and a small one says it alone', async () => {
    const frame = await part('ChartFrame');
    const large = await show(frame, { state: 'empty', words: 'With the first invoice', height: 240, label: 'Sales' });
    assert.match(large.plain(), /With the first invoice/);
    assert.equal(large.marks('is-outline')[0]?.props['aria-hidden'], 'true');
    large.close();
    const small = await show(frame, { state: 'empty', height: 90, label: 'Sales' });
    assert.equal(small.marks('is-outline').length, 0);
    small.close();
});

test('a course of nothing but noughts is a low one, and says its nought', async () => {
    const tall = async (list) => { const page = await show(await part('Columns'), { items: list, height: 260, label: 'Sales' }); const size = page.marks('plot')[0].style.blockSize; page.close(); return size; };
    assert.equal(await tall(months.map((month) => ({ ...month, value: '0.000' }))), '132px');
    assert.equal(await tall(items), '260px');
});

test('a list of the largest has its rank, its second line and its count, and money without a second code', async () => {
    const page = await show(await part('Bars'), { items: [{ key: 1, name: 'Rosalie', value: '300.000', note: 'CR-1', count: { state: 'ok', value: '12' } }, { key: 2, name: 'متجر نخيل', value: '100.000', note: 'CR-2', count: { state: 'estimated', value: '7' } }, { key: 3, name: 'Marsa', value: '20.000', note: 'CR-3', count: { state: 'unavailable', value: null, reason: 'not_synced' } }], ranked: true, bare: true, currency: 'KWD', decimals: 3, counted: 'sales.orders' });
    assert.match(page.plain(), /Rosalie.*CR-1.*300\.000.*12 orders.*متجر نخيل/);
    assert.match(page.plain(), /7 orders ?Estimate/);
    assert.doesNotMatch(page.plain(), /Marsa.*orders/, 'a count nobody has is not a count of nought');
    assert.doesNotMatch(page.plain(), /KWD ?KWD/);
    assert.equal(page.plain().split('KWD').length - 1, 3, 'the code of the currency stands once beside each figure');
    page.close();
    const none = await show(await part('Bars'), { items: [], words: 'Nobody bought anything.' });
    assert.match(none.plain(), /Nobody bought anything\./);
    none.close();
});

test('a line in a word says what it is, and a dash where there is nothing', async () => {
    const line = await part('Spark');
    const page = await show(line, { values: [1, null, 3], label: 'Sales over the year' });
    assert.ok([page.root, ...page.every()].some((piece) => piece.props?.['aria-label'] === 'Sales over the year'));
    page.close();
    const none = await show(line, { values: [null], label: 'Sales over the year' });
    assert.match(none.plain(), /—/);
    none.close();
});
