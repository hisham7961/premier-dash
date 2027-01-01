/*
 * The tax ledger opened and read: what is owed and paid, and the three registers beside the books.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../testing/openPage.mjs';
import { estimate, legalEntities, money, unavailable } from '../../testing/legal.mjs';
import { press } from '../../testing/visit.mjs';

const BOOKS = [{ id: 1, name: 'First Trading', currency_code: 'KWD' }];
const kuwait = { id: 7, code: 'KW', name: 'Kuwait', name_ar: 'الكويت' };
const nobodySaid = unavailable('nobody_recorded_it', 'Nobody has recorded a payment.', 'لم يسجّل أحد سداداً.');
const notSettled = unavailable('rate_not_settled', 'No approved rule names a rate.', 'لا قاعدة معتمدة تحدد نسبة.');

const balance = (over = {}) => ({
    place: kuwait, tax: 'vat', label: 'Value added tax', label_ar: 'ضريبة القيمة المضافة',
    period: { from: '2026-07-01', to: '2026-09-30' }, due_on: '2026-10-30', duty: { id: 5, applies: 'yes' },
    basis: 'worked_out', in_books: null, filing: null,
    due: estimate('900.000'), paid: money('250.000'), given_back: notSettled, awaited: notSettled, outstanding: estimate('650.000'),
    ...over,
});
const handedIn = { id: 31, status: 'submitted', label: 'Submitted, no answer yet', label_ar: 'قُدِّم ولم يصل رد', submitted_on: '2026-07-20', reference: 'EX-1' };
const payment = (over = {}) => ({
    id: 41, place: kuwait, authority: null, tax: 'vat', label: 'Value added tax', label_ar: 'ضريبة القيمة المضافة',
    period: { from: '2026-07-01', to: '2026-09-30' }, amount: '250.000', currency: 'KWD', recorded_by: 'accountant@example.test',
    recorded_at: '2026-11-05T09:00:00Z', paid_on: '2026-11-04', reference: 'TT-3301', paper: null, note: null, ...over,
});
const claim = (over = {}) => ({
    id: 51, place: kuwait, tax: 'vat', label: 'Value added tax', label_ar: 'ضريبة القيمة المضافة', period: { from: '2026-07-01', to: '2026-09-30' },
    amount: '90.000', currency: 'KWD', basis: 'Two invoices were taxed twice.', state: 'claimed', state_label: 'Asked for', state_label_ar: 'طُلب',
    may_become: [
        { state: 'agreed', label: 'Agreed', label_ar: 'وافقت الجهة', needs_an_amount: true, needs_a_reason: false },
        { state: 'refused', label: 'Refused', label_ar: 'رُفض', needs_an_amount: false, needs_a_reason: true },
    ],
    steps: [{ state: 'claimed', label: 'Asked for', label_ar: 'طُلب', happened_on: '2026-11-10', amount: null, reference: 'RF-7', paper: null, note: null, recorded_by: 'accountant@example.test' }],
    recorded_by: 'accountant@example.test', recorded_at: '2026-11-10T09:00:00Z', ...over,
});
const settlements = ({ balances = [balance()], payments = [], claims = [], events } = {}) => ({
    data: {
        company: { id: 1, name: 'First Trading', currency: 'KWD' }, period: { from: '2026-07-01', to: '2026-09-30' }, balances, payments, claims, ...(events ? { events } : {}),
        taxes: [{ key: 'vat', label: 'Value added tax', label_ar: 'ضريبة القيمة المضافة' }, { key: 'withholding', label: 'Withholding tax', label_ar: 'ضريبة الاستقطاع' }],
    },
});
const notLate = { data: { company: { id: 1 }, late: [], unplaced: [], contested: [], label: 'Potential', label_ar: 'محتملة' }, meta: { note: null, note_ar: null } };

const lateRule = (over = {}) => ({
    rule_version_id: 881, rule_key: 'tax.late_payment', title: 'Tax paid late (example)', title_ar: 'التأخر في السداد (مثال)', pack_version: '2026.01',
    terms: { charge: 'percentage', amount: null, percentage: '2', currency: null, per: 'month', cap: '10', amount_figure: null, cap_figure: null, charged_on: 'unpaid_tax', charged_on_label: 'the tax not paid', charged_on_label_ar: 'الضريبة غير المسددة', part_period: 'counts_in_full', period_days: null },
    applies: 'yes', waiting_for: [], instead_of: [], figure: estimate('26.000'), counted: [], reached_the_cap: 'no', ...over,
});
const lateness = (delays, imposed = []) => ({
    data: {
        ...notLate.data,
        late: [{
            place: kuwait, tax: 'vat', label: 'Value added tax', label_ar: 'ضريبة القيمة المضافة', period: { from: '2026-07-01', to: '2026-09-30' },
            due_on: '2026-10-30', charged_by_an_authority: imposed,
            delays: delays.map((charges) => ({ for: 'late_payment', label: 'Paying the tax late', label_ar: 'التأخر في سداد الضريبة', since: '2026-10-30', until: '2026-12-22', days_late: 53, goes_on: true, rests_on: [{ en: 'The payments recorded.', ar: 'المدفوعات المسجَّلة.' }], charges, why_none: charges.length > 0 ? null : unavailable('no_legal_coverage', 'No approved rule charges for paying this tax late.', 'لا قاعدة معتمدة تفرض شيئاً على التأخر.') })),
        }],
    },
    meta: { note: 'Nothing is owed by being listed here.', note_ar: 'لا يصبح شيء مستحقاً بإدراجه هنا.' },
});

/** Opens a page about entity 1 with these answers, reads it, and closes it. */
async function read(path, answers, options = {}, look = () => {}) {
    const page = await openPage(path, { companies: BOOKS, ...options, answers: { '/legal/entities': legalEntities({ jurisdiction_id: 7 }), ...answers } });
    try {
        await look(page);

        return page.text();
    } finally {
        page.close();
    }
}

