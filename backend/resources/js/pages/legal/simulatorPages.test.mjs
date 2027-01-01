/*
 * The scenarios of a decision somebody is thinking about: written, read, answered and set side by side.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../testing/openPage.mjs';
import { legalEntities, money, unavailable } from '../../testing/legal.mjs';
import { today } from '../../lib/legalRisk.js';

const KUWAIT = 1;
const EMIRATES = 2;
const SIMULATED = ['Simulated from the stated assumptions.', 'محاكاة من الافتراضات المذكورة.'];

const places = {
    [KUWAIT]: { id: KUWAIT, name: 'Kuwait', name_ar: 'الكويت', within: null, within_ar: null, is_covered: true },
    [EMIRATES]: { id: EMIRATES, name: 'United Arab Emirates', name_ar: 'الإمارات العربية المتحدة', within: null, within_ar: null, is_covered: true },
};

const companies = legalEntities(
    { jurisdiction: { id: KUWAIT, name: 'Kuwait', name_ar: 'الكويت' } },
    { name: 'Second Trading L.L.C.', name_ar: 'الثانية للتجارة ذ.م.م', jurisdiction: { id: EMIRATES, name: 'United Arab Emirates', name_ar: 'الإمارات العربية المتحدة' } },
);

const kind = (en, ar, group = 'trading') => ({ group, modelled: true, en, ar, about: `About ${en}.`, about_ar: `عن ${ar}.`, needs: null, needs_ar: null, reason: null, reason_ar: null });
const label = (en, ar) => ({ en, ar, help: null, help_ar: null });

const catalogue = {
    data: {
        sales_growth: kind('Selling more', 'زيادة المبيعات'),
        new_market: kind('A new market', 'سوق جديدة', 'cross_border'),
        new_branch: kind('A new branch', 'فرع جديد', 'structure'),
        new_activity: kind('A new activity', 'نشاط جديد', 'structure'),
        relocation: kind('Moving sales between companies', 'نقل المبيعات بين شركتين', 'intercompany'),
        hiring: kind('Hiring people', 'توظيف أشخاص', 'employment'),
        dividends: kind('Paying a dividend', 'توزيع أرباح', 'distribution'),
        structure_change: kind('Changing the legal form', 'تغيير الشكل القانوني', 'structure'),
    },
    meta: {
        modelled: ['sales_growth', 'new_market', 'new_branch', 'relocation', 'hiring', 'dividends', 'structure_change'],
        fields: {
            sales_growth: [],
            new_market: { sales_by_jurisdiction: ['amounts_by_jurisdiction', false], currency: ['currency', false], product_kind: ['product_kind', false] },
            new_branch: { activity_codes: ['codes', false], supposed_turnover: ['decimal', false], currency: ['currency', false], headcount: ['integer', false] },
            relocation: { from_legal_entity_id: ['entity', true], to_legal_entity_id: ['entity', true], moved_share_percent: ['percent', true] },
            new_activity: {},
            hiring: { salary_bands: ['bands', true], currency: ['currency', true] },
            dividends: { distribution_amount: ['decimal', true], currency: ['currency', true], recipient_country: ['country', false] },
            structure_change: { from_form: ['code', true], to_form: ['code', true] },
        },
        common_fields: { expected_on: ['date', false] },
        field_labels: {
            sales_by_jurisdiction: label('Sales in each place', 'المبيعات في كل مكان'), currency: label('Currency', 'العملة'), product_kind: label('What is sold', 'ما الذي يُباع'),
            activity_codes: label('Activities', 'الأنشطة'), supposed_turnover: label('Supposed turnover', 'الإيراد المفترض'), headcount: label('Employees', 'عدد الموظفين'),
            from_legal_entity_id: label('Moves from', 'تنتقل من'), to_legal_entity_id: label('Moves to', 'تنتقل إلى'), moved_share_percent: label('Share of sales that moves', 'حصة المبيعات المنقولة'),
            salary_bands: label('People and salaries', 'الأشخاص والرواتب'), distribution_amount: label('Amount to distribute', 'المبلغ المراد توزيعه'), recipient_country: label('Country of the shareholder', 'دولة المساهم'),
            from_form: label('Form now', 'الشكل الحالي'), to_form: label('Form afterwards', 'الشكل بعد التغيير'),
            expected_on: label('When it would happen', 'متى يحدث ذلك'),
        },
        groups: {},
        categories: { filing: { en: 'Returns and filings', ar: 'الإقرارات' }, registration: { en: 'Registrations', ar: 'التسجيل' }, employment: { en: 'Employer duties', ar: 'واجبات صاحب العمل' }, presence: { en: 'Taxable presence', ar: 'الوجود الضريبي' }, tax_treatment: { en: 'Tax treatment', ar: 'المعاملة الضريبية' } },
        charged_on: { profit: { en: 'the profit', ar: 'الربح' } },
        comparison_limit: 5,
        note: 'A scenario records nothing.', note_ar: 'السيناريو لا يسجّل شيئاً.',
    },
};

/** A scenario as the server presents one, and what may be done with it. */
const scenario = (over = {}) => {
    const type = over.scenario_type ?? 'hiring';
    const definition = { as_of: '2026-12-20', jurisdiction_ids: [EMIRATES], salary_bands: [{ headcount: 4, annual_salary: '96000' }], currency: 'AED', answers: {} };

    return {
        id: 7, name: 'Six people in Dubai', description: null, scenario_type: type, scenario_type_label: catalogue.data[type].en, scenario_type_label_ar: catalogue.data[type].ar,
        legal_entity_id: null, legal_entity: null, legal_entity_ar: null, is_about_a_prospect: true, places: [places[EMIRATES]], shared: false, is_mine: true, may_edit: true, author: 'Owner',
        planning_status: 'draft', adoption: { state: 'not_asked', approval_id: null, decided_by: null, decided_at: null }, planning_note: null, planning_note_ar: null,
        definition: { scenario_type: type, version: 1, as_of: '2026-12-20', jurisdiction_ids: [EMIRATES], inputs: {}, answers: {}, stored_definition: definition, runnable: true, problems: [] },
        definition_version: 1, financial_definition: { version: 1, assumptions: [{ lever: 'sales_volume', change_percent: '0' }], range: { preset: 'last_month' }, currency: null },
        pinned_rule_versions: [], runnable: true, problems: [], last_run_at: '2026-12-21T09:00:00Z', updated_at: '2026-12-21T09:00:00Z', ...over,
    };
};

const supposed = (value, over = {}) => ({ ...money(value, { currency: 'AED', decimals: 2, ...over }), state: 'estimated', basis: SIMULATED[0], basis_ar: SIMULATED[1] });

/** One rule's answer to what was supposed. */
const duty = (id, title, titleAr, over = {}) => ({
    jurisdiction_id: EMIRATES, rule_id: id, rule_key: `example.${id}`, rule_version_id: id, title, title_ar: titleAr, kind: 'applicability', topic: 'payroll', category: 'employment', side: null,
    applies: 'yes', note: null, note_ar: null, rests_on: [], waiting_for: [], trace: null, because_of: null, ...over,
});

const question = (input, en, ar, over = {}) => ({
    jurisdiction_id: EMIRATES, input, label: en, label_ar: ar, type: 'boolean', unit: null, values: [], suggested: [], reads: 'one', period: null, gap: null, answerable: true, why_not: null, why_not_ar: null,
    asked_by: [{ rule_key: 'example.3', rule_version_id: 3, title: 'A branch is a taxable presence', title_ar: 'الفرع وجود ضريبي' }], ...over,
});

const outflow = (key, en, ar, amount, over = {}) => ({ key, label: en, label_ar: ar, amount, on: null, why_undated: 'It is paid through the year.', why_undated_ar: 'يُدفع خلال السنة.', jurisdiction_id: EMIRATES, rule_version_id: null, ...over });

