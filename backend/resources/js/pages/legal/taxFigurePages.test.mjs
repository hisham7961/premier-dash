/*
 * The figures of a tax opened and read: beside the books, line by line, as they were kept, what the
 * law allows instead, and what to hold back from each supplier.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../testing/openPage.mjs';
import { estimate, legalEntities, money, unavailable } from '../../testing/legal.mjs';

const BOOKS = [{ id: 1, name: 'First Trading', currency_code: 'KWD' }, { id: 2, name: 'Second Trading', currency_code: 'KWD' }];
const NO_MODELLED_FIGURES = ['legal.view', 'finance.view', 'finance.view_tax', 'tax.view_exposure'];

/** Opens a page about entity 1 with these answers, reads it, and closes it. */
async function read(path, answers, options = {}, look = () => {}) {
    const page = await openPage(path, { companies: BOOKS, ...options, answers: { '/legal/entities': legalEntities({ jurisdiction_id: 7, ...options.entity }), ...answers } });
    try {
        await look(page);

        return page.text();
    } finally {
        page.close();
    }
}
const links = (page) => page.all('a').map((link) => link.props.href);
const sent = (page, method = 'POST') => page.asked.find((request) => request.method === method);

/* ── Beside the books ─────────────────────────────────────────────────────────────────── */

const noDifference = unavailable('nothing_to_compare', 'One side of this comparison is not available.', 'أحد طرفي هذه المقارنة غير متاح.');
const measure = (key, label, over = {}) => ({
    key, label, label_ar: `${label} ع`, note: `What ${label.toLowerCase()} is.`, note_ar: 'ما هو.', recorded: money('45.000'), restated: null, modelled: estimate('50.000'), difference: estimate('5.000'), ...over,
});
const book = (over = {}) => ({
    company: { id: 1, name: 'First Trading' }, currency: 'KWD', tax: { key: 'vat', label: 'Value added tax', label_ar: 'ضريبة القيمة المضافة', currency: 'KWD' },
    measures: [measure('charged', 'Tax on sales'), measure('collected', 'Of it, paid by customers', { modelled: null, difference: null }), measure('net', 'Liability for the period', { recorded: money('30.000'), modelled: estimate('38.500'), difference: estimate('8.500') })],
    on_purchases: [], accounts: [], periods: [], ...over,
});
const beside = (books, over = {}) => ({ '/legal/entities/1/tax-reconciliation': { data: {
    period: { from: '2026-10-01', to: '2026-12-31' }, books, every_book_is_here: true, what_this_is: { en: 'Two different questions, shown side by side.', ar: 'سؤالان مختلفان يُعرضان جنباً إلى جنب.' }, ...over,
} } });
const COMPARE = '/legal/tax-position/reconciliation';

test('what was recorded and what was worked out each have a place of their own, with the difference beside them', async () => {
    const text = await read(COMPARE, beside([book()]));

    assert.match(text, /Worked out, less what the books recorded Q4 2026\s+8\.500\s*KWD/);
    assert.match(text, /Tax on sales\s+What tax on sales is\.\s+In the books\s+45\.000\s*KWD\s+By the approved rules\s+50\.000\s*KWD[\s\S]{0,40}\+5\.000/);
    assert.match(text, /Two different questions, shown side by side\./);
    assert.doesNotMatch(text, /95\.000/, 'the two are never added');
});

test('a figure no rule works out says so, and one that could not be is told apart with its reason', async () => {
    const text = await read(COMPARE, beside([book({ measures: [
        measure('charged', 'Tax on sales', { modelled: unavailable('rate_not_settled', 'No approved rule names a rate.', 'لا قاعدة تحدد نسبة.'), difference: noDifference }),
        measure('collected', 'Of it, paid by customers', { modelled: null, difference: null }),
        measure('net', 'Liability for the period', { difference: noDifference }),
    ] })]));

    assert.match(text, /Worked out, less what the books recorded Q4 2026\s+Not available\s+One side of this comparison is not available\.[\s\S]*Liability for the period\s+In the books\s*45\.000 KWD/);
    assert.match(text, /Of it, paid by customers[\s\S]*Not worked out/);
    assert.match(text, /No approved rule names a rate\./);
    assert.equal(text.match(/One side of this comparison is not available\./g).length, 1, 'why there is no difference is said once');
});

