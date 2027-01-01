/*
 * A scenario of the compliance simulator laid beside the bills: asked for in the address, listed
 * with what is counted of it, taken off again, and never left out without a word.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../testing/openPage.mjs';
import { estimate, money, unavailable } from '../testing/legal.mjs';
import { offers, written } from '../testing/visit.mjs';

const NO_DAY = ['They are paid through the year, and no rule here says on which days.', 'تُدفع خلال السنة، ولا قاعدة هنا تحدّد الأيام.'];
const SUPPOSED = { code: 'a_scenario_is_supposed', en: 'The scenario you added is a supposition.', ar: 'السيناريو الذي أضفته افتراض.' };

const item = (over) => ({
    key: 'duty', label: 'Customs duty', label_ar: 'الرسوم الجمركية', amount: estimate('9250.00'), counted: estimate('757.026'),
    counted_at_the_top_of_its_range: false, on: '2027-02-05', placement: 'in_window', why_undated: null, why_undated_ar: null, ...over,
});

const inDirhams = (value) => ({ ...estimate(value), currency: 'AED', decimals: 2 });

const plan = (over = {}) => ({
    id: 3, name: 'A container through Jebel Ali', scenario_type: 'import', expected_out: estimate('1551.902'), undated: 1, outside: 0, converted_on: '2026-12-22', stratum: 'assumed',
    items: [
        item({ amount: inDirhams('9250.00') }),
        item({ key: 'import_tax', label: 'Tax on importing', label_ar: 'ضريبة الاستيراد', amount: inDirhams('9712.50'), counted: estimate('794.876') }),
        item({ key: 'employer', label: 'Employer contributions', label_ar: 'اشتراكات صاحب العمل', amount: inDirhams('85560.00'), counted: estimate('7002.281'), on: null, placement: 'undated', why_undated: NO_DAY[0], why_undated_ar: NO_DAY[1] }),
    ],
    ...over,
});

const bucket = { bucket: '2027-01-30', opening: money('900.000'), inflow: money('0.000'), outflow: money('100.000'), closing: money('800.000'), supposed_outflow: estimate('1551.902'), closing_with_assumptions: money('-751.902') };

/* Three taxes the way the server lists them: one from a return, one worked out, one nobody closed. */
const tax = (over) => ({
    key: '1:1:vat:2026-10-01:2026-12-31', label: 'Value added tax', label_ar: 'ضريبة القيمة المضافة', place: 'Kuwait', place_ar: 'الكويت',
    period: { from: '2026-10-01', to: '2026-12-31' }, company_id: 1, amount: estimate('120.000'), counted: estimate('120.000'),
    on: '2027-01-30', placement: 'in_window', standing: 'owed', entry: null, stratum: 'assumed', ...over,
});
const NOT_RECORDED = unavailable('nobody_recorded_it', 'It has fallen due and nobody recorded whether it was paid.', 'حلّ موعدها ولم يسجّل أحد سدادها.');
const TAXES = {
    filed: { in_window: money('75.000'), count: 1, stratum: 'confirmed' }, worked_out: { in_window: estimate('120.000'), count: 1, stratum: 'assumed' }, converted_on: '2026-12-22',
    items: [
        tax({ key: 'a', period: { from: '2026-07-01', to: '2026-09-30' }, amount: money('75.000'), counted: money('75.000'), stratum: 'confirmed', on: '2026-12-30' }),
        tax({ key: 'b' }),
        tax({ key: 'c', period: { from: '2026-01-01', to: '2026-03-31' }, amount: NOT_RECORDED, counted: null, on: '2026-04-30', placement: 'before_the_statement_begins', standing: 'payment_not_recorded' }),
        tax({ key: 'd', label: 'Withholding tax', label_ar: 'ضريبة الاستقطاع', amount: money('30.000'), counted: null, on: '2027-01-15', standing: 'already_in_the_books', entry: 'BILL/2026/0004' }),
    ],
};
const TAX_SAID = [
    { code: 'tax_worked_out_from_rules', en: 'Tax with no return yet is worked out from approved rules.', ar: 'الضريبة بلا إقرار محتسبة من القواعد المعتمدة.' },
    { code: 'tax_due_before_the_statement_begins', en: 'Some tax fell due before this statement begins.', ar: 'استُحقت ضريبة قبل بداية هذا البيان.' },
];