const ledger = (answer, options = {}, look) => read('/legal/tax-ledger', {
    '/legal/entities/1/tax-settlements': settlements(answer), '/legal/entities/1/tax-lateness': notLate, ...options.answers,
}, options, look);

/* ── What is owed and paid ─────────────────────────────────────────────────────────────── */

test('the ledger asks for one set of books and one period, and never adds two taxes up', async () => {
    const text = await ledger({
        balances: [balance({ due_on: '2030-01-30' }), balance({ tax: 'withholding', label: 'Withholding tax', due_on: null, duty: null, due: estimate('40.000'), paid: nobodySaid, outstanding: estimate('40.000') })],
    }, {}, (page) => {
        const { query } = page.asked.find((request) => request.path.endsWith('/tax-settlements'));
        assert.equal(query.get('company_id'), '1');
        assert.match(query.get('from'), /^\d{4}-\d{2}-01$/);
        assert.ok(query.get('to') > query.get('from'));
    });

    assert.match(text, /2 taxes are still owed\. Each is owed to its own authority, so they are not added up\./);
    assert.ok(!text.includes('690.000'), 'what is owed to two authorities is not one sum');
    assert.match(text, /900\.000 ?KWD/);
    assert.match(text, /650\.000 ?KWD/);
});

test('over every company the tax whose day comes first leads, and what has neither a day nor an amount is only named', async () => {
    const of = (id, name, over) => ({ ...balance(over), legal_entity_id: id, legal_entity: name, legal_entity_ar: name, company: { id, name } });
    const unknown = unavailable('a_figure_is_missing', 'What is due is not known.', 'لا يُعرف المستحق.');
    const rows = [
        of(2, 'Second Trading FZ', { tax: 'withholding', label: 'Withholding tax', due_on: '2030-03-31' }),
        of(1, 'First Trading Company W.L.L.', { tax: 'corporate_income', label: 'Corporate income tax', due_on: null, due: unknown, paid: nobodySaid, outstanding: unknown }),
        of(1, 'First Trading Company W.L.L.', { due_on: '2030-01-30', due: unknown, paid: nobodySaid, outstanding: unknown }),
    ];
    const counts = { owed: 1, late: 0, not_known: 2, books: 1, books_closed: 0, register_is_on: true, as_of: null };
    const text = await read('/legal/tax-ledger?entity=all', { '/legal/tax-settlements': { data: rows, meta: {
        total: 3, current_page: 1, last_page: 1, per_page: 25, turned_off_for: [], companies: [{ legal_entity_id: 1, legal_entity: 'First Trading Company W.L.L.', legal_entity_ar: null, counts }],
    } } });

    assert.match(text, /Value added tax, [^\n]+\s+Q\d \d{4}[\s\S]{0,20}Jan 30, 2030/, 'the first day leads, though its amount is not known');
    assert.match(text, /Still owed\s+What is due is not known\./);
    assert.match(text, /No day on record, Not known\s+Corporate income tax/);
    assert.ok(text.lastIndexOf('Corporate income tax') < text.lastIndexOf('Withholding tax'), 'each company has its own taxes together');
});

test('where the tax that leads has no day, the first day of the others is said by its own name', async () => {
    const text = await ledger({ balances: [
        balance({ tax: 'withholding', label: 'Withholding tax', due_on: null }),
        balance({ due_on: '2030-01-30', due: notSettled, paid: nobodySaid, outstanding: notSettled }),
    ] });

    assert.match(text, /Withholding tax, Kuwait[\s\S]+No day on record\s+Record a payment\s+Value added tax, Kuwait\s+Jan 30, 2030/);
});

test('a payment nobody recorded is not a payment of nought', async () => {
    const text = await ledger({ balances: [balance({ paid: nobodySaid, outstanding: estimate('900.000') })] });

    assert.match(text, /None recorded/);
    assert.ok(!/\b0\.000/.test(text));
});

test('a day that has passed is said, and a return that states the tax is named and opened', async () => {
    const late = await ledger();
    assert.match(late, /1 tax is still owed(\.|\n).*The day of 1 has passed\./);
    assert.match(late, /Worked out from the approved rules\. No return has been handed in\./);

    const filed = await ledger({ balances: [balance({ basis: 'filed', filing: handedIn, due: money('250.000'), outstanding: money('0.000') })] }, {}, async (page) => {
        await page.click('Open the return');
        assert.equal(page.where().fullPath, '/legal/filings/31?back=/legal/tax-ledger');
    }).catch((fault) => {
        // The return's own page asks for more than this test answers. Where it went is what counts.
        assert.match(String(fault.message), /asked for something the test does not answer/);
    });
    assert.equal(filed, undefined);

    const settled = await ledger({ balances: [balance({ basis: 'filed', filing: handedIn, due: money('250.000'), outstanding: money('0.000') })] });
    assert.match(settled, /Nothing is still owed\nWhat was due for this period is recorded as paid\./);
    assert.match(settled, /What the return handed in on Jul 20, 2026 says\./);
});