const FIXED = ['This is one thing or another, so there is no range around it.', 'هذا إما كذا وإما كذا، فلا مدى حوله.'];

const step = (change, liability, over = {}) => ({ change_percent: change, change: null, value: '1', is_the_assumption: change === '0', liability: supposed(liability), limits_crossed: 0, would_apply: 2, duties_differ: false, ...over });

/** What six people in Dubai would bring. */
const answer = (over = {}) => ({
    scenario_type: 'hiring', as_of: '2026-12-20', basis: SIMULATED[0], basis_ar: SIMULATED[1],
    headline: {
        label: 'Cost to the employer in a year', label_ar: 'التكلفة على صاحب العمل في السنة', figure: supposed('829560.00'), statement: null, statement_ar: null, also: [],
        beside: [{ label: 'Salaries', label_ar: 'الرواتب', figure: supposed('744000.00') }, { label: 'Paid on top', label_ar: 'المدفوع فوقها', figure: supposed('85560.00') }],
    },
    ruled_out: [{ title: 'Register the branch', title_ar: 'سجّل الفرع', rule_key: 'example.9' }], comparisons: [],
    legal_impact: [
        duty(3, 'A branch is a taxable presence', 'الفرع وجود ضريبي', { category: 'presence', applies: 'unknown', waiting_for: ['is_a_branch'] }),
        duty(1, 'Renew the licence', 'جدّد الرخصة', { kind: 'filing_requirement', category: 'filing', form: 'EXAMPLE-RENEWAL', frequency: 'year', note: 'A return is dated from a period that has begun.', note_ar: 'يُحسب موعد الإقرار من مدة بدأت.' }),
        duty(2, 'Register as an employer', 'سجّل كصاحب عمل'),
        duty(4, 'Rules for a hundred people', 'قواعد مئة شخص', { applies: 'no' }),
        duty(null, null, null, { rule_version_id: null, applies: 'unknown', note: 'No approved rule here covers end-of-service pay.', note_ar: 'لا قاعدة معتمدة هنا تتناول مكافأة نهاية الخدمة.' }),
    ],
    penalties_naming_no_duty: [], counts: [],
    risks: [
        { title: 'Missing a duty about licensing', title_ar: 'تفويت واجب يخصّ الترخيص', severity: 'medium', severity_note: 'No rule grades it.', severity_note_ar: 'لا قاعدة تدرّجها.', likelihood: null, likelihood_reason: 'Nothing was measured.', likelihood_reason_ar: 'لم يُقَس شيء.', jurisdiction_id: EMIRATES, topic: 'licensing', side: null, potential_penalty: unavailable('no_legal_coverage'), penalties: [] },
    ],
    tax: { liability: supposed('85560.00'), trace: [] },
    employment: [{
        jurisdiction_id: EMIRATES, currency: 'AED', headcount: 6, salaries: supposed('744000.00'), employer_contributions: supposed('85560.00'), employer_cost: supposed('829560.00'),
        contributions: [{ rule_version_id: 5, rule_key: 'payroll.employer', title: 'Employer contribution', title_ar: 'اشتراك صاحب العمل', borne_by: 'employer', rate_percent: '11.500', amount_per_person: null, per: null, amount: supposed('85560.00') }],
    }],
    destinations: [], legs: [], costs: { items: [], total: null, as_of: null, currency: 'AED' },
    outflows: [outflow('employer_contributions', 'Employer contributions', 'اشتراكات صاحب العمل', supposed('85560.00'))],
    researched: [],
    assumptions: [
        { input: 'salary_bands', label: 'People and salaries', label_ar: 'الأشخاص والرواتب', kind: 'bands', value: [{ headcount: 4, annual_salary: '96000' }, { headcount: 2, annual_salary: '180000' }], says: null, says_ar: null },
        { input: 'currency', label: 'Currency', label_ar: 'العملة', kind: 'currency', value: 'AED', says: null, says_ar: null },
    ],
    answered: [], taken_as: [], assumed_answers: [], open_questions: [question('is_a_branch', 'Opened as a branch', 'مفتوح كفرع')], answers_nobody_asked_for: [], contested_rules: [],
    optimization: { options: [], coverage: null, verification: null, verification_ar: null }, financial: null,
    sensitivity: [{ input: 'salary_bands', label: 'People and salaries', label_ar: 'الأشخاص والرواتب', points: [step('-10', '77004.00'), step('0', '85560.00'), step('10', '94116.00')], reason: null, reason_ar: null }],
    ...over,
});

const outcome = (over = {}, about = {}) => ({ data: answer(over), meta: { scenario: scenario({ scenario_type: over.scenario_type ?? 'hiring', ...about }), run: { id: 31, times: 1 } } });

const runs = { data: [
    { id: 31, first_ran_at: '2026-12-21T09:00:00Z', last_ran_at: '2026-12-21T09:00:00Z', times: 1, as_of: '2026-12-20', answer_digest: 'a', rule_versions: [{ id: 5, rule_key: 'payroll.employer', title: 'Employer contribution', title_ar: 'اشتراك صاحب العمل', version_label: '2026.01.5', status: 'approved', pack: 'AE.payroll', pack_version: '2026.01' }] },
    { id: 30, first_ran_at: '2026-12-01T09:00:00Z', last_ran_at: '2026-12-02T09:00:00Z', times: 3, as_of: '2026-12-01', answer_digest: 'b', rule_versions: [] },
], meta: { note: 'Only you see when you worked it out.', note_ar: 'لا يرى متى حسبته سواك.' } };

const choices = { data: { activities: [], countries: [{ value: 'LB', label: 'Lebanon', label_ar: 'لبنان' }], places: Object.values(places), currencies: ['KWD', 'AED'] } };
const levers = { data: [
    { lever: 'sales_volume', modelled: true, en: 'Sales volume', ar: 'حجم المبيعات' }, { lever: 'selling_price', modelled: true, en: 'Selling price', ar: 'سعر البيع' },
], meta: { limit_percent: 500, requires_volume: ['selling_price'], requires_volume_because: 'A price needs a stated volume beside it.', requires_volume_because_ar: 'يحتاج السعر إلى حجم مذكور معه.' } };

const answers = (over = {}) => ({
    '/legal/entities': companies,
    '/legal/simulation-types': catalogue,
    '/legal/simulations': { data: [scenario()], meta: {} },
    '/legal/simulations/7/outcome': outcome(),
    '/legal/simulations/7/runs': runs,
    '/legal/expansion-choices': choices,
    '/legal/simulation-vocabulary': { data: { entity_form: [], activity_codes: [], classification_code: [] }, meta: {} },
    '/analytics/what-if/levers': levers,
    ...over,
});

/** Opens a page with these answers, uses it, and gives back what it says at the end. */
async function read(path, given, options = {}, look = () => {}) {
    const page = await openPage(path, { ...options, answers: given });
    try {
        await look(page);

        return page.text();
    } finally {
        page.close();
    }
}

const sent = (page) => page.asked.filter(({ method }) => method !== 'GET').at(-1);
const PAGE = '/legal/simulator/7';

/* ── The list ─────────────────────────────────────────────────────────────────────────── */

