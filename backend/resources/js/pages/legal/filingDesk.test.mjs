/*
 * What filings are made from, opened and read: the reports, the tax adjustments, and the
 * authorities' forms, taxonomies and addresses.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { legalEntities } from '../../testing/legal.mjs';
import { inOrder, times, visit as open, written } from '../../testing/visit.mjs';

const visit = (path, answers, options, look = () => {}) => open(path, answers, options, async (page) => {
    await look(page);
    assert.deepEqual(page.text().match(/\blegal\.\w+\.\w+/g) ?? [], []);
});

const openForm = (page) => page.all('div').find((piece) => piece.props.role === 'dialog');
const says = (piece, label) => piece.text().trim() === label;
/** The button of the form that is open. The page behind it may have one that says the same. */
async function press(page, label) {
    const button = openForm(page)?.all('button').find((piece) => says(piece, label));
    assert.ok(button, `no open form has a button that says "${label}"`);
    await page.fire(button, 'click');
}
/** A button of the row that says this. */
async function pressIn(page, tag, row, label) {
    const button = page.all(tag).find((piece) => piece.text().includes(row))?.all('button').find((piece) => says(piece, label));
    assert.ok(button, `the row of "${row}" has no button that says "${label}"`);
    await page.fire(button, 'click');
}
const tick = (page, label) => page.fire(page.all('label').find((piece) => says(piece, label)).all('input')[0], 'change', { target: { checked: true } });
const TWO = [{ id: 1, name: 'First Trading', currency_code: 'KWD' }];
const offered = (page) => page.all('nav').filter((nav) => nav.props['aria-label'] === 'Filings and what they are made from').flatMap((nav) => nav.all('a')).map((link) => link.text());

/* ── Reports ──────────────────────────────────────────────────────────────────────────── */

const report = (id, label, kind, over = {}) => ({
    id, label, label_ar: `${label} ع`, description: `${label} in a line.`, description_ar: `${label} في سطر.`, artifact_class: kind, available: true,
    formats: ['csv', 'xlsx', 'pdf', 'xml', 'json'], ...over,
});
const CATALOGUE = { data: [
    { id: 'returns', label: 'Returns', reports: [report('vat_return', 'VAT return', 'draft'), report('sales_tax', 'Sales tax', 'draft', { available: false })] },
    { id: 'ledger', label: 'Ledger', reports: [report('trial_balance', 'Trial balance', 'accounting_statement'), report('sales_orders', 'Sales orders', 'management_report', { formats: ['csv'] })] },
] };
const custom = (over = {}) => ({
    id: 4, name: 'Tax by company', description: 'For the chamber', shared: true, mine: true, author: 'Example accountant',
    figures: [{ key: 'tax', label: 'Tax', label_ar: 'الضريبة', withheld: false }], grouping: [{ key: 'company', label: 'Company', label_ar: 'الشركة', withheld: false }],
    grain: null, range: 'custom', start: '2026-07-01', end: '2026-09-30', format: 'xlsx', may_be_run: true, problems: [], last_run_at: null, updated_at: '2026-12-10T06:00:00Z', ...over,
});

test('the reports say what kind of document each is, and open in the report centre over these books', async () => {
    const answers = {
        '/reports': ({ query }) => (query.get('start') ? CATALOGUE : { data: [] }),
        '/legal/custom-reports': { data: [custom(), custom({ id: 5, name: 'Stopped', mine: false, may_be_run: false, problems: [{ code: 'x', message: 'A figure it was made of is gone.', message_ar: 'زال رقم.' }] })] },
        // What the centre asks for as it opens is its own business.
        '/reports/vat_return': { data: { columns: [], rows: [], totals: {} }, meta: { report: report('vat_return', 'VAT return', 'draft'), total: 0, per_page: 50, current_page: 1, last_page: 1 } },
        '/reports/saved': { data: [] },
        '/reports/schedules': { data: [] },
    };

    await visit('/legal/filings/reports', answers, { companies: TWO }, async (page) => {
        inOrder(page.text(), 'Drafts of returns', 'Making the file files nothing.', 'VAT return', 'Sales tax', 'Not available', 'Statements from the books', 'Trial balance', 'can be saved there as CSV, XLSX, PDF, XML, JSON',
            'Put together here', 'Tax by company', 'Tax, by Company. Jul 1', 'Everybody who may read reports can open it.', 'Stopped', 'A figure it was made of is gone.', 'Cannot be run');
        assert.ok(!page.text().includes('Sales orders'), 'what no program of an authority reads is not among them');
        const asked = page.asked.find(({ path }) => path === '/reports').query;
        assert.deepEqual([asked.getAll('companies[]').concat(asked.getAll('companies')).join(), asked.get('range')], ['1', 'custom']);

        await page.click('VAT return');
        assert.deepEqual([page.where().name, page.where().query.report], ['reports', 'vat_return']);
        const ran = page.asked.filter(({ path }) => path === '/reports/vat_return').at(-1)?.query;
        assert.ok(ran === undefined || (ran.get('start') === asked.get('start') && ran.get('end') === asked.get('end')), 'over the days that were chosen');
    });
});

