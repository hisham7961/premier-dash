/*
 * The three tax pages of the Legal & Compliance Center, opened and read.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../testing/openPage.mjs';
import { estimate, legalEntities, money, unavailable } from '../../testing/legal.mjs';

const noRate = unavailable('missing_exchange_rate', 'Missing USD exchange rate on 2026-10-04.', 'أسعار الصرف الناقصة: USD. في تاريخ 2026-10-04.');
const rateRow = (over = {}) => ({
    rule_key: 'vat.standard', title: 'Standard rate', title_ar: 'النسبة الأساسية', rule_version_id: 4711,
    pack_version: '2026.01', rate: '5', from: '2026-10-01', to: '2026-12-31', ...over,
});

/** Opens a page about entity 1 with these answers, reads it, and closes it. */
async function read(path, answers, options = {}, look = () => {}) {
    const page = await openPage(path, { ...options, answers: { '/legal/entities': legalEntities(), ...answers } });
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

test('the tax position asks for the period on screen and leads with the net on record', async () => {
    const text = await taxPosition(position(), {}, async (page) => {
        const { query } = page.asked.find((request) => request.path.endsWith('/tax-position'));
        assert.match(query.get('from'), /^\d{4}-\d{2}-01$/);
        assert.ok(query.get('to') > query.get('from'));
    });

    assert.match(text, /Net tax on record\n412\.500 ?KWD/);
    assert.match(text, /1 company counted\nA rate is settled for 1 of 1 kinds of sale/);
    assert.match(text, /Every sale of the period/);
});

test('the rule is named by its title and its pack, and never by a database number', async () => {
    const text = await taxPosition(position());

    assert.match(text, /Standard rate ?vat\.standard\n5%\nOct 1 – Dec 31, 2026\n2026\.01/);
    assert.ok(!text.includes('4711'), 'the number of a row in a table says nothing to a reader');
});

test('one missing exchange rate is one sentence, and nothing it touches is a nought', async () => {
    const text = await taxPosition(position({ figures: { sales_base: noRate, tax_estimated: noRate, base_at_a_decided_rate: noRate } }));

    assert.equal(times(text, 'Missing USD exchange rate on 2026-10-04.'), 2, 'once beneath each group it is about');
    assert.match(text, /Estimated tax, Sales with a settled rate Missing USD/);
    assert.equal(times(text, 'Not available'), 3);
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
    assert.match(english, /Customer country\nSA/);
    assert.match(english, /Not recorded\nNo approved rate covers it\./);

    const arabic = await taxPosition(answer, { locale: 'ar' });
    assert.match(arabic, /لا تغطّيها نسبة معتمدة\./);
    assert.ok(!arabic.includes('No approved rate'), 'an English sentence on an Arabic page');
});

test('the kinds of sale are withheld by name from a reader who may not see sales', async () => {
    const text = await taxPosition(position({ classification: { state: 'not_permitted', shapes: [], reason: 'This needs another permission.', reason_ar: null } }), { permissions: ['legal.view'] });

    assert.match(text, /Sales by kind\n.*\n?This needs another permission\./);
    assert.ok(!text.includes('No posted sales in this period'), 'a refusal is not an empty period');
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
            payroll: row(), customs: row(), corporate_income: row(),
            ...taxes,
        },
        sales_tax_is_elsewhere: { note: 'The sales tax has its own position.', note_ar: 'لضريبة المبيعات موقفها.' },
    },
    meta: { estimate_note: 'Not a return.', unmeasured_note: 'No such records.', withholding_note: 'Country is not the legal test.' },
});

const otherTaxes = (answer, options, look) => read('/legal/other-taxes', { '/legal/entities/1/other-taxes': answer }, options, look);