test('the list says what each scenario is about, where, and whether it became the plan', async () => {
    const text = await read('/legal/simulator', answers({ '/legal/simulations': { data: [
        scenario(),
        scenario({ id: 8, name: 'Dividend of the year', scenario_type: 'dividends', scenario_type_label: 'Paying a dividend', legal_entity_id: 1, legal_entity: 'First Trading Company W.L.L.', is_about_a_prospect: false, places: [places[KUWAIT]], adoption: { state: 'adopted', approval_id: 4, decided_by: 'Owner', decided_at: '2026-12-01T09:00:00Z' }, last_run_at: null }),
        scenario({ id: 10, name: 'A strong year', scenario_type: 'sales_growth', scenario_type_label: 'Selling more', is_about_a_prospect: false, places: [places[KUWAIT]] }),
        scenario({ id: 9, name: 'Moving the order desk', scenario_type: 'relocation', scenario_type_label: 'Moving sales between companies', is_about_a_prospect: false, places: Object.values(places), runnable: false, is_mine: false, author: 'Mariam' }),
    ], meta: {} } }));

    assert.match(text, /Six people in Dubai ?Hiring people\n?A company not yet formed ?United Arab Emirates\n?Draft\n?Dec 21, 2026/);
    assert.match(text, /Dividend of the year ?Paying a dividend\n?First Trading Company W\.L\.L\. ?Kuwait\n?Adopted as the plan\n?Not yet/);
    assert.match(text, /A strong year ?Selling more\n?The companies in view ?Kuwait/);
    assert.match(text, /Moving the order desk ?Moving sales between companies\n?Kuwait, United Arab Emirates ?Written by Mariam\n?Cannot be worked out\n?Dec 21, 2026/);
});

test('two ticked scenarios are opened side by side, and one alone is not', async () => {
    await read('/legal/simulator', answers({
        '/legal/simulations': { data: [scenario(), scenario({ id: 8, name: 'In Kuwait instead' })], meta: {} },
        '/legal/simulations/comparison': { data: { scenarios: [scenario(), scenario({ id: 8, name: 'In Kuwait instead' })], rows: [], groups: {}, note: 'Not a ranking.', note_ar: 'ليست ترتيباً.' } },
    }), {}, async (page) => {
        await page.fill('Compare Six people in Dubai', true);
        assert.match(page.text(), /Tick two or more to compare them/);
        await page.fill('Compare In Kuwait instead', true);
        assert.match(page.text(), /2 chosen/);
        await page.click('Compare');
        assert.equal(page.where().fullPath, '/legal/simulator/compare/7,8?back=/legal/simulator');
        assert.deepEqual(page.asked.find(({ path }) => path === '/legal/simulations/comparison').query.getAll('ids[]'), ['7', '8']);
    });
});

test('with nothing written yet the page says what one is for', async () => {
    const text = await read('/legal/simulator', answers({ '/legal/simulations': { data: [], meta: {} } }));

    assert.match(text, /No scenarios yet/);
    assert.match(text, /hiring in another country or opening a branch/);

    // Whoever may not write one is not told to.
    const reader = await read('/legal/simulator', answers({ '/legal/simulations': { data: [], meta: {} } }), { permissions: ['legal.view'] });
    assert.match(reader, /Nobody has shared one with you yet\./);
    assert.doesNotMatch(reader, /opening a branch/);
});

test('who may not write one is offered nothing to write, and is still shown the answer', async () => {
    const list = await read('/legal/simulator', answers(), { permissions: ['legal.view'] });
    const page = await read(PAGE, answers(), { permissions: ['legal.view'] });

    assert.doesNotMatch(list, /New scenario|For prices, discounts and costs alone/);
    assert.match(page, /829,560\.00/);
    assert.doesNotMatch(page, /Change the question|Copy|Answer them|Ask for approval|Delete this scenario/);
});

/* ── Writing one ──────────────────────────────────────────────────────────────────────── */

const starting = async (page, name) => {
    await page.click('New scenario');
    await page.click(`${name}About ${name}.`);
};

test('hiring sends the people and their pay as they were typed, under a name nobody has used', async () => {
    await read('/legal/simulator', answers({ 'POST /legal/simulations': { data: scenario() } }), {}, async (page) => {
        await starting(page, 'Hiring people');
        await page.fill('Name of the scenario', 'Six people in Dubai');
        await page.fill('People', '4');
        await page.fill('Pay of each in a year', '96000');
        await page.fill('Currency', 'AED');
        await page.fill('United Arab Emirates', true);
        await page.click('Save and work it out');

        const { path, body } = sent(page);
        assert.equal(path, '/legal/simulations');
        assert.deepEqual(body, {
            name: 'Six people in Dubai', description: null, shared: false, is_new: true, scenario_type: 'hiring', legal_entity_id: null,
            legal_definition: { as_of: today(), jurisdiction_ids: [EMIRATES], salary_bands: [{ headcount: 4, annual_salary: '96000' }], currency: 'AED', answers: {} },
        });
        assert.equal(page.where().fullPath, `${PAGE}?back=/legal/simulator`);
    });
});

test('a destination carries its own sales, and one named twice is refused before anything is sent', async () => {
    await read('/legal/simulator', answers({ 'POST /legal/simulations': { data: scenario() } }), {}, async (page) => {
        await starting(page, 'A new market');
        await page.fill('Name of the scenario', 'Selling into the Emirates');
        await page.fill('Destination', String(EMIRATES));
        await page.fill('Sales there', '420000');
        await page.click('Add a destination');
        await page.fill('Destination', String(EMIRATES), 1);
        await page.click('Save and work it out');
        assert.equal(sent(page), undefined);
        assert.match(page.text(), /One destination is named twice/);

        await page.fill('Destination', String(KUWAIT), 1);
        await page.click('Save and work it out');
        const { legal_definition: asked } = sent(page).body;
        assert.deepEqual(asked.jurisdiction_ids, [EMIRATES, KUWAIT]);
        assert.deepEqual(asked.sales_by_jurisdiction, { [EMIRATES]: '420000' });
        assert.equal(asked.currency, 'KWD');
        assert.equal('product_kind' in asked, false);
    });
});

test('lower sales are sent as a negative change of what the books show for the time chosen', async () => {
    await read('/legal/simulator', answers({ 'POST /legal/simulations': { data: scenario() } }), {}, async (page) => {
        await starting(page, 'Selling more');
        await page.settle();
        await page.fill('Name of the scenario', 'A weak quarter');
        await page.fill('What', 'sales_volume');
        await page.fill('Up or down', 'down');
        await page.fill('By', '12.5');
        await page.fill('Kuwait', true);
        await page.click('Save and work it out');

        // It starts from the company in view, whose own books are what changes.
        const { body } = sent(page);
        assert.deepEqual(body.assumptions, [{ lever: 'sales_volume', change_percent: '-12.5' }]);
        assert.equal(body.range, 'last_quarter');
        assert.equal(body.legal_entity_id, 1);
    });
});

test('a change of legal form is offered the forms the rules of the place name', async () => {
    const named = (code) => ({ code, label: code, label_ar: code, jurisdiction_ids: [KUWAIT], named_by: 1 });
    const words = { data: { entity_form: [named('WLL'), named('HOLDING')], activity_codes: [named('4649')], classification_code: [] }, meta: {} };

    await read('/legal/simulator', answers({ '/legal/simulation-vocabulary': words }), {}, async (page) => {
        await starting(page, 'Changing the legal form');
        await page.fill('Kuwait', true);
        await page.settle();

        const offered = page.all('datalist').map((list) => list.all('option').map(({ props }) => props.value));
        assert.deepEqual(offered, [['WLL', 'HOLDING'], ['WLL', 'HOLDING']]);
    });
});

test('a move is read under the rules of the two companies it is between', async () => {
    await read('/legal/simulator', answers({ 'POST /legal/simulations': { data: scenario() } }), {}, async (page) => {
        await starting(page, 'Moving sales between companies');
        await page.fill('Name of the scenario', 'Moving the order desk');
        await page.fill('Moves from', '1');
        await page.fill('Moves to', '2');
        await page.fill('Share of sales that moves', '30');
        await page.click('Save and work it out');

        assert.deepEqual(sent(page).body.legal_definition.jurisdiction_ids, [KUWAIT, EMIRATES]);
        assert.doesNotMatch(page.text(), /Only places with reviewed rules/);
    });
});

