/*
 * A report as somebody reads it: a statement with its lines under their headings, a ledger account
 * by account, a list of records, and the page that turns any of them into a file.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { inOrder, times, visit as open, written } from '../testing/visit.mjs';

const visit = (path, answers, options, look = () => {}) => open(path, answers, options, async (page) => {
    await look(page);
    assert.deepEqual(page.text().match(/\b(?:reports|exports|metric)\.\w+(?:\.\w+)*/g) ?? [], [], 'a key was printed in place of its words');
});

const column = (id, type, label, over = {}) => ({ id, type, label, label_ar: `${label} ع`, sort: null, localised: false, leads: false, currency_from: type === 'money' ? 'currency' : null, ...over });
const FORMATS = ['csv', 'xlsx', 'pdf', 'xml', 'json'];
const entry = (id, label, columns, over = {}) => ({
    id, label, label_ar: `${label} ع`, description: `${label} in a line.`, description_ar: `${label} في سطر.`, kind: 'records', available: true,
    formats: FORMATS, columns, filters: ['period', 'companies'], dimensions: [], optional_dimensions: [], ...over,
});

const LINE = column('line', 'text', 'Line', { localised: true });
const NOTE = column('note', 'text', 'Note', { localised: true });
const ABOUT = [column('company', 'text', 'Company'), column('account', 'text', 'Account'), LINE];
const MONEY = column('currency', 'text', 'Currency');

const PROFIT = entry('profit_and_loss', 'Profit and loss', [...ABOUT, column('amount', 'money', 'This period'), column('prior', 'money', 'Period before'), MONEY, NOTE]);
const RETURN = entry('vat_return', 'VAT return', [
    column('company', 'text', 'Company'), LINE, column('base', 'money', 'On'), column('rate', 'decimal', 'Rate, %'), column('amount', 'money', 'Amount'), MONEY,
    column('rule', 'text', 'Rule', { localised: true }), column('rule_version', 'text', 'Version'), NOTE,
]);
const LEDGER = entry('general_ledger', 'General ledger', [
    column('company', 'text', 'Company'), column('account', 'text', 'Account'), column('account_name', 'text', 'Account name'), column('date', 'date', 'Date'), column('entry', 'text', 'Entry'),
    column('description', 'text', 'Description', { leads: true }), column('counterparty', 'text', 'Counterparty'), column('journal', 'text', 'Journal', { localised: true }),
    column('debit', 'money', 'Debit'), column('credit', 'money', 'Credit'), column('balance', 'money', 'Balance after'), MONEY,
]);
const INVOICES = entry('tax_documents', 'Tax documents', [column('company', 'text', 'Company'), column('document', 'text', 'Document'), column('tax', 'money', 'Tax'), MONEY], { formats: ['csv'] });

/** What the centre asks for as it opens, with one report answered. */
const centre = (report, rows, meta = {}) => ({
    '/reports': { data: [{ id: 'finance', label: 'Finance', label_ar: 'المالية', reports: [PROFIT, RETURN, LEDGER, INVOICES] }], meta: {} },
    '/reports/saved': { data: [] },
    '/reports/schedules': { data: [] },
    [`/reports/${report.id}`]: { data: { columns: report.columns, rows }, meta: { report: report.id, kind: 'records', available: true, formats: report.formats, total: rows.length, per_page: 25, page: 1, last_page: 1, ...meta } },
});
const ONE = [{ id: 1, name: 'First Trading', currency_code: 'KWD' }];
const TWO = [...ONE, { id: 2, name: 'Second Trading', currency_code: 'AED' }];
const line = (company, level, name, over = {}) => ({ company, level, account: null, line: name, line_ar: `${name} ع`, amount: null, prior: null, currency: null, note: null, note_ar: null, ...over });