test('withholding leads as an estimate, beside what it was charged on and what that rests on', async () => {
    const text = await otherTaxes(others());

    assert.match(text, /Withholding tax\n100\.000 ?KWD ?Estimate\nThe rate applied to the base\./);
    assert.match(text, /Charged on 1,000\.000 ?KWD ?Estimate\nCountry is a proxy for residence\./);
    assert.match(text, /Services from abroad ?withholding\.services\n10%/);
});

test('a tax that cannot be worked out is named with what is missing, and carries no figure', async () => {
    const text = await otherTaxes(others({ payroll: row({ rules_in_force: [{ ...withholdingRule, key: 'payroll.social', title: 'Social security' }] }), customs: undefined }));
    const rest = text.slice(text.indexOf('Taxes with no figure here'));

    assert.match(rest, /Payroll tax\nCharged on wages\. No employee or payroll records are kept here\./);
    assert.match(rest, /Social security ?payroll\.social/, 'the law is still listed');
    assert.match(rest, /Corporate income tax\nCharged on taxable profit/);
    assert.match(rest, /Customs duty\nThe server sent nothing about this tax/, 'one the server forgot is not dropped');
    assert.ok(!/\d\.\d{3}/.test(rest), 'a nought beside a tax nobody could work out');
});

test('a reader without the permission is told so, and nothing reads as unmeasurable', async () => {
    const withheld = unavailable('not_permitted', 'This figure needs the finance.view_tax permission.');
    const text = await otherTaxes(others({ withholding: row({ base: withheld, estimated: withheld, rules_in_force: [withholdingRule], excluded_for_unknown_residence: leftOut(withheld) }) }), { permissions: ['legal.view'] });

    assert.match(text, /Withholding tax\nNot available\nThis figure needs the finance\.view_tax permission\./);
    assert.equal(times(text, 'finance.view_tax'), 1, 'one refusal is one sentence, however many figures it covers');
});

test('a rule nobody could ask is not a rule that does not apply', async () => {
    const say = async (applies) => otherTaxes(others({ withholding: row({ base: estimate('1.000'), estimated: unavailable('rate_not_settled'), rules_in_force: [{ ...withholdingRule, applies }] }) }));

    assert.match(await say('unknown'), /Not known: a fact is missing/);
    assert.match(await say('no'), /Does not apply/);
});

const leftOut = (amount) => ({ documents: 3, amount, reason: 'Their country is not recorded.', reason_ar: null });

test('suppliers left out are counted, with the amount and why', async () => {
    const say = (amount) => otherTaxes(others({ withholding: row({ base: estimate('1.000'), estimated: estimate('0.100'), excluded_for_unknown_residence: leftOut(amount) }) }));

    assert.match(await say(money('400.000')), /3 supplier documents are left out\. 400\.000 ?KWD\nTheir country is not recorded\./);
    assert.match(await say(noRate), /3 supplier documents are left out\. Not available\nTheir country is not recorded\.\nMissing USD exchange rate/, 'the count stands without its amount');
});

test('a tax with no approved rule is told apart from one whose rule has nothing to be applied to', async () => {
    const social = { ...withholdingRule, key: 'payroll.social', title: 'Social security' };

    assert.match(await otherTaxes(others({ payroll: row({ rules_in_force: [social] }) })), /No approved rule states a rate over this period for: Customs duty, Corporate income tax\./);
    assert.ok(!(await otherTaxes(others({ payroll: row({ rules_in_force: [social] }), customs: row({ rules_in_force: [social] }), corporate_income: undefined }))).includes('over this period for:'), 'nothing is said of a tax the server forgot');
});

test('credits are drawn only where the register holds one', async () => {
    assert.ok(!(await otherTaxes(others())).includes('Tax credits'));

    const text = await otherTaxes(others({ withholding: row({ base: estimate('1000.000'), estimated: estimate('100.000'), credits: {
        counted: [{ id: 1 }], review_required: [], excluded: [],
        credits_applied: estimate('30.000'), liability_after_credits: estimate('70.000'), credit_unused: estimate('0.000'),
    } }) }));

    assert.match(text, /Tax credits\nCredits applied\n30\.000 ?KWD ?Estimate\nAfter credits\n70\.000/);
});

