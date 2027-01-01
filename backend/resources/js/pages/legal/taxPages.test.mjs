/*
 * The three tax pages of the Legal & Compliance Center, opened and read.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { eachSentenceOnce } from '../../lib/bilingual.js';
import { openPage } from '../../testing/openPage.mjs';
import { estimate, legalEntities, money, unavailable } from '../../testing/legal.mjs';

const noRate = unavailable('missing_exchange_rate', 'Missing USD exchange rate on 2026-10-04.', 'أسعار الصرف الناقصة: USD. في تاريخ 2026-10-04.');
const rateRow = (over = {}) => ({
    rule_key: 'vat.standard', title: 'Standard rate', title_ar: 'النسبة الأساسية', rule_version_id: 4711,
    pack_version: '2026.01', rate: '5', from: '2026-10-01', to: '2026-12-31', ...over,
});

/** What the report centre offers this reader: two tax reports, and one that is not about tax. */
const report = (id, label, over = {}) => ({ id, label, label_ar: `${label} ع`, available: true, formats: ['csv'], ...over });
const CATALOGUE = { data: [
    { id: 'sales', reports: [report('sales_summary', 'Sales summary')] },
    { id: 'tax', reports: [report('tax_summary', 'Tax summary'), report('tax_by_rate', 'Tax by rate')] },
] };

/** Opens a page about entity 1 with these answers, reads it, and closes it. */
async function read(path, answers, options = {}, look = () => {}) {
    const page = await openPage(path, { ...options, answers: { '/legal/entities': legalEntities(), '/reports': CATALOGUE, '/ai/capabilities': { data: {} }, ...answers } });
    try {
        await look(page);

        return page.text();
    } finally {
        page.close();
    }
}

const lines = (text) => text.split('\n');
const times = (text, sentence) => text.split(sentence).length - 1;

/* ── The tax position ─────────────────────────────────────────────────────────────────── */

const position = ({ figures = {}, basis = {}, ...over } = {}) => ({
    data: {
        figures: {
            tax_net: money('412.500'),
            tax_collected: money('500.000'),
            tax_paid: money('87.500'),
            taxable_base: money('10000.000'),
            sales_base: money('10000.000'),
            tax_estimated: estimate('500.000'),
            estimate_difference: estimate('0.000'),
            base_at_a_decided_rate: money('10000.000'),
            base_without_a_decided_rate: money('0.000'),
            ...figures,
        },
        basis: {
            companies_counted: 1, companies_excluded_unverified: 0,
            sale_shapes: 1, sale_shapes_decided: 1, sale_shapes_decided_without_a_value: 0, sale_shapes_undecided: 0,
            rates_in_force: [rateRow()], rate_changed_on: [], rules_ambiguous: [], sale_attributes_read: [],
            ...basis,
        },
        classification: {
            state: 'ok',
            shapes: [{ state: 'decided', rate: '5', base: money('10000.000'), lines: 12, attributes: {}, from: '2026-10-01', to: '2026-12-31', reason: null, reason_ar: null, agreed_with: [] }],
        },
        ...over,
    },
    meta: { recorded_note: 'What the books recorded.', base_note: 'Two bases.', estimate_note: 'An estimate is not a return.' },
});

const taxPosition = (answer, options, look) => read('/legal/tax-position', { '/legal/entities/1/tax-position': answer }, options, look);

test('the tax position asks for the period on screen and leads with the net on record, the estimate beside it', async () => {
    const text = await taxPosition(position(), {}, async (page) => {
        const { query } = page.asked.find((request) => request.path.endsWith('/tax-position'));
        assert.match(query.get('from'), /^\d{4}-\d{2}-01$/);
        assert.ok(query.get('to') > query.get('from'));
    });

    assert.match(text, /Net tax on record Q\d \d{4}\n412\.500 ?KWD/);
    assert.match(text, /1 company counted\. A rate is settled for 1 of 1 kinds of sale/);
    assert.match(text, /In the books, Tax collected\s*500\.000 KWD\s*By the approved rules\s*500\.000 KWD ?Estimate/);
    assert.match(text, /Every sale of the period/);
});

test('where the books recorded no tax the figure of the rules leads, as the estimate it is', async () => {
    const text = await taxPosition(position({ figures: { tax_net: money('0.000'), tax_collected: money('0.000') } }));

    assert.match(text, /Estimated tax Q\d \d{4}\n500\.000 ?KWD ?Estimate/);
    assert.match(text, /Net tax on record\n0\.000 KWD/, 'what the books say is still beside it');
});

test('the rule is named by its title and its pack, and never by a database number', async () => {
    const text = await taxPosition(position());

    assert.match(text, /5%\nStandard rate\nOct 1 – Dec 31, 2026\nRule pack 2026\.01 vat\.standard/);
    assert.ok(!text.includes('4711'), 'the number of a row in a table says nothing to a reader');
});

test('one missing exchange rate is one sentence, and nothing it touches is a nought', async () => {
    const text = await taxPosition(position({ figures: { sales_base: noRate, tax_estimated: noRate, base_at_a_decided_rate: noRate } }));

    assert.equal(times(text, 'Missing USD exchange rate on 2026-10-04.'), 1, 'one reason, however many figures it is about');
    assert.match(text, /Estimated tax, Sales with a settled rate: Missing USD/);
    assert.equal(times(text, 'Not available'), 3);
});

test('a credit against the tax is taken off beside the estimate, which stays as it was', async () => {
    assert.ok(!(await taxPosition(position())).includes('Tax credits'), 'none on the register is not a credit of nought');

    const text = await taxPosition(position({ credits: {
        counted: [{ id: 1 }], review_required: [], excluded: [],
        credits_applied: estimate('30.000'), liability_after_credits: estimate('70.000'), credit_unused: estimate('0.000'),
    } }));

    assert.match(text, /Tax credits\nCredits applied\n30\.000 ?KWD ?Estimate\nAfter credits\n70\.000/);
});

/* Credits as the server answers them: one of an invented country, with invented amounts. */
const exampleland = { id: 20, name: 'Exampleland', name_ar: 'بلد المثال' };
const credit = (id, over = {}) => ({
    credit_id: id, period: { from: '2026-07-01', to: '2026-09-30' }, amount: estimate('500.000'), eligibility: 'eligible', evidence_kind: null, evidence_is_referenced: true,
    taxed_in: null, reasons: [], remark: null, remark_ar: null, ...over,
});
const heldCredits = (over = {}) => ({
    counted: [credit(71, { taxed_in: exampleland, remark: 'Only a part of it is counted, up to the limit.', remark_ar: 'لا يُحسب منه إلا ما يبلغ الحد.' })],
    review_required: [credit(72, { amount: estimate('90.000'), eligibility: 'uncertain', reasons: [{ code: 'eligibility_not_settled', reason: 'Nobody has settled whether it may be taken.', reason_ar: 'لم يُحسم هل يجوز أخذه.' }] })],
    excluded: [credit(73, { amount: estimate('40.000'), reasons: [{ code: 'another_period', reason: 'It belongs to other days.', reason_ar: 'يخص أياماً أخرى.' }] })],
    credits_applied: estimate('300.000'), liability_after_credits: estimate('900.000'), credit_unused: estimate('200.000'),
    limits: [{
        key: 'credit_limit:YY', country: exampleland, income: money('3000.000'), claimed: money('500.000'), limit: money('300.000'), counted: money('300.000'),
        how: 'The tax here on what was earned there: 3,000.000 KWD at 10%.', how_ar: 'الضريبة هنا على ما كُسب هناك: 3,000.000 KWD بنسبة 10%.', rule_key: 'corporate_tax.credit', rule_version_id: 91,
    }],
    ...over,
});