test('books that are not open to a reader are said to be closed, and never to be missing', async () => {
    const pages = {
        '/legal/filings/reports': 'there is nothing to report from',
        '/legal/filings/adjustments': 'there is no profit to adjust',
        '/legal/tax-ledger': 'there are none to set payments against',
    };
    // Somebody let into the entity by name, and into no company: the link is told and its name is not.
    const kept = [{ id: 1, company_id: 8, company_name: null, link_state: 'verified' }];
    const proposed = [{ ...kept[0], link_state: 'proposed' }];

    for (const [path, none] of Object.entries(pages)) {
        const said = (company_links, locale = 'en') => visit(path, { '/legal/entities': legalEntities({ company_links }), '/legal/custom-reports': { data: [] } }, { companies: [], locale });

        const closed = await said(kept);
        assert.equal(times(closed, 'This entity’s books are not open to you'), 2, `${path}: under the entity, and where its figures would stand\n${closed}`);
        assert.ok(!closed.includes(none) && !closed.includes('No Odoo company is linked'), closed);
        inOrder(await said(kept, 'ar'), 'دفاتر هذا الكيان غير متاحة لك', 'دفاتر هذا الكيان غير متاحة لك');

        inOrder(await said(proposed), 'No Odoo company is linked', none);
    }
});

test('a reader is shown the ways in that will open for them', async () => {
    const answers = { '/legal/filing-forms': { data: [], meta: {} } };

    await visit('/legal/filings/forms', answers, { permissions: ['legal.view'] }, (page) => {
        assert.deepEqual(offered(page), ['Filings', 'Forms', 'Taxonomies', 'Connections']);
        assert.ok(!page.text().includes('Describe a form'), 'a reader describes none');
    });
    await visit('/legal/filings/forms', answers, {}, (page) => assert.deepEqual(offered(page), ['Filings', 'Reports', 'Tax adjustments', 'Forms', 'Taxonomies', 'Connections']));
});

const RUN = {
    data: {
        columns: [{ key: 'company', label: 'Company', type: 'text' }, { key: 'tax', label: 'Tax', type: 'money' }, { key: 'orders', label: 'Orders', type: 'count' }],
        rows: [['First Trading', '1250.500', '12'], ['Second Trading', 'No rate is on record for this day.', null]],
    },
    meta: { report: custom(), total: 340, period: { from: '2026-07-01', to: '2026-09-30' }, currency: 'KWD', artifact_class: 'draft' },
};

test('a report put together here shows its days and rows, and says where it stops', async () => {
    const answers = { '/legal/custom-reports/4/run': RUN };

    await visit('/legal/filings/reports/4', answers, { companies: TWO }, (page) => {
        inOrder(page.text(), 'Tax by company', 'For the chamber', 'Jul 1', '2026', 'What it shows', 'Tax, by Company', 'Put together by', 'Example accountant',
            'Tax (KWD)', 'First Trading', '1,250.500', '12', 'Second Trading', 'No rate is on record for this day.', 'These are the first 2 rows of 340.', 'Nothing has been filed from here.');
        assert.deepEqual(page.driftingFigures(), []);
    });
    await visit('/legal/filings/reports/4', { '/legal/custom-reports/4/run': { ...RUN, meta: { ...RUN.meta, report: custom({ mine: false }) } } }, { permissions: ['legal.view', 'reports.view'] }, (page) => {
        for (const act of ['Save it as XLSX', 'Change the report', 'Delete the report']) assert.ok(!page.text().includes(act), `"${act}" is not this reader's`);
    });
    inOrder(await visit('/legal/filings/reports/9', { '/legal/custom-reports/9/run': () => new Response('{}', { status: 404 }) }), 'This report is not here');
});