const PROFIT_ROWS = [
    line('First Trading', 'heading', 'Income'),
    line('First Trading', 'account', 'Product sales', { account: '4000', amount: '451371.854', prior: '728923.681', currency: 'KWD' }),
    line('First Trading', 'total', 'Net profit', { amount: '370075.154', currency: 'KWD', note: 'Period before: no cost of sales was posted.', note_ar: 'الفترة السابقة: لم تُرحَّل تكلفة.' }),
    line('First Trading', 'memo', 'Compared with October 2026'),
    line('Second Trading', 'heading', 'Income'),
    line('Second Trading', 'account', 'Product sales', { account: '4000', amount: '3329262.67', prior: '2114000.10', currency: 'AED' }),
];

test('a statement names each company and its currency once, and a heading is not a figure nobody has', async () => {
    await visit('/reports?report=profit_and_loss', centre(PROFIT, PROFIT_ROWS), { companies: TWO }, (page) => {
        const table = page.all('table')[0].text();

        inOrder(table, 'Line', 'This period', 'Period before', 'First Trading', 'KWD', 'Income', '4000', 'Product sales', '451,371.854', '728,923.681',
            'Net profit', 'Period before: no cost of sales was posted.', '370,075.154', 'Not available', 'Compared with October 2026',
            'Second Trading', 'AED', '3,329,262.67');
        assert.deepEqual(['First Trading', 'Second Trading', 'KWD', 'AED'].map((words) => times(table, words)), [1, 1, 1, 1]);
        // The figure of the period before is the one thing that is missing here, and it is missing once.
        assert.equal(times(table, 'Not available'), 1);
        assert.deepEqual(page.driftingFigures(), []);
    });

    await visit('/reports?report=profit_and_loss', centre(PROFIT, PROFIT_ROWS), { companies: TWO, locale: 'ar' }, (page) => {
        inOrder(page.all('table')[0].text(), 'Line ع', 'First Trading', 'KWD', 'Income ع', '451,371.854', 'الفترة السابقة: لم تُرحَّل تكلفة.');
        assert.deepEqual(page.driftingFigures(), []);
    });
});

test('a statement in two currencies says the currency beside each figure', async () => {
    const rows = [PROFIT_ROWS[1], { ...PROFIT_ROWS[1], line: 'Sales abroad', amount: '12.50', prior: '3.25', currency: 'USD' }];

    await visit('/reports?report=profit_and_loss', centre(PROFIT, rows), { companies: ONE }, (page) => {
        inOrder(page.all('table')[0].text(), 'First Trading', '451,371.854', 'KWD', '728,923.681', 'KWD', '12.50', 'USD', '3.25', 'USD');
    });
});

test('a tax line names the rule that made it, and says why where there is no figure', async () => {
    const rows = [
        line('First Trading', 'line', 'Ordinary sales', { base: '1000.000', rate: '5', amount: '50.000', currency: 'KWD', rule: 'Value added tax', rule_ar: 'ضريبة القيمة المضافة', rule_version: '7' }),
        line('First Trading', 'line', 'Exports', { currency: 'KWD', note: 'No approved rule says how exports are taxed.', note_ar: 'لا قاعدة معتمدة.' }),
        line('First Trading', 'total', 'Net payable', { currency: 'KWD' }),
    ];

    await visit('/reports?report=vat_return', centre(RETURN, rows), { companies: ONE }, (page) => {
        const table = page.all('table')[0].text();

        inOrder(table, 'Ordinary sales', 'By Value added tax, version 7', '1,000.000', '5', '50.000', 'Exports', 'No approved rule says how exports are taxed.', 'Net payable');
        // The reason stands where the figure would have, and only the total is left without one.
        assert.equal(times(table, 'Not available'), 1);
        assert.deepEqual(page.all('button').map((button) => button.text().trim()).filter((words) => FORMATS.includes(words.toLowerCase())), ['CSV', 'XLSX', 'PDF', 'XML', 'JSON']);
    });
});