test('each credit says whether it counts and why, and a limit how it was worked out', async () => {
    const text = await taxPosition(position({ credits: heldCredits() }), {}, (page) => {
        assert.ok(page.all('a').some((link) => link.props.href === '/legal/tax-ledger/credits'), 'the register opens');
    });

    assert.match(text, /Tax paid in Exampleland\n[^\n]+\nOnly a part of it is counted, up to the limit\.\n?\s?Counted\n?\s?500\.000 ?KWD/);
    assert.match(text, /A credit claimed here\n[^\n]+\nNobody has settled whether it may be taken\.\n?\s?Not settled\n?\s?90\.000 ?KWD/);
    assert.match(text, /A credit claimed here\n[^\n]+\nIt belongs to other days\.\n?\s?Set aside\n?\s?40\.000 ?KWD/);
    assert.match(text, /Limit for Exampleland\nClaimed 500\.000 ?KWD, counted 300\.000 ?KWD\.\nThe tax here on what was earned there: 3,000\.000 ?KWD at 10%\.\n300\.000 ?KWD/);

    const together = await taxPosition(position({ credits: heldCredits({ limits: [{ ...heldCredits().limits[0], key: 'credit_limit', country: null }] }) }));
    assert.match(together, /Limit for all other countries together\nClaimed 500\.000/);

    // The register is another page, and a reader who cannot open it is offered no way there.
    const reader = await taxPosition(position({ credits: heldCredits() }), { permissions: ['legal.view', 'finance.view', 'finance.view_tax', 'tax.view_exposure'] });
    assert.ok(!reader.includes('Open the register of credits'));
});

test('no figure of a credit drifts in Arabic', async () => {
    await taxPosition(position({ credits: heldCredits() }), { locale: 'ar' }, (page) => assert.deepEqual(page.driftingFigures(), []));
});

test('a rate that changed is dated, and two versions of one rule are named as unsettled', async () => {
    const text = await taxPosition(position({ basis: {
        rates_in_force: [rateRow({ to: '2026-10-31' }), rateRow({ rule_version_id: 4712, rate: '7.5', from: '2026-11-01' })],
        rate_changed_on: ['2026-11-01'],
        rules_ambiguous: [{ rule_key: 'vat.reduced', rule_id: 9, version_ids: [1, 2] }],
    } }));

    assert.match(text, /The rate changed on Nov 0?1, 2026\. Each sale is taken at the rate of its own date\./);
    assert.match(text, /7\.5%/);
    assert.match(text, /Not settled: vat\.reduced/);
});

test('a sale no rate covers says why in the reader’s language', async () => {
    const answer = position({ classification: { state: 'ok', shapes: [{
        state: 'no_rule_applies', rate: null, base: money('250.000'), lines: 2, from: '2026-10-01', to: '2026-12-31',
        attributes: { customer_country: 'SA', product_kind: null }, reason: 'No approved rate covers it.', reason_ar: 'لا تغطّيها نسبة معتمدة.', agreed_with: [],
    }] } });

    const english = await taxPosition(answer);
    assert.match(english, /Customer country\s+Saudi Arabia/);
    assert.match(english, /Not recorded[\s\S]+No approved rate covers it\./);

    const arabic = await taxPosition(answer, { locale: 'ar' });
    assert.match(arabic, /لا تغطّيها نسبة معتمدة\./);
    assert.ok(!arabic.includes('No approved rate'), 'an English sentence on an Arabic page');
});

test('what every kind of sale under a rate has in common is said once, beside the rate', async () => {
    const kind = (category, country, rate, value, relief = null) => ({
        state: 'decided', rate, base: money(value), lines: 2, from: '2026-10-01', to: '2026-12-31', agreed_with: [], reason: null, reason_ar: null,
        attributes: { product_category: category, customer_country: country, fiscal_position: null }, relief: relief && { treatment: 'zero_rated', title: relief, title_ar: relief },
    });
    const text = await taxPosition(position({ classification: { state: 'ok', shapes: [
        kind('Devices', 'SA', '0', '90.000', 'Sales abroad (example)'), kind('Services', 'OM', '0', '120.000', 'Sales abroad (example)'),
        kind('Services', 'KW', '5', '250.000'), kind('Devices', 'KW', '5', '400.000'),
    ] } }));
    const kinds = text.slice(text.indexOf('Sales by kind'));

    assert.equal(kinds.split('Taxed at nought: Sales abroad (example).').length, 2, 'a relief is named once for all it covers');
    assert.equal(kinds.split('Customer country: Kuwait').length, 2);
    assert.equal(kinds.split('Fiscal position: Not recorded').length, 2);
    assert.match(kinds, /5%[\s\S]+Devices[\s\S]+400\.000[\s\S]+Services[\s\S]+250\.000[\s\S]+0%[\s\S]+Services Customer country Oman[\s\S]+120\.000[\s\S]+Devices Customer country Saudi Arabia[\s\S]+90\.000/, 'the highest rate is first, and under each the largest');
});

test('the kinds of sale are withheld by name from a reader who may not see sales', async () => {
    const text = await taxPosition(position({ classification: { state: 'not_permitted', shapes: [], reason: 'This needs another permission.', reason_ar: null } }), { permissions: ['legal.view', 'tax.view_exposure'] });

    assert.match(text, /Sales by kind\n.*\n?This needs another permission\./);
    assert.ok(!text.includes('No posted sales in this period'), 'a refusal is not an empty period');
});

test('a sale a relief lets go of is one with no tax to charge, and names the relief', async () => {
    const relieved = (treatment, state) => position({ classification: { state: 'ok', shapes: [{
        state, rate: '0', base: money('250.000'), lines: 2, from: '2026-10-01', to: '2026-12-31', attributes: { customer_is_a_business: true }, reason: null, reason_ar: null, agreed_with: [],
        relief: { treatment, title: 'Sales abroad (example)', title_ar: 'مبيعات إلى الخارج (مثال)' },
    }] }, figures: { base_relieved: money('250.000') } });

    const exempt = await taxPosition(relieved('exempt', 'relieved'));
    assert.match(exempt, /0%\s*No tax to charge\s*Customer is a business\s+Yes[\s\S]+Exempt: Sales abroad \(example\)\./);
    assert.match(exempt, /Sales with no tax to charge\n250\.000/);
    assert.match(await taxPosition(relieved('zero_rated', 'decided')), /Taxed at nought: Sales abroad \(example\)\./);
    assert.doesNotMatch(await taxPosition(position()), /Sales with no tax to charge/, 'nothing is said where there are none');
});

