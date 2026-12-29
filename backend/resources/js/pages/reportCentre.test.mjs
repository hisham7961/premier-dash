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
    '/reports': { data: [{ id: 'finance', label: 'Finance', label_ar: 'المالية', reports: [PROFIT, RETURN, LEDGER, INVOICES, PRICING, DEALINGS] }], meta: {} },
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

const PRICING = entry('transfer_pricing', 'Transfer pricing', [
    column('company', 'text', 'Company'), LINE, column('kind', 'text', 'Transaction', { localised: true }), column('date', 'date', 'Date'), column('amount', 'money', 'Amount'), MONEY,
    column('method', 'text', 'Method', { localised: true }), column('evidence', 'text', 'Evidence', { localised: true }), column('conclusion', 'text', 'Conclusion', { localised: true }), column('review', 'text', 'Reviewer’s note'), NOTE,
]);

test('what was argued about a price stands once over the transactions it covers, and opens its file', async () => {
    const rows = [
        line('First Trading', 'heading', 'Goods with Example Sister', {
            method: 'Cost plus. Nothing is added there.', method_ar: 'التكلفة مضافاً إليها هامش.', evidence: 'An invented study of 2026.', evidence_ar: 'An invented study of 2026.',
            note: 'Version 1, a draft.', note_ar: 'الإصدار 1، مسودة.', source: { type: 'page', page: '/legal/cross-border/transfer-pricing/4?entity=1' },
        }),
        line('First Trading', 'account', 'INV/15', { kind: 'Sold', date: '2026-11-26', amount: '4200.000', currency: 'KWD', source: { type: 'invoice', id: 1073 } }),
        line('First Trading', 'total', 'Total sold', { kind: 'Sold', amount: '4200.000', currency: 'KWD' }),
        line('First Trading', 'account', 'Loan with Example Sister', { note: 'Agreement: a loan' }),
    ];

    await visit('/reports?report=transfer_pricing', centre(PRICING, rows), { companies: ONE }, (page) => {
        const table = page.all('table')[0].text();

        inOrder(table, 'Line', 'Date', 'Amount', 'Goods with Example Sister', 'Version 1, a draft.', 'Method', 'Cost plus. Nothing is added there.', 'Evidence', 'An invented study of 2026.',
            'INV/15', 'Nov 26, 2026', '4,200.000', 'Total sold', '4,200.000', 'Loan with Example Sister', 'Agreement: a loan');
        // A point nobody made has no line, a total has no date, and what a total adds up is in its name.
        assert.deepEqual(['Conclusion', 'Reviewer’s note', 'Transaction', 'Not available'].map((words) => times(table, words)), [0, 0, 0, 0]);
        assert.deepEqual(page.all('a').filter((link) => String(link.props.href).includes('transfer-pricing/')).map((link) => link.text().trim()), ['Goods with Example Sister']);
        assert.deepEqual(toInvoice(page), ['INV/15']);
        assert.deepEqual(page.driftingFigures(), []);
    });
    await visit('/reports?report=transfer_pricing', centre(PRICING, rows), { companies: ONE, locale: 'ar' }, (page) => {
        inOrder(page.all('table')[0].text(), 'الإصدار 1، مسودة.', 'Method ع', 'التكلفة مضافاً إليها هامش.', 'An invented study of 2026.');
        assert.deepEqual(page.driftingFigures(), []);
    });
});

const DEALINGS = entry('related_party', 'Dealings with related parties', [
    column('company', 'text', 'Company'), column('party', 'text', 'Related party', { localised: true }), column('basis', 'text', 'Why they are related', { localised: true }), column('kind', 'text', 'Transaction', { localised: true }),
    column('date', 'date', 'Date'), column('document', 'text', 'Document', { localised: true, leads: true }), column('amount', 'money', 'Amount'), MONEY, NOTE,
]);