function withTaxes(taxes, said = TAX_SAID) {
    const all = statement();

    return { ...all, data: { ...all.data, inputs: { ...all.data.inputs, taxes }, warnings: [...all.data.warnings, ...said] } };
}

function statement(scenario = null) {
    return {
        data: {
            horizon: { as_of: '2026-12-22', to: '2027-03-21', days: 90, grain: 'week' }, basis: 'expected', scenario: 'base',
            opening_cash: money('900.000'), closing_cash: money('800.000'), minimum_cash: money('800.000'), minimum_on: '2027-01-30', first_shortfall: null,
            has_assumptions: scenario !== null, closing_cash_with_assumptions: money('-751.902'), minimum_cash_with_assumptions: money('-751.902'), shortfall_only_with_assumptions: scenario !== null,
            buckets: [bucket], inputs: { legal_scenario: scenario },
            warnings: [{ code: 'no_sales_are_forecast', en: 'No sales are forecast.', ar: 'لا توقّع للمبيعات.' }, ...(scenario ? [SUPPOSED] : [])],
        },
        meta: { currency: 'KWD', horizon_presets: [30, 60, 90], bases: ['confirmed', 'expected'], scenarios: ['base'], strata: {} },
    };
}

const answers = (scenario) => ({
    '/analytics/cash-flow': ({ query }) => (query.get('legal_scenario') ? statement(scenario) : statement()),
    '/analytics/cash-flow/assumptions': { data: [], meta: {} },
});
const refused = (status, body) => ({ ...answers(), '/analytics/cash-flow': ({ query }) => (query.get('legal_scenario') ? new Response(JSON.stringify(body), { status }) : statement()) });
const askedOf = (page) => page.asked.filter(({ path }) => path === '/analytics/cash-flow').map(({ query }) => [query.get('legal_scenario'), query.get('horizon')]);

test('a scenario is laid beside the bills with what is counted of it, and can be taken off', async () => {
    const page = await openPage('/cash-flow?scenario=3', { answers: answers(plan()) });
    try {
        const text = page.text();
        assert.match(text, /A container through Jebel Ali/);
        assert.match(text, /Customs duty\n?9,250\.00 ?AED\n?Feb 5, 2027\n?Counted here 757\.026 ?KWD/);
        assert.match(text, /Employer contributions\n?85,560\.00 ?AED\n?No date\n?Not counted/);
        assert.match(text, /1,551\.902 ?KWD\n?Counted in this statement/);
        assert.match(text, /Employer contributions: They are paid through the year/);
        assert.match(text, /Converted at the exchange rates of Dec 22, 2026\./);
        assert.equal(text.split('The scenario you added is a supposition.').length - 1, 1);
        assert.match(text, /Closing balance\n?Closing with assumptions\n?Jan 30, 2027/);
        assert.match(text, /800\.000 ?KWD\n?−751\.902 ?KWD/);

        await page.click('Take it off');
        assert.doesNotMatch(page.text(), /Jebel Ali|supposition/);
        assert.deepEqual(askedOf(page), [['3', '90'], [null, '90']]);
        assert.equal(page.where().fullPath, '/cash-flow');
    } finally {
        page.close();
    }
});

test('in Arabic its figures stand still and its reasons are in Arabic', async () => {
    const beyond = plan({ items: [item({ placement: 'beyond_the_horizon', on: '2027-05-01' }), item({ key: 'rent', amount: unavailable('not_permitted'), counted: unavailable('not_permitted') })] });
    const page = await openPage('/cash-flow?scenario=3', { locale: 'ar', answers: answers(beyond) });
    try {
        assert.match(page.text(), /بعد نهاية هذا البيان/);
        assert.match(page.text(), /السيناريو الذي أضفته افتراض\./);
        assert.deepEqual(page.driftingFigures(), []);
    } finally {
        page.close();
    }
});