const posted = (over) => ({
    company: 'First Trading', account: '1010', account_name: 'Bank', date: '2026-11-26', entry: 'PAY/7', description: 'Payment received', counterparty: 'Example Buyer', journal: 'Bank', journal_ar: 'البنك',
    debit: '15421.178', credit: '0.000', balance: '4315997.030', currency: 'KWD', ...over,
});
const POSTED = [
    posted(),
    posted({ date: '2026-11-27', entry: 'PAY/8', description: 'Supplier paid', debit: '0.000', credit: '43716.214', balance: '4272280.816' }),
    posted({ account: '4000', account_name: 'Sales', entry: 'INV/15', description: 'Goods', debit: '0.000', credit: '4548.846', balance: '-4548.846', source: { type: 'invoice', id: 1073 } }),
    posted({ company: 'Second Trading', balance: null, currency: 'AED', debit: '10.00', credit: '0.00' }),
];
const toInvoice = (page) => page.all('a').filter((link) => link.props.href === '/invoices/1073').map((link) => link.text().trim());

test('a ledger is read account by account, with each entry on the side it stands on', async () => {
    await visit('/reports?report=general_ledger', centre(LEDGER, POSTED), { companies: TWO }, (page) => {
        const table = page.all('table')[0].text();

        inOrder(table, 'Date', 'Description', 'Debit', 'Credit', 'Balance after', 'First Trading', 'KWD', '1010', 'Bank', 'Nov 26, 2026', 'Payment received', 'PAY/7', 'Example Buyer',
            '15,421.178', '4,315,997.030', 'Supplier paid', '43,716.214', '4000', 'Sales', 'Goods', 'INV/15', '4,548.846',
            'Second Trading', 'AED', 'not read back to their beginning', '10.00');
        assert.deepEqual([times(table, '1010'), times(table, '0.000'), times(table, 'Not available'), times(table, 'not read back')], [2, 0, 0, 1]);
        assert.deepEqual(toInvoice(page), ['INV/15']);
        assert.deepEqual(page.driftingFigures(), []);
    });

    // Reading a report of the ledger does not open the invoice behind it.
    await visit('/reports?report=general_ledger', centre(LEDGER, POSTED), { companies: TWO, permissions: ['reports.view'] }, (page) => {
        assert.match(page.text(), /INV\/15/);
        assert.deepEqual(toInvoice(page), []);
    });
});

test('a list about one company does not repeat it on every row, and opens the invoice a row is from', async () => {
    const rows = [{ company: 'First Trading', document: 'INV/15', tax: '227.442', currency: 'KWD', source: { type: 'invoice', id: 1073 } }];

    await visit('/reports?report=tax_documents', centre(INVOICES, rows), { companies: ONE }, (page) => {
        assert.equal(times(page.all('table')[0].text(), 'First Trading'), 0);
        assert.deepEqual(toInvoice(page), ['INV/15']);
    });
    await visit('/reports?report=tax_documents', centre(INVOICES, rows), { companies: TWO }, (page) => {
        assert.equal(times(page.all('table')[0].text(), 'First Trading'), 1);
    });
});

test('a statement is read whole and a list a page at a time', async () => {
    const asked = (page, report) => page.asked.find(({ path }) => path === `/reports/${report}`).query.get('per_page');

    await visit('/reports?report=profit_and_loss', centre(PROFIT, PROFIT_ROWS, { per_page: 100 }), { companies: TWO }, (page) => {
        assert.equal(asked(page, 'profit_and_loss'), '100');
        assert.doesNotMatch(page.text(), /Rows per page|Per page/);
    });
    await visit('/reports?report=general_ledger', centre(LEDGER, POSTED, { total: 900, last_page: 36 }), { companies: TWO }, (page) => {
        assert.equal(asked(page, 'general_ledger'), '25');
        assert.match(page.text(), /1 of 36/);
    });
});