test('what was done with a party stands under its name, and what the list cannot cover beside it', async () => {
    const sister = { company: 'First Trading', party: 'Example Sister', party_ar: 'الشقيقة', basis: 'Common ownership', basis_ar: 'ملكية مشتركة', kind: 'Sold', currency: 'KWD' };
    const rows = [
        { ...sister, date: '2026-11-26', document: 'INV/15', document_ar: 'INV/15', amount: '4200.000', level: 'account', source: { type: 'invoice', id: 1073 } },
        { ...sister, date: '2026-11-28', document: 'RINV/2', document_ar: 'RINV/2', amount: '-200.000', note: 'Credit note given', note_ar: 'إشعار دائن صادر', level: 'account' },
        { ...sister, document: 'Total sold', document_ar: 'إجمالي البيع', amount: '4000.000', level: 'total' },
        { company: 'First Trading', party: 'Example Holding', party_ar: 'القابضة', basis: 'Control', basis_ar: 'سيطرة', note: 'No contact is chosen for this party.', note_ar: 'لم تُختر جهة اتصال لهذا الطرف.', level: 'memo' },
        // The same party, of another company's.
        { ...sister, company: 'Second Trading', date: '2026-11-30', document: 'BILL/7', document_ar: 'BILL/7', kind: 'Bought', amount: '10.000', level: 'account' },
        { company: 'Third Trading', note: 'Nobody has confirmed whose books these are.', note_ar: 'لم يؤكد أحد لمن هذه الدفاتر.', level: 'memo' },
    ];

    await visit('/reports?report=related_party', centre(DEALINGS, rows), { companies: TWO }, (page) => {
        const table = page.all('table')[0].text();

        inOrder(table, 'Document', 'Date', 'Amount', 'First Trading', 'Example Sister', 'Common ownership', 'INV/15', 'Nov 26, 2026', '4,200.000', 'RINV/2', 'Credit note given', '−200.000', 'Total sold', '4,000.000',
            'Example Holding', 'Control', 'No contact is chosen for this party.', 'Second Trading', 'Example Sister', 'Common ownership', 'BILL/7', '10.000', 'Third Trading', 'Nobody has confirmed whose books these are.');
        // Once for each company it is a party to, and never on the lines.
        assert.deepEqual(['Example Sister', 'Common ownership', 'Related party', 'Why they are related', 'Transaction', 'Not available'].map((words) => times(table, words)), [2, 2, 0, 0, 0, 0]);
        assert.deepEqual(toInvoice(page), ['INV/15']);
        assert.deepEqual(page.driftingFigures(), []);
    });
    await visit('/reports?report=related_party', centre(DEALINGS, rows), { companies: TWO, locale: 'ar' }, (page) => {
        inOrder(page.all('table')[0].text(), 'الشقيقة', 'ملكية مشتركة', 'INV/15', 'إشعار دائن صادر', 'إجمالي البيع', 'القابضة', 'لم تُختر جهة اتصال لهذا الطرف.');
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
        const formats = () => page.all('div').find((group) => group.props.role === 'group' && group.props['aria-label'] === 'Format').all('button').map((option) => option.text().trim());
        const generate = () => page.all('button').find((button) => button.text().trim() === 'Generate');

        assert.equal(Boolean(generate().props.disabled), true);
        await page.fill('Report', 'trial_balance');
        assert.deepEqual(formats(), ['CSV', 'XLSX', 'PDF', 'XML', 'JSON']);
        await page.click('XML');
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
        file(4, { report: 'analytics.view', name: 'Tax by company', name_ar: 'Tax by company', download_url: null, revoked: 'entity_revoked' }),
    ];

    await visit('/exports', files(recent), {}, (page) => {
        inOrder(page.text(), 'Ready', 'Product catalogue', 'CSV', 'Trial balance', 'Accounting statement, not audited', 'Filing', 'Draft, not filed with anybody', 'Kept without a time limit',
            'Tax by company', 'About a legal entity you no longer have access to');
        // What most files are is not worth a line under every name.
        assert.equal(times(page.text(), 'Management report'), 0);
        assert.equal(times(page.text(), 'Kept without a time limit'), 1);
    });
    assert.match(await visit('/exports', files(recent), { locale: 'ar' }), /ميزان المراجعة[\s\S]*قائمة محاسبية غير مدقَّقة/);
});

test('a statement that needs another permission stands on the shelf of the statements, and what opens it is said once', async () => {
    const needs = { en: 'Needs permission to see salaries. Ask an owner to give it to you.', ar: 'يتطلب صلاحية الاطلاع على الرواتب. اطلبها من أحد الملاك.' };
    const answers = centre(PROFIT, PROFIT_ROWS);
    answers['/reports'].data = [
        { id: 'finance', label: 'Finance', label_ar: 'المالية', reports: [PROFIT], closed: [{ needs, reports: [{ id: 'trial_balance', label: 'Trial balance', label_ar: 'ميزان المراجعة' }, { id: 'balance_sheet', label: 'Balance sheet', label_ar: 'الميزانية' }] }] },
        { id: 'tax', label: 'Tax', label_ar: 'الضريبة', reports: [RETURN], closed: [] },
    ];

    await visit('/reports', answers, { companies: ONE }, (page) => {
        const rail = page.all('nav').map((one) => one.text()).find((text) => text.includes('Trial balance'));
        inOrder(rail, 'Finance', 'Profit and loss', 'Trial balance', 'Balance sheet', needs.en, 'Tax', 'VAT return');
        assert.equal(times(rail, needs.en), 1);
        assert.equal(times(rail, 'Needs a permission'), 2);
    });
});

test('a planned page of the connectivity center has its own name, and another hour takes nothing of its question', async () => {
    const definition = { report: 'enterprise_view', view: 'integrations.sources_today', companies: [7], question: { provider: 'invented_shop' }, title: { en: 'Sources today', ar: 'المصادر اليوم' } };
    const row = { id: 4, name: 'Every Sunday', format: 'pdf', cadence: 'weekly', hour: 7, weekday: 0, day_of_month: null, enabled: true, definition, last_status: null };
    await visit('/reports?report=profit_and_loss', { ...centre(PROFIT, PROFIT_ROWS), '/reports/schedules': { data: [row] }, 'PUT /reports/schedules/4': { data: row } }, { companies: ONE }, async (page) => {
        assert.match(page.text(), /Every Sunday/);
        assert.match(page.text(), /Sources today/);

        await page.click('Edit');
        await page.fill('At', 9);
        await page.click('Save');
        const { body } = page.asked.find(({ method }) => method === 'PUT');

        assert.deepEqual([body.report, body.view, body.companies, body.question, body.hour, body.weekday], ['enterprise_view', definition.view, [7], definition.question, 9, 0]);
    });
});