test('a tax nobody can put a figure on is listed with its reason and never counted as settled', async () => {
    const text = await ledger({ balances: [balance({ basis: 'not_known', due: notSettled, paid: nobodySaid, outstanding: notSettled })] });

    assert.match(text, /Not known\nWhat is due, or what was paid, is not known for any of them\./);
    assert.match(text, /Value added tax, Kuwait[\s\S]*Still owed\s*Not available[\s\S]*No approved rule names a rate\.\s*These may be owed\./);
    assert.ok(!text.includes('Nothing is still owed'));
});

test('what being late could cost is called potential, a rule at a time, and an imposed penalty is not', async () => {
    const charged = [{ risk_id: 9, label: 'Late payment penalty', label_ar: 'غرامة تأخير', penalty_basis: 'imposed', figure: money('75.000') }];
    const text = await ledger({}, { answers: { '/legal/entities/1/tax-lateness': lateness([[lateRule(), lateRule({ rule_version_id: 882, title: 'A flat charge (example)', figure: estimate('50.000') })]], charged) } });

    assert.match(text, /Tax paid late \(example\)\nPaying the tax late: 53 days, from Oct 30, 2026 to Dec 22, 2026\.\n2% of the tax not paid for each month, no more than 10%\n?\s?Potential\n?\s?26\.000 ?KWD/);
    assert.match(text, /Late payment penalty\n?\s?Imposed by an authority\n?\s?75\.000 ?KWD/);
    assert.ok(!text.includes('76.000'), 'two rules on one delay are not added up');
    assert.ok(!text.includes('151.000'), 'nor is an estimate added to a charge');
});

test('a rule that waits for a fact names it, and a delay nothing charges for says so', async () => {
    const waiting = lateRule({ applies: 'unknown', waiting_for: [{ input: 'annual_sales', label: 'Sales of the year', label_ar: 'مبيعات السنة' }], figure: unavailable('nobody_recorded_it', 'A fact the rule asks for is not recorded.', 'واقعة تسأل عنها القاعدة غير مسجَّلة.') });
    const text = await ledger({}, { answers: { '/legal/entities/1/tax-lateness': lateness([[waiting], []]) } });

    assert.match(text, /Whether this rule holds here is not known: Sales of the year is not recorded\./);
    assert.match(text, /No approved rule charges for paying this tax late\./);
});

test('a payment is recorded against the tax, the place and the days of its row', async () => {
    const answers = { '/legal/entities/1/documents': { data: [], meta: { total: 0 } }, 'POST /legal/entities/1/tax-payments': { data: { id: 1 } } };

    await ledger({}, { answers }, async (page) => {
        await page.click('Record a payment');
        assert.match(page.text(), /Record a payment of Value added tax/);
        assert.match(page.text(), /No money moves from here\./);
        await page.fill('Amount paid', '250.000');
        await page.fill('Paid on', '2026-11-04');
        await page.fill('Reference', 'TT-3301');
        await page.click('Record a payment');

        const sent = page.asked.find((request) => request.method === 'POST');
        assert.deepEqual(sent.body, {
            company_id: 1, jurisdiction_id: 7, tax: 'vat', period_from: '2026-07-01', period_to: '2026-09-30',
            amount: '250.000', currency: 'KWD', paid_on: '2026-11-04', reference: 'TT-3301',
        });
        assert.equal(page.asked.filter((request) => request.path.endsWith('/tax-settlements')).length, 2, 'the balances are read again');
        assert.equal(page.asked.filter((request) => request.path.endsWith('/tax-lateness')).length, 2, 'and so is what being late could cost');
    });
});

test('a payment says who recorded it, whether a receipt is held, and is taken out with a reason', async () => {
    const paper = { id: 61, title: 'Receipt', title_ar: 'إيصال', withheld: false };
    const text = await ledger({ payments: [payment(), payment({ id: 42, paper }), payment({ id: 43, paper: { ...paper, withheld: true, title: null, title_ar: null } })] }, { answers: { 'DELETE /legal/tax-payments/41': { data: {} } } }, async (page) => {
        await page.click('Take it out');
        await page.fill('Why', 'It was paid for another period.');
        await page.click('Take it out');
        assert.deepEqual(page.asked.find((request) => request.method === 'DELETE').body, { reason: 'It was paid for another period.' });
    });

    assert.match(text, /Paid on Nov 4, 2026, reference TT-3301\.\nNo receipt on file, so it is not taken off what is owed\.\nRecorded by accountant@example\.test, Nov 5, 2026\./);
    assert.match(text, /A receipt is on file that you may not open\./);
    assert.match(text, /\nReceipt\n/);
});

test('what nobody wrote down for the period is said in one line, and only of what there is none of', async () => {
    const [paid, changed, asked] = ['No payment is recorded for this period.', 'No assessment, penalty, reversal or cancellation is recorded for this period.', 'Nothing has been asked back for this period.'];
    const without = await ledger({ payments: [], events: [], claims: [] });
    const withAll = await ledger({ payments: [payment()], events: [], claims: [claim()] });

    for (const one of [paid, changed, asked]) assert.ok(without.includes(one), one);
    assert.ok(withAll.includes(changed) && !withAll.includes(paid) && !withAll.includes(asked));
});

test('a refund is followed step by step, and asks for a figure only where one is due', async () => {
    const text = await ledger({ claims: [claim()] }, { answers: { '/legal/entities/1/documents': { data: [], meta: { total: 0 } }, 'POST /legal/tax-refund-claims/51/steps': { data: {} } } }, async (page) => {
        await page.click('Record what happened');
        await page.fill('What happened', 'refused');
        assert.ok(!page.text().includes('Amount (KWD)'));
        await page.fill('What happened', 'agreed');
        await page.fill('Amount', '75.000');
        await page.fill('On which day', '2026-12-01');
        await page.click('Record');
        const { body } = page.asked.find((request) => request.method === 'POST');
        assert.equal(body.state, 'agreed');
        assert.equal(body.amount, '75.000');
        assert.equal(body.happened_on, '2026-12-01');
    });

    assert.match(text, /Two invoices were taxed twice\./);
    assert.match(text, /Asked for, Nov 10, 2026, reference RF-7/);
});