test('where the law works a tax out in another currency the recorded figure is shown in both', async () => {
    const dirhams = (value) => ({ ...estimate(value), currency: 'AED', decimals: 2 });
    const text = await read(COMPARE, beside([book({ tax: { key: 'vat', label: 'Value added tax', label_ar: 'ضريبة القيمة المضافة', currency: 'AED' }, measures: [measure('net', 'Liability for the period', { restated: dirhams('540.25'), modelled: dirhams('600.00'), difference: dirhams('59.75') })] })]));

    assert.match(text, /In the books\s*540\.25\s*AED\s*Estimate\s+By the approved rules\s*600\.00\s*AED/, 'the two are drawn beside each other in the currency of the law');
    assert.match(text, /In the books\s+45\.000\s*KWD\s+In AED\s+540\.25\s*AED/);
    assert.doesNotMatch(await read(COMPARE, beside([book()])), /In KWD/);
});

test('two sets of books are listed one after the other and never added', async () => {
    const text = await read(COMPARE, beside([book(), book({ company: { id: 2, name: 'Second Trading' }, measures: [measure('net', 'Liability for the period', { recorded: money('10.000'), modelled: estimate('11.000'), difference: estimate('1.000') })] })], { every_book_is_here: false }));

    assert.match(text, /From the books of\s+First Trading[\s\S]*From the books of\s+Second Trading/);
    assert.doesNotMatch(text, /49\.500|9\.500/);
    assert.match(text, /outside your access/);
});

test('tax on purchases is listed by what it was declared to be, and the accounts by what they held', async () => {
    const text = await read(COMPARE, beside([book({
        on_purchases: [{ key: 'not_recoverable', label: 'Declared not recoverable', label_ar: 'غير قابلة للاسترداد', amount: money('7.250') }],
        accounts: [{ account: 91, code: '2130', name: 'Tax payable', balance: '-12.500' }],
    })]));

    assert.match(text, /Declared not recoverable\s+7\.250\s*KWD/);
    assert.match(text, /2130\s+Tax payable\s+.?12\.500\s*KWD/);
});

test('with no books behind the entity the page says so', async () => {
    assert.match(await read(COMPARE, beside([])), /No verified Odoo company stands behind this entity/);
});

/* ── Line by line ─────────────────────────────────────────────────────────────────────── */