test('what an answer is missing is listed, with the page where it is put right', async () => {
    const missing = [
        { what: 'registration', reason: 'no_registration_on_record', company: null, count: null, detail: 'No registration for this tax is on record.', detail_ar: 'لا تسجيل لهذه الضريبة.' },
        { what: 'exchange_rate', reason: 'missing_exchange_rate', company: 'First Trading', count: null, detail: 'No rate for USD on 2026-10-04.', detail_ar: 'لا سعر للدولار.' },
    ];
    await taxPosition(position({ missing_data: missing }), {}, (page) => {
        assert.match(page.text(), /What is missing\nA tax registration\nNo registration for this tax is on record\.\nAn exchange rate\s*First Trading: No rate for USD on 2026-10-04\./);
        const link = (words) => page.all('a').find((one) => one.text() === words);
        assert.equal(link('A tax registration').props.href, '/legal/tax-registrations');
        assert.equal(link('An exchange rate'), undefined, 'a rate comes from Odoo, and is not put right here');
    });

    assert.doesNotMatch(await taxPosition(position({ missing_data: [] })), /What is missing/);

    // Why there is no net tax stands under the figure itself, and is not listed once more.
    const why = 'This company is not on Odoo, and an entry of its books does not say what tax was charged.';
    const alone = await taxPosition(position({
        figures: { tax_net: { state: 'unavailable', value: null, reason: 'data_not_available', detail: why, detail_ar: 'ليست على أودو.' } },
        missing_data: [...missing, { what: 'books', reason: 'data_not_available', company: null, count: null, detail: why, detail_ar: 'ليست على أودو.' }],
    }));
    assert.equal(times(alone, why), 1);
    assert.match(alone, /What is missing\nA tax registration/);
});

test('a tax the law works out in another currency says so, and is shown in the reader’s for reading only', async () => {
    const riyals = (value) => ({ ...estimate(value), currency: 'SAR', decimals: 2 });
    const text = await taxPosition(position({
        currency: 'SAR', books_currency: 'KWD', figures: { tax_estimated: riyals('6000.00') },
        in_your_currency: { currency: 'KWD', on: '2026-12-31', figures: { tax_estimated: estimate('490.000', 'For reading only.') } },
    }));

    assert.match(text, /Worked out in SAR, the currency the rule names\. The books are kept in KWD\./);
    assert.match(text, /Estimated tax\s*490\.000 ?KWD ?Estimate\nIn KWD\. Your currency, at the exchange rate of Dec 31, 2026\. For reading only\./);
    assert.doesNotMatch(await taxPosition(position({ currency: 'KWD', books_currency: 'KWD' })), /the currency the rule names|For reading only/);
});

test('a figure nobody has in the currency of the reader, and a base of sales nobody has, say why', async () => {
    const riyals = (value) => ({ ...estimate(value), currency: 'SAR', decimals: 2 });
    const text = await taxPosition(position({
        currency: 'SAR', books_currency: 'KWD',
        figures: { tax_estimated: riyals('6000.00'), sales_base: unavailable('data_not_available', 'Two documents carry no amount.', 'مستندان بلا مبلغ.') },
        in_your_currency: { currency: 'KWD', on: '2026-12-31', figures: { tax_estimated: unavailable('no_rate', 'No exchange rate is known for that day.', 'لا سعر صرف لذلك اليوم.') } },
    }));

    assert.match(text, /Two documents carry no amount\./);
    assert.match(text, /For reading only\.[\s\S]*Estimated tax: No exchange rate is known for that day\./);
});

test('of reasons that begin alike each sentence is said once', () => {
    assert.deepEqual(eachSentenceOnce([
        'Odoo posted no tax. Nothing can be shown.', null, 'Odoo posted no tax. Nothing can be shown.', 'Odoo posted no tax. No bill carries one.',
    ]), ['Odoo posted no tax. Nothing can be shown.', 'No bill carries one.']);
    assert.deepEqual(eachSentenceOnce(['لم يُرحّل أودو أي ضريبة.', 'لم يُرحّل أودو أي ضريبة. لا توجد فاتورة مورّد.']), ['لم يُرحّل أودو أي ضريبة.', 'لا توجد فاتورة مورّد.']);
});

test('every tax report opens from here over these books and this period, at the address it always had', async () => {
    const page = await openPage('/legal/tax-position', { answers: {
        '/legal/entities': legalEntities(), '/legal/entities/1/tax-position': position(),
        '/reports': { data: [CATALOGUE.data[0], { id: 'tax', reports: [report('tax_summary', 'Tax summary'), report('tax_by_rate', 'Tax by rate', { available: false, reason: 'No tax line is recorded.', reason_ar: 'لا سطور ضريبية.' }), report('tax_by_group', 'Tax by group', { available: false, reason: 'No tax line is recorded.', reason_ar: 'لا سطور ضريبية.' })] }] },
        '/reports/saved': { data: [] }, '/reports/schedules': { data: [] }, '/ai/capabilities': { data: {} }, '/reports/tax_summary': { data: { columns: [], rows: [] }, meta: { total: 0 } },
    } });
    try {
        await page.fill('Filing period', '2026-Q3');
        assert.match(page.text(), /Tax reports\n[^\n]*\nTax summary\nNot available\nTax by rate\nTax by group\nNo tax line is recorded\./);
        assert.equal(times(page.text(), 'No tax line is recorded.'), 1, 'one reason is one sentence, however many reports it stops');
        assert.doesNotMatch(page.text(), /Sales summary/, 'only the reports about tax');

        await page.click('Tax summary');
        assert.equal(page.where().fullPath, '/reports?report=tax_summary');
        const { query } = page.asked.findLast(({ path }) => path === '/reports');
        assert.deepEqual([query.getAll('companies[]'), query.get('start'), query.get('end')], [['1'], '2026-07-01', '2026-09-30'], 'the books and the days go along');
    } finally {
        page.close();
    }
});

/* The other places where the entity is registered. */