test('what a report can be split by follows from the figures chosen for it', async () => {
    const answers = {
        '/reports': CATALOGUE,
        '/legal/custom-reports': { data: [] },
        '/analytics/metrics': { data: [
            { id: 'tax', label: 'Tax', label_ar: 'الضريبة', group: 'tax', aggregation: 'additive', dimensions: ['company'] },
            { id: 'orders', label: 'Orders', label_ar: 'الطلبات', group: 'sales', aggregation: 'additive', dimensions: ['company', 'product'] },
        ] },
        '/analytics/dimensions': { data: [{ id: 'company', label: 'Company', label_ar: 'الشركة', available: true }, { id: 'product', label: 'Product', label_ar: 'المنتج', available: true }], meta: { grains: [{ id: 'month', en: 'Month', ar: 'شهر' }] } },
        'POST /legal/custom-reports': { data: custom({ id: 4 }) },
        '/legal/custom-reports/4/run': RUN,
    };

    await visit('/legal/filings/reports', answers, { companies: TWO }, async (page) => {
        await page.click('Put a report together');
        assert.ok(!openForm(page).text().includes('Split by'), 'nothing is chosen that could be split');
        await page.fill('What to call it', 'Tax by company');
        await tick(page, 'Orders');
        assert.match(openForm(page).text(), /Split by[\s\S]*Company[\s\S]*Product/);
        await tick(page, 'Product');
        await tick(page, 'Tax');
        assert.ok(!openForm(page).text().includes('Product'), 'tax is not recorded by product');
        await tick(page, 'Company');
        await press(page, 'Save the report');

        assert.deepEqual(written(page), [['POST /legal/custom-reports', { name: 'Tax by company', figures: ['orders', 'tax'], grouping: ['company'], range: 'last_quarter', format: 'pdf', shared: false }]]);
        assert.equal(page.where().name, 'legal.filing.report');
    });
});

/* ── Tax adjustments ──────────────────────────────────────────────────────────────────── */

const rule = (key, title, over = {}) => ({ key, title, title_ar: `${title} ع`, rate: '50', why: null, why_ar: null, ...over });
const adjusted = (over = {}) => ({ data: {
    period: { from: '2026-10-01', to: '2026-12-31', name: 'October to December 2026', name_ar: 'أكتوبر إلى ديسمبر 2026' },
    elsewhere: [{ from: '2026-01-01', to: '2026-12-31', name: 'The year 2026', name_ar: 'السنة 2026', count: 1 }],
    adjustments: [
        { id: 1, direction: 'added_back', name: 'Donations', rule_key: 'profit.donations', amount: '1250.000', currency: 'KWD', basis: 'Account 6400', recorded_by: 'Example accountant', recorded_at: '2026-12-10T06:00:00Z' },
        { id: 2, direction: 'added_back', name: 'Entertainment', rule_key: null, amount: null, currency: 'KWD', basis: 'To be looked at', recorded_by: 'Example accountant', recorded_at: '2026-12-11T06:00:00Z' },
    ],
    rules: { added_back: [rule('profit.donations', 'Donations')], left_out: [rule('profit.dividends', 'Dividends received')] },
    ...over,
} });

test('an adjustment with no rule or no amount, and a rule nobody answered, each leave the taxable profit unknown', async () => {
    const answers = { '/legal/entities/1/tax-adjustments': adjusted() };

    await visit('/legal/filings/adjustments?period=2026-q4', answers, { companies: TWO }, (page) => {
        inOrder(page.text(), '2 still unsettled', 'the taxable profit is unknown', 'Recorded for other periods:', 'The year 2026',
            'Put back into the profit', 'Donations', 'Under: Donations. 50% of it counts.', '1,250.000', 'Entertainment', 'No approved rule is named for it', 'Nobody has put an amount to it',
            'Left out of the profit', 'Dividends received', 'If it comes to nothing, record nought.', 'Not answered');
        assert.deepEqual(page.driftingFigures(), []);
    });
    inOrder(await visit('/legal/filings/adjustments', answers, { companies: TWO, locale: 'ar' }), 'تعديلان غير محسومين', 'ما يُضاف إلى الربح', 'ويُحتسب منه', 'ما يُستبعد من الربح');
    inOrder(await visit('/legal/filings/adjustments', { '/legal/entities/1/tax-adjustments': adjusted({ adjustments: [], elsewhere: [], rules: { added_back: [], left_out: [] } }) }, { companies: TWO }),
        'Nothing recorded for this period', 'No approved rule asks for an adjustment here either.', 'Nothing is put back');
});

test('an adjustment is recorded for this period under the rule it answers, and taken out with a reason', async () => {
    const answers = {
        '/legal/entities/1/tax-adjustments': adjusted(),
        'POST /legal/entities/1/tax-adjustments': { data: { id: 3 } },
        'DELETE /legal/tax-adjustments/1': new Response(null, { status: 204 }),
    };

    await visit('/legal/filings/adjustments', answers, { companies: TWO }, async (page) => {
        const { from, to } = Object.fromEntries(page.asked.find(({ path }) => path.endsWith('tax-adjustments')).query);
        await pressIn(page, 'li', 'Dividends received', 'Record it');
        await page.fill('Amount (KWD)', '٠');
        await page.fill('What it rests on', 'No dividends were received.');
        await press(page, 'Record it');
        await pressIn(page, 'li', 'Donations', 'Take it out');
        await page.fill('Why', 'Entered twice by mistake.');
        await press(page, 'Take it out');

        assert.deepEqual(written(page), [
            ['POST /legal/entities/1/tax-adjustments', { name: 'Dividends received', amount: '0', basis: 'No dividends were received.', direction: 'left_out', company_id: 1, period_from: from, period_to: to, rule_key: 'profit.dividends' }],
            ['DELETE /legal/tax-adjustments/1', { reason: 'Entered twice by mistake.' }],
        ]);
    });
});

