import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { isLack, isWhole, passageOf, sidesOf } from './reportShape.js';

const total = (line, amount) => ({ level: 'total', line, amount });
const heading = (line) => ({ level: 'heading', line, amount: null });
const php = (name) => readFileSync(new URL(`../../../app/Domain/Reporting/Statements/${name}.php`, import.meta.url), 'utf8');

const SHEET = [heading('Assets'), { level: 'account', line: 'Bank', amount: '60.000' }, total('Bank and cash', '60.000'), total('Other current assets', '40.000'), total('Total assets', '100.000'),
    heading('Liabilities'), total('Supplier payables', '30.000'), total('Total liabilities', '30.000'), heading('Equity'), total('Total equity', '69.000'), total('Total liabilities and equity', '99.000'), total('Books out of balance by', '1.000')];

test('a balance sheet has two sides, each made of totals the server sent', () => {
    const { owned, parts, owed, own } = sidesOf(SHEET);
    assert.equal(owned.amount, '100.000');
    assert.deepEqual(parts.map(({ line }) => line), ['Bank and cash', 'Other current assets']);
    assert.deepEqual([owed.amount, own.amount], ['30.000', '69.000']);
    assert.equal(sidesOf([total('Total income', '1')]), null);
});

test('the cash goes from its start to its end by what each heading came to, and the whole of the moves is not said twice', () => {
    const rows = [total('Bank and cash at the start of the period', '10'), heading('Operating'), total('Net from operating', '5'), total('Net from investing', '0.000'), total('Net movement', '5'), total('Movement with no other side', '1'), total('Bank and cash at the end of the period', '16')];
    const { start, moves, end } = passageOf(rows);
    assert.deepEqual([start.amount, ...moves.map(({ amount }) => amount), end.amount], ['10', '5', '1', '16']);
    assert.equal(passageOf(SHEET), null);
});

test('what the books lack is told from a total, and only while they lack something', () => {
    assert.equal(isLack(SHEET.at(-1)), true);
    assert.equal(isLack(total('Books out of balance by', '0.000')), false);
    assert.equal(isWhole(SHEET[4]), true);
    assert.equal(isWhole(SHEET[2]), false);
});

test('the sentences these are known by are the ones the server writes', () => {
    // The three totals of the sides are its word before the heading of each.
    assert.ok(php('BalanceSheet').includes("'Total '.strtolower($heading)"));
    for (const line of ['Assets', 'Liabilities', 'Equity', 'Total liabilities and equity', 'Books out of balance by']) assert.ok(php('BalanceSheet').includes(`'${line}'`), line);
    for (const line of ['Bank and cash at the start of the period', 'Bank and cash at the end of the period', 'Net movement', 'Movement with no other side']) assert.ok(php('CashMovement').includes(`'${line}'`), line);
});