const ABROAD = '/legal/entities/1/taxes-abroad';
const otherland = (over = {}) => ({
    kind: 'vat_return', tax: 'vat', label: 'Value added tax', label_ar: 'ضريبة القيمة المضافة',
    place: { id: 9, name: 'Otherland', name_ar: 'بلاد أخرى', country_code: 'YY', registered: { from: '2026-10-01', to: '2026-12-31' } },
    company: { id: 1, name: 'First Trading' }, currency: 'AED',
    documents: { sales: 1, open_sales: 2, purchases: 1, open_purchases: 0, said_by: [{ by: 'recorded_place', sales: 1, label: 'By the place somebody recorded', label_ar: 'بالمكان الذي سجّله أحدهم' }], why_open: { en: 'Nobody recorded the place of 2.', ar: 'لم يسجّل أحد مكان 2.' } },
    figures: [
        { key: 'output_tax', label: 'Tax worked out on what was sold', label_ar: 'الضريبة المحتسبة على المبيعات', amount: { ...estimate('360.00'), currency: 'AED', decimals: 2 } },
        { key: 'net_tax', label: 'What the return comes to', label_ar: 'صافي الإقرار', amount: unavailable('worked_out_from_an_unknown', 'Two of its documents are not placed.', 'اثنان من مستنداته بلا مكان.') },
    ],
    refused: null, may_open: true, ...over,
});
const abroad = (...rows) => ({ data: rows, meta: { note: 'Nothing here is added to the figures above.' } });
const registeredAbroad = { registered_abroad: [{ kind: 'vat_return', id: 9, name: 'Otherland', name_ar: 'بلاد أخرى', country_code: 'YY', registered: { from: '2026-10-01', to: '2026-12-31' } }] };

test('an entity registered nowhere else is not asked about other countries', async () => {
    await taxPosition(position(), {}, (page) => {
        assert.equal(page.asked.some((request) => request.path.endsWith('/taxes-abroad')), false);
        assert.doesNotMatch(page.text(), /Registered in other countries/);
    });
});

test('another country of registration has its own figures, its currency and the number nobody could place', async () => {
    const text = await read('/legal/tax-position', { '/legal/entities/1/tax-position': position(registeredAbroad), [ABROAD]: abroad(otherland()) }, { permissions: ['legal.view', 'finance.view', 'finance.view_tax', 'legal.view_financial_exposure', 'tax.view_exposure'] }, (page) => {
        const { query } = page.asked.find((request) => request.path.endsWith('/taxes-abroad'));
        assert.match(query.get('from'), /^\d{4}-\d{2}-01$/);
        assert.ok(page.all('a').some((link) => /\/legal\/tax-position\/workings\?kind=vat_return&place=9/.test(link.props.href ?? '')));
    });

    assert.match(text, /Registered in other countries/);
    assert.match(text, /Value added tax in Otherland/);
    assert.match(text, /360\.00 ?AED/);
    assert.match(text, /Falls under it\s+1 sales document\. 1 purchase document\.\s+By the place somebody recorded: 1/);
    assert.match(text, /Not settled\s+2 sales documents\.\s+Nobody recorded the place of 2\./);
    assert.match(text, /Two of its documents are not placed\./);
    assert.match(text, /Nothing here is added to the figures above\./);
    assert.match(text, /412\.500 ?KWD/, 'the entity’s own country is read as before');
});

test('a place whose rules give no answer says why, and a reader without the working has no way to it', async () => {
    const refused = otherland({ refused: { en: 'No approved rule states a rate there.', ar: 'لا قاعدة معتمدة تحدد نسبة هناك.' }, documents: null, may_open: false });
    const text = await read('/legal/tax-position', { '/legal/entities/1/tax-position': position(registeredAbroad), [ABROAD]: abroad(refused) }, { locale: 'ar' }, (page) => {
        assert.equal(page.all('a').some((link) => /workings\?/.test(link.props.href ?? '')), false);
    });

    assert.match(text, /ضريبة القيمة المضافة في بلاد أخرى/);
    assert.match(text, /لا قاعدة معتمدة تحدد نسبة هناك\./);
    assert.doesNotMatch(text, /360\.00/);
});

/* ── The other taxes ──────────────────────────────────────────────────────────────────── */

const notMirrored = unavailable('base_not_mirrored', 'This platform holds no records of this kind.', 'لا سجلات من هذا النوع.');
const row = (over = {}) => ({ base: notMirrored, estimated: notMirrored, credits: { counted: [], review_required: [], excluded: [] }, rules_in_force: [], rules_ambiguous: [], rate_changed_on: [], excluded_for_unknown_residence: null, ...over });
const withholdingRule = { ...rateRow({ title: 'Services from abroad', title_ar: 'خدمات من الخارج', rate: '10' }), key: 'withholding.services', rule_key: undefined, applies: 'yes' };

const others = (taxes = {}) => ({
    data: {
        currency: 'KWD',
        taxes: {
            withholding: row({ base: estimate('1000.000', 'Country is a proxy for residence.', 'الدولة مؤشِّر على الإقامة.'), estimated: estimate('100.000', 'The rate applied to the base.', 'النسبة على الوعاء.'), rules_in_force: [withholdingRule] }),
            payroll: row(), customs: row(), corporate_income: row(), digital_services: row(),
            ...taxes,
        },
        sales_tax_is_elsewhere: { note: 'The sales tax has its own position.', note_ar: 'لضريبة المبيعات موقفها.' },
    },
    meta: { estimate_note: 'Not a return.', unmeasured_note: 'No such records.', withholding_note: 'Country is not the legal test.' },
});

const otherTaxes = (answer, options, look) => read('/legal/other-taxes', { '/legal/entities/1/other-taxes': answer }, options, look);

test('withholding leads as an estimate, beside what it was charged on and what that rests on', async () => {
    const text = await otherTaxes(others());

    assert.match(text, /Withholding tax Q4 2026\n100\.000 ?KWD ?Estimate/);
    assert.match(text, /10% Charged on 1,000\.000 ?KWD ?Estimate[\s\S]*The rate applied to the base\.\s*Country is a proxy for residence\./);
    assert.match(text, /10%\nServices from abroad\nOct 1 – Dec 31, 2026\nRule pack 2026\.01 withholding\.services\nApplies/);
});

test('a tax that cannot be worked out is named with what is missing, and carries no figure', async () => {
    const text = await otherTaxes(others({ payroll: row({ rules_in_force: [{ ...withholdingRule, key: 'payroll.social', title: 'Social security' }] }), customs: undefined }));
    const rest = text.slice(text.indexOf('Taxes with no figure here'));

    assert.match(rest, /Payroll tax\nCharged on wages\. No employee or payroll records are kept here\./);
    assert.match(rest, /Social security\n[^\n]*\n[^\n]*payroll\.social/, 'the law is still listed');
    assert.match(rest, /Corporate income tax\nCharged on taxable profit/);
    assert.match(rest, /Customs duty\nThe server sent nothing about this tax/, 'one the server forgot is not dropped');
    assert.ok(!/\d\.\d{3}/.test(rest), 'a nought beside a tax nobody could work out');
});

test('a reader without the permission is told so, and nothing reads as unmeasurable', async () => {
    const withheld = unavailable('not_permitted', 'This figure needs the finance.view_tax permission.');
    const text = await otherTaxes(others({ withholding: row({ base: withheld, estimated: withheld, rules_in_force: [withholdingRule], excluded_for_unknown_residence: leftOut(withheld) }) }), { permissions: ['legal.view', 'tax.view_exposure'] });

    assert.match(text, /Withholding tax Q4 2026\nThis figure needs the finance\.view_tax permission\./);
    assert.equal(times(text, 'finance.view_tax'), 1, 'one refusal is one sentence, however many figures it covers');
});