const steps = (over = {}) => ({
    shape: 1, currency: { code: 'KWD', is_stated: false, conversion: 'transaction_date', conversion_is_stated: false, stated_by: [] }, records: { kind: 'sale_lines', count: 3 },
    amounts: [{ amount: '100.000000', currency: 'KWD', day: null, rates: [], comes_to: '100.000000' }], charged_on: 'sale_price', price_treatment: 'exclusive', stated: [], reliefs: [],
    rate: '5', rounding: { places: 3, mode: 'half_up' }, price: '900.000', base: '900.000', tax: '45.000', ...over,
});
const line = (key, level, label, over = {}) => ({
    key, level, label, label_ar: `${label} ع`, place: null, place_ar: null, base: null, rate: null, amount: null, rule_key: null, rule_version_id: null, how: null, how_ar: null, working: null, is_taken_off: false, made_of: [], ...over,
});
const LINES = [
    line('sales', 'heading', 'Tax on sales'),
    line('sales:0', 'line', 'Category: Devices', {
        base: money('900.000'), rate: '5', amount: estimate('45.000'), how: '900.000 KWD at 5% by rule vat.standard, version 7.', how_ar: '900.000 KWD بنسبة 5% وفق القاعدة vat.standard، الإصدار 7.',
        working: steps({ amounts: [{ amount: '9708.345000', currency: 'SAR', day: '2026-10-28', rates: [{ does: 'divides', currency: 'SAR', per: 'KWD', rate: '12.135431250000', published_on: '2026-10-01' }], comes_to: '800.000000' }] }),
    }),
    line('sales:1', 'line', 'Category: Nutrition', { base: money('60.000'), amount: unavailable('rate_not_settled', 'Two approved rates cover these sales.', 'نسبتان معتمدتان تشملان هذه المبيعات.') }),
    line('net', 'total', 'Net payable or reclaimable', { amount: estimate('38.500'), made_of: { output_tax: 1, input_tax: -1 } }),
];
const RULES = [{ pack: 'KW.vat', title: 'Fixture pack', title_ar: 'حزمة اختبارية', version_id: 4, version: '2026.01', status: 'active', rules: [{ rule_version_id: 7, key: 'vat.standard', title: 'Tax on sales (example)', title_ar: 'ضريبة المبيعات (مثال)', effective_from: '2026-01-01', effective_to: null }] }];
const working = (over = {}) => ({
    shape: 1, kind: 'vat_return', label: 'VAT return', label_ar: 'إقرار ضريبة القيمة المضافة', company: { id: 1, name: 'First Trading' }, from: '2026-10-01', to: '2026-12-31',
    currency: 'KWD', refused: null, not_applicable: null, lines: LINES, rules: RULES, in_your_currency: null, ...over,
});
const keptRow = (over = {}) => ({
    id: 81, kind: 'vat_return', label: 'VAT return', label_ar: 'إقرار ضريبة القيمة المضافة', company_id: 1, from: '2026-10-01', to: '2026-12-31', kept_at: '2026-12-20T09:00:00Z',
    kept_by: 'accountant@example.test', books_read_at: '2026-12-20T06:00:00Z', digest: 'd41d8', records: { sale_lines: 3 }, rule_packs: [], ...over,
});
const workings = (now = working(), kept = []) => ({ '/legal/entities/1/tax-working': { data: now }, '/legal/entities/1/tax-workings': { data: kept } });
const WORKINGS = '/legal/tax-position/workings';

test('a tax is read line by line, with the records and the rule behind each line', async () => {
    await read(WORKINGS, workings(), {}, (page) => {
        const text = page.text();
        assert.match(text, /Value added tax Q4 2026\s+38\.500\s*KWD/);
        assert.match(text, /Category: Devices\s*900\.000 KWD at 5% by rule vat\.standard, version 7\.\s+3 records read\.\s+Charged on\s+900\.000 KWD\s+Rate\s+5%\s+Tax\s+45\.000 KWD/);
        assert.match(text, /Category: Nutrition\s*Two approved rates cover these sales\.\s+Charged on\s+60\.000 KWD\s+Tax\s+Not available/);
        assert.match(text, /Each line is rounded once, at the end, to 3 places\./);
        assert.match(text, /Fixture pack, version 2026\.01\s+Tax on sales \(example\)/);

        const { query } = page.asked.find((request) => request.path.endsWith('/tax-working'));
        assert.deepEqual(['kind', 'company_id', 'from', 'to'].map((key) => query.get(key)), ['vat_return', '1', '2026-10-01', '2026-12-31']);
    });
});

test('a working one of whose lines has no figure says that its total is not known, and by which line', async () => {
    const lines = [...LINES.slice(0, 3), line('net', 'total', 'Net payable or reclaimable', { amount: unavailable('a_part_is_missing', 'One of its lines has no figure.', 'في أحد سطوره رقم غير معروف.') })];
    const text = await read(WORKINGS, workings(working({ lines })));

    assert.match(text, /Value added tax Q4 2026\s+Not known\s+One of its lines has no figure\. From the books of First Trading\s+Category: Nutrition\s+60\.000 KWD\s+Keep this working/);
    assert.doesNotMatch(text.slice(0, text.indexOf('Keep this working')), /Category: Devices/, 'what is settled holds nothing up');
});

test('the steps of a working run from the largest to the smallest, what is not known before them, and nothing is folded', async () => {
    const taken = (n, value) => line(`sales:${n}`, 'line', `Kind ${n}`, { base: money('10.000'), rate: '5', amount: estimate(value) });
    const lines = [LINES[0], taken(1, '20.000'), taken(2, '0.000'), taken(3, '70.000'), LINES[2], line('output_tax', 'total', 'Output tax', { amount: estimate('90.000'), made_of: { 'sales:1': 1, 'sales:3': 1 } })];
    const text = await read(WORKINGS, workings(working({ lines })));

    assert.match(text, /Category: Nutrition[\s\S]*Kind 3[\s\S]*Kind 1[\s\S]*Lines with no amount\s*1\s*Kind 2/);
});