/* ── Files ────────────────────────────────────────────────────────────────────────────── */

const file = (id, over = {}) => ({
    id, report: 'products', name: 'Product catalogue', name_ar: 'قائمة المنتجات', format: 'csv', status: 'completed', row_count: 12, progress_rows: 0, cancel_requested: false, error: null, held: false, revoked: null,
    artifact_class: 'management_report', artifact_class_label: 'Management report', artifact_class_label_ar: 'تقرير إداري', created_at: '2026-12-10T06:00:00Z', download_url: `http://localhost/api/v1/exports/download/t${id}`, ...over,
});
const files = (recent = []) => ({
    '/exports': { data: { reports: [
        { key: 'products', name: 'Product catalogue', name_ar: 'قائمة المنتجات', formats: ['csv', 'xlsx', 'pdf'], needs_period: false },
        { key: 'trial_balance', name: 'Trial balance', name_ar: 'ميزان المراجعة', formats: FORMATS, needs_period: true },
    ], recent }, meta: { retention_hours: 48 } },
    'POST /exports': { data: file(9) },
});

test('a file is offered in the formats of its report, and a statement is asked for with its period', async () => {
    await visit('/exports', files(), {}, async (page) => {
        const formats = () => page.all('select').find((select) => select.props.id === 'export-format').all('option').map((option) => option.text());
        const generate = () => page.all('button').find((button) => button.text().trim() === 'Generate');

        assert.equal(Boolean(generate().props.disabled), true);
        await page.fill('Report', 'trial_balance');
        assert.deepEqual(formats(), ['CSV', 'XLSX', 'PDF', 'XML', 'JSON']);
        await page.fill('Format', 'xml');
        assert.equal(Boolean(generate().props.disabled), true, 'a trial balance of no period was offered');

        // A format the next report has not got is not carried over to it.
        await page.fill('Report', 'products');
        assert.deepEqual(formats(), ['CSV', 'XLSX', 'PDF']);
        await page.click('Generate');

        await page.fill('Report', 'trial_balance');
        await page.fill('From', '2026-07-01');
        await page.fill('To', '2026-09-30');
        await page.click('Generate');

        assert.deepEqual(written(page), [
            ['POST /exports', { report: 'products', format: 'csv' }],
            ['POST /exports', { report: 'trial_balance', format: 'csv', from: '2026-07-01', to: '2026-09-30' }],
        ]);
    });
});

test('a file is listed by its name and what it is, with why it is kept or no longer given', async () => {
    const recent = [
        file(1),
        file(2, { report: 'trial_balance', name: 'Trial balance', name_ar: 'ميزان المراجعة', artifact_class: 'accounting_statement', artifact_class_label: 'Accounting statement, not audited', artifact_class_label_ar: 'قائمة محاسبية غير مدقَّقة' }),
        file(3, { report: 'filing_document', name: 'Filing', name_ar: 'الإقرار', artifact_class: 'draft', artifact_class_label: 'Draft, not filed with anybody', artifact_class_label_ar: 'مسوّدة', held: true }),
        file(4, { report: 'analytics.view', name: 'Tax by company', name_ar: 'Tax by company', download_url: null, revoked: 'legal_entity_revoked' }),
    ];

    await visit('/exports', files(recent), {}, (page) => {
        inOrder(page.all('table')[0].text(), 'Product catalogue', 'CSV', 'Trial balance', 'Accounting statement, not audited', 'Filing', 'Draft, not filed with anybody', 'Kept without a time limit',
            'Tax by company', 'About a legal entity you no longer have access to');
        // What most files are is not worth a line under every name.
        assert.equal(times(page.text(), 'Management report'), 0);
        assert.equal(times(page.text(), 'Kept without a time limit'), 1);
    });
    assert.match(await visit('/exports', files(recent), { locale: 'ar' }), /ميزان المراجعة[\s\S]*قائمة محاسبية غير مدقَّقة/);
});