test('a rule nobody could ask is not a rule that does not apply', async () => {
    const say = async (applies) => otherTaxes(others({ withholding: row({ base: estimate('1.000'), estimated: unavailable('rate_not_settled'), rules_in_force: [{ ...withholdingRule, applies }] }) }));

    assert.match(await say('unknown'), /Not known: a fact is missing/);
    assert.match(await say('no'), /Does not apply/);
});

const leftOut = (amount) => ({ documents: 3, amount, reason: 'Their country is not recorded.', reason_ar: null });

test('a rate that is asked of each payment says so, and is not read as one nobody could answer', async () => {
    const text = await otherTaxes(others({ withholding: row({ base: money('100.000'), estimated: estimate('5.000'), rules_in_force: [{ ...withholdingRule, applies: 'by_payment' }] }) }));
    assert.match(text, /Depends on the payment/);
    assert.doesNotMatch(text, /Not known: a fact is missing/);
});

test('suppliers left out are counted, with the amount and why', async () => {
    const say = (amount) => otherTaxes(others({ withholding: row({ base: estimate('1.000'), estimated: estimate('0.100'), excluded_for_unknown_residence: leftOut(amount) }) }));

    assert.match(await say(money('400.000')), /Left out\n400\.000 ?KWD\n3 supplier documents are left out\.\nTheir country is not recorded\./);
    assert.match(await say(noRate), /Left out\nNot available\n3 supplier documents are left out\.\nTheir country is not recorded\.[\s\S]*Missing USD exchange rate/, 'the count stands without its amount');
});

test('a tax with no approved rule is told apart from one whose rule has nothing to be applied to', async () => {
    const social = { ...withholdingRule, key: 'payroll.social', title: 'Social security' };

    assert.match(await otherTaxes(others({ payroll: row({ rules_in_force: [social] }) })), /No approved rule states a rate over this period for: Customs duty, Corporate income tax, Digital services tax\./);
    assert.ok(!(await otherTaxes(others({ payroll: row({ rules_in_force: [social] }), customs: row({ rules_in_force: [social] }), corporate_income: undefined, digital_services: undefined }))).includes('over this period for:'), 'nothing is said of a tax the server forgot');
});

test('a tax worked out country by country shows each country, and never the two together', async () => {
    const place = (id, name, over = {}) => ({ jurisdiction: { id, name, name_ar: `${name} ع` }, base: money('8000.000'), estimated: estimate('1200.000'), after_credits: estimate('1100.000'), ...over });
    const notSettled = unavailable('rate_not_settled', 'No approved rule states a rate there.', 'لا قاعدة هناك.');
    const text = await otherTaxes(others({ corporate_income: row({
        base: notSettled, estimated: notSettled, rules_in_force: [{ ...withholdingRule, key: 'corporate_tax.standard', title: 'Tax on profit (example)' }],
        places: [place(1, 'Kuwait'), place(2, 'United Arab Emirates', { estimated: notSettled, after_credits: notSettled })],
    }) }));

    assert.match(text, /Corporate income tax\nEach country works out its own, and they are not added together\.\nPlace\nCharged on\nTax\nAfter credits\nKuwait\n8,000\.000/);
    assert.match(text, /United Arab Emirates\n[^\n]*No approved rule states a rate there\.\n8,000\.000/);
    assert.doesNotMatch(text, /16,000\.000|2,400\.000/);
    assert.ok(!text.slice(text.indexOf('Taxes with no figure here')).includes('Corporate income tax'), 'a tax with a figure is not among those without one');
});

test('where two taxes wait for an answer, each says which it is', async () => {
    const unknown = unavailable('data_not_available', 'Not known.', 'غير معروف.');
    const waits = (key, text) => row({ base: unknown, estimated: unknown, places: [], waiting_for: [{ key, documents: 1, names: [], text, text_ar: text }] });
    const text = await otherTaxes(others({ digital_services: waits('sold', '14 documents sell a service.'), corporate_income: waits('paid', '3 documents pay a service.') }));

    assert.match(text, /Digital services tax: 14 documents sell a service\./);
    assert.match(text, /Corporate income tax: 3 documents pay a service\./);
});

test('a digital services tax says which documents wait for somebody to classify them', async () => {
    const waiting = [{ key: 'nobody_has_said_what_was_sold', documents: 14, names: [], text: '14 documents sell a service nobody has classified.', text_ar: '14 مستنداً تبيع خدمة لم يصنّفها أحد.' }];
    const unknown = unavailable('data_not_available', '14 documents sell a service nobody has classified.', '14 مستنداً تبيع خدمة لم يصنّفها أحد.');
    await otherTaxes(others({ digital_services: row({ base: unknown, estimated: unknown, places: [], waiting_for: waiting }) }), {}, (page) => {
        assert.match(page.text(), /Digital services tax\n[^\n]*14 documents sell a service nobody has classified\./);
        assert.ok(page.all('a').some((link) => link.props.href === '/legal/cross-border/classifications'));
        assert.equal(times(page.text(), '14 documents sell'), 1);
    });
});

test('credits are drawn only where the register holds one', async () => {
    assert.ok(!(await otherTaxes(others())).includes('Tax credits'));

    const text = await otherTaxes(others({ withholding: row({ base: estimate('1000.000'), estimated: estimate('100.000'), credits: {
        counted: [{ id: 1 }], review_required: [], excluded: [],
        credits_applied: estimate('30.000'), liability_after_credits: estimate('70.000'), credit_unused: estimate('0.000'),
    } }) }));

    assert.match(text, /Tax credits\nCredits applied\n30\.000 ?KWD ?Estimate\nAfter credits\n70\.000/);
});

test('the credits of a tax the page does not lead with are drawn under its own name', async () => {
    const text = await otherTaxes(others({ corporate_income: row({ base: money('12000.000'), estimated: estimate('1200.000'), rules_in_force: [{ ...withholdingRule, key: 'corporate_tax.standard' }], credits: heldCredits() }) }));

    assert.match(text, /Tax credits, Corporate income tax\nCredits applied\n300\.000 ?KWD ?Estimate\nAfter credits\n900\.000/);
    assert.match(text, /Tax paid in Exampleland\n/);
    assert.match(text, /Limit for Exampleland\n/);
    assert.ok(!text.includes('Tax credits, Withholding tax') && !/Tax credits\nCredits applied/.test(text), 'a tax with none on the register has no such part');
});