test('an amount of another currency names the published rate it was taken at', async () => {
    const text = await read(WORKINGS, workings());

    assert.match(text, /Category: Devices[\s\S]*Amounts converted from another currency\s+9,708\.345 SAR at 12\.13543125 SAR for 1 KWD, published Oct 1, 2026 is 800\.000 KWD\./);
    assert.doesNotMatch(await read(WORKINGS, workings(working({ lines: LINES.filter(({ key }) => key !== 'sales:0') }))), /Amounts converted/);
});

test('another tax can be chosen, and one that does not apply or cannot be worked out says why', async () => {
    const answers = { ...workings(), '/legal/entities/1/tax-working': ({ query }) => ({ data: {
        vat_return: working(),
        sales_tax: working({ kind: 'sales_tax', lines: [], rules: [], not_applicable: { en: 'The approved rules here state no sales tax.', ar: 'لا تنص القواعد على ضريبة مبيعات.' } }),
        corporate_tax: working({ kind: 'corporate_tax', lines: [], rules: [], refused: { key: 'no_approved_rate', reason: 'no_rate_rule_in_force', en: 'No approved rule states a tax on profit.', ar: 'لا قاعدة معتمدة تنص على ضريبة على الأرباح.' } }),
    }[query.get('kind')] }) };

    await read(WORKINGS, answers, {}, async (page) => {
        await page.fill('Which tax', 'sales_tax');
        assert.match(page.text(), /It does not apply here\s+The approved rules here state no sales tax\./);
        await page.fill('Which tax', 'corporate_tax');
        assert.match(page.text(), /It cannot be worked out\s+No approved rule states a tax on profit\./);
        assert.doesNotMatch(page.text(), /0\.000/);
        assert.ok(!page.all('button').some((button) => /Keep this working/.test(button.text())), 'there is nothing to keep');
    });
});

test('a working is kept as it stands, and what was kept before is listed', async () => {
    await read(WORKINGS, { ...workings(working(), [keptRow()]), 'POST /legal/entities/1/tax-workings': { data: keptRow({ id: 82 }) } }, {}, async (page) => {
        assert.match(page.text(), /Value added tax, Oct 1 . Dec 31, 2026\s*Kept on Dec 20, 2026 by accountant@example\.test\./);
        assert.ok(links(page).includes('/legal/tax-position/workings/81'));

        await page.click('Keep this working');
        assert.match(page.text(), /Nothing that changes later touches it\./);
        await page.click('Keep this working');

        assert.deepEqual(sent(page).body, { kind: 'vat_return', company_id: 1, from: '2026-10-01', to: '2026-12-31' });
        assert.equal(page.asked.filter((request) => request.method === 'GET' && request.path.endsWith('/tax-workings')).length, 2, 'the list is read again');
    });
});

/* ── As it was kept ───────────────────────────────────────────────────────────────────── */

test('a registration abroad has a working of its own, chosen beside the tax and kept with its place', async () => {
    const OTHERLAND = { id: 9, name: 'Otherland', name_ar: 'بلاد أخرى', country_code: 'YY', registered: { from: '2026-10-01', to: '2026-12-31' } };
    const answers = {
        ...workings(working(), [keptRow({ place: OTHERLAND })]),
        '/legal/entities/1/tax-working': ({ query }) => ({ data: working({ places: [OTHERLAND], place: query.get('place') === '9' ? OTHERLAND : null }) }),
        'POST /legal/entities/1/tax-workings': { data: keptRow({ id: 83, place: OTHERLAND }) },
    };

    const text = await read(`${WORKINGS}?kind=vat_return&place=9`, answers, {}, async (page) => {
        assert.equal(page.asked.find((request) => request.path.endsWith('/tax-working')).query.get('place'), '9');
        await page.click('Keep this working');
        await page.click('Keep this working');
        assert.equal(sent(page).body.place, 9);
        await page.fill('Which tax', 'corporate_tax');
        assert.equal(page.asked.findLast((request) => request.path.endsWith('/tax-working')).query.get('place'), null, 'another tax begins at home');
    });

    assert.match(text, /Value added tax in Otherland, /);
    assert.match(text, /This entity’s own country/);
});

