/*
 * What the drawings of a group's report are made of: every part comes to the server's own totals, or nothing is drawn.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { fallsOfReport, sidesOfReport } from './groupDrawing.js';

const ok = (value) => ({ state: 'ok', value: String(value), currency: 'KWD', decimals: 3 });
const unknown = { state: 'unavailable', value: null, reason: 'not_permitted' };
const line = (id, section, label, value) => ({ id, section: { code: section }, label, label_ar: `${label} ع`, amount: typeof value === 'number' ? ok(value) : value });
const total = (code, all, eliminations = ok(0)) => ({ what: { code }, all: ok(all), eliminations });
const words = { inside: 'Between them', others: 'Others', differences: 'Differences', theirs: 'Other owners', income: 'Income', group: 'Group income', gross: 'Gross', result: 'Result', ours: 'Ours', of: 'of income', assets: 'Owns', against: 'Owes', worth: 'Net worth' };
const how = { say: (value) => `${value}`, share: (value) => `${value}%`, words, locale: 'en' };

/** 1,200 sold, 200 of it to each other; 400 of cost, 300 spent; 300 left, 60 of it for other owners. */
const report = (over = {}) => ({
    totals: [total('income', 1000, ok(-200)), total('gross_profit', 600), total('result', 300)],
    owners: { result: { group: ok(240), outside: ok(60) }, net_worth: { group: ok(500), outside: ok(100) } },
    lines: [
        line(1, 'cost_of_sales', 'Goods', 400),
        line(2, 'expenses', 'Wages', 200), line(3, 'expenses', 'Rent', 100), line(4, 'expenses', 'Nothing', 0),
        line(5, 'assets', 'Cash', 700), line(6, 'assets', 'Stock', 300),
        line(7, 'liabilities', 'Suppliers', 400),
    ],
    reconciliation: { balance: { state: { code: 'agrees' }, assets: ok(1000), net_worth: ok(600) } },
    ...over,
});
const sumOf = (list) => list.reduce((all, { value }) => all + Number(value), 0);

test('what falls away and what is left come to all that was sold', () => {
    const drawn = fallsOfReport(report(), how);

    assert.equal(drawn.total, 1200);
    assert.equal(sumOf(drawn.drops) + drawn.goal.value, 1200);
    assert.deepEqual(drawn.drops.map(({ name }) => name), ['Between them', 'Goods', 'Wages', 'Rent', 'Other owners']);
    assert.deepEqual(drawn.marks.map(({ name, after }) => [name, after]), [['Group income', 'inside'], ['Gross', 'cost_of_sales-1'], ['Result', 'expenses-3']]);
    assert.equal(drawn.goal.share, '20%');
});

test('a group whose companies are all its own ends at its result', () => {
    const drawn = fallsOfReport(report({ owners: null }), how);

    assert.equal(drawn.goal.name, 'Result');
    assert.equal(drawn.goal.value, 300);
    assert.ok(!drawn.drops.some(({ key }) => key === 'theirs'));
});

test('nothing falls where a figure is withheld, where the parts do not come to the total, or where there is a loss', () => {
    const withheld = report(); withheld.lines[1] = line(2, 'expenses', 'Wages', unknown);
    const short = report(); short.lines[1] = line(2, 'expenses', 'Wages', 150);
    const loss = report({ totals: [total('income', 1000), total('result', -300)], owners: null });

    for (const one of [withheld, short, loss]) assert.equal(fallsOfReport(one, how), null);
});

test('the smaller expenses are one part, and it is said to be the others', () => {
    const many = report();
    many.lines = [...many.lines.filter(({ section }) => section.code !== 'expenses'), ...[100, 80, 50, 40, 20, 10].map((value, n) => line(20 + n, 'expenses', `E${n}`, value))];
    const spent = fallsOfReport(many, how).drops.filter(({ key }) => key.startsWith('expenses'));

    assert.deepEqual(spent.map(({ name, value }) => [name, value]), [['E0', 100], ['E1', 80], ['E2', 50], ['E3', 40], ['Others', 30]]);
});

test('what the group owns stands against what it owes and whose the rest is, and only where the two agree', () => {
    const [owns, owes] = sidesOfReport(report(), { words, locale: 'en' });

    assert.equal(sumOf(owns.items), 1000);
    assert.equal(sumOf(owes.items), 1000);
    assert.deepEqual(owes.items.map(({ name }) => name), ['Suppliers', 'Ours', 'Other owners']);
    assert.equal(sidesOfReport(report({ reconciliation: { balance: { state: { code: 'apart' } } } }), { words, locale: 'en' }), null);
    assert.equal(sidesOfReport(report({ reconciliation: null }), { words, locale: 'en' }), null);
});