test('what starts from the books is closed, with the reason, to a role without those figures', async () => {
    await read('/legal/simulator', answers(), { permissions: ['legal.view', 'legal.manage_entities'] }, async (page) => {
        await page.click('New scenario');
        assert.match(page.text(), /Selling more ?Starts from the company’s own figures, which your role does not include/);
        assert.match(page.text(), /Hiring people ?About Hiring people/);
        await assert.rejects(page.click('Selling more'));
    });
});

test('a refusal is said beside the button in the words of whoever refused', async () => {
    const refused = new Response(JSON.stringify({
        error: 'refused', message: 'Refused.', message_ar: 'مرفوض.', is_certified_lawful: false,
        refusals: [{ en: 'This plan hides who owns the company, and only lawful alternatives are worked out here.', ar: 'تُخفي هذه الخطة مالك الشركة، ولا تُحسب هنا إلا البدائل المشروعة.' }],
    }), { status: 422, headers: { 'content-type': 'application/json' } });

    const text = await read('/legal/simulator', answers({ 'POST /legal/simulations': refused }), {}, async (page) => {
        await starting(page, 'Hiring people');
        await page.fill('Name of the scenario', 'Paid in cash');
        await page.fill('People', '4');
        await page.fill('Pay of each in a year', '96000');
        await page.fill('Currency', 'AED');
        await page.fill('United Arab Emirates', true);
        await page.click('Save and work it out');
        assert.equal(page.where().fullPath, '/legal/simulator');
    });

    assert.match(text, /only lawful alternatives are worked out here/);
});

/* ── What one says ────────────────────────────────────────────────────────────────────── */

test('the page leads with one supposed figure, says once that it is supposed, and gives what was supposed', async () => {
    const text = await read(PAGE, answers());

    assert.match(text, /Cost to the employer in a year\n?829,560\.00 ?AED/);
    assert.match(text, /Simulated\n?Worked out from what was supposed\. Nothing here is filed, owed or recorded\./);
    assert.doesNotMatch(text, /Estimate/);
    assert.match(text, /About\n?A company not yet formed\n?Places\n?United Arab Emirates\n?People and salaries\n?4 people at 96,000 AED a year each, 2 people at 180,000 AED a year each\n?Rules read on\n?Dec 20, 2026/);
    assert.match(text, /Salaries\n?744,000\.00 ?AED\n?Paid on top\n?85,560\.00 ?AED/);
    assert.match(text, /Employer contribution\n?The employer\n?11\.5% of pay\n?85,560\.00 ?AED/);
});

test('duties that would apply come first, then those that wait for an answer, and what no rule answers is not one of them', async () => {
    const text = await read(PAGE, answers());

    assert.match(text, /Would apply\n?Returns and filings\n?Renew the licence ?EXAMPLE-RENEWAL, every year\n?Employer duties\n?Register as an employer\n?Not settled\n?A branch is a taxable presence ?Turns on: Opened as a branch ?Taxable presence/);
    assert.match(text, /2 rules on file would not apply\n?Rules for a hundred people\n?Register the branch/);
    assert.match(text, /What no approved rule answers\n?No approved rule here covers end-of-service pay\./);
    assert.match(text, /Opened as a branch\n?Asked by: A branch is a taxable presence/);
});

test('a branch beside a company shows what differs, and lists each duty once', async () => {
    const sides = [{ key: 'branch', en: 'Branch', ar: 'فرع' }, { key: 'subsidiary', en: 'Separate company', ar: 'شركة مستقلة' }];
    const line = (id, title, titleAr, first, second, effect, over = {}) => ({ jurisdiction_id: EMIRATES, rule_key: `example.${id}`, rule_version_id: id, title, title_ar: titleAr, kind: 'applicability', topic: 'formation', category: 'registration', answers: { branch: first, subsidiary: second }, effect, ...over });
    const text = await read(PAGE, answers({ '/legal/simulations/7/outcome': outcome({
        scenario_type: 'new_branch',
        headline: { label: 'What would be asked for', label_ar: 'ما الذي يُطلب', figure: null, statement: '1 duty depends on the choice', statement_ar: 'واجب واحد يتوقف على الاختيار', also: [], beside: [] },
        comparisons: [{ reads_as: 'choice', sides, effects: [], apply_to_neither: [], rows: [
            line(1, 'Renew the licence', 'جدّد الرخصة', 'yes', 'yes', 'both'), line(2, 'Register the branch', 'سجّل الفرع', 'yes', 'no', 'only_first'),
            line(5, 'Tax on profit', 'ضريبة الربح', 'yes', 'yes', 'both', { kind: 'rate', rate_percent: '9.00' }),
        ] }],
        legal_impact: [duty(1, 'Renew the licence', 'جدّد الرخصة', { kind: 'filing_requirement', category: 'filing', form: 'EXAMPLE-RENEWAL', frequency: 'year' }), duty(2, 'Register the branch', 'سجّل الفرع')],
        tax: { liability: unavailable('not_yet_measured'), trace: [], rates: [{ jurisdiction_id: EMIRATES, rule_version_id: 5, rule_key: 'example.5', title: 'Tax on profit', title_ar: 'ضريبة الربح', rate_percent: '9.00', applies: 'yes', charged_on: 'profit' }] },
        employment: [], outflows: [], sensitivity: [], open_questions: [], assumptions: [],
    }) }));

    assert.match(text, /1 duty depends on the choice/);
    assert.match(text, /Branch\n?Separate company\n?Register the branch\n?Owed\n?Not owed\n?1 duty would apply either way\n?Renew the licence: EXAMPLE-RENEWAL, every year/);
    assert.doesNotMatch(text, /What the rules would ask for/);
    assert.match(text, /Tax on profit\n?9%\n?The profit/);
});

test('a registration limit stands beside the sales supposed, with the room left, and without a guess where none were', async () => {
    const limit = (id, title, over) => duty(id, title, 'حدّ', { kind: 'registration_threshold', category: 'registration', limit: '150000', limit_currency: 'AED', supposed: null, measured: undefined, crossed: null, covers: 'yes', headroom: null, applies: 'no', ...over });
    const text = await read(PAGE, answers({ '/legal/simulations/7/outcome': outcome({ legal_impact: [
        limit(11, 'Tax registration', { supposed: supposed('140000.00'), crossed: false, covers: 'no', headroom: supposed('10000.00') }),
        limit(12, 'Second limit', { applies: 'unknown' }),
        limit(13, 'A limit for others', { covers: 'no' }),
    ] }) }));

    assert.match(text, /Tax registration\n?150,000 ?AED\n?140,000\.00 ?AED\n?10,000\.00 ?AED\n?Not passed/);
    assert.match(text, /Second limit\n?150,000 ?AED\n?Not supposed\n?Not known/);
    assert.match(text, /2 rules on file would not apply\n?A limit for others/);
});