/* A profit more than one place taxes. The places, the rule and the figures are invented. */
const MEASURES = [
    { code: 'profit', en: 'Profit earned there', ar: 'الربح المحقَّق هناك', has_a_whole: false, is_a_number: false },
    { code: 'sales', en: 'Sales', ar: 'المبيعات', has_a_whole: true, is_a_number: false },
    { code: 'people', en: 'People employed', ar: 'العاملون', has_a_whole: true, is_a_number: true },
];
const figure = (measure, over = {}) => ({ measure, asked: true, id: null, here: null, everywhere: null, currency: null, basis: null, recorded_by: null, recorded_at: null, ...over });
const PLACES = [
    {
        id: 21, name: 'Example North', name_ar: 'الشمال المثال', why: null, why_ar: null, is_open: true,
        rule: { title: 'Division (example)', title_ar: 'التقسيم (مثال)', version_id: 9, says: { en: 'The profit is divided by sales (1 of 2), people (1 of 2).', ar: 'يُقسَّم الربح بحسب المبيعات (1 من 2)، العاملين (1 من 2).' }, counts: null },
        figures: [
            figure('sales', { id: 5, here: '9000.000', everywhere: '20000.000', currency: 'KWD', basis: 'Orders delivered there', recorded_by: 'Example accountant', recorded_at: '2026-12-10T06:00:00Z' }),
            figure('people'),
        ],
    },
    { id: 22, name: 'Example South', name_ar: 'الجنوب المثال', why: 'No approved rule says how the profit is divided.', why_ar: 'لا قاعدة معتمدة تبيّن كيف يُقسَّم الربح.', is_open: true, rule: null, figures: [] },
];

test('each place that taxes the profit says its rule, what is recorded and what is missing', async () => {
    const answers = { '/legal/entities/1/tax-adjustments': adjusted({ places: PLACES, measures: MEASURES }) };

    await visit('/legal/filings/adjustments', answers, { companies: TWO }, (page) => {
        inOrder(page.text(), 'Where the profit is taxed', 'Example North', 'Under: Division (example)', 'divided by sales (1 of 2)',
            'Sales', 'Out of 20,000.000 KWD in all places together', '9,000.000', 'People employed', 'If there was nothing, record nought.', 'Not settled',
            'Example South', 'No approved rule says how the profit is divided.', 'Not settled');
        assert.deepEqual(page.driftingFigures(), []);
    });
    inOrder(await visit('/legal/filings/adjustments', answers, { companies: TWO, locale: 'ar' }), 'الشمال المثال', 'التقسيم (مثال)', 'المبيعات', 'الجنوب المثال', 'لا قاعدة معتمدة');

    // A business in one place is not told of a division it has none of.
    assert.doesNotMatch(await visit('/legal/filings/adjustments', { '/legal/entities/1/tax-adjustments': adjusted({ places: [], measures: MEASURES }) }, { companies: TWO }), /Where the profit is taxed/);
});

test('what the law at home makes of a profit taxed abroad stands with its place, settled or not', async () => {
    const abroad = (also) => ({ id: 23, name: 'Exampleland', name_ar: 'بلد المثال', why: 'It taxes what is earned there.', why_ar: 'يخضع هناك ما كُسب فيه.', is_open: also.some((one) => one.is_open), rule: null, figures: [], also });
    const open = (page, words) => page.all('p').filter((piece) => piece.text() === words).map((piece) => /late/.test([piece.props.class].flat().join(' ')));
    const settled = { en: 'The tax paid there comes off the tax here, up to 300.000 KWD.', ar: 'تُخصم الضريبة المدفوعة هناك من الضريبة هنا في حدود 300.000 KWD.', is_open: false };
    const waits = { en: 'The profit earned there is not recorded, so nothing comes off yet.', ar: 'الربح المحقَّق هناك غير مسجَّل، فلا يُخصم شيء بعد.', is_open: true };
    const at = (...also) => ({ '/legal/entities/1/tax-adjustments': adjusted({ places: [abroad(also)], measures: MEASURES, adjustments: [], rules: { added_back: [], left_out: [] } }) });

    await visit('/legal/filings/adjustments', at(settled), { companies: TWO }, (page) => {
        inOrder(page.text(), 'Exampleland', 'It taxes what is earned there.', settled.en);
        assert.deepEqual(open(page, settled.en), [false]);
        assert.ok(!page.text().includes('Not settled'));
    });
    await visit('/legal/filings/adjustments', at(settled, waits), { companies: TWO }, (page) => {
        inOrder(page.text(), 'Exampleland', settled.en, waits.en, 'Not settled');
        assert.deepEqual(open(page, waits.en), [true]);
    });
    await visit('/legal/filings/adjustments', at(settled, waits), { companies: TWO, locale: 'ar' }, (page) => {
        inOrder(page.text(), 'بلد المثال', waits.ar);
        assert.deepEqual(page.driftingFigures(), []);
    });
});