test('a scenario that cannot be laid in is said to be missing, and the statement waits to be asked without it', async () => {
    const why = 'A rule has been replaced since this was worked out: Customs duty.';
    const stopped = { error: 'unprocessable', message: why, message_ar: 'استُبدلت قاعدة.', problems: ['a_pinned_rule_version_is_no_longer_in_force'], details: [{ code: 'a_pinned_rule_version_is_no_longer_in_force', en: why, ar: 'استُبدلت قاعدة.' }] };

    for (const [status, body, reason] of [[422, stopped, why], [404, { error: 'not_found', message: 'That does not exist.' }, 'or it is about a company you are not viewing now.']]) {
        const page = await openPage('/cash-flow?scenario=13', { answers: refused(status, body) });
        try {
            assert.match(page.text(), /This scenario cannot be laid beside your bills/);
            assert.ok(page.text().includes(reason));
            assert.doesNotMatch(page.text(), /Lowest cash balance/);

            await page.click('Show the statement without it');
            assert.match(page.text(), /Lowest cash balance/);
        } finally {
            page.close();
        }
    }
});

test('a statement nobody added a scenario to asks for none', async () => {
    const page = await openPage('/cash-flow', { answers: answers() });
    try {
        assert.deepEqual(askedOf(page), [[null, '30']]);
        assert.doesNotMatch(page.text(), /Closing with assumptions/);
    } finally {
        page.close();
    }
});

test('a column nobody may read in any period leaves the table, and its reason stands once over it', async () => {
    const hidden = unavailable('not_permitted', 'You may not see this balance.', 'ليست لديك صلاحية هذا الرصيد.');
    const page = (buckets) => { const all = statement(); return { ...all, data: { ...all.data, buckets } }; };
    const only = (said) => ({ ...answers(), '/analytics/cash-flow': () => said });
    const heads = (view) => view.text().split('\nBucket\n')[1].split('2027')[0].split('\n');
    const reasons = (view) => view.text().split('You may not see this balance.').length - 1;
    const rows = ['2027-01-30', '2027-02-06', '2027-02-13'].map((day) => ({ ...bucket, bucket: day, inflow: money('10.000') }));

    const withheld = await openPage('/cash-flow', { answers: only(page(rows.map((row) => ({ ...row, closing: hidden })))) });
    assert.ok(heads(withheld).includes('Out') && !heads(withheld).includes('Closing balance'), heads(withheld).join(' | '));
    assert.ok(reasons(withheld) >= 1 && reasons(withheld) < rows.length, `said ${reasons(withheld)} times`);
    withheld.close?.();

    const partly = await openPage('/cash-flow', { answers: only(page(rows.map((row, at) => (at === 2 ? { ...row, closing: hidden } : row)))) });
    assert.ok(heads(partly).includes('Closing balance'), 'known in part, it stays');
    partly.close?.();
});

test('a period in which nothing moved waits to be asked for, and one with a figure nobody knows keeps its row', async () => {
    const still = money('0.000');
    const none = unavailable('missing_rate', 'No exchange rate for that day.', 'لا سعر صرف لذلك اليوم.');
    const row = (day, inflow, outflow, closing) => ({ ...bucket, bucket: day, inflow, outflow, closing, supposed_outflow: still, closing_with_assumptions: money('800.000') });
    const all = statement();
    const buckets = [
        row('2027-01-02', still, money('100.000'), money('800.000')),
        row('2027-01-09', still, still, money('800.000')),
        row('2027-01-16', still, still, none),
        row('2027-01-23', none, still, money('800.000')),
        row('2027-01-30', still, none, money('800.000')),
    ];
    const page = await openPage('/cash-flow', { answers: { ...answers(), '/analytics/cash-flow': { ...all, data: { ...all.data, buckets } } } });
    try {
        const table = () => page.all('table').find((one) => one.text().startsWith('Bucket\n')).text();
        const days = () => ['Jan 2,', 'Jan 9,', 'Jan 16,', 'Jan 23,', 'Jan 30,'].map((day) => table().includes(day));
        assert.deepEqual(days(), [true, false, true, true, true], 'what is not known is not nothing');

        await page.click('Every period');
        assert.deepEqual(days(), [true, true, true, true, true]);
    } finally {
        page.close();
    }
});