test('a payment has the day the scenario gives it, and one without a day says why once', async () => {
    const cost = (dimension, en, ar, amount, on) => outflow(`cost:${dimension}`, en, ar, amount, { on, why_undated: on ? null : 'It is paid every year.', why_undated_ar: on ? null : 'يُدفع كل سنة.' });
    const text = await read(PAGE, answers({ '/legal/simulations/7/outcome': outcome({
        outflows: [
            cost('formation_cost', 'Formation cost', 'تكلفة التأسيس', supposed('14000.00'), '2027-03-12'),
            cost('operating_and_renewal_costs', 'Renewal', 'التجديد', supposed('9000.00'), null),
            cost('dissolution', 'Closing down', 'التصفية', unavailable('not_yet_measured'), null),
            outflow('employer_contributions', 'Employer contributions', 'اشتراكات صاحب العمل', supposed('85560.00')),
        ],
        costs: { total: null, as_of: '2026-08-24', currency: 'AED', items: [{ dimension: 'formation_cost', jurisdiction_id: EMIRATES, components: [{ label: 'Licence', label_ar: 'رخصة', native_figure: money('14000.00', { currency: 'AED', decimals: 2 }) }], as_of: '2026-08-24', source_locator: 'Example schedule, page 4', needs_expert_verification: true }] },
    }) }));

    assert.match(text, /Formation cost ?14,000\.00 ?AED ?Mar 12, 2027 ?Licence: 14,000\.00 AED ?Read on Aug 24, 2026 in Example schedule, page 4 ?Not checked/);
    assert.match(text, /Renewal ?9,000\.00 ?AED ?No date/);
    assert.match(text, /Renewal: It is paid every year\.\n?Employer contributions: It is paid through the year\.\n?Nobody has looked up what these cost: Closing down\./);
    assert.match(text, /See these payments on the cash flow/);
});

test('a missed duty is graded in words, with no likelihood and no penalty that no rule states', async () => {
    const none = await read(PAGE, answers());
    assert.match(none, /Missing a duty about licensing\n?Medium\n?No rule grades it\.\n?No approved rule on file states a penalty for any of these\./);
    assert.match(none, /No likelihood is given, because nothing here was measured/);

    const priced = await read(PAGE, answers({ '/legal/simulations/7/outcome': outcome({ risks: [{ ...answer().risks[0], potential_penalty: { state: 'range', low: '100.00', high: '1200.00', value: null, currency: 'AED', decimals: 2, basis: null, basis_ar: null } }] }) }));
    assert.match(priced, /Penalty\n?Missing a duty about licensing\n?Medium\n?100\.00 AED [^\n]*1,200\.00 AED/);
    assert.doesNotMatch(priced, /No approved rule on file states a penalty/);
});

test('what a different figure would do names the charge of this kind, and says in a sentence what never moves', async () => {
    const text = await read(PAGE, answers({ '/legal/simulations/7/outcome': outcome({ sensitivity: [
        answer().sensitivity[0],
        { input: 'headcount', label: 'Employees', label_ar: 'عدد الموظفين', reason: null, reason_ar: null, points: [2, 3, 4].map((value) => step(null, '0', { value, change: value - 3, is_the_assumption: value === 3 })) },
        { input: 'moved_share_percent', label: 'Share', label_ar: 'الحصة', reason: null, reason_ar: null, points: [step('-10', '1.00'), step('0', '1.00')] },
        { input: 'recipient_country', label: 'Country', label_ar: 'الدولة', points: [], reason: FIXED[0], reason_ar: FIXED[1] },
        { input: 'product_kind', label: 'What is sold', label_ar: 'ما الذي يُباع', points: [], reason: FIXED[0], reason_ar: FIXED[1] },
    ] }) }));

    assert.match(text, /People and salaries\n?If it were\n?Paid on top by the employer\n?10% lower\n?77,004\.00 ?AED\n?As supposed\n?85,560\.00 ?AED\n?10% higher\n?94,116\.00 ?AED/);
    assert.doesNotMatch(text, /Limits passed/);
    assert.match(text, /Employees: anywhere from 2 to 4, nothing on this page changes\./);
    assert.match(text, /Share: up to 10% either way, nothing on this page changes\./);
    assert.match(text, /Country, What is sold: This is one thing or another/);
});

test('a figure beside the answer that is missing for a reason of its own says it, and one missing for the same reason is not said again', async () => {
    const because = (what) => unavailable('data_not_available', `Nobody kept ${what}.`, `لم يُحفظ ${what}.`);
    const beside = (label, figure) => ({ label, label_ar: label, figure });
    const text = await read(PAGE, answers({ '/legal/simulations/7/outcome': outcome({
        headline: { ...answer().headline, figure: because('the cost'), beside: [beside('Salaries', because('the salaries')), beside('Paid on top', because('the cost'))] }, outflows: [], employment: [],
    }) }));

    for (const what of ['the cost', 'the salaries']) assert.equal(text.split(`Nobody kept ${what}.`).length, 2, `${what}: ${text}`);
});

test('a reader without the amounts is told once why, and never that they would stay the same', async () => {
    const why = 'This amount needs permission to view legal and tax exposure.';
    const hidden = unavailable('not_permitted', why, 'يتطلب هذا المبلغ صلاحية الاطلاع على التعرّض القانوني والضريبي.');
    const { risks, employment, sensitivity } = answer();
    const shared = outcome({
        headline: { ...answer().headline, figure: hidden, beside: [] },
        tax: { liability: hidden, trace: [] },
        employment: employment.map((one) => ({ ...one, contributions: one.contributions.map((part) => ({ ...part, amount: hidden })) })),
        risks: risks.map((risk) => ({ ...risk, potential_penalty: hidden })),
        outflows: [],
        sensitivity: sensitivity.map((one) => ({ ...one, points: one.points.map((point) => ({ ...point, liability: hidden })) })),
    }, { is_mine: false, may_edit: false });
    const text = await read(PAGE, answers({ '/legal/simulations/7/outcome': shared }), { permissions: ['legal.view'] });

    assert.equal(text.split(why).length - 1, 1);
    assert.match(text, /Penalties are withheld\./);
    assert.match(text, /is withheld, as the amounts are: People and salaries\./);
    assert.doesNotMatch(text, /nothing on this page changes/);
});

test('a sales scenario says what would change and over which days, to whoever may read the question', async () => {
    const changed = outcome({
        scenario_type: 'sales_growth', employment: [], risks: [], sensitivity: [], outflows: [],
        financial: { revenue: unavailable('not_permitted', 'The figures need permission to view simulations.') },
        headline: { label: 'Change in profit', label_ar: 'التغيّر في الربح', figure: unavailable('not_permitted', 'The figures need permission to view simulations.'), statement: null, statement_ar: null, also: [], beside: [] },
        assumptions: [
            { input: 'sales_volume', label: 'Sales volume', label_ar: 'حجم المبيعات', kind: 'change', value: '-12.5', says: null, says_ar: null },
            { input: 'period', label: 'From the figures of', label_ar: 'من أرقام المدة', kind: 'period', value: { from: '2026-07-01', to: '2026-09-30' }, says: null, says_ar: null },
        ],
    }, { is_about_a_prospect: false, legal_entity_id: 1, legal_entity: 'First Trading Company W.L.L.' });
    const text = await read(PAGE, answers({ '/legal/simulations/7/outcome': changed }), { permissions: ['legal.view'] });

    assert.match(text, /What would change\n?Sales volume down 12\.5%/);
    assert.match(text, /From the figures of\n?Jul 1 – Sep 30, 2026/);
    assert.equal(text.split('need permission to view simulations').length - 1, 1);
});

test('a relief stands among the rates as what it leaves, and a charge in money keeps its currency', async () => {
    const rate = (id, title, over) => ({ ...duty(id, title, title, { kind: 'rate', category: 'tax' }), rate_percent: null, charged_on: null, amount: null, amount_currency: null, per: null, relief: null, tax_type: 'corporate_income', ...over });
    const formed = outcome({
        scenario_type: 'new_branch', employment: [], risks: [], sensitivity: [], outflows: [],
        tax: { liability: unavailable('data_not_available'), trace: [], rates: [
            rate(21, 'Tax on profit', { rate_percent: '9.00', charged_on: 'employer_salary' }),
            rate(22, 'Relief for a small company', { relief: 'full' }),
            rate(23, 'Yearly minimum', { amount: '1200', amount_currency: 'AED', per: 'year' }),
            rate(24, 'Goods sent abroad', { relief: 'full', relief_label: 'Taxed at nought', relief_label_ar: 'خاضع بنسبة صفر' }),
        ] },
    });
    const text = await read(PAGE, answers({ '/legal/simulations/7/outcome': formed }));

    assert.match(text, /Tax on profit\n?9%/);
    assert.match(text, /Relief for a small company\n?Exempt\n?Yearly minimum\n?1,200 AED for each year/);
    assert.match(text, /Goods sent abroad\n?Taxed at nought/);
});