test('a figure of a place is recorded with the total for all places, corrected and taken out with a reason', async () => {
    const answers = {
        '/legal/entities/1/tax-adjustments': adjusted({ places: PLACES, measures: MEASURES }),
        'POST /legal/entities/1/tax-place-figures': { data: { id: 6 } },
        'DELETE /legal/tax-place-figures/5': new Response(null, { status: 204 }),
    };

    await visit('/legal/filings/adjustments', answers, { companies: TWO }, async (page) => {
        const { from, to } = Object.fromEntries(page.asked.find(({ path }) => path.endsWith('tax-adjustments')).query);
        const of = { company_id: 1, period_from: from, period_to: to, jurisdiction_id: 21 };

        await page.click('Record for Example North: People employed');
        await page.fill('In Example North', '٣');
        await page.fill('In all places together', '9.5');
        await page.fill('What it rests on', 'The payroll of the period.');
        await press(page, 'Record it');

        await page.click('Correct for Example North: Sales');
        await page.fill('In Example North', '10000');
        await page.fill('Why', 'The first figure left out a month.');
        await press(page, 'Save');

        await page.click('Take out for Example North: Sales');
        await page.fill('Why', 'Recorded for another year.');
        await press(page, 'Take it out');

        assert.deepEqual(written(page), [
            ['POST /legal/entities/1/tax-place-figures', { ...of, measure: 'people', here: '3', everywhere: '9.5', basis: 'The payroll of the period.' }],
            ['POST /legal/entities/1/tax-place-figures', { ...of, measure: 'sales', here: '10000', everywhere: '20000.000', basis: 'Orders delivered there', reason: 'The first figure left out a month.', instead_of: 5 }],
            ['DELETE /legal/tax-place-figures/5', { reason: 'Recorded for another year.' }],
        ]);
    });
});

/* ── Forms ────────────────────────────────────────────────────────────────────────────── */

const LABELS = { draft: ['Draft', 'مسوّدة'], waiting: ['Waiting for approval', 'بانتظار الاعتماد'], approved: ['Approved', 'معتمد'], retired: ['Withdrawn', 'مسحوب'] };
const published = (id, status, over = {}) => ({
    id, authority_id: 4, authority: 'Example Returns Office', authority_ar: 'مكتب الإقرارات المثال', jurisdiction: 'EX', code: 'EX-1', version: '2026.1',
    title: 'Example return', title_ar: 'إقرار مثال', published_at: 'https://example.invalid/form', effective_from: '2026-01-01', effective_to: null,
    status: status === 'waiting' ? 'draft' : status, status_label: LABELS[status][0], status_label_ar: LABELS[status][1], approved_by: status === 'approved' ? 'Example owner' : null,
    approved_at: status === 'approved' ? '2026-12-01T06:00:00Z' : null, request_id: status === 'waiting' ? 8 : null, may_change: status === 'draft', still_needs: [], proven_on: null, proven_by: [], ...over,
});
const field = (key, label, source, from, over = {}) => ({ key, label, label_ar: `${label} ع`, section: 'Sales', section_ar: 'المبيعات', type: source === 'figure' ? 'money' : 'text', source, from, required: true, ...over });
const FIELDS = [field('B1', 'Tax on sales', 'figure', 'vat_return.output_tax'), field('C1', 'Who fills it in', 'answer', null, { section: 'Declaration', section_ar: 'الإقرار' }), field('C2', 'Reference', 'none', null, { section: 'Declaration', section_ar: 'الإقرار', required: false })];
const VOCABULARY = { data: {
    figures: [{ key: 'vat_return.output_tax', label: 'Tax on sales', label_ar: 'الضريبة على المبيعات', group: 'VAT return', group_ar: 'إقرار القيمة المضافة' }],
    facts: [{ key: 'entity.name', label: 'Name', label_ar: 'الاسم' }, { key: 'entity.registration_number', label: 'Registration number', label_ar: 'رقم السجل' }, { key: 'entity.tax_identification_number', label: 'Tax number', label_ar: 'الرقم الضريبي' }, { key: 'period.to', label: 'Last day', label_ar: 'آخر يوم' }],
    registrations: [{ key: 'vat', name: 'Value added tax', name_ar: 'ضريبة القيمة المضافة' }], answers: [{ key: 'answer.C1', label: 'Who fills it in', label_ar: 'من يعبّئه' }], sources: ['figure', 'fact', 'answer', 'none'], types: ['money', 'number', 'text', 'date'],
} };
const form = (id, status, over = {}) => ({ [`/legal/filing-forms/${id}`]: { data: { ...published(id, status, over), field_count: 3, fields: over.fields ?? FIELDS } }, '/legal/filing-forms/vocabulary': VOCABULARY });