test('what nothing shows yet is said beside the tax, and an open entry that may be it is offered', async () => {
    const waits = balance({
        in_books: { id: 9, number: 'MISC/2026/0012', share: null, waits: true, stands: 'waiting', said: { en: 'Nothing shows yet that this entry is the tax.', ar: 'لا شيء يثبت بعد أن هذا القيد هو الضريبة.' } },
        paid: { state: 'unavailable', reason: 'nobody_recorded_it', detail: null, detail_ar: null, value: null }, said_paid: money('30.000'),
    });
    const text = await ledger({ balances: [waits], payments: [payment()] }, { answers: { '/tax-book-entries/9/document': { data: {} } } });

    assert.match(text, /Named as entry .*MISC\/2026\/0012.* in the books/);
    assert.match(text, /Recorded as paid without a document: .*30\.000/);
    assert.match(text, /None shown by a document/);
    assert.match(text, /Add what shows it is the tax/);

    await ledger({ balances: [balance({ entries_offered: [{ number: 'MISC/2026/0044', dated: '2026-10-05', amount: '900.000', currency: 'KWD' }] })] }, { answers: { 'POST /legal/entities/1/tax-book-entries': { data: { id: 3 } } } }, async (page) => {
        assert.match(page.text(), /MISC\/2026\/0044.* may be this tax/);
        await page.click('Name its entry in the books');
        await page.click('Save');
        const { body } = page.asked.find((request) => request.method === 'POST');
        assert.equal(body.number, 'MISC/2026/0044');
    });
});

test('somebody who may only read is offered nothing to press', async () => {
    const text = await ledger({ payments: [payment()], claims: [claim()] }, { permissions: ['legal.view', 'legal.view_financial_exposure', 'tax.view_exposure'] });

    for (const word of ['Record a payment', 'Record a refund request', 'Take it out', 'Record what happened', 'Name its entry in the books']) {
        assert.ok(!text.includes(word), word);
    }
    assert.match(text, /Paid on Nov 4, 2026/);
});

test('an entity with no verified books says so and asks for nothing', async () => {
    const text = await read('/legal/tax-ledger', { '/legal/entities': legalEntities({ company_links: [] }) }, {}, (page) => {
        assert.ok(!page.asked.some((request) => /tax-(settlements|lateness)$/.test(request.path)));
    });

    assert.match(text, /there are none to set payments against/);
});

/* ── The registers ─────────────────────────────────────────────────────────────────────── */

const entry = (over = {}) => ({
    id: 71, jurisdiction: kuwait, tax_type: 'corporate_income', period: { from: '2025-01-01', to: '2025-12-31' }, currency: 'KWD', status: 'approved', is_carried: true,
    supersedes_id: null, superseded_by_id: null, decided_at: '2026-02-01T09:00:00Z', decision_note: null, released_at: null, release_note: null, approval: null,
    amount: estimate('1250.000', 'The certificate of the customer.', 'شهادة العميل.'), eligibility: 'eligible', evidence_kind: 'Certificate', evidence_is_referenced: true, ...over,
});
const TAXES = ['vat', 'withholding', 'corporate_income'];
const credits = (...rows) => ({
    data: { credits: rows, counts: { carried: rows.filter((row) => row.is_carried).length, awaiting_decision: rows.filter((row) => row.status === 'proposed').length, to_review: 0 } },
    meta: {
        is_estimate: true, eligibility_note: 'A credit reduces a liability only while it is approved.', eligibility_note_ar: 'لا يُنقص الائتمان الالتزام إلا معتمَداً.', tax_types: TAXES,
        taxed_on: ['branch_profit', 'income_received'], taxes_on_a_profit: ['corporate_income'],
    },
});
/** What customers in other countries held back in one period, as `GET /legal/entities/1/tax-withheld-abroad` says it. */
const heldBack = (over = {}) => ({
    data: {
        period: { from: '2026-07-01', to: '2026-09-30', name: 'Quarter 3, 2026', name_ar: 'الربع الثالث 2026' }, why: null, claimed_in: [{ id: 7, name: 'Kuwait', name_ar: 'الكويت' }],
        countries: [], not_listed: 0, unplaced: 0, unsorted: 0, incomplete: null, ...over,
    },
    meta: { names_withheld: false, may_propose: true, eligibilities: ['eligible', 'uncertain', 'ineligible'], note: 'Nothing here comes off a tax before it is approved.', note_ar: 'لا يُنقص شيء هنا ضريبةً قبل اعتماده.' },
});
/** Only the credits ask what was held back, and only for a reader of recorded tax. */
const register = (name, key, answer, options = {}, look) => read(`/legal/tax-ledger/${name}${options.open ? `?open=${options.open}` : ''}`, {
    [`/legal/entities/1/tax-${key}`]: answer, '/legal/entities/1/tax-withheld-abroad': heldBack(), ...options.answers,
}, options, look);