test('what a treaty would allow is offered with its article, its amount and what must be shown, beside a tax it does not lower', async () => {
    const offered = (id, rate, amount, over = {}) => ({
        jurisdiction_id: EMIRATES, rule_id: null, rule_version_id: null, rule_key: null, title: 'Example treaty', title_ar: 'اتفاقية المثال', is_full: false, reduced_rate_percent: rate,
        treaty: { treaty_version_id: 3, treaty_rate_id: id, version: 'Example 2020', article: '10' }, would_withhold: supposed(amount), is_a_qualification_finding: false,
        conditions: [{ input: null, label: 'residence for tax in Lebanon', label_ar: 'الإقامة الضريبية في لبنان', is_established: null }], ...over,
    });
    const paid = (options) => outcome({
        scenario_type: 'dividends', employment: [], risks: [], sensitivity: [], outflows: [],
        optimization: { options, coverage: null, verification: 'Ask an expert before relying on any of these.', verification_ar: 'اسأل خبيراً قبل الاعتماد على أيٍّ منها.' },
    });
    const amounts = paid([offered(1, '0.0000', '0.00'), offered(2, '7.5000', '3750.00', { conditions: [] })]);
    const text = await read(PAGE, answers({ '/legal/simulations/7/outcome': amounts }));

    assert.match(text, /What might reduce it\n?Ask an expert before relying on any of these\./);
    assert.match(text, /Brings the rate to 0%, under article 10\.\n?Would have to be shown: residence for tax in Lebanon\./);
    assert.match(text, /Brings the rate to 7\.5%, under article 10\.\n?3,750\.00 AED would then be withheld\./);

    // Whoever may not see the amounts is told of the treaty all the same.
    const hidden = paid([offered(1, '5.0000', '0.00', { would_withhold: unavailable('not_permitted') })]);
    const withheld = await read(PAGE, answers({ '/legal/simulations/7/outcome': hidden }), { permissions: ['legal.view'] });
    assert.match(withheld, /Brings the rate to 5%, under article 10\.\n?Would have to be shown/);
    assert.doesNotMatch(withheld, /would then be withheld/);

    const arabic = await read(PAGE, answers({ '/legal/simulations/7/outcome': amounts }), { locale: 'ar' });
    assert.match(arabic, /يجعل النسبة 7\.5% بموجب المادة 10\.\n?فيُستقطع عندها 3,750\.00 AED\./);
});

test('a duty names the activity that brings it and whose text it is from, once where it is the same for all', async () => {
    const [office, tax] = [{ authority_id: 1, name: 'Example Licensing Office', name_ar: 'مكتب الترخيص (مثال)' }, { authority_id: 2, name: 'Example Tax Office', name_ar: 'مكتب الضرائب (مثال)' }];
    const asked = (...issuers) => outcome({
        legal_impact: [
            duty(1, 'Hold a cosmetics licence', 'رخصة مستحضرات', { because_of: 'Cosmetics', because_of_ar: 'مستحضرات التجميل', issued_by: issuers[0] }),
            duty(2, 'Renew the licence', 'جدّد الرخصة', { issued_by: issuers[1] }),
        ],
        assumptions: [{ input: 'activity_codes', label: 'Activities', label_ar: 'الأنشطة', kind: 'codes', value: ['cosmetics', '01.11'], says: 'Cosmetics, 01.11', says_ar: 'مستحضرات التجميل، 01.11' }],
    });
    const page = (answer, locale = 'en') => read(PAGE, answers({ '/legal/simulations/7/outcome': answer }), { locale });

    const same = await page(asked([office], [office]));
    assert.match(same, /Hold a cosmetics licence ?Brought by: Cosmetics\n/);
    assert.equal(same.split('Example Licensing Office').length - 1, 1);
    assert.match(same, /All of them come from texts issued by Example Licensing Office\./);
    assert.match(same, /Activities\n?Cosmetics, 01\.11/);

    const apart = await page(asked([office], [tax]));
    assert.match(apart, /Brought by: Cosmetics ?From a text issued by Example Licensing Office\n/);
    assert.match(apart, /Renew the licence ?From a text issued by Example Tax Office\n/);
    assert.doesNotMatch(apart, /All of them/);

    // A text whose authority nobody recorded is not put down to the one beside it.
    const silent = await page(asked([office], []), 'ar');
    assert.match(silent, /يترتب على مزاولة: مستحضرات التجميل ?من نص صادر عن مكتب الترخيص \(مثال\)/);
    assert.doesNotMatch(silent, /تستند كلها/);
});

test('an answer no rule asked about is said to change nothing', async () => {
    const text = await read(PAGE, answers({ '/legal/simulations/7/outcome': outcome({ answers_nobody_asked_for: [{ input: 'has_a_seal', label: 'Has a seal', label_ar: 'له ختم' }] }) }));

    assert.match(text, /You also answered Has a seal\. No rule read here asks about it, so it changes nothing\./);
});

/* ── What it does to profit ───────────────────────────────────────────────────────────── */

const kwd = (value) => supposed(value, { currency: 'KWD', decimals: 3 });
const profitLine = (key, label, labelAr, before, after, change) => ({ key, label, label_ar: labelAr, before, after, change });
const madeOf = (key, label, labelAr, amount, paid, over = {}) => ({ key, label, label_ar: labelAr, amount, paid, adds: false, stated_by: 'author', ...over });
const part = (lines, over = {}) => ({
    whose: 'company', legal_entity_id: 1, name: 'First Trading Company W.L.L.', name_ar: 'شركة الأولى للتجارة ذ.م.م', jurisdiction_id: KUWAIT, companies: null, currency: 'KWD', why: null,
    lines: [
        profitLine('sales', 'Sales', 'المبيعات', ...lines.sales), profitLine('profit', 'Profit before tax', 'الربح قبل الضريبة', ...lines.profit),
        profitLine('tax', 'Tax on the profit', 'الضريبة على الربح', ...lines.tax), profitLine('left', 'Left after tax', 'ما يبقى بعد الضريبة', ...lines.left),
    ],
    made_of: [], later: null, taxed_in: KUWAIT, rates: [], rules: [], notes: [], ...over,
});
const added = (effect, over = {}) => outcome({ scenario_type: 'new_activity', employment: [], risks: [], sensitivity: [], outflows: [], tax: { liability: kwd('925.000'), trace: [] }, effect: { why: null, period: null, unknown: [], notes: [], ...effect }, ...over });