const opened = (over = {}) => ({ '/legal/tax-workings/81': { data: {
    ...keptRow(), legal_entity: { id: 1, name: 'First Trading Company W.L.L.', name_ar: 'شركة الأولى للتجارة ذ.م.م' }, working: working(),
    again: { 'sales:0': { kept: '45.000', again: '45.000', agrees: true }, net: { kept: '38.500', again: '38.500', agrees: true } }, agrees: true, rules: RULES, may_export: true, ...over,
} } });

test('a kept working shows the figures it was kept with, and that they still come out of its steps', async () => {
    const text = await read('/legal/tax-position/workings/81', opened());

    assert.match(text, /Value added tax, Oct 1 . Dec 31, 2026/);
    assert.match(text, /What it comes to\s+38\.500\s*KWD[\s\S]*Done again from its own steps, it comes to the same figures\./);
    assert.match(text, /First Trading Company W\.L\.L\./);
    assert.match(text, /Kept on Dec 20, 2026 by accountant@example\.test\./);
});

test('a kept working that no longer comes out the same says how many figures differ', async () => {
    const text = await read('/legal/tax-position/workings/81', opened({ again: { 'sales:0': { kept: '45.000', again: '46.000', agrees: false }, net: { kept: '38.500', again: '39.500', agrees: false } }, agrees: false }));

    assert.match(text, /2 figures do not come out the same\./);
    assert.doesNotMatch(text, /it comes to the same figures/);
});

test('a workpaper is made of a kept working, by a reader who may export', async () => {
    const made = { 'POST /legal/tax-workings/81/workpaper': { data: { id: 5, format: 'xlsx', download_url: 'http://localhost/api/v1/exports/download/abc123' } }, '/exports/download/abc123': () => new Response('file', { headers: { 'Content-Disposition': 'attachment; filename="w.xlsx"' } }) };
    await read('/legal/tax-position/workings/81', { ...opened(), ...made }, {}, async (page) => {
        assert.match(page.text(), /Making it files nothing\./);
        await page.click('Make a workpaper');
        assert.ok(page.asked.some((request) => request.path === '/exports/download/abc123'));
    });

    await read('/legal/tax-position/workings/81', opened({ may_export: false }), {}, (page) => {
        assert.ok(!page.all('button').some((button) => /workpaper/i.test(button.text())));
    });
});

/* ── What the law allows instead ──────────────────────────────────────────────────────── */

const relief = (over = {}) => ({
    id: 'sales:114:not_established', kind: 'sales', place: { id: 7, name: 'Kuwait', name_ar: 'الكويت' }, tax: 'vat', tax_label: 'Tax on sales', tax_label_ar: 'ضريبة المبيعات',
    title: 'Nutrition supplies are exempt (example)', title_ar: 'إعفاء مستلزمات التغذية (مثال)', scope: 'Supplies sold at the counter', treatment: { key: 'exempt', label: 'Exempt', label_ar: 'معفى', leaves_percent: '0' },
    rule: { rule_key: 'tax.basic_nutrition', rule_version_label: '2026.01.4' }, treaty: null,
    conditions: [{ input: 'goods', label: 'Product category', label_ar: 'فئة المنتج', record: 'on_record', record_label: 'On record', record_label_ar: 'مسجَّل' }, { input: 'position', label: 'Tax treatment recorded on the invoice', label_ar: 'المعاملة الضريبية', record: 'not_recorded', record_label: 'Not recorded', record_label_ar: 'غير مسجَّل' }],
    standing: 'not_established', standing_label: 'Not established', standing_label_ar: 'غير مثبت', review: { state: 'review_required', label: 'A qualified person has to review it before anybody relies on it', label_ar: 'يلزم أن يراجعه شخص مؤهَّل قبل أن يُعتمد عليه' },
    covers: { kind: 'sales', count: 38 }, takes_off: null, would_take_off: estimate('512.824'), rests_on: [{ en: 'That every condition is shown to hold.', ar: 'أن يثبت تحقّق كل شرط.' }], ...over,
});
const offered = (alternatives, none = null) => ({ '/legal/entities/1/tax-alternatives': { data: { company: { id: 1 }, period: {}, alternatives, none }, meta: { note: 'Whether this business qualifies is not decided here.', note_ar: 'لا يُبَتّ هنا في الاستحقاق.' } } });
const ALTERNATIVES = '/legal/tax-position/alternatives';