test('a credit in force says what it rests on, and one still uncertain says that it reduces nothing', async () => {
    const both = credits(entry(), entry({ id: 72, status: 'proposed', is_carried: false, eligibility: 'uncertain', evidence_kind: null, evidence_is_referenced: false, approval: { id: 219, status: 'pending' } }));
    const inForce = await register('credits', 'credits', both, { open: 71 });
    const text = await register('credits', 'credits', both, { open: 72 });

    assert.match(inForce, /1 credit in force/);
    assert.match(inForce, /The certificate of the customer\.\n\s*It may be taken, according to whoever recorded it\.\n\s*A document is named for it\./);
    assert.match(text, /Whether it may be taken is not settled, so it reduces nothing\.\nNo document is named for it\./);
    assert.match(text, /219/, 'the request it waits for is named');
});

test('an approved request is carried out with its own number, and nothing is typed again', async () => {
    const open = entry({ id: 72, status: 'proposed', is_carried: false, approval: { id: 219, status: 'approved' } });

    await register('credits', 'credits', credits(open), { answers: { 'POST /legal/tax-credits/72/approve': { data: {} } } }, async (page) => {
        await page.click('Put it in force');
        await page.click('Put it in force');
        assert.deepEqual(page.asked.find((request) => request.method === 'POST').body, { approval_id: 219 });
    });
});

test('an entry against the wrong period is taken off through an approval of its own', async () => {
    await register('credits', 'credits', credits(entry()), { answers: { 'POST /legal/tax-credits/71/release-approval': { data: { approval_id: 5 } } } }, async (page) => {
        await page.click('Ask to take it off');
        assert.match(page.text(), /it counts until they do/);
        await page.fill('Why', 'It belongs to the year before.');
        await page.click('Send the request');
        assert.deepEqual(page.asked.find((request) => request.method === 'POST').body, { reason: 'It belongs to the year before.' });
    });
    await register('credits', 'credits', credits(entry({ approval: { id: 5, status: 'approved' } })), { answers: { 'POST /legal/tax-credits/71/release': { data: {} } } }, async (page) => {
        assert.ok(!page.text().includes('Revise'), 'nothing else is done to it meanwhile');
        await page.click('Take it off');
        await page.click('Take it off');
        assert.deepEqual(page.asked.find((request) => request.method === 'POST').body, { approval_id: 5 });
    });
});

/* An invented country, an invented customer, invented amounts. */
const exampleland = { id: 20, code: 'YY', name: 'Exampleland', name_ar: 'بلد المثال' };
const document = (id, over = {}) => ({ id, name: `INV/2026/00${id}`, on: '2026-08-04', customer: { name: 'Example Buyer LLC', name_withheld: false }, held_back: '50.000', income: '1000.000', currency: 'KWD', credit_id: null, ...over });
const yy = (over = {}) => ({
    code: 'YY', name: 'Exampleland', name_ar: 'بلد المثال', is_on_record: true, waiting: 2, held_back: money('150.000'), income: money('3000.000'),
    documents: [document(11), document(12, { held_back: '100.000', income: '2000.000' })], ...over,
});

test('a credit for tax paid in another country says where, on what, and what proves it', async () => {
    const paper = { id: 61, title: 'Certificate of the authority', title_ar: 'شهادة الجهة', withheld: false };
    const both = credits(
        entry({ taxed_in: exampleland, taxed_on: 'income_received', income: '3000.000', paper, documents: 2, withheld_from: [{ name: 'INV/2026/0011', on: '2026-08-04', tax: '50.000', income: '1000.000' }, { name: 'INV/2026/0012', on: '2026-08-04', tax: '100.000', income: '2000.000' }] }),
        entry({ id: 72, taxed_in: exampleland, taxed_on: 'branch_profit', income: null, evidence_kind: null, evidence_is_referenced: false, paper: { id: null, title: null, title_ar: null, withheld: true }, documents: 3, withheld_from: [] }),
    );
    const text = await register('credits', 'credits', both, { open: 71 }, async (page) => {
        const link = page.all('a').find((piece) => piece.text() === 'Certificate of the authority');
        assert.equal(link.props.href, '/legal/documents/61');
    });

    const second = await register('credits', 'credits', both, { open: 72 });

    assert.match(text, /Held back in Exampleland on money received from there\.\nIt was paid on 3,000\.000 ?KWD before costs\.\nA document is named for it\./);
    assert.match(text, /2 documents\nINV\/2026\/0011\nAug 4, 2026\nOn 1,000\.000 ?KWD before tax\./, 'whoever may read the documents reads which they were');
    assert.match(second, /Paid in Exampleland on the profit of a branch there\.\nMade from 3 documents in the books\.\nA document is named for it\.\nThe paper that proves it is not open to you\./);
});