test('the forms described here say whose they are, for when, and whether filings may use them', async () => {
    const answers = { '/legal/filing-forms': { data: [published(1, 'approved'), published(2, 'waiting', { version: '2027.1', effective_from: '2027-01-01', effective_to: '2027-12-31' })], meta: {} } };

    inOrder(await visit('/legal/filings/forms', answers), 'Forms', 'Example return', 'EX-1', 'Version 2026.1', 'Example Returns Office', 'from Jan 1, 2026', 'Approved', 'Not proven yet', 'Version 2027.1', 'Waiting for approval');
    inOrder(await visit('/legal/filings/forms', { '/legal/filing-forms': { data: [], meta: {} } }), 'No authority’s form is described here yet', 'Describe a form');
});

test('each field says what fills it, and one that nothing fills is not passed over', async () => {
    await visit('/legal/filings/forms/1', form(1, 'draft'), {}, (page) => inOrder(page.text(), 'Draft', 'No filing uses it until it is approved.', '1 field has nothing to fill it yet', 'Ask for approval',
        'Read it where the authority publishes it', 'Sales', 'B1', 'Tax on sales', 'Tax on sales', 'VAT return', 'Declaration', 'C1', 'A person’s answer', 'C2', 'May be left empty', 'Nothing fills it yet'));
    await visit('/legal/filings/forms/1', form(1, 'draft', { fields: [], still_needs: [{ code: 'no_fields', message: 'Describe at least one field.', message_ar: 'صِف خانة.' }] }), {}, (page) => {
        inOrder(page.text(), 'Before anybody can be asked to approve it:', 'Describe at least one field.', 'No field is described yet.');
        assert.ok(page.all('button').find((piece) => says(piece, 'Ask for approval')).props.disabled !== undefined);
    });
    const kept = await visit('/legal/filings/forms/1', form(1, 'approved'), { permissions: ['legal.view'] });
    inOrder(kept, 'Approved', 'it no longer changes', 'It is not proven yet.', 'by Example owner');
    for (const act of ['Add a field', 'Edit', 'Describe another version', 'Withdraw it']) assert.ok(!kept.includes(act), `"${act}" is not this reader's`);
});

test('a field is added where it was asked to stand, and the form is sent whole', async () => {
    await visit('/legal/filings/forms/1', { ...form(1, 'draft'), 'PATCH /legal/filing-forms/1': { data: {} } }, {}, async (page) => {
        await page.click('Add a field');
        await page.fill('Number of the field', 'B2');
        await page.fill('Stands after', 'B1');
        await page.fill('What it asks for (In English)', 'Registration');
        await page.fill('What it asks for (In Arabic)', 'التسجيل');
        await page.fill('Section (In English)', 'Sales');
        await page.fill('Section (In Arabic)', 'المبيعات');
        await page.fill('Filled from', 'fact');
        await page.fill('What on record', 'registration.vat');
        await press(page, 'Save');
        await pressIn(page, 'tr', 'C2', 'Take out');
        await press(page, 'Take the field out');

        const [added, dropped] = written(page).map(([, { fields }]) => fields);
        assert.deepEqual(added.map(({ key }) => key), ['B1', 'B2', 'C1', 'C2']);
        assert.deepEqual(added[1], field('B2', 'Registration', 'fact', 'registration.vat', { label_ar: 'التسجيل' }));
        assert.deepEqual(dropped.map(({ key }) => key), ['B1', 'C1']);
    });
});