test('a period that only a scenario moves keeps its row where the scenario is laid in', async () => {
    const still = { inflow: money('0.000'), outflow: money('0.000'), closing: money('800.000') };
    const row = (day, from, to) => ({ ...bucket, ...still, bucket: day, opening_with_assumptions: from, closing_with_assumptions: to });
    const buckets = [
        row('2027-01-09', money('800.000'), money('800.000')),
        row('2027-01-16', money('800.000'), money('-751.902')),
        row('2027-01-23', money('-751.902'), unavailable('missing_rate', 'No exchange rate for that day.', 'لا سعر صرف لذلك اليوم.')),
        { ...row('2027-01-30', money('-751.902'), money('-751.902')), outflow: money('100.000') },
    ];
    const laid = (scenario) => { const all = statement(scenario); return { ...all, data: { ...all.data, buckets } }; };
    const page = await openPage('/cash-flow?scenario=3', { answers: { ...answers(plan()), '/analytics/cash-flow': ({ query }) => laid(query.get('legal_scenario') ? plan() : null) } });
    try {
        const days = () => { const text = page.all('table').find((one) => one.text().startsWith('Bucket\n')).text(); return ['Jan 9,', 'Jan 16,', 'Jan 23,', 'Jan 30,'].map((day) => text.includes(day)); };
        assert.deepEqual(days(), [false, true, true, true], 'where the balance with it falls is what the scenario was laid in for');

        await page.click('Take it off');
        assert.deepEqual(days(), [false, false, false, true], 'without it nothing moves there');
    } finally {
        page.close();
    }
});

test('the tax a statement counts is listed by period, with what a return says apart from what the rules work out', async () => {
    const page = await openPage('/cash-flow', { answers: { ...answers(), '/analytics/cash-flow': withTaxes(TAXES) } });
    try {
        const text = page.text();
        assert.match(text, /75\.000\s*KWD\n?Counted from returns and assessments on record\n?120\.000\s*KWD\n?(?:Estimate\n?)?Counted from what the approved rules work out/);
        assert.match(text, /Value added tax, Kuwait\n?75\.000\s*KWD\n?Dec 30, 2026\n?Jul 1 – Sep 30, 2026\n(?!Counted)/);
        assert.match(text, /Apr 30, 2026\n?Before this statement begins\n?Jan 1 – Mar 31, 2026\n?Not counted/);
        assert.match(text, /Withholding tax, Kuwait\n?30\.000\s*KWD\n?Jan 15, 2027\n?Oct 1 – Dec 31, 2026\n?Already an entry in the books, and counted from there\.\n?Not counted/);
        assert.match(text, /Value added tax, Kuwait \(Jan 1 – Mar 31, 2026\): [^\n]*It has fallen due and nobody recorded whether it was paid\./, 'an amount nobody knows says why, and which period it is of');
        assert.doesNotMatch(text, /195\.000/, 'what a return says and what the rules work out are never one figure');

        // What the server says of the taxes stands with them, once, and leaves the balance to its own.
        assert.equal(text.split('Tax with no return yet is worked out from approved rules.').length - 1, 1);
        assert.ok(text.indexOf('Some tax fell due') > text.indexOf('Tax still to pay'));
        assert.doesNotMatch(text, /more thing this balance cannot see/);
        assert.ok(page.all('a').some((link) => link.props.href === '/legal/tax-ledger'));
    } finally {
        page.close();
    }
});