test('tax held back abroad is listed by country, and says what is on the register and what no line holds', async () => {
    const text = await register('credits', 'credits', credits(), {
        answers: {
            '/legal/entities/1/tax-withheld-abroad': heldBack({
                countries: [
                    yy({ waiting: 1, documents: [document(11), document(12, { credit_id: 71, customer: { name: null, name_withheld: true } })] }),
                    yy({ code: 'QQ', name: 'Sampleland', name_ar: 'بلد العيّنة', is_on_record: false, waiting: 1, held_back: null, income: null, documents: [document(13)] }),
                    yy({ code: 'WW', name: 'Otherland', name_ar: 'بلد آخر', waiting: 0, documents: [document(14, { credit_id: 72 })] }),
                ],
                not_listed: 3, unplaced: 1, unsorted: 2, incomplete: unavailable('missing_exchange_rate', 'A rate for one day is missing.', 'سعر يوم واحد ناقص.'),
            }),
        },
    }, (page) => {
        const { query } = page.asked.find((request) => request.path.endsWith('/tax-withheld-abroad'));
        assert.equal(query.get('company_id'), '1');
        assert.match(query.get('from'), /^\d{4}-\d{2}-01$/);
        assert.ok(query.get('to') > query.get('from'));
        assert.equal(page.all('button').filter((button) => button.text() === 'Put it on the register').length, 1, 'only for a country on record with something waiting');
    });

    assert.match(text, /Tax held back abroad\n/);
    assert.match(text, /Exampleland\n1 document is not on the register yet\.\nIt was paid on 3,000\.000 ?KWD before costs\.\n/);
    assert.match(text, /150\.000 ?KWD/);
    assert.match(text, /INV\/2026\/0011\nAug 4, 2026\nExample Buyer LLC\nOn 1,000\.000 ?KWD before tax\./);
    assert.match(text, /INV\/2026\/0012\nAug 4, 2026\nOn 1,000\.000 ?KWD before tax\./, 'a customer whose name is withheld is not named');
    assert.match(text, /On the register/);
    assert.match(text, /Sampleland\n1 document is not on the register yet\.\nThis country is not among the places on record/);
    assert.match(text, /Otherland\nAll of it is on the register\./);
    assert.match(text, /3 more documents are not listed\. Choose a shorter period\.\n1 document with tax held back names a customer with no country/);
    assert.match(text, /2 documents to customers abroad have a tax taken off them that nobody has sorted\..*Sort taxes/s);
    assert.match(text, /A rate for one day is missing\./);
    assert.match(text, /Nothing here comes off a tax before it is approved\./);
});

test('what one country held back is put on the register with its paper, a document at a time', async () => {
    const answers = {
        '/legal/entities/1/tax-withheld-abroad': heldBack({ countries: [yy()], claimed_in: [{ id: 7, name: 'Kuwait', name_ar: 'الكويت' }, { id: 9, name: 'Second State', name_ar: 'الولاية الثانية' }] }),
        '/legal/entities/1/documents': { data: [{ id: 61, title: 'Certificate of the authority', title_ar: 'شهادة الجهة', issued_on: '2026-10-02' }], meta: {} },
        'POST /legal/entities/1/tax-withheld-abroad': { data: { id: 73 } },
    };

    await register('credits', 'credits', credits(), { answers }, async (page) => {
        await page.click('Put tax held back in Exampleland on the register');
        assert.match(page.text(), /The amounts are taken from the documents\. Nothing comes off a tax until somebody else approves it\./);
        await page.fill('INV/2026/0012', false);
        await page.fill('Comes off the tax in', '9');
        await page.fill('May it be taken?', 'eligible');
        await page.fill('What it rests on (In English)', 'The certificate names both payments.');
        await page.fill('What it rests on (In Arabic)', 'الشهادة تسمّي الدفعتين.');
        await page.fill('The paper that proves it', 'cert');
        await page.until(() => page.all('button').some((piece) => piece.text().startsWith('Certificate of the authority')));
        await page.fire(page.all('button').find((piece) => piece.text().startsWith('Certificate of the authority')), 'click');
        await press(page, 'Put it on the register');

        const { path, body } = page.asked.find((request) => request.method === 'POST');
        assert.equal(path, '/legal/entities/1/tax-withheld-abroad');
        assert.deepEqual(body, {
            company_id: 1, country: 'YY', period_from: '2026-07-01', period_to: '2026-09-30', documents: [11], jurisdiction_id: '9',
            eligibility: 'eligible', eligibility_basis: 'The certificate names both payments.', eligibility_basis_ar: 'الشهادة تسمّي الدفعتين.', document_id: 61,
        });
        assert.deepEqual(page.toasts(), ['It is on record. Ask for its approval next.']);
        assert.equal(page.asked.filter((request) => request.path.endsWith('/tax-credits')).length, 2, 'the register is read again');
        assert.equal(page.asked.filter((request) => request.method === 'GET' && request.path.endsWith('/tax-withheld-abroad')).length, 2, 'and so is the list');
    });
});

test('books that cannot be read say why, and a reader without recorded tax is not shown the list', async () => {
    const closed = await register('credits', 'credits', credits(), { answers: { '/legal/entities/1/tax-withheld-abroad': heldBack({ why: unavailable('no_company_in_scope', 'Its books hold no documents.', 'لا تحمل دفاترها مستندات.') }) } });
    assert.match(closed, /Tax held back abroad\n.*Its books hold no documents\./s);
    assert.ok(!closed.includes('No document of this period shows tax held back'), 'not known is not none');

    const none = await register('credits', 'credits', credits());
    assert.match(none, /No document of this period shows tax held back in another country\./);

    const estimates = ['legal.view', 'legal.view_financial_exposure', 'tax.view_exposure', 'tax.prepare_calculations'];
    const text = await register('credits', 'credits', credits(entry()), { permissions: estimates }, (page) => {
        assert.ok(!page.asked.some((request) => request.path.endsWith('/tax-withheld-abroad')));
    });
    assert.ok(!text.includes('Tax held back abroad'));
});