test('withholding is asked for by an explicit period, and the period goes along to the sales tax', async () => {
    const page = await openPage('/legal/other-taxes', { answers: {
        '/legal/entities': legalEntities(), '/legal/entities/1/other-taxes': others(), '/legal/entities/1/tax-position': position(), '/reports': CATALOGUE,
    } });
    const asked = (end) => page.asked.filter((request) => request.path.endsWith(end)).map(({ query }) => `${query.get('from')} to ${query.get('to')}`);

    assert.deepEqual(asked('/other-taxes'), ['2026-10-01 to 2026-12-31']);

    await page.fill('Filing period', '2026-Q3');
    assert.deepEqual(asked('/other-taxes').at(-1), '2026-07-01 to 2026-09-30', 'another period is another question');

    await page.click('Open the tax position');
    assert.equal(page.where().name, 'legal.taxPosition');
    assert.deepEqual(asked('/tax-position'), ['2026-07-01 to 2026-09-30'], 'two halves of one filing question');
    page.close();
});

test('what the estimate rests on is said in the reader’s language, and the notes are printed as sent', async () => {
    const english = await otherTaxes(others());
    for (const note of ['Not a return.', 'No such records.', 'Country is not the legal test.', 'The sales tax has its own position.']) {
        assert.equal(times(english, note), 1, note);
    }

    const arabic = await otherTaxes(others(), { locale: 'ar' });
    assert.match(arabic, /النسبة على الوعاء\./);
    assert.match(arabic, /الدولة مؤشِّر على الإقامة\./);
    assert.match(arabic, /لضريبة المبيعات موقفها\./);
});

test('an amount is written at the scale of its own currency', async () => {
    const dirhams = (metric) => ({ ...metric, currency: 'AED', decimals: 2 });
    const text = await otherTaxes(others({ withholding: row({ base: dirhams(estimate('1000.00')), estimated: dirhams(estimate('50.00')) }) }));

    assert.match(text, /50\.00 ?AED/);
    assert.match(text, /Charged on 1,000\.00 ?AED/);
    assert.ok(!text.includes('KWD'));
});

/* ── The registration limits ──────────────────────────────────────────────────────────── */

const limit = (over = {}) => ({
    rule_key: 'vat.registration', rule_version_id: 4711, pack_version: '2026.01', title: 'VAT registration', title_ar: 'التسجيل في الضريبة',
    amount: '20000', currency: 'KWD', decimals: 3, measured_over: 'rolling_12_months', measures: 'taxable_turnover', measures_name: { en: 'Taxable turnover', ar: 'المبيعات الخاضعة للضريبة' },
    window_from: '2025-12-23', window_to: '2026-12-22', figure: money('5000.000'), crossed: false, position: 'below', share_used: '25.0', headroom: '15000.000', reason: null, reason_ar: null,
    tax: { key: 'vat', label: 'Value added tax', label_ar: 'ضريبة القيمة المضافة' }, jurisdiction: { id: 1, name: 'Kuwait', name_ar: 'الكويت' }, ...over,
});
const notCompared = { crossed: null, position: 'unknown', share_used: null, headroom: null };

const limits = (thresholds, over = {}) => ({
    data: { companies_counted: 1, companies_excluded_unverified: 0, thresholds, rules_ambiguous: [], problem: null, problem_ar: null, ...over },
    meta: { crossing_note: 'Over a limit is not a duty to register.', near_from: '80', near_note: 'A limit is called near once 80% of it is used.' },
});

const projected = (over) => ({ data: { forecasts: [{ rule_version_id: 4711, projection: { available: true, methodology: 'A mean of months.', caveat: 'It knows nothing of a won tender.' }, reason: null, ...over }] }, meta: { estimate_note: 'Not a legal date.' } });
const quiet = projected({ crossing: { crosses: false, months_examined: 12 } });

const thresholds = (answer, forecast = quiet, options, look) => read('/legal/thresholds', {
    '/legal/entities/1/thresholds': answer, '/legal/entities/1/thresholds/forecast': forecast,
}, options, look);

test('the nearest limit leads with what was measured, over which window and how much of it is used', async () => {
    const text = await thresholds(limits([limit()]));

    assert.match(text, /Taxable turnover, the last 12 months Dec 23, 2025 – Dec 22, 2026\n5,000\.000 ?KWD\n25\.0% of the limit/);
    assert.match(text, /VAT registration\nUnder the limit\nValue added tax, Kuwait\n[\s\S]*Limit\n20,000\.000 ?KWD\nRoom left\n15,000\.000 ?KWD/);
    assert.match(text, /Dec 23, 2025 – Dec 22, 2026/);
    assert.ok(!text.includes('4711'));
});

test('a limit is measured over as many months as its law names, and leads to the registrations', async () => {
    const over = (months) => thresholds(limits([limit({ measured_over: `rolling_${months}_months` })]), quiet, {}, (page) => {
        assert.ok(page.all('a').some((link) => link.props.href === '/legal/tax-registrations' && link.text() === 'Open the tax registrations'));
    });

    assert.match(await over(6), /the last 6 months/);
    assert.match(await over(24), /the last 24 months/);
    assert.match(await over(1), /the last month/);
});

test('a limit that was passed says by how much, and that this is not a duty to register', async () => {
    const text = await thresholds(limits([limit({ figure: money('48000.000'), crossed: true, position: 'crossed', share_used: '240.0', headroom: '-28000.000' })]));
    const above = text.slice(0, text.indexOf('How these figures are worked out'));

    assert.match(above, /240\.0% of the limit/);
    assert.match(above, /Limit reached[\s\S]*Passed by\n28,000\.000 ?KWD/);
    assert.match(above, /Over a limit is not a duty to register\./);
});

test('a limit that is near says so, and that near is a mark of this page and of no law', async () => {
    const text = await thresholds(limits([limit({ figure: money('19999.999'), position: 'approaching', share_used: '99.9', headroom: '0.001' })]));
    const above = text.slice(0, text.indexOf('How these figures are worked out'));

    assert.match(above, /99\.9% of the limit/);
    assert.match(above, /Near the limit[\s\S]*Room left\n0\.001 ?KWD/);
    assert.match(above, /A limit is called near once 80% of it is used\./);
    assert.doesNotMatch(await thresholds(limits([limit()])), /is called near/);
});

test('a limit nothing was compared with draws no bar and says why', async () => {
    const text = await thresholds(limits([limit({ ...notCompared, figure: null, reason: 'The limit is stated in another currency.' })]), quiet, {}, (page) => {
        assert.equal(page.all('div').filter((piece) => piece.props.role === 'progressbar').length, 0);
    });

    assert.match(text, /Not compared/);
    assert.match(text, /The limit is stated in another currency\./);
    assert.ok(!text.includes('of the limit'));
});

test('a figure and its limit that are missing for one reason say it once', async () => {
    const reason = 'This limit does not say which figure it is measured on.';
    const text = await thresholds(limits([limit({ ...notCompared, figure: unavailable('data_not_available', reason), reason })]));

    assert.equal(times(text, reason), 1);
});