test('a reader outside the legal centre sees the taxes and no way into it, and with none there is no table', async () => {
    const outside = { permissions: ['finance.view', 'dashboard.view', 'intelligence.view', 'analytics.view'] };
    for (const [taxes, shown] of [[TAXES, true], [{ ...TAXES, items: [] }, false]]) {
        const page = await openPage('/cash-flow', { ...outside, answers: { ...answers(), '/analytics/cash-flow': withTaxes(taxes, shown ? TAX_SAID : []) } });
        try {
            assert.equal(page.text().includes('Tax still to pay'), shown);
            assert.ok(!page.all('a').some((link) => String(link.props.href).startsWith('/legal')));
        } finally {
            page.close();
        }
    }
});

test('in Arabic the taxes read in Arabic and their figures stand still', async () => {
    const page = await openPage('/cash-flow', { locale: 'ar', answers: { ...answers(), '/analytics/cash-flow': withTaxes(TAXES) } });
    try {
        assert.match(page.text(), /ضريبة القيمة المضافة، الكويت/);
        assert.match(page.text(), /مقيَّدة في الدفاتر أصلاً، وتُحتسب منها\./);
        assert.doesNotMatch(page.text(), /Value added tax|cashFlow\./);
        assert.deepEqual(page.driftingFigures(), []);
    } finally {
        page.close();
    }
});

/* ── Money somebody plans for ───────────────────────────────────────────────────────────── */

const READ = 'a'.repeat(64);
const asks = (over = {}) => ({
    id: 73, operation: 'finance.planned_cash.approve', subject_id: 24, status: 'pending', payload_digest: READ, summary: null, requested_by: 'Amal', requested_at: '2026-12-20T06:00:00+00:00',
    request_note: null, is_mine: false, may_decide: true, may_withdraw: true, needs_somebody_else: false, why_not_yours: null, ...over,
});
const rent = (over = {}) => ({
    id: 24, company_id: 1, direction: 'outflow', label: 'Rent of the second shop', amount: '900.250000', currency: 'KWD', currency_decimals: 3, expected_on: '2027-01-15', status: 'proposed',
    note: null, pays_for: null, entered_by: 'Amal', entered_at: '2026-12-20T06:00:00+00:00', decided_by: null, decided_at: null, decision_note: null, waiting: asks(), ...over,
});
const approved = rent({ status: 'approved', decided_by: 'Badr', decided_at: '2026-12-22T06:00:00+00:00', waiting: null });
const DECIDE = 'PATCH /analytics/cash-flow/assumptions/24';

/** The page with this plan on it, and with the other one once an answer was sent and it is read again. */
async function withPlan(first, then, answer, look, options = {}) {
    const list = (plan) => ({ data: [plan], meta: { permissions: { 'finance.plan_cash': true }, needs_somebody_else: true } });
    let sent = false;
    const page = await openPage('/cash-flow', { ...options, answers: {
        ...answers(),
        '/analytics/cash-flow/assumptions': () => list(sent ? then : first),
        [DECIDE]: () => { sent = true; return typeof answer === 'function' ? answer() : answer; },
    } });

    try {
        await look(page);
    } finally {
        page.close();
    }
}

test('a plan that waits is approved for what was read, and the statement is asked for again', async () => {
    await withPlan(rent(), approved, { data: approved }, async (page) => {
        assert.match(page.text(), /Rent of the second shop\n?Waiting\n?900\.250 ?KWD\n?Goes out on Jan 15, 2027\n?Asked by Amal, Dec 20, 2026/);

        await page.click('Approve');
        assert.deepEqual(written(page), [[DECIDE, { status: 'approved', seen_digest: READ }]]);
        assert.deepEqual(page.toasts(), ['Approved.']);
        assert.match(page.text(), /Approved by Badr, Dec 22, 2026/);
        assert.equal(askedOf(page).length, 2);
    });
});