test('a credit is recorded with the country the tax was paid in, on a tax on a profit alone', async () => {
    const places = [{ ...kuwait, level: 'country', parent_id: null }, { ...exampleland, level: 'country', parent_id: null }, { id: 21, code: 'YY-1', name: 'North Province', name_ar: 'المقاطعة الشمالية', level: 'province', parent_id: 20 }];

    await register('credits', 'credits', credits(), { answers: { '/legal/jurisdictions': { data: places }, 'POST /legal/entities/1/tax-credits': { data: { id: 73 } } } }, async (page) => {
        await page.click('Record a credit');
        await page.fill('Tax', 'vat');
        assert.ok(!page.text().includes('Country it was paid in'), 'a tax on sales is given back by no other country');
        await page.fill('Tax', 'corporate_income');
        await page.fill('Country it was paid in', '20');
        const offered = page.all('option').map((option) => option.text());
        assert.ok(offered.includes('North Province'), 'it can be claimed in a province');
        assert.equal(offered.filter((name) => name === 'Exampleland').length, 2);
        assert.equal(offered.filter((name) => name === 'North Province').length, 1, 'but was paid in a country');
        await page.fill('What was taxed there', 'branch_profit');
        await page.fill('Income it was paid on', '3000');
        await page.fill('First day', '2025-01-01');
        await page.fill('Last day', '2025-12-31');
        await page.fill('Amount of the credit', '500');
        await page.fill('May it be taken?', 'eligible');
        await page.fill('What it rests on (In English)', 'The assessment of the authority there.');
        await press(page, 'Record');

        const { body } = page.asked.find((request) => request.method === 'POST');
        assert.equal(Number(body.taxed_in_id), 20);
        assert.equal(body.taxed_on, 'branch_profit');
        assert.equal(body.income_amount, '3000');
        assert.equal(Number(body.jurisdiction_id), 7, 'claimed at home unless somebody says otherwise');
    });
});

test('a refusal is told in the language of the reader, and the form keeps what was typed', async () => {
    const refused = () => new Response(JSON.stringify({ message: 'x', details: [{ code: 'already_carried', en: 'A figure is already in force for these days.', ar: 'يوجد رقم سارٍ لهذه الأيام.' }] }), { status: 422 });

    await register('provisions', 'provisions', provisions(), { locale: 'ar', answers: { '/legal/jurisdictions': { data: [{ ...kuwait, level: 'national', parent_id: null }] }, 'POST /legal/entities/1/tax-provisions': refused } }, async (page) => {
        await page.click('تسجيل مخصص');
        await page.fill('الضريبة', 'corporate_income');
        await page.fill('أول يوم', '2025-01-01');
        await page.fill('آخر يوم', '2025-12-31');
        await page.fill('المبلغ المرصود', '4680');
        await page.fill('ما يستند إليه', 'الربح الخاضع للضريبة بحسب الحسابات.');
        await page.click('تسجيل');
        assert.match(page.text(), /يوجد رقم سارٍ لهذه الأيام\./);
        const { body } = page.asked.find((request) => request.method === 'POST');
        assert.equal(body.tax_type, 'corporate_income');
        assert.equal(Number(body.jurisdiction_id), 7);
        assert.equal(body.amount, '4680');
        assert.equal(body.currency_code, 'KWD');
        assert.equal(body.period_to, '2025-12-31');
    });
});

const provisions = (...rows) => ({
    data: { provisions: rows, currency: 'KWD', counts: { carried: rows.length, awaiting_decision: 0 }, carried_total: rows.length > 0 ? estimate('4680.000') : unavailable('nobody_recorded_it', 'No provision is in force.', 'لا مخصص سارياً.') },
    meta: { is_estimate: true, estimate_note: 'An estimate beside the books.', estimate_note_ar: 'تقدير إلى جانب الدفاتر.', tax_types: TAXES },
});

test('with no provision on record the figure is not nought', async () => {
    const text = await register('provisions', 'provisions', provisions());

    assert.match(text, /Provisions in force\nNo provision is in force\./);
    assert.ok(!/\b0\.000/.test(text));
});

const cash = (amount) => ({ amount, currency: 'KWD', decimals: 3 });
const year = (id, from, over = {}) => ({
    result_id: id, period: { from: `${from}-01-01`, to: `${from}-12-31` }, result: cash('30000.000'), opening_balance: cash('48000.000'),
    movement: { arising: cash('0.000'), utilised: cash('18000.000'), expired: cash('0.000') }, closing_balance: cash('30000.000'), ceiling: cash('18000.000'), profit_after_losses: cash('12000.000'),
    relief: {}, carried: [{ arose_in: { from: '2023-01-01', to: '2023-12-31' }, left: cash('30000.000'), last_day: '2027-12-31' }], carry_back: null, ...over,
});
const schedule = (over = {}) => ({
    data: {
        jurisdiction_id: 7, tax_type: 'corporate_income', currency: 'KWD', closing_balance: estimate('30000.000', 'Unused losses.', 'خسائر غير مستخدمة.'), closing_as_at: '2024-12-31',
        periods: [year(1, 2023, { result: cash('-48000.000'), opening_balance: cash('0.000'), movement: { arising: cash('48000.000'), utilised: cash('0.000'), expired: cash('0.000') }, closing_balance: cash('48000.000'), ceiling: null, profit_after_losses: null }), year(2, 2024)],
        stopped: null, methodology: 'The oldest loss is used first.', methodology_ar: 'تُستخدم الخسارة الأقدم أولاً.', ...over,
    },
    meta: {},
});
const result = (over = {}) => {
    const { amount, eligibility, ...rest } = entry(over);

    return { ...rest, result: over.result ?? { ...amount, value: '30000.000', is_loss: false } };
};
const results = (...rows) => ({ data: { results: rows, counts: { carried: rows.length, awaiting_decision: 0 } }, meta: { is_estimate: true, result_note: 'Before any loss.', tax_types: TAXES } });