test('a relief nobody has shown says what it would take off, and never that it does', async () => {
    const text = await read(ALTERNATIVES, offered([relief()]));

    assert.match(text, /Reliefs the approved rules name Q4 2026\s+1 to review\s+Whether this business qualifies is not decided here\./);
    assert.match(text, /Not established/);
    assert.match(text, /It covers 38 sales of the period\./);
    assert.match(text, /Rule tax\.basic_nutrition, version 2026\.01\.4\./);
    assert.match(text, /Tax treatment recorded on the invoice: Not recorded\./);
    assert.match(text, /Would take off if it held\s+512\.824\s*KWD/);
    assert.match(text, /A qualified person has to review it before anybody relies on it\./);
    assert.doesNotMatch(text, /Takes off/);
});

test('a relief the record shows says what it takes off, and still asks for a review', async () => {
    const text = await read(ALTERNATIVES, offered([relief({ standing: 'record_meets_it', standing_label: 'The record meets the conditions', takes_off: estimate('90.000'), would_take_off: null })]));

    assert.match(text, /Takes off\s+90\.000\s*KWD/);
    assert.match(text, /A qualified person has to review it/);
    assert.doesNotMatch(text, /Would take off/);
});

test('a treaty names its article, and rules that name no relief say so', async () => {
    const treaty = relief({ kind: 'withholding', treatment: null, scope: null, rule: null, covers: { kind: 'documents', count: 1 }, treaty: { treaty_version_id: 1, version: 'Example 2020', articles: ['12'] } });
    const text = await read(ALTERNATIVES, offered([treaty]));
    assert.match(text, /Treaty text Example 2020, article 12\./);
    assert.match(text, /It covers 1 supplier document\./);

    const none = await read(ALTERNATIVES, offered([], unavailable('no_legal_coverage', 'No approved rule names a relief for these taxes.', 'لا قاعدة معتمدة تذكر تخفيفاً.')));
    assert.match(none, /None named[\s\S]*No approved rule names a relief for these taxes\./);
    assert.doesNotMatch(none, /0\.000/);
});

test('a reader who may not see modelled figures has neither page among the tabs', async () => {
    await read(COMPARE, beside([book()]), { permissions: NO_MODELLED_FIGURES }, (page) => {
        assert.ok(links(page).includes(COMPARE));
        assert.ok(!links(page).includes(WORKINGS) && !links(page).includes(ALTERNATIVES));
    });
});

/* ── What to hold back from each supplier ─────────────────────────────────────────────── */