test('what an authority changes is described beside the version it changed', async () => {
    const answers = { ...form(1, 'approved'), 'POST /legal/filing-forms': { data: { id: 2 } }, ...form(2, 'draft', { version: '2027.1' }) };

    await visit('/legal/filings/forms/1', answers, {}, async (page) => {
        await page.click('Describe another version');
        await page.fill('Version', '2027.1');
        await page.fill('Where it is published', 'Example gazette, issue 9');
        await page.fill('In force from', '2027-01-01');
        await press(page, 'Describe another version');

        assert.deepEqual(written(page), [['POST /legal/filing-forms', { version: '2027.1', title: 'Example return', title_ar: 'إقرار مثال', published_at: 'Example gazette, issue 9', effective_from: '2027-01-01', authority_id: 4, code: 'EX-1', fields: FIELDS }]]);
        assert.deepEqual([page.where().name, page.where().params.form], ['legal.filing.form', '2']);
    });
});

test('a form that was made up is said to be one when it is described, and says so from then on', async () => {
    const answers = { '/legal/filing-forms': { data: [published(1, 'approved', { test_only: true }), published(2, 'approved')], meta: {} }, 'POST /legal/filing-forms': { data: { id: 1 } }, ...form(1, 'approved', { test_only: true }) };

    await visit('/legal/filings/forms', answers, {}, (page) => {
        inOrder(page.text(), 'Version 2026.1', 'Invented, for trying the software', 'Version 2026.1', 'Not proven yet');
        assert.equal(page.text().split('Not proven yet').length, 2, 'what was invented is not waiting to be proven');
    });
    await visit('/legal/filings/forms/1', answers, {}, async (page) => {
        inOrder(page.text(), 'It is made up and is not its authority’s own.', 'no country counts as supported because of it');
        assert.ok(!page.text().includes('It is not proven yet.'));

        // Whatever follows an invented version is invented as well, and nobody is asked again.
        await page.click('Describe another version');
        assert.ok(!openForm(page).text().includes('It is invented, for trying the software'));
        await page.fill('Version', '2027.1');
        await page.fill('Where it is published', 'Nowhere');
        await page.fill('In force from', '2027-01-01');
        await press(page, 'Describe another version');
        assert.equal(written(page).at(-1)[1].test_only, true);
    });
});

/* ── Taxonomies ───────────────────────────────────────────────────────────────────────── */

const mapping = (id, figure, name, over = {}) => ({ id, figure, concept_namespace: 'http://example.invalid/2026', concept_name: name, period_type: 'duration', unit: 'currency', decimals: '3', sign: 1, entity_scheme: 'http://example.invalid/ids', entity_identifier: 'tax_identification_number', members: [], ...over });
const taxonomy = (id, status, over = {}) => ({
    [`/legal/taxonomies/${id}`]: { data: { ...published(id, status, over), entry_point: 'http://example.invalid/2026/return.xsd', files: [{ id: 1, path: 'return.xsd', role: 'schema', sha256: 'a' }], mappings: [mapping(1, 'entity.name', 'LegalName', { unit: 'none', decimals: null })], ...over } },
    '/legal/filing-forms/vocabulary': VOCABULARY,
});
const CONCEPTS = [['TaxOnSales', 'monetary', 'duration', 'currency'], ['TaxOwed', 'monetary', 'instant', 'currency'], ['LegalName', 'text', 'duration', 'none']]
    .map(([name, holds, period_type, unit]) => ({ namespace: 'http://example.invalid/2026', name, holds, period_type, unit }));

test('a figure is given one of the names its own kind can have, and the rest is carried over', async () => {
    const answers = {
        ...taxonomy(3, 'draft'),
        // The server offers only the names that take a value like the one that is being named.
        '/legal/taxonomies/3/concepts': ({ query }) => ({ data: CONCEPTS.filter(({ name, holds }) => name.includes(query.get('search') ?? '') && (query.get('figure') !== 'vat_return.output_tax' || holds === 'monetary')), meta: { total: 140 } }),
        '/legal/taxonomies/3/breakdown': { data: [] },
        'PUT /legal/taxonomies/3/mappings': { data: {} },
    };

    await visit('/legal/filings/taxonomies/3', answers, {}, async (page) => {
        inOrder(page.text(), 'Draft', 'Entry point', 'http://example.invalid/2026/return.xsd', 'Its files', 'return.xsd', 'Schema', 'What each figure is reported as', 'Name', 'LegalName', 'over a period', 'The entity is identified by: Tax number.');
        assert.equal(page.asked.find(({ path }) => path.endsWith('vocabulary')).query.get('authority_id'), '4', 'the answers its own forms ask for');

        await page.click('Give a figure its concept');
        await page.fill('Comes from', 'VAT return');
        await page.fill('Figure', 'vat_return.output_tax');
        const choice = openForm(page).text();
        inOrder(choice, 'TaxOnSales', 'over a period', 'TaxOwed', 'on one day', 'among the first 2 of 140');
        assert.ok(!choice.includes('LegalName'), 'a name for words cannot hold an amount');
        await page.fire(openForm(page).all('input').find((piece) => piece.props.value === 'TaxOwed'), 'change');
        const broken = page.asked.find(({ path }) => path.endsWith('breakdown')).query;
        assert.deepEqual([broken.get('concept_namespace'), broken.get('concept_name')], ['http://example.invalid/2026', 'TaxOwed']);
        await page.fill('Exact to how many decimal places', '3');
        await press(page, 'Save');

        assert.deepEqual(written(page), [['PUT /legal/taxonomies/3/mappings', {
            decimals: '3', entity_identifier: 'tax_identification_number', entity_scheme: 'http://example.invalid/ids',
            figure: 'vat_return.output_tax', concept_namespace: 'http://example.invalid/2026', concept_name: 'TaxOwed', sign: 1, members: [],
        }]]);
    });
});