test('what an activity does to profit is shown with who stated each cost, the tax by its rule, and the years after the first', async () => {
    const effect = {
        period: { from: '2025-12-20', to: '2026-12-19' },
        parts: [part({
            sales: [kwd('100000.000'), kwd('120000.000'), kwd('20000.000')], profit: [kwd('15000.000'), kwd('24700.000'), kwd('9700.000')],
            tax: [kwd('462.500'), kwd('1359.750'), kwd('897.250')], left: [kwd('14537.500'), kwd('23340.250'), kwd('8802.750')],
        }, {
            made_of: [madeOf('added_sales', 'Sales', 'المبيعات', kwd('20000.000'), 'yearly', { adds: true }), madeOf('running_costs', 'Running it', 'تشغيله', kwd('10000.000'), 'yearly'), madeOf('licence_fee', 'Cost of the licence', 'تكلفة الرخصة', kwd('300.000'), 'one_off')],
            rules: [
                { jurisdiction_id: KUWAIT, rule_version_id: 41, label: 'Nothing on the first part', label_ar: 'لا شيء على الجزء الأول', base: '10000.000000', base_currency: 'KWD', band_from: '0', band_to: '10000', rate_percent: '0', amount: '0.000000' },
                { jurisdiction_id: KUWAIT, rule_version_id: 42, label: 'Tax on profit', label_ar: 'الضريبة على الأرباح', base: '14700.000000', base_currency: 'KWD', band_from: '10000', band_to: null, rate_percent: '9.250', amount: '1359.750000' },
            ],
            later: { profit: kwd('10000.000'), left: kwd('9075.000') },
        })],
    };
    const text = await read(PAGE, answers({ '/legal/simulations/7/outcome': added(effect) }));

    assert.match(text, /What it does to First Trading Company W\.L\.L\.\n?Line\n?Today\n?In this scenario\n?Change/);
    assert.match(text, /Running it ?Every year, as supposed here\n?\+10,000\.000 ?KWD\n?Cost of the licence ?Once, as supposed here\n?\+300\.000 ?KWD/);
    assert.match(text, /0% of 10,000\.000 KWD: Nothing on the first part ?9\.25% of 14,700\.000 KWD: Tax on profit\n?462\.500 ?KWD\n?1,359\.750 ?KWD\n?\+897\.250 ?KWD/);
    assert.match(text, /Left after tax\n?14,537\.500 ?KWD\n?23,340\.250 ?KWD\n?\+8,802\.750 ?KWD/);
    assert.match(text, /In each year after the first, the change is 10,000\.000 KWD in profit before tax and 9,075\.000 KWD in what is left\./);
    assert.match(text, /The figures for today are those in the books for Dec 20, 2025 – Dec 19, 2026\./);
});

test('what nobody stated is listed beside the way back to the question, and no table of missing figures is drawn', async () => {
    const licence = ['What the licence costs is not stated.', 'تكلفة الرخصة غير مذكورة.'];
    const missing = unavailable('data_not_available', ...licence);
    const effect = {
        parts: [part({ sales: [null, null, missing], profit: [null, null, missing], tax: [null, null, missing], left: [null, null, missing] })],
        unknown: [{ key: 'licence_fee', en: licence[0], ar: licence[1], field: 'licence_fee' }],
    };
    const asked = answers({ '/legal/simulations/7/outcome': added(effect, { tax: { liability: missing, trace: [] } }) });
    const text = await read(PAGE, asked, {}, async (page) => {
        assert.match(page.text(), /Change the question\n?Copy\n?What is not known yet\n?What the licence costs is not stated\./);
        assert.doesNotMatch(page.text(), /What it does to First Trading/);
    });
    assert.equal(text.split(licence[0]).length - 1, 1);

    // Whoever may not change the question is told what is missing and is offered no way to state it.
    const theirs = await read(PAGE, asked, { permissions: ['legal.view'] });
    assert.match(theirs, /What the licence costs is not stated\./);
    assert.doesNotMatch(theirs, /Change the question/);
});

/* ── Asking again ─────────────────────────────────────────────────────────────────────── */

test('a scenario whose rules changed says so in words, and is asked again as of today', async () => {
    const blocked = new Response(JSON.stringify({
        message: 'This scenario cannot be answered.', message_ar: 'لا يمكن الإجابة.', problems: [{ code: 'a_pinned_version_was_replaced', en: 'The rule on salaries was replaced on Dec 22, 2026.', ar: 'استُبدلت قاعدة الرواتب في 22 ديسمبر 2026.' }],
        data: { scenario: scenario({ runnable: false }) },
    }), { status: 422, headers: { 'content-type': 'application/json' } });
    let asked = 0;

    await read(PAGE, answers({ '/legal/simulations/7/outcome': () => ((asked += 1) === 1 ? blocked : outcome()), 'POST /legal/simulations': { data: scenario() } }), {}, async (page) => {
        assert.match(page.text(), /This scenario cannot be worked out as it stands\n?The rule on salaries was replaced on Dec 22, 2026\./);
        assert.doesNotMatch(page.text(), /829,560/);
        await page.click('Ask again under today’s rules');

        const { body } = sent(page);
        assert.equal(body.legal_definition.as_of, today());
        assert.deepEqual(body.legal_definition.salary_bands, [{ headcount: 4, annual_salary: '96000' }]);
        assert.equal('is_new' in body, false);
        assert.match(page.text(), /829,560\.00/);
    });
});

test('an answer to what a rule asks is kept with the question that was asked', async () => {
    await read(PAGE, answers({ 'POST /legal/simulations': { data: scenario() } }), {}, async (page) => {
        await page.click('Answer them');
        await page.fill('Opened as a branch', 'no');
        await page.click('Save and work it out again');

        const { legal_definition: asked } = sent(page).body;
        assert.deepEqual(asked.answers, { is_a_branch: false });
        assert.equal(asked.as_of, '2026-12-20');
    });
});

test('what was taken for an answer is said, and its author may give their own', async () => {
    const counted = { en: 'The turnover supposed is counted as taxable in full.', ar: 'يُحتسب الإيراد المفترَض خاضعاً للضريبة كله.' };
    const over = { taken_as: [counted], open_questions: [], assumed_answers: [question('sold', 'Taxable turnover', 'الإيراد الخاضع للضريبة', { type: 'decimal', unit: 'currency:AED', period: 'rolling_12_months' })] };

    await read(PAGE, answers({ '/legal/simulations/7/outcome': outcome(over), 'POST /legal/simulations': { data: scenario() } }), {}, async (page) => {
        assert.match(page.text(), /The turnover supposed is counted as taxable in full\./);
        assert.doesNotMatch(page.text(), /What the rules still ask/);
        await page.click('Give the figure yourself');
        await page.fill('Taxable turnover, in AED', '90000');
        await page.click('Save and work it out again');
        assert.deepEqual(sent(page).body.legal_definition.answers, { sold: '90000' });
    });
});

test('somebody else’s scenario is copied, never changed', async () => {
    const theirs = { is_mine: false, may_edit: false, author: 'Mariam', shared: true };

    await read(PAGE, answers({ '/legal/simulations/7/outcome': outcome({}, theirs), 'POST /legal/simulations': { data: scenario({ id: 12 }) }, '/legal/simulations/12/outcome': outcome({}, { id: 12 }), '/legal/simulations/12/runs': runs }), {}, async (page) => {
        assert.doesNotMatch(page.text(), /Change the question|Answer them|Making it the plan/);
        await page.click('Make my own copy');
        await page.click('Save and work it out');

        assert.equal(sent(page).body.is_new, true);
        assert.equal(sent(page).body.shared, false);
        assert.equal(page.where().fullPath, `/legal/simulator/12?back=${PAGE}`);
    });
});

/* ── When it was worked out ───────────────────────────────────────────────────────────── */

