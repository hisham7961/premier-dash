/*
 * Invoices, payments and the accounts without a kind in the states their usual day does not show: the list does not answer, every
 * payment goes one way, a part of the entry is withheld, two companies keep an account of one name, nobody here may give a kind.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../testing/openPage.mjs';
import { estimate, money } from '../testing/legal.mjs';

const wrong = () => { throw new Error('the list does not answer'); };
const textOf = async (path, answers, rest = {}) => {
    const page = await openPage(path, { answers, otherwise: { data: [], meta: {} }, ...rest });
    const text = page.text().replace(/[\u2066-\u2069]/g, '').replace(/\s+/g, ' ');
    page.close();

    return text;
};

test('a list of invoices or payments that does not come leaves what it is narrowed by', async () => {
    for (const [path, field] of [['/invoices', /Partly paid/], ['/payments', /In process/]]) {
        const text = await textOf(path, { [path]: wrong });
        assert.match(text, /Try again|Retry/i, path);
        assert.match(text, field, `${path}: ${text}`);
    }
});

const finance = (over) => ({ data: { revenue: {}, profitability: {}, cash: {}, working_capital: {}, comparison: {}, ...over }, meta: {} });
const payment = (id, over = {}) => ({ id, number: `PAY/${id}`, company_id: 1, partner: { name: 'Invented shop' }, date: '2026-12-01', payment_type: 'inbound', is_internal_transfer: false, is_reconciled: true, amount: '10.000', currency: 'KWD', currency_decimals: 3, ...over });
const payments = { '/payments': { data: [payment(1), payment(2)], meta: { total: 2, last_page: 1 } } };

test('payments that all go one way say which, unless the reader asked for that way', async () => {
    const all = (await textOf('/payments', payments)).split('Received').length, asked = (await textOf('/payments?payment_type=inbound', payments)).split('Received').length;
    assert.equal(all - asked, 2);
});

test('what an estimated sum over the register rests on is said in words', async () => {
    assert.match(await textOf('/payments', { ...payments, '/finance': finance({ cash: { collections: estimate('90.000', 'One bank was never read.') } }) }), /One bank was never read\./);
    assert.match(await textOf('/invoices', { '/finance': finance({ working_capital: { receivables: estimate('90.000', 'One account was never read.') } }) }), /One account was never read\./);
});

test('an entry of which a part is withheld still says in which currency its lines are', async () => {
    const line = { id: 1, label: 'Sales', account_code: '4000', debit: '0.000', credit: '5.000', company_currency: 'KWD', company_currency_decimals: 3 };
    const text = await textOf('/invoices/7', { '/invoices/7': { data: {
        id: 7, number: 'INV/7', move_type: 'out_invoice', state: 'posted', payment_state: 'paid', invoice_date: '2026-12-01', due_date: '2026-12-31', currency: 'USD', currency_decimals: 2, company_currency: 'KWD', company_currency_decimals: 3,
        amount_untaxed: '10.00', amount_tax: '0.00', amount_total: '10.00', amount_outstanding: '0.00', amount_total_signed_company: '3.000', items: [],
        ledger_items: { state: 'ok', partial: true, lines: [line], lines_shown: 1, lines_in_entry: 2, balance_shown: null, currency: 'KWD', incomplete: { en: 'One line is withheld.', ar: 'سطر محجوب.' } },
    } } });

    assert.match(text, /One line is withheld\./);
    assert.match(text, /In the company's own currency ?KWD/);
    assert.doesNotMatch(text, /Balance of/);
});

const account = (company, over = {}) => ({ account_id: 5, company_id: company, code: '6100', name: 'Other expenses', currency: 'KWD', postings: 4, unknown: 4, first_on: '2026-01-01', last_on: '2026-11-01', amount: money('40.000'), unknown_amount: money('40.000'), source_says: null, said: [], has_a_kind: false, open_from: null, ...over });
const kinds = (may) => ({ '/finance/account-kinds': { data: { companies: [1, 2].map((id) => ({ id, name: `Invented ${id}`, may_propose: may, closed: [], expenses: [] })), accounts: [account(1), account(2)], kinds: [] }, meta: {} } });
const COMPANIES = [{ id: 1, name: 'Invented One', short_name: 'One', currency_code: 'KWD' }, { id: 2, name: 'Invented Two', short_name: 'Two', currency_code: 'KWD' }];

test('two accounts of one name say whose they are in the list', async () => {
    const page = await openPage('/finance/account-kinds', { answers: kinds(true), otherwise: { data: [], meta: {} }, companies: COMPANIES });
    const rows = page.all('li').map((row) => row.text()).filter((text) => text.includes('Other expenses'));
    page.close();

    assert.equal(rows.length, 2);
    assert.match(rows[0], /One/);
    assert.match(rows[1], /Two/);
});

test('an account without a kind says so to whoever may not give it one', async () => {
    const text = await textOf('/finance/account-kinds?open=1:5:KWD', kinds(false), { companies: COMPANIES });
    assert.match(text, /Without a kind/);
    assert.doesNotMatch(text, /Propose a kind/);
});

test('an invoice whose payment nobody knows says so, and one that is simply not paid yet says nothing more', async () => {
    const row = (over) => ({ id: 7, number: 'INV/7', customer: 'Gulf Clinic', move_type: 'out_invoice', state: 'posted', payment_state: 'not_paid', invoice_date: '2026-12-01', due_date: '2027-02-28', days_overdue: 0, currency: 'KWD', currency_decimals: 3, amount_total: '10.000', amount_outstanding: '10.000', ...over });
    const list = (over) => textOf('/invoices', { '/invoices': { data: [row(over)], meta: { total: 1 } } });

    assert.match(await list({ payment_state: null }), /Payment not known/);
    assert.doesNotMatch(await list({}), /Payment not known/);
});