test('a month it may be reached in is marked an estimate, and a refusal says why', async () => {
    assert.match(await thresholds(limits([limit()]), projected({ crossing: { crosses: true, bucket: '2027-03', months_examined: 3 } })), /it is reached in March 2027\. ?Estimate/);
    assert.match(await thresholds(limits([limit()])), /it is not reached within 12 months\. ?Estimate/);

    const refused = await thresholds(limits([limit()]), projected({ projection: { available: false }, crossing: null, reason: 'Eight months are needed and five are measured.' }));
    assert.match(refused, /Eight months are needed and five are measured\./);
    assert.ok(!/five are measured\. ?Estimate/.test(refused), 'a refusal is not an estimate');
});

test('a forecast this reader may not have takes nothing from the page, and one that fails is said', async () => {
    const answered = (status) => () => new Response(JSON.stringify({ message: 'No.' }), { status });

    const refused = await thresholds(limits([limit()]), answered(403), { permissions: ['legal.view'] });
    assert.match(refused, /25\.0% of the limit/);
    assert.ok(!/At the pace|could not be loaded/.test(refused));

    const failed = await thresholds(limits([limit()]), answered(500));
    assert.match(failed, /25\.0% of the limit\nThe projection could not be loaded\./);
});

test('several limits are one figure and a table of the rest', async () => {
    const text = await thresholds(limits([limit(), limit({ rule_version_id: 2, title: 'Voluntary registration', amount: '6000', position: 'approaching', share_used: '83.3', headroom: '1000.000', tax: null })]));

    assert.match(text, /VAT registration/);
    assert.ok(text.indexOf('83.3% of the limit') < text.indexOf('Other limits'), 'the nearer one leads');
    assert.match(text.slice(text.indexOf('Other limits')), /VAT registration\nValue added tax, Kuwait\n[\s\S]*25\.0%/);
    assert.match(text, /Voluntary registration\nNear the limit\nKuwait\n(?!Value added)/, 'a rule that names no tax names its place alone');
});

test('books in another currency say at which exchange rate they were compared', async () => {
    const at = (en, over = {}) => ({ conversion: 'authority_named_day', day: '2026-11-20', en, ar: 'بسعر الجهة.', rates: null, ...over });
    const published = { does: 'divides', currency: 'KWD', per: 'AED', units: '100', rate: '8.7', published_on: '2026-11-01', list_id: 7, source_id: 21 };
    const text = await thresholds(limits([
        limit({ converted: at('The total is brought in at the rate the authority publishes for 20 November 2026.', { rates: [published] }) }),
        limit({ rule_version_id: 2, title: 'Another registration', share_used: '3.0', converted: at('Each amount is brought in at the rate of its own day.') }),
    ]));

    assert.match(text, /for 20 November 2026\. That rate is 8\.7 KWD for 100 AED, published by the authority from Nov 1, 2026\./);
    assert.match(text.slice(text.indexOf('Other limits')), /Each amount is brought in at the rate of its own day\./);
    assert.ok(!(await thresholds(limits([limit()]))).includes('That rate is'));

    // The months to come have no rate of their own yet, and the page says which was taken.
    const forward = projected({ crossing: { crosses: false, months_examined: 12 }, converted: at('The total is brought in. For the months to come, the rate of 22 December 2026 is taken.') });
    assert.match(await thresholds(limits([limit({ converted: at('The total is brought in.') })]), forward), /For the months to come, the rate of 22 December 2026 is taken\./);
});
test('a limit that was passed says on which day, what it came to then and by when to register', async () => {
    const day = { on: '2026-06-20', is_exact: true, because: null, because_ar: null, figure: money('20100.000'), at_least: false, limit: null, earlier: [], looked_from: '2024-12-22' };
    const duty = { id: 11, link: '/legal/status/11?entity=1', applicability: 'applicable', due_on: '2026-07-20', no_date: null, is_done: false };
    const over = { crossed: true, position: 'crossed', share_used: '240.0', headroom: '-28000.000', figure: money('48000.000') };
    const exact = await thresholds(limits([limit({ ...over, passed: day, duty })]), quiet, {}, (page) => {
        assert.ok(page.all('a').some((link) => link.props.href === '/legal/status/11?entity=1'));
    });
    assert.match(exact, /Passed on\nJun 20, 2026\nWhat it came to then\n20,100\.000 ?KWD\nLast day to register\nJul 20, 2026/);

    // Nobody can say which day it was, so there is no last day to count from it.
    const unsure = await thresholds(limits([limit({
        ...over,
        passed: { ...day, is_exact: false, because: 'Some customers have no country.', at_least: true, limit: money('15000.000'), earlier: [{ from: '2025-02-03', to: '2025-05-01', from_is_exact: true, to_is_exact: false }] },
        duty: { ...duty, due_on: null, no_date: { code: 'x', en: 'The limit may have been passed earlier.', ar: '' } },
    })]));
    assert.match(unsure, /Passed on or before\nJun 20, 2026\n?Some customers have no country\.\nWhat it came to then, at least\n/);
    assert.match(unsure, /The limit at that time\n15,000\.000 ?KWD\nOver it before\nFeb 3 – May 1, 2025 at least\nLast day to register\nThe limit may have been passed earlier\./);

    // Passed before and left again with no registration after it: the time to register counts from then.
    const first = await thresholds(limits([limit({ passed: { ...day, on: null, figure: null, asks: { on: '2026-06-20', is_exact: true, ended_on: '2026-08-01', en: 'It stayed so until 1 August 2026.', ar: '' } }, duty })]));
    assert.match(first, /First passed on\nJun 20, 2026\n?It stayed so until 1 August 2026\.\nLast day to register\nJul 20, 2026/);

    // Whoever is registered has no last day any more, and a limit nobody passed has no day at all.
    const registered = await thresholds(limits([limit({ ...over, passed: day, duty, registered: { since: '2026-07-01' } })]));
    assert.match(registered, /Registered since\nJul 1, 2026/);
    assert.doesNotMatch(registered, /Last day to register/);
    assert.doesNotMatch(await thresholds(limits([limit({ passed: null, duty: { ...duty, due_on: null, no_date: { code: 'x', en: 'No day.', ar: '' } } })])), /Passed on|Last day/);
});

test('a limit elsewhere says why it is listed, and what is left out or may be missing is said', async () => {
    const there = { id: 2, name: 'United Arab Emirates', name_ar: 'الإمارات' };
    const sells = { code: 'its_books_show_customers_there', en: 'Its books show customers there.', ar: 'تُظهر دفاترها عملاء فيه.' };
    const text = await thresholds(limits([limit({ jurisdiction: there, known_from: sells })], {
        left_out: [{ rule_key: 'a.whole', rule_version_id: 9, title: 'A limit on everything sold', title_ar: null, jurisdiction: there, known_from: sells, because: { code: 'y', en: 'It does not go by what is sold there.', ar: '' } }],
        may_miss: { code: 'z', en: 'Some customers have no country, so a limit may be missing here.', ar: '' },
    }));

    assert.match(text, /Value added tax, United Arab Emirates\. Its books show customers there\./);
    assert.match(text, /Some customers have no country, so a limit may be missing here\./);
    assert.match(text.slice(text.indexOf('Limits this business is not held against')), /A limit on everything sold\nUnited Arab Emirates\n[\s\S]*It does not go by what is sold there\./);

    const home = await thresholds(limits([limit({ known_from: { code: 'the_entity_answers_to_it', en: 'The company answers to this place.', ar: '' } })]));
    assert.doesNotMatch(home, /answers to this place|not held against/);
});