const NOT_ASKED = { state: 'not_asked', rate: null, article: null, treaty_version_id: 1, title: 'Example agreement', title_ar: 'اتفاقية (مثال)', determination_id: null, covers_from: null, label: 'There is a treaty, and nobody has asked whether this supplier may claim its rate', label_ar: 'توجد معاهدة ولم يسأل أحد' };
const document = (over = {}) => ({
    document: { id: 1047, number: 'BILL/2026-11/0077', date: '2026-11-06', is_credit: false, payment_state: 'not_paid' }, supplier: { id: 46, name: 'Example Works', name_withheld: false, country: 'AE' },
    paid_for: null, base: money('3000.000'), state: 'withheld', label: 'Tax to hold back', label_ar: 'عليه ضريبة تُستقطع', why: null, rate: '10', domestic_rate: '10',
    rule: { key: 'withholding.services', version_id: 11 }, treaty: null, tax: estimate('300.000'), withheld_on_document: money('0.000'), working: null, ...over,
});
const STATES = [
    { key: 'withheld', documents: 2, label: 'Tax to hold back', label_ar: 'عليه ضريبة تُستقطع' }, { key: 'nothing_is_withheld', documents: 0, label: 'Covered, with nothing to hold back', label_ar: 'مشمول ولا يُستقطع منه شيء' },
    { key: 'not_covered', documents: 1, label: 'Not covered by any approved rule', label_ar: 'لا تشمله أي قاعدة معتمدة' },
];
const schedule = (lines, { figures = {}, meta = {} } = {}) => ({ '/legal/entities/1/tax-withholding': { data: {
    company: { id: 1 }, period: {}, figures: { base: estimate('6000.000'), to_withhold: estimate('600.000'), withheld_on_documents: money('0.000'), left_out: null, ...figures }, states: STATES, at_home: 4, lines, balances: [],
}, meta: { total: 3, per_page: 50, current_page: 1, last_page: 1, names_withheld: false, documents_withheld: false, may_ask: true, note: 'Nothing is withheld or paid from here.', note_ar: 'لا يُستقطع من هنا شيء.', ...meta } } });
const WITHHOLDING = '/legal/other-taxes/withholding';

test('each supplier document says who was paid, the rate that governs it and what to hold back', async () => {
    const text = await read(WITHHOLDING, schedule([document({ paid_for: { key: 'royalty', label: 'Royalty', label_ar: 'إتاوة' }, withheld_on_document: money('25.000') })]));

    assert.match(text, /Tax to hold back Q4 2026\s+600\.000\s*KWD/);
    assert.match(text, /Documents of suppliers at home\s+4/);
    assert.match(text, /BILL\/2026-11\/0077\s+Example Works \(United Arab Emirates\), Nov 6, 2026\s+To hold back\s+300\.000[\s\S]*Amount\s*3,000\.000\s*KWD[\s\S]*Rate\s*10%[\s\S]*For: Royalty\.\s+25\.000 KWD was already taken off on the document\./);
});

test('a document no rule covers, or nobody can settle, is not one with nothing to hold back', async () => {
    const text = await read(WITHHOLDING, schedule([
        document({ state: 'not_covered', label: 'Not covered by any approved rule', rate: null, rule: null, tax: unavailable('no_legal_coverage', 'No approved rule covers this payment.', 'لا قاعدة تشمل هذه الدفعة.'), why: { en: 'No approved rule covers this payment.', ar: 'لا قاعدة تشمل هذه الدفعة.' } }),
    ], { figures: { left_out: estimate('3000.000') } }));

    assert.match(text, /Not available[\s\S]*Amount\s*3,000\.000\s*KWD[\s\S]*Not covered by any approved rule\s+No approved rule covers this payment\./);
    assert.match(text, /Left out of the figure\s+3,000\.000/);
    assert.equal(text.match(/No approved rule covers this payment\./g).length, 1);
});

test('a document whose tax the server cannot work out at all stands in the list like every other, and is read', async () => {
    const text = await read(WITHHOLDING, schedule([document({ state: 'cannot_be_settled', label: 'Cannot be settled yet', rate: null, rule: null, tax: null })]));

    assert.match(text, /BILL\/2026-11\/0077[\s\S]*Not available[\s\S]*Amount\s*3,000\.000\s*KWD[\s\S]*Cannot be settled yet/);
});

test('the documents can be narrowed to one state, asked of the server', async () => {
    await read(WITHHOLDING, schedule([document()]), {}, async (page) => {
        const options = page.all('select').find((select) => select.props.id === 'which-documents').all('option').map((option) => option.text());
        assert.deepEqual(options, ['All documents', 'Tax to hold back (2)', 'Not covered by any approved rule (1)'], 'a state with no document is not offered');

        await page.fill('Which documents', 'not_covered');
        assert.equal(page.asked.at(-1).query.get('state'), 'not_covered');
        assert.equal(page.asked.at(-1).query.get('page'), '1');
    });
});