test('an earlier run shows what was said then and whether it still comes to the same', async () => {
    const paid = outflow('employer_contributions', 'Employer contributions', 'اشتراكات صاحب العمل', supposed('70000.00'), { on: '2027-03-12', why_undated: null, why_undated_ar: null });
    const then = { data: answer({ headline: { ...answer().headline, figure: supposed('700000.00') }, outflows: [paid] }), meta: { run: { id: 30, last_ran_at: '2026-12-02T09:00:00Z' }, places: [places[EMIRATES]], reproduced_exactly: false } };
    const text = await read(`${PAGE}?run=30`, answers({ '/legal/simulations/7/runs/30': then }));

    assert.match(text, /This is what it said on Dec 2, 2026/);
    assert.match(text, /it no longer comes to the same answer/);
    assert.match(text, /700,000\.00 ?AED/);
    // The cash flow would work out today's answer, so an earlier one does not offer it as its own.
    assert.match(text, /Employer contributions ?70,000\.00 ?AED ?Mar 12, 2027/);
    assert.doesNotMatch(text, /829,560|Ask for approval|Change the question|on the cash flow/);
    assert.match(text, /3 times, last on Dec 2, 2026[^\n]*under the rules of Dec 1, 2026 ?\n?Shown now/);

    // One kept before an answer said what happens to profit has nothing to be held against word for word.
    const older = await read(`${PAGE}?run=30`, answers({ '/legal/simulations/7/runs/30': { ...then, meta: { ...then.meta, reproduced_exactly: null } } }));
    assert.match(older, /so the two cannot be compared word for word/);
    assert.doesNotMatch(older, /no longer comes to the same answer|came to the same/);
});

/* ── The plan ─────────────────────────────────────────────────────────────────────────── */

test('a draft is put forward for approval, and an approved one adopted by the approval it was given', async () => {
    await read(PAGE, answers({ 'POST /legal/simulations/7/approval': { data: { approval_id: 4 } } }), {}, async (page) => {
        assert.match(page.text(), /This is a draft\. Nobody has been asked to agree to it\./);
        await page.click('Ask for approval');
        assert.equal(sent(page).path, '/legal/simulations/7/approval');
    });

    const approved = { adoption: { state: 'approved', approval_id: 4, decided_by: 'Mariam', decided_at: '2026-12-22T08:00:00Z' } };
    await read(PAGE, answers({ '/legal/simulations/7/outcome': outcome({}, approved), 'POST /legal/simulations/7/adoption': { data: scenario() } }), {}, async (page) => {
        assert.match(page.text(), /Agreed to by Mariam on Dec 22, 2026[^\n]*It is not the plan until it is adopted\./);
        await page.click('Adopt it as the plan');
        assert.deepEqual([sent(page).path, sent(page).body], ['/legal/simulations/7/adoption', { approval_id: 4 }]);
    });
});

test('where the words an answer is read by do not come, what was planned with it and when it was asked still stand', async () => {
    const broken = { '/legal/simulation-types': () => new Response('{}', { status: 500 }) };
    const given = { ...broken, 'POST /legal/simulations/7/approval': { data: { approval_id: 4 } }, '/legal/simulations/7/outcome': outcome({}, { last_run_at: '2026-12-21T08:00:00Z' }) };

    await read(PAGE, answers(given), {}, async (page) => {
        assert.match(page.text(), /Try again/);
        assert.match(page.text(), /This is a draft\. Nobody has been asked to agree to it\./);
        assert.match(page.text(), /When it was worked out/);
        await page.click('Ask for approval');
        assert.equal(sent(page).path, '/legal/simulations/7/approval');
    });
    assert.doesNotMatch(await read(PAGE, answers(given), { permissions: ['legal.view'] }), /Ask for approval/);
});

/* ── Side by side ─────────────────────────────────────────────────────────────────────── */

const cells = (key, en, ar, group, of, over = {}) => ({ key, label: en, label_ar: ar, kind: typeof of[0] === 'number' ? 'count' : 'money', cells: of, reads_across: true, group, why_not: null, why_not_ar: null, ...over });

const matrix = { data: {
    scenarios: [scenario(), scenario({ id: 8, name: 'In Kuwait instead', places: [places[KUWAIT]] })],
    groups: { duties: { en: 'Duties that would apply', ar: 'الواجبات التي تنطبق' } },
    rows: [
        cells('liability', 'Taxes and contributions this would bring', 'ما يجلبه من ضرائب واشتراكات', null, [supposed('85560.00'), supposed('7200.000', { currency: 'KWD', decimals: 3 })], { reads_across: false, why_not: 'Two currencies are not one figure.', why_not_ar: 'العملتان ليستا رقماً واحداً.' }),
        cells('cost', 'Researched cost', 'التكلفة المبحوثة', null, [unavailable('not_yet_measured'), unavailable('not_yet_measured')]),
        cells('filing', 'Returns and filings', 'الإقرارات', 'duties', [2, 0]),
        cells('employment', 'Employer duties', 'واجبات صاحب العمل', 'duties', [1, 1]),
        cells('not_settled', 'Not settled yet', 'لم يُبَتّ فيها', null, [1, 3]),
    ],
    note: 'Fewer duties may only mean fewer rules on file.', note_ar: 'قلة الواجبات قد تعني قلة القواعد المسجَّلة فقط.',
} };

test('side by side, each line stands under the scenarios, duties under one name, and a missing cost is said once', async () => {
    const text = await read('/legal/simulator/compare/7,8', answers({ '/legal/simulations/comparison': matrix }));

    assert.match(text, /Taxes and contributions this would bring[\s\S]*85,560\.00 ?AED[\s\S]*7,200\.000 ?KWD/);
    assert.match(text, /Where they differ[\s\S]*Duties that would apply\n?Returns and filings[\s\S]*Not settled yet/);
    // A line that reads the same under every scenario is said once, under the table, and never as a row of it.
    assert.match(text, /The same in each\nEmployer duties\n?1\n/);
    assert.equal(text.match(/Employer duties/g).length, 1);
    assert.equal(text.match(/Researched cost/g).length, 1);
    assert.match(text, /None of these scenarios has a figure for: Researched cost\./);
    assert.match(text, /Taxes and contributions this would bring: Two currencies are not one figure\./);
    assert.match(text, /Fewer duties may only mean fewer rules on file\./);
});

test('side by side, two spans are the same only where both of their ends are', async () => {
    const between = (low, high) => ({ state: 'range', value: null, low, high, currency: 'AED', decimals: 2, reason: null, detail: null, detail_ar: null });
    const spans = (second) => ({ data: { ...matrix.data, rows: [cells('filing', 'Fee for the return', 'رسم الإقرار', null, [between('100.00', '200.00'), second], {})].map((row) => ({ ...row, kind: 'money' })) } });

    const apart = await read('/legal/simulator/compare/7,8', answers({ '/legal/simulations/comparison': spans(between('500.00', '900.00')) }));
    assert.match(apart, /100\.00[\s\S]*200\.00[\s\S]*500\.00[\s\S]*900\.00/);
    const same = await read('/legal/simulator/compare/7,8', answers({ '/legal/simulations/comparison': spans(between('100.00', '200.00')) }));
    assert.equal(same.match(/200\.00/g).length, 1);
});

/* ── Arabic ───────────────────────────────────────────────────────────────────────────── */

test('in Arabic the page speaks Arabic and no figure drifts out of its place', async () => {
    const drifting = {};
    // A name somebody typed, with a figure of its own in it.
    const named = (given) => JSON.parse(JSON.stringify(given).replaceAll('Six people in Dubai', 'رواتب أعلى 10% في دبي'));
    const text = await read(PAGE, named(answers()), { locale: 'ar' }, async (page) => { drifting.page = page.driftingFigures(); });
    const compared = await read('/legal/simulator/compare/7,8', named(answers({ '/legal/simulations/comparison': matrix })), { locale: 'ar' }, async (page) => { drifting.compare = page.driftingFigures(); });

    assert.deepEqual(drifting, { page: [], compare: [] });
    assert.match(text, /التكلفة على صاحب العمل في السنة/);
    assert.match(text, /جدّد الرخصة/);
    assert.match(text, /4 أشخاص/);
    assert.doesNotMatch(text, /[٠-٩]/);
    assert.match(compared, /الواجبات التي تنطبق\n?الإقرارات/);
});