test('withholding is asked for by an explicit period, and the period goes along to the sales tax', async () => {
    const page = await openPage('/legal/other-taxes', { answers: {
        '/legal/entities': legalEntities(), '/legal/entities/1/other-taxes': others(), '/legal/entities/1/tax-position': position(),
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
    amount: '20000', currency: 'KWD', decimals: 3, measured_over: 'rolling_12_months', measures: 'taxable_turnover',
    window_from: '2025-12-23', window_to: '2026-12-22', figure: money('5000.000'), crossed: false, headroom: '15000.000', reason: null, reason_ar: null, ...over,
});

const limits = (thresholds, over = {}) => ({
    data: { companies_counted: 1, companies_excluded_unverified: 0, thresholds, rules_ambiguous: [], problem: null, problem_ar: null, ...over },
    meta: { crossing_note: 'Over a limit is not a duty to register.', figures: { taxable_turnover: { label: 'Taxable turnover', label_ar: 'المبيعات الخاضعة للضريبة' } } },
});

const projected = (over) => ({ data: { forecasts: [{ rule_version_id: 4711, projection: { available: true, methodology: 'A mean of months.', caveat: 'It knows nothing of a won tender.' }, reason: null, ...over }] }, meta: { estimate_note: 'Not a legal date.' } });
const quiet = projected({ crossing: { crosses: false, months_examined: 12 } });

const thresholds = (answer, forecast = quiet, options, look) => read('/legal/thresholds', {
    '/legal/entities/1/thresholds': answer, '/legal/entities/1/thresholds/forecast': forecast,
}, options, look);

test('the nearest limit leads with what was measured, over which window and how much of it is used', async () => {
    const text = await thresholds(limits([limit()]));

    assert.match(text, /Taxable turnover, the last 12 months\n5,000\.000 ?KWD\n25\.0% of the limit/);
    assert.match(text, /VAT registration\nUnder the limit\nLimit\n20,000\.000 ?KWD\nRoom left\n15,000\.000 ?KWD/);
    assert.match(text, /Dec 23, 2025 – Dec 22, 2026/);
    assert.ok(!text.includes('4711'));
});

test('a limit that was passed says by how much, and that this is not a duty to register', async () => {
    const text = await thresholds(limits([limit({ figure: money('48000.000'), crossed: true, headroom: '-28000.000' })]));
    const above = text.slice(0, text.indexOf('How these figures are worked out'));

    assert.match(above, /240\.0% of the limit/);
    assert.match(above, /Limit reached[\s\S]*Passed by\n28,000\.000 ?KWD/);
    assert.match(above, /Over a limit is not a duty to register\./);
});

test('a limit nothing was compared with draws no bar and says why', async () => {
    const text = await thresholds(limits([limit({ figure: null, crossed: null, headroom: null, reason: 'The limit is stated in another currency.' })]), quiet, {}, (page) => {
        assert.equal(page.all('div').filter((piece) => piece.props.role === 'progressbar').length, 0);
    });

    assert.match(text, /Not compared/);
    assert.match(text, /The limit is stated in another currency\./);
    assert.ok(!text.includes('of the limit'));
});

test('a figure and its limit that are missing for one reason say it once', async () => {
    const reason = 'This limit does not say which figure it is measured on.';
    const text = await thresholds(limits([limit({ figure: unavailable('data_not_available', reason), crossed: null, headroom: null, reason })]));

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
    const text = await thresholds(limits([limit(), limit({ rule_version_id: 2, title: 'Voluntary registration', amount: '6000', headroom: '1000.000' })]));

    assert.match(text, /VAT registration/);
    assert.ok(text.indexOf('83.3% of the limit') < text.indexOf('Other limits'), 'the nearer one leads');
    assert.match(text.slice(text.indexOf('Other limits')), /VAT registration[\s\S]*25\.0%/);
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