test('a treaty rate is asked about for the supplier, for what was paid and from the day of the bill', async () => {
    const answers = { ...schedule([document({ treaty: NOT_ASKED, paid_for: { key: 'service_fee', label: 'Service fee', label_ar: 'مقابل خدمة' } })]), 'POST /legal/entities/1/tax-standing': { data: { id: 90 } } };
    await read(WITHHOLDING, answers, {}, async (page) => {
        await page.click('Ask about the treaty');
        assert.match(page.text(), /The full rate stands until an adviser concludes it\./);
        await page.click('Ask the rules');

        assert.deepEqual(sent(page).body, { question: 'treaty_entitlement', partner_id: 46, payment_kind: 'service_fee', covers_from: '2026-11-06' });
    });
});

test('a treaty that was asked about leads to the question, and one that holds says its rate and article', async () => {
    const asked = { ...NOT_ASKED, state: 'waits', determination_id: 90, label: 'Whether this supplier may claim the treaty rate waits for an adviser' };
    await read(WITHHOLDING, schedule([document({ treaty: asked })]), {}, (page) => {
        assert.ok(links(page).includes('/legal/tax-registrations/standing'));
        assert.ok(!page.all('button').some((button) => /Ask about the treaty/.test(button.text())));
    });

    const holds = { ...asked, state: 'holds', rate: '5', article: '12', label: 'An adviser concluded that the treaty rate holds' };
    assert.match(await read(WITHHOLDING, schedule([document({ treaty: holds, rate: '5' })])), /Treaty rate 5%, article 12\./);
});

test('names and documents a reader may not see are said to be withheld', async () => {
    const nameless = await read(WITHHOLDING, schedule([document({ supplier: { id: 46, name: null, name_withheld: true, country: 'AE' } })], { meta: { names_withheld: true, may_ask: false } }));
    assert.match(nameless, /A supplier whose name is withheld \(United Arab Emirates\)/);
    assert.doesNotMatch(nameless, /Example Works|Ask about the treaty/);

    const hidden = await read(WITHHOLDING, schedule(null, { figures: { withheld_on_documents: unavailable('not_permitted', 'You may not see recorded tax.', 'لا يُسمح لك.') }, meta: { documents_withheld: true } }));
    assert.match(hidden, /The documents need the permission to see recorded tax\./);
    assert.doesNotMatch(hidden, /No supplier document of this kind/);
});

/* ── States, and Arabic ───────────────────────────────────────────────────────────────── */

test('a page the server refuses or cannot answer says so in place of its figures', async () => {
    const fault = (status) => () => new Response(JSON.stringify({ message: 'refused' }), { status, headers: { 'Content-Type': 'application/json' } });
    for (const [path, endpoint] of [[COMPARE, 'tax-reconciliation'], [ALTERNATIVES, 'tax-alternatives'], [WITHHOLDING, 'tax-withholding']]) {
        assert.match(await read(path, { [`/legal/entities/1/${endpoint}`]: fault(403) }), /permission|access/i, path);
        const broken = await read(path, { [`/legal/entities/1/${endpoint}`]: fault(500) });
        assert.match(broken, /Try again/, path);
        assert.doesNotMatch(broken, /0\.000/, path);
    }
});

test('the pages read in Arabic, with every figure held in place', async () => {
    for (const [path, answers, expected] of [
        [COMPARE, beside([book()]), /المحتسب ناقص ما سجّلته الدفاتر/],
        [WORKINGS, workings(working(), [keptRow()]), /قُرئت 3 سجلات\./],
        ['/legal/tax-position/workings/81', opened(), /أُعيد احتسابه من خطواته فجاءت الأرقام نفسها\./],
        [ALTERNATIVES, offered([relief()]), /قد يُنقص إن ثبت/],
        [WITHHOLDING, schedule([document({ treaty: NOT_ASKED })]), /السؤال عن المعاهدة/],
    ]) {
        const text = await read(path, answers, { locale: 'ar' }, (page) => assert.deepEqual(page.driftingFigures(), [], path));
        assert.match(text, expected);
        assert.deepEqual(text.match(/\b(?:legal|metric)\.[\w.]+|undefined/g) ?? [], [], 'no key is printed for its word');
    }
});