test('the losses are drawn period by period, with what could be used and until when', async () => {
    const text = await register('results', 'period-results', results(result()), { answers: { '/legal/entities/1/tax-loss-schedule': schedule() } }, (page) => {
        const { query } = page.asked.find((request) => request.path.endsWith('/tax-loss-schedule'));
        assert.equal(query.get('tax_type'), 'corporate_income');
        assert.equal(query.get('jurisdiction_id'), '7');
    });

    assert.match(text, /Losses still to use Corporate income tax, Kuwait\n30,000\.000 ?KWD/);
    assert.match(text, /At Dec 31, 2024/);
    assert.match(text, /No more than 18,000\.000 ?KWD could be used\.\nProfit left to tax: 12,000\.000 ?KWD\./);
    assert.equal(text.split('can be used until Dec 31, 2027').length - 1, 1, 'only the last period says what is still carried');
});

test('two taxes are two schedules, and one is chosen', async () => {
    const two = results(result(), result({ id: 73, tax_type: 'withholding' }));

    await register('results', 'period-results', two, { answers: { '/legal/entities/1/tax-loss-schedule': schedule() } }, async (page) => {
        await page.fill('Tax and place', 'withholding 7');
        const asked = page.asked.filter((request) => request.path.endsWith('/tax-loss-schedule'));
        assert.deepEqual(asked.map((request) => request.query.get('tax_type')), ['corporate_income', 'withholding']);
    });
});

test('with no approved result there is no schedule and nothing is asked for', async () => {
    const text = await register('results', 'period-results', results(), {}, (page) => {
        assert.ok(!page.asked.some((request) => request.path.endsWith('/tax-loss-schedule')));
    });

    assert.match(text, /There is no approved result to work a schedule out from\./);
});

test('neither the ledger nor a register is opened without both permissions on estimated tax', async () => {
    const pages = { '/legal/tax-ledger': 'legal.taxLedger', '/legal/tax-ledger/provisions': 'legal.taxLedger.register' };

    for (const missing of ['legal.view_financial_exposure', 'tax.view_exposure']) {
        const permissions = ['legal.view', 'finance.view', 'finance.view_tax', 'legal.view_financial_exposure', 'tax.view_exposure'].filter((one) => one !== missing);

        for (const [path, name] of Object.entries(pages)) {
            const page = await openPage(path, { answers: { '/legal/entities': legalEntities() }, permissions });
            assert.notEqual(page.where().name, name, `${path} without ${missing}`);
            assert.ok(!page.asked.some((request) => /\/tax-/.test(request.path)));
            page.close();
        }
    }
});

test('no figure drifts in Arabic on any of the four pages', async () => {
    const check = (page) => assert.deepEqual(page.driftingFigures(), []);
    const ar = { locale: 'ar' };

    await ledger({ balances: [balance({ in_books: { id: 1, number: 'MISC/2026/0012' }, given_back: money('10.000'), awaited: money('80.000') }), balance({ tax: 'withholding', basis: 'not_known', due: notSettled, outstanding: notSettled })], payments: [payment()], claims: [claim({ steps: [...claim().steps, { ...claim().steps[0], state: 'agreed', label_ar: 'وافقت الجهة', amount: '75.000' }] })] }, { ...ar, answers: { '/legal/entities/1/tax-lateness': lateness([[lateRule({ reached_the_cap: 'yes' })]]) } }, check);
    await register('credits', 'credits', credits(entry({ decision_note: 'Approved for 1,250.000 KWD' })), ar, check);
    await register('credits', 'credits', credits(entry({ taxed_in: exampleland, taxed_on: 'income_received', income: '3000.000', documents: 2, withheld_from: [{ name: 'INV/2026/0011', on: '2026-08-04', tax: '50.000', income: '1000.000' }] })), {
        ...ar, answers: { '/legal/entities/1/tax-withheld-abroad': heldBack({ countries: [yy()], not_listed: 3, unplaced: 1, unsorted: 2 }) },
    }, check);
    await register('provisions', 'provisions', provisions(entry()), ar, check);
    await register('results', 'period-results', results(result()), { ...ar, answers: { '/legal/entities/1/tax-loss-schedule': schedule() } }, check);
});

test('what being late could cost is not passed over in silence where nobody could read it', async () => {
    const text = await ledger({ balances: [balance({ due_on: '2030-01-30' })] }, { answers: { '/legal/entities/1/tax-lateness': () => new Response('{}', { status: 500 }) } });

    assert.match(text, /Value added tax/);
    assert.match(text, /late[^\n]*\n[\s\S]*Try again/i);
    assert.doesNotMatch(await ledger({ balances: [balance({ due_on: '2030-01-30' })] }), /Try again/);
});

test('over every company, what all the balances come from is said once', async () => {
    const counts = { owed: 1, late: 0, not_known: 0, books: 1, books_closed: 0, register_is_on: true, as_of: null };
    const of = (tax, label) => ({ ...balance({ tax, label, due_on: '2030-01-30', kind: worked }), legal_entity_id: 1, legal_entity: 'First Trading Company W.L.L.', legal_entity_ar: null, company: { id: 1, name: 'First Trading Company W.L.L.' } });
    const worked = { key: 'worked_out', label: 'Worked out', label_ar: 'محسوب' };
    const rows = [of('vat', 'Value added tax'), of('withholding', 'Withholding tax')];
    const text = await read('/legal/tax-ledger?entity=all', { '/legal/tax-settlements': { data: rows, meta: {
        total: 2, current_page: 1, last_page: 1, per_page: 25, turned_off_for: [], companies: [{ legal_entity_id: 1, legal_entity: 'First Trading Company W.L.L.', legal_entity_ar: null, counts }],
    } } });

    assert.match(text, /Worked out: all of them\./);
});