test('files are taken in one after another, and what was taken in before a refusal stays', async () => {
    const kept = [];
    const answers = {
        ...taxonomy(3, 'draft', { files: [], mappings: [], still_needs: [{ code: 'no_schema', message: 'The schema has not been uploaded.', message_ar: 'لم يُرفع المخطط.' }] }),
        'POST /legal/taxonomies/3/parts': ({ body }) => {
            if (body.path === 'page.html') return new Response(JSON.stringify({ problems: ['file_not_xml'], details: [{ code: 'file_not_xml', en: 'This is not an XML file that can be read safely.', ar: 'ليس ملف XML.' }] }), { status: 422 });
            kept.push(body.path);

            return { data: {} };
        },
    };

    await visit('/legal/filings/taxonomies/3', answers, {}, async (page) => {
        inOrder(page.text(), 'The schema has not been uploaded.', 'None of its files is here yet.', 'Add the files first.');
        await page.click('Add files');
        await page.fire(page.all('input').find((piece) => piece.props.type === 'file'), 'change', { target: { files: ['return.xsd', 'page.html', 'sums.xml'].map((name) => new File(['x'], name)) } });
        await press(page, 'Add files');

        assert.deepEqual(kept, ['return.xsd']);
        const left = openForm(page).text();
        assert.ok(!left.includes('return.xsd') && left.includes('page.html') && left.includes('sums.xml'), left);
        assert.match(left, /not an XML file/);
    });
});

/* ── Connections ──────────────────────────────────────────────────────────────────────── */

const reached = (id, name, state, label, endpoint = null) => ({ authority_id: id, authority: name, authority_ar: name, jurisdiction: 'Exampleland', jurisdiction_ar: 'بلد المثال', state, state_label: label, state_label_ar: label, endpoint });
const endpoint = (id, over = {}) => ({ id, connector: 'example', url: 'https://filings.example.gov/in', environment: 'test', verified_at: null, verified_from: null, allowed_at: null, ...over });

test('no authority is connected until somebody has recorded, confirmed and allowed its address', async () => {
    const answers = {
        '/legal/filing-connections': { data: [
            reached(4, 'Example Returns Office', 'no_verified_endpoint', 'No verified address', endpoint(1)),
            reached(5, 'Example Registry', 'no_verified_endpoint', 'No verified address'),
            reached(6, 'Example Customs', 'host_not_approved', 'Address verified, connection not allowed', endpoint(2, { verified_at: '2026-12-01T06:00:00Z', verified_from: 'Its letter of 1 December' })),
        ], meta: { sending_is_open: false } },
        'POST /legal/filing-connections/1/verification': { data: [] },
        'POST /legal/filing-connections/2/permission': { data: [] },
    };

    await visit('/legal/filings/connections', answers, {}, async (page) => {
        inOrder(page.text(), 'Connected authorities', 'None', 'A person hands every filing in', 'Sending from this platform is switched off', 'Example Returns Office', 'Address for testing: https://filings.example.gov/in', 'No verified address',
            'Example Customs', 'Confirmed on Dec 1, 2026, from: Its letter of 1 December', 'connection not allowed', 'Without an address', 'Example Registry', 'Add an address');
        await page.click('Confirm the address');
        await page.fill('Where you saw it', 'The page for developers');
        await press(page, 'Save');
        await page.click('Allow the connection');
        await press(page, 'Allow the connection');
        assert.deepEqual(written(page), [['POST /legal/filing-connections/1/verification', { verified_from: 'The page for developers' }], ['POST /legal/filing-connections/2/permission', {}]]);
    });

    const read = await visit('/legal/filings/connections', answers, { permissions: ['legal.view'] });
    for (const act of ['Add an address', 'Confirm the address', 'Allow the connection', 'Take out']) assert.ok(!read.includes(act), `"${act}" is not this reader's`);
    assert.match(read, /Example Registry\s+No verified address/);
});