test('whoever was a moment later is told so, and sees who decided', async () => {
    const late = { message: 'This plan was not found, or it has been decided already.', message_ar: 'سبق البتّ فيه.' };

    await withPlan(rent(), approved, () => new Response(JSON.stringify(late), { status: 404 }), async (page) => {
        await page.click('Approve');
        assert.deepEqual(page.toasts(), [late.message]);
        assert.match(page.text(), /Approved by Badr, Dec 22, 2026/);
        assert.doesNotMatch(page.text(), /Asked by Amal/, 'nothing waits any more');
    });
});

test('whoever asked for a plan takes it back, and whoever may not decide is told what is missing', async () => {
    const mine = rent({ waiting: asks({ is_mine: true, may_decide: false, needs_somebody_else: true }) });
    const missing = 'It needs the permission “Plan cash flow assumptions”.';
    const theirs = rent({ waiting: asks({ may_decide: false, may_withdraw: false, why_not_yours: { en: missing, ar: 'يحتاج إلى صلاحية.' } }) });

    await withPlan(mine, rent({ status: 'withdrawn', waiting: null }), { data: mine }, async (page) => {
        assert.match(page.text(), /You asked for it, so somebody else decides it\./);
        assert.deepEqual(offers(page, 'Approve', 'Refuse', 'Withdraw'), ['Withdraw']);

        await page.click('Withdraw');
        assert.deepEqual(written(page), [[DECIDE, { status: 'withdrawn' }]]);
    });
    await withPlan(theirs, theirs, null, async (page) => {
        assert.ok(page.text().includes(missing));
        assert.deepEqual(offers(page, 'Approve', 'Refuse', 'Withdraw'), []);
    });
});

test('a statement that is kept says since when, in either language, and one worked out for a scenario does not', async () => {
    const all = statement();
    const kept = { ...all, data: { ...all.data, worked_out_at: '2026-12-22T08:05:00+03:00' } };

    for (const [locale, said] of [['en', /The statement was worked out on .*Dec 22, 2026.*, and is worked out again when anything behind it changes\./], ['ar', /حُسب البيان في .*2026.*، ويُعاد حسابه عند تغيّر أي شيء يستند إليه\./]]) {
        const page = await openPage('/cash-flow', { locale, answers: { ...answers(), '/analytics/cash-flow': kept } });
        try {
            assert.match(page.text(), said);
            assert.deepEqual(page.driftingFigures(), []);
        } finally {
            page.close();
        }
    }

    const tried = await openPage('/cash-flow?scenario=3', { answers: answers(plan()) });
    try {
        assert.doesNotMatch(tried.text(), /was worked out on/);
    } finally {
        tried.close();
    }
});

test('a balance, or a sum of taxes, that is not known says why where the lowest balance does not', async () => {
    const because = (what) => unavailable('data_not_available', `Nobody kept ${what}.`, `لم يُحفظ ${what}.`);
    const all = withTaxes({ ...TAXES, worked_out: { ...TAXES.worked_out, in_window: because('the rules') } });
    const page = await openPage('/cash-flow', { answers: { ...answers(), '/analytics/cash-flow': { ...all, data: { ...all.data, opening_cash: because('the opening'), closing_cash: because('the end') } } } });
    try {
        for (const what of ['the rules', 'the opening', 'the end']) assert.equal(page.text().split(`Nobody kept ${what}.`).length, 2, `${what}: ${page.text()}`);
    } finally {
        page.close();
    }

    // Where the lowest is not known either, a balance missing for the same reason is not said again, and one missing for its own is.
    const none = await openPage('/cash-flow', { answers: { ...answers(), '/analytics/cash-flow': { ...all, data: { ...all.data, minimum_cash: because('the end'), opening_cash: because('the opening'), closing_cash: because('the end') } } } });
    try {
        for (const what of ['the opening', 'the end']) assert.equal(none.text().split(`Nobody kept ${what}.`).length, 2, `${what}: ${none.text()}`);
    } finally {
        none.close();
    }
});