test('whoever may not see tax registrations is told that it is not said here', async () => {
    const kept = { en: 'Whether the company is registered already is not said here. It needs a permission.', ar: 'لا يُذكر هنا. يحتاج إلى صلاحية.' };
    const text = await thresholds(limits([limit({ registered: null })], { registrations_withheld: kept }));

    assert.match(text, /Whether the company is registered already is not said here\. It needs a permission\./);
    assert.doesNotMatch(text, /Registered since/);
    assert.doesNotMatch(await thresholds(limits([limit()], { registrations_withheld: null })), /is not said here/);
});

test('no limit on record says which of the reasons it is', async () => {
    const text = await thresholds(limits([], { problem: 'No approved rule states a registration limit.', problem_ar: 'لا قاعدة معتمدة تضع حدّاً للتسجيل.' }), { data: { forecasts: [] }, meta: {} });

    assert.match(text, /No registration limit on record\nNo approved rule states a registration limit\./);
});

/* ── All three ────────────────────────────────────────────────────────────────────────── */

const PAGES = [
    ['/legal/tax-position', '/legal/entities/1/tax-position', position(), {}],
    ['/legal/tax-position', '/legal/entities/1/tax-position', position({ figures: { sales_base: noRate, tax_estimated: noRate } }), {}],
    ['/legal/other-taxes', '/legal/entities/1/other-taxes', others(), {}],
    ['/legal/thresholds', '/legal/entities/1/thresholds', limits([limit()]), { '/legal/entities/1/thresholds/forecast': quiet }],
];

for (const [path, endpoint, answer, also] of PAGES) {
    test(`${path} in Arabic holds no English sentence, no unfilled word and no figure out of order`, async () => {
        const text = await read(path, { [endpoint]: answer, ...also }, { locale: 'ar' }, (page) => {
            assert.deepEqual(page.driftingFigures(), [], 'a sign or a currency code that would change sides');
        });
        const outside = lines(text).filter((line) => !/^[\d.,% ]+/.test(line));

        assert.ok(!/\{\w+\}/.test(text), 'a placeholder nobody filled in');
        assert.ok(!/legal\.\w+\.\w+/.test(outside.join('\n').replace(/withholding\.services|vat\.standard/g, '')), 'a key instead of a word');
        assert.ok(!/Not available|Estimate|companies counted|company counted/.test(text));
    });

    test(`${path} says that it failed and asks again`, async () => {
        let failing = true;
        const text = await read(path, { [endpoint]: () => (failing ? new Response('{}', { status: 500 }) : answer), ...also }, {}, async (page) => {
            assert.match(page.text(), /Something went wrong/);
            failing = false;
            await page.click('Try again');
        });

        assert.ok(!text.includes('Something went wrong'));
        assert.match(text, /How these figures are worked out/);
    });

    test(`${path} with no legal entity says what to do about it`, async () => {
        const page = await openPage(path, { answers: { '/legal/entities': { data: [], meta: { registered: 0, planned: 0, scope: { entity_ids: [] } } } } });

        assert.match(page.text(), /No legal entity for these companies/);
        page.close();
    });
}

/* Sales of these books that fall under a registration abroad, by the law of the entity's own country. */

const taxedAbroad = (over = {}) => ({
    place: { id: 9, name: 'Otherland', name_ar: 'بلاد أخرى', country_code: 'YY', registered: { from: '2026-10-01', to: '2026-12-31' } },
    tax: 'vat', registration_ids: [3], treatment: 'unsettled', label: { en: 'Not settled, and still in', ar: 'غير محسومة، وما زالت داخلة' }, reason: 'no_rule',
    why: { en: 'No approved rule of Fixtureland says whether they stay. They are still in it.', ar: 'لا تقول أي قاعدة معتمدة هل تبقى. وهي ما زالت داخلة فيه.' },
    rules: [], documents: 1, documents_digest: 'abc', kinds: [{ kind: 'goods', label: { en: 'Goods', ar: 'بضائع' }, documents: 1 }],
    base: estimate('200.000'), tax_at_home: estimate('10.000'), tax_there: { ...estimate('360.00'), currency: 'AED', decimals: 2 }, may_be_in_both: true,
    both: { en: 'The same sales are in the estimate of both countries.', ar: 'المبيعات نفسها داخلة في تقدير الدولتين.' }, ...over,
});
const withSalesAbroad = (...rows) => position({ sales_under_another_tax: { state: 'ok', reason: null, reason_ar: null, rows } });

test('sales taxed abroad that no rule settles stand beside the figures with the reason and the way to settle them', async () => {
    const text = await taxPosition(withSalesAbroad(taxedAbroad()), {}, (page) => {
        const ways = page.all('a').map((link) => link.props.href ?? '');
        assert.ok(ways.includes('/legal/cross-border'));
        assert.ok(ways.includes('/legal/rules'));
    });

    assert.match(text, /Sales taxed under a registration abroad/);
    assert.match(text, /Otherland\s+Not settled, and still in\s[\s\S]*No approved rule of Fixtureland says whether they stay\./);
    assert.match(text, /10\.000 ?KWD/);
    assert.match(text, /360\.00 ?AED/);
    assert.match(text, /The same sales are in the estimate of both countries\./);
    assert.match(text, /What was supplied\s+Goods: 1/);
    assert.match(text, /Open cross-border records\s*Open country rules/);
});

test('sales a rule leaves out lead to that rule and to nothing that is still to be settled', async () => {
    const rule = { rule_version_id: 77, title: 'Sales abroad (example)', title_ar: 'مبيعات إلى الخارج (مثال)', version: '1', effective_from: '2026-01-01', effective_to: null };
    const row = taxedAbroad({ treatment: 'leaves', reason: null, label: { en: 'Left out of this estimate', ar: 'مستبعدة من هذا التقدير' }, rules: [rule], tax_there: null, may_be_in_both: false, both: null });
    const text = await taxPosition(withSalesAbroad(row), { locale: 'ar' }, (page) => {
        const ways = page.all('a').map((link) => link.props.href ?? '');
        assert.ok(ways.includes('/legal/rules/versions/77'));
    });

    assert.match(text, /بلاد أخرى\s+مستبعدة من هذا التقدير/);
    assert.match(text, /مبيعات إلى الخارج \(مثال\)/);
    assert.doesNotMatch(text, /في تقدير الدولتين/);
    assert.doesNotMatch(text, /افتح سجلات التعامل عبر الحدود/);
});
