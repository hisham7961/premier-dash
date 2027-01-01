/*
 * The studies of where to open next, and one study's comparison, opened and read.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../testing/openPage.mjs';
import { estimate, legalEntities, money, unavailable } from '../../testing/legal.mjs';

const KUWAIT = 1;
const DUBAI = 3;
const OMAN = 4;

const places = [
    { id: KUWAIT, name: 'Kuwait', name_ar: 'الكويت', within: null, within_ar: null, is_covered: true },
    { id: DUBAI, name: 'Dubai', name_ar: 'دبي', within: 'United Arab Emirates', within_ar: 'الإمارات العربية المتحدة', is_covered: true },
    { id: OMAN, name: 'Oman', name_ar: 'عُمان', within: null, within_ar: null, is_covered: false },
];

const study = (over = {}) => ({
    id: 2, title: 'Where to open next', title_ar: 'أين نفتح تالياً', legal_entity_id: null, legal_entity: null, legal_entity_ar: null, legal_entity_kind: null,
    is_about_a_prospect: true, revises_id: 1, jurisdiction_ids: places.map(({ id }) => id), places, reporting_currency: 'KWD', version: 2,
    profile: { activities: ['medical_supplies_wholesale'], target_markets: ['IQ'], owner_nationalities: ['LB'], intended_ownership_percent: '100', residence_needed: true, headcount: 9, premises_needed: false, warehousing_needed: false, turnover_band: { low: '120000', high: '300000' } },
    named: { activities: [{ code: 'medical_supplies_wholesale', name: 'Medical supplies wholesale', name_ar: 'تجارة المستلزمات الطبية بالجملة' }], target_markets: [{ code: 'IQ', name: 'Iraq', name_ar: 'العراق' }], owner_nationalities: [{ code: 'LB', name: 'Lebanon', name_ar: 'لبنان' }] },
    definition_version: 2, author: 'Owner', recorded_at: '2026-12-22T09:00:00Z', ...over,
});

const versions = [
    { id: 1, version: 1, is_this: false, changed: [], author: 'Owner', recorded_at: '2026-12-01T09:00:00Z' },
    { id: 2, version: 2, is_this: true, changed: ['jurisdiction_ids', 'headcount'], author: 'Owner', recorded_at: '2026-12-22T09:00:00Z' },
];

const one = (over = {}) => ({ data: { ...study(), runnable: true, problems: [], details: [], profile_problems: [], versions, ...over } });

const LABELS = {
    foreign_ownership: ['Foreign ownership', 'الملكية الأجنبية'], formation_cost: ['Formation cost', 'تكلفة التأسيس'], dissolution: ['Dissolution', 'التصفية'],
    taxes: ['Taxes', 'الضرائب'], reliefs: ['Reliefs and exemptions', 'الإعفاءات والحوافز'], import_export: ['Import and export', 'الاستيراد والتصدير'], banking: ['Banking', 'الخدمات المصرفية'],
};

/** One place's answer on one subject; nothing on record unless told otherwise. */
const cell = (dimension, over = {}) => ({
    dimension, statement: null, statement_ar: null, figure: null, native_figure: null, outcome: null, cap_percent: null, as_of: null, assumptions: [], applicability: {}, holds_under: [],
    provenance: null, source_status: null, authoritative: false, legal_source_version_id: null, source: null, source_locator: null, needs_expert_verification: true,
    unavailable: unavailable('not_yet_measured'), label: LABELS[dimension][0], label_ar: LABELS[dimension][1], note: '', note_ar: '', rules: null, answered_against: [],
    for_this_study: null, for_these_markets: null, breakdown: null, ...over,
});

const found = (dimension, statement, over = {}) => cell(dimension, {
    statement, statement_ar: 'حتى 49% دون ترخيص (مثال).', as_of: '2026-08-24', provenance: 'observed', source_locator: 'Example schedule, page 4', needs_expert_verification: false, unavailable: null, ...over,
});

const row = (dimension, group, shape, cells, state = 'same_conditions') => ({
    dimension, shape, group, evaluated: false, cells, comparable: state === 'same_conditions',
    comparability: { state, note: state === 'conditions_differ' ? 'These hold under different conditions.' : null, note_ar: state === 'conditions_differ' ? 'تصحّ بشروط مختلفة.' : null },
});

const column = (id, over = {}) => ({
    id, country_code: 'KW', level: 'country', code: 'KW', name: places.find((place) => place.id === id).name, name_ar: places.find((place) => place.id === id).name_ar,
    coverage_status: 'active', contributes: true, has_rules: true, topics: [{ topic: 'vat', label: 'Tax on sales', label_ar: 'ضريبة المبيعات', state: 'stated', rules: 2, packs: [] }, { topic: 'privacy', label: 'Data and privacy', label_ar: 'البيانات والخصوصية', state: 'silent', rules: 0, packs: [] }], ...over,
});

const uncovered = (dimension) => cell(dimension, { unavailable: unavailable('no_legal_coverage') });

const matrix = (over = {}) => ({
    data: {
        study_id: 2, reporting_currency: 'KWD', converted_with: 'First Trading', rules_as_of: '2026-12-22',
        jurisdictions: [column(KUWAIT), column(DUBAI, { topics: [{ topic: 'vat', label: 'Tax on sales', label_ar: 'ضريبة المبيعات', state: 'silent', rules: 0, packs: [] }, { topic: 'privacy', label: 'Data and privacy', label_ar: 'البيانات والخصوصية', state: 'silent', rules: 0, packs: [] }] }), column(OMAN, { contributes: false, has_rules: false, topics: [] })],
        dimensions: [
            row('formation_cost', 'cost', 'money', {
                [KUWAIT]: found('formation_cost', 'A licence and a notary.', {
                    figure: estimate('1450.000'), holds_under: [{ key: 'zone', label: 'Where', label_ar: 'أين', says: 'On the mainland', says_ar: 'في البرّ الرئيسي' }],
                    breakdown: { total: estimate('1450.000'), items: [{ label: 'Licence', label_ar: 'رخصة', native_amount: '900', native_currency: 'KWD', native_figure: money('900.000'), amount: '900', currency: 'KWD', as_of: '2026-05-26' }], oldest_as_of: '2026-05-26', unpriceable: [] },
                }),
                [DUBAI]: found('formation_cost', 'A free-zone package.', { figure: estimate('1171.314'), native_figure: money('14000.00', { currency: 'AED', decimals: 2 }), holds_under: [{ key: 'zone', label: 'Where', label_ar: 'أين', says: 'In a free zone', says_ar: 'في منطقة حرة' }] }),
                [OMAN]: uncovered('formation_cost'),
            }, 'conditions_differ'),
            row('dissolution', 'cost', 'money', {
                [KUWAIT]: cell('dissolution'),
                [DUBAI]: found('dissolution', 'Closing through an agent.', { figure: unavailable('missing_exchange_rate', 'A long generic sentence.'), native_figure: money('1900.00', { currency: 'GBP', decimals: 2 }), needs_expert_verification: true }),
                [OMAN]: uncovered('dissolution'),
            }),
            row('foreign_ownership', 'eligibility', 'permission', {
                [KUWAIT]: found('foreign_ownership', 'Up to 49% without a licence for more.', { outcome: 'capped', cap_percent: '49.0000', for_this_study: { outcome: 'capped', reason: 'The intended 100% is above the 49% limit.', reason_ar: 'نسبة 100% تتجاوز حدّ 49%.', basis: {} } }),
                [DUBAI]: found('foreign_ownership', 'It depends on the authority.', { outcome: 'unknown', for_this_study: { outcome: 'unknown', reason: 'The general position is not known.', reason_ar: 'الوضع العام غير معروف.', basis: {} } }),
                [OMAN]: uncovered('foreign_ownership'),
            }),
            row('taxes', 'tax', 'rules', {
                [KUWAIT]: cell('taxes', { unavailable: null, rules: { as_of: '2026-12-22', groups: [
                    { tax: 'corporate_tax', label: 'Tax on profits', label_ar: 'ضريبة الأرباح', state: 'stated', not_settled: [], lines: [{ title: 'Example profit rule', title_ar: 'قاعدة مثال', rule_version_id: 5, rate: '9', unit: 'percent', applies_per: null, charged_on: { label: 'the profit', label_ar: 'الربح', band: null }, depends_on: [] }] },
                    { tax: 'excise', label: 'Excise', label_ar: 'الضريبة الانتقائية', state: 'silent', not_settled: [], lines: [] },
                ] } }),
                [DUBAI]: cell('taxes', { unavailable: unavailable('not_yet_measured'), rules: { as_of: '2026-12-22', groups: [{ tax: 'corporate_tax', label: 'Tax on profits', label_ar: 'ضريبة الأرباح', state: 'silent', not_settled: [], lines: [] }] } }),
                [OMAN]: uncovered('taxes'),
            }, 'rates_are_not_ranked'),
            row('reliefs', 'tax', 'rules', { [KUWAIT]: cell('reliefs', { rules: { as_of: '2026-12-22', groups: [] } }), [DUBAI]: cell('reliefs', { rules: { as_of: '2026-12-22', groups: [] } }), [OMAN]: uncovered('reliefs') }),
            row('import_export', 'trade', 'requirement', {
                [KUWAIT]: found('import_export', 'Importers register first.', { for_these_markets: {
                    requirements: [{ statement: 'A certificate of origin.', statement_ar: 'شهادة منشأ.', markets: ['IQ'], triggered_by: ['IQ'], triggered_by_named: [{ code: 'IQ', name: 'Iraq', name_ar: 'العراق' }], applies_to_all_markets: false }],
                    set_aside: 1, set_aside_markets: ['IR'], set_aside_named: [{ code: 'IR', name: 'Iran', name_ar: 'إيران' }], markets: ['IQ'],
                } }),
                [DUBAI]: cell('import_export'),
                [OMAN]: uncovered('import_export'),
            }),
            row('banking', 'operations', 'requirement', { [KUWAIT]: cell('banking'), [DUBAI]: cell('banking'), [OMAN]: uncovered('banking') }),
        ],
        notice: 'This is not advice and guarantees nothing.', notice_ar: 'هذه ليست استشارة ولا تضمن شيئاً.', ...over,
    },
});

/** The text a finding was read in, waiting for somebody to accept it. */
const textOf = (over = {}) => ({
    source_version_id: 31, name: 'Example company law', name_ar: 'قانون الشركات (مثال)', version: '2025', document: null, article: 'Article 9', published_on: null, read_on: null, to: '/legal/sources/12',
    is_accepted: false, standing: { code: 'draft', en: 'Waiting to be accepted', ar: 'بانتظار الاعتماد' }, ...over,
});

const askedFor = (label, says) => ({ kind: 'asked', field: label, label, label_ar: 'النسبة التي يريدون امتلاكها', says, says_ar: says });

const overTheLimit = {
    key: 'ask_how_to_hold_the_share', subjects: ['foreign_ownership'],
    statement: 'The owners want to hold 100%, and what is on file for Kuwait stops at 49%. Ask an adviser there who could hold the rest.', statement_ar: 'يريد المُلّاك امتلاك 100%، والمسجَّل عن الكويت يقف عند 49%. اسأل مستشاراً هناك.',
    rests_on: [
        askedFor('Share they want to hold', '100%'),
        {
            kind: 'finding', jurisdiction_id: KUWAIT, place: null, place_ar: null, dimension: 'foreign_ownership', label: 'Foreign ownership', label_ar: 'الملكية الأجنبية', says: 'Up to 49% without a licence for more.', says_ar: 'حتى 49% دون ترخيص (مثال).',
            read_on: '2026-08-24', read_in: 'Example schedule, page 4', provenance: 'observed', is_checked: false, source: textOf(),
        },
        { kind: 'rule', rule_version_id: 5, title: 'Example ownership rule', title_ar: 'قاعدة ملكية (مثال)', version: '2026.1', effective_from: '2026-01-01', texts: [textOf({ standing: undefined, is_accepted: undefined })] },
    ],
};

const suggestions = {
    data: {
        state: 'not_about_an_entity', reason: 'Nothing on file.', reason_ar: 'لا شيء على الملف.', recommendations: [], facts_considered: [], facts_excluded: [],
        about_the_places: {
            rules_as_of: '2026-12-22', together: [],
            places: [
                { id: KUWAIT, name: 'Kuwait', name_ar: 'الكويت', remarks: [overTheLimit] },
                { id: DUBAI, name: 'Dubai', name_ar: 'دبي', remarks: [] },
                { id: OMAN, name: 'Oman', name_ar: 'عُمان', remarks: [{ key: 'have_the_rules_reviewed', subjects: [], statement: 'Nobody has reviewed what is on file for Oman.', statement_ar: 'لم يراجع أحد المسجَّل عن عُمان.', rests_on: [{ kind: 'place', jurisdiction_id: OMAN, name: 'Oman', name_ar: 'عُمان', is_covered: false }] }] },
            ],
        },
    },
    meta: { places_note: 'Each of these follows from what is on file about the place.', places_note_ar: 'كل بند هنا مبنيّ على المسجَّل عن المكان.' },
};

const choices = { data: { activities: [{ value: 'medical_supplies_wholesale', label: 'Medical supplies wholesale', label_ar: 'تجارة المستلزمات الطبية بالجملة' }], countries: Array.from({ length: 14 }, (_, at) => ({ value: `X${at}`, label: `Country ${at}`, label_ar: `دولة ${at}` })).concat({ value: 'LB', label: 'Lebanon', label_ar: 'لبنان' }, { value: 'IQ', label: 'Iraq', label_ar: 'العراق' }), places, currencies: ['KWD', 'AED'] } };

const subjects = { data: {
    foreign_ownership: { evaluated: true, shape: 'permission', group: 'eligibility', en: 'Foreign ownership', ar: 'الملكية الأجنبية' },
    formation_cost: { evaluated: false, shape: 'money', group: 'cost', en: 'Formation cost', ar: 'تكلفة التأسيس' },
    taxes: { evaluated: false, shape: 'rules', group: 'tax', en: 'Taxes', ar: 'الضرائب' },
    banking: { evaluated: false, shape: 'requirement', group: 'operations', en: 'Banking', ar: 'الخدمات المصرفية' },
}, meta: {} };

const answers = (over = {}) => ({
    '/legal/entities': legalEntities(),
    '/legal/expansion-studies': { data: [study(), study({ id: 3, title: 'The Levant company', title_ar: 'شركة بلاد الشام', legal_entity_id: 1, legal_entity: 'First Trading Company W.L.L.', legal_entity_ar: 'شركة الأولى للتجارة ذ.م.م', is_about_a_prospect: false, places: [places[2]], version: 1 })], meta: {} },
    '/legal/expansion-studies/2': one(),
    '/legal/expansion-studies/2/comparison': matrix(),
    '/legal/expansion-studies/2/recommendations': suggestions,
    '/legal/expansion-choices': choices,
    '/legal/expansion-dimensions': subjects,
    ...over,
});

/** Opens a page with these answers, reads it, and closes it. */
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

/* ── The studies ──────────────────────────────────────────────────────────────────────── */

test('the list says what each study is about and which of its places nobody has reviewed', async () => {
    const text = await read('/legal/expansion', answers());

    assert.match(text, /Where to open next\nA company not yet formed\nKuwait ?Reviewed rules on file\nDubai ?Reviewed rules on file\nOman ?No reviewed rules yet\none has no reviewed rules\nDec 22, 2026, Owner, Version 2/);
    // The place most of them wait for stands beside them, with every study that waits.
    assert.match(text, /No reviewed rules yet\nOman\n2 studies wait for them:\nWhere to open next\nThe Levant company/);
    assert.match(text, /The Levant company\nFirst Trading Company W\.L\.L\.\nOman ?No reviewed rules yet\nNo place here has reviewed rules on file/);
});

test('a new study is sent as the question it asks and nothing else, and then opened', async () => {
    await read('/legal/expansion', answers({ 'POST /legal/expansion-studies': { data: study() } }), {}, async (page) => {
        await page.click('Start a study');
        assert.match(page.text(), /Oman: no reviewed rules/, 'a place nobody reviewed is offered like any other');
        await page.fill('Name of the study (In English)', 'Where to open next');
        await page.fill('Name of the study (In Arabic)', 'أين نفتح تالياً');
        await page.fill('Kuwait', true);
        await page.fill('Dubai', true);
        await page.fill('What the company would do', 'Medical supplies wholesale');
        await page.fill('Nationalities of the owners', 'LB');
        await page.fill('Share they want to hold', '١٠٠');
        await page.fill('Lowest turnover expected a year', '120,000');
        await page.fill('Highest turnover expected a year', '300,000');
        await page.fill('Residence', true);
        await page.click('Save the study');

        assert.deepEqual(sent(page).body, {
            title: 'Where to open next', title_ar: 'أين نفتح تالياً', jurisdiction_ids: [DUBAI, KUWAIT].sort((a, b) => a - b), reporting_currency: 'KWD', legal_entity_id: null,
            profile: {
                activities: ['medical_supplies_wholesale'], owner_nationalities: ['LB'], intended_ownership_percent: '100',
                residence_needed: true, premises_needed: false, warehousing_needed: false, turnover_band: { low: '120000', high: '300000' },
            },
        });
        assert.equal(page.where().path, '/legal/expansion/2', 'the new study is not opened');
    });
});

test('a reader who may not write studies is not offered a form that would be refused', async () => {
    const text = await read('/legal/expansion', answers({ '/legal/expansion-studies': { data: [], meta: {} } }), { permissions: ['legal.view'] });

    assert.match(text, /No study yet/);
    assert.ok(!text.includes('Start a study'));
});

/* ── One study ────────────────────────────────────────────────────────────────────────── */

test('a place nobody has reviewed is named as that and is never a column beside the others', async () => {
    const text = await read('/legal/expansion/2', answers());

    assert.match(text, /What can be compared\nReviewed rules are on file for 2 places of 3\nNothing is said about Oman\. Nobody has reviewed the rules there, which makes them neither better nor worse than the others\./);
    assert.match(text, /Subject\nKuwait\nDubai\nWhether it can be done there/);
    assert.ok(!/No reviewed rules on file/.test(text), 'an unreviewed place has a cell');
});

test('what decides whether it can be done comes before what it costs, and each answer says why', async () => {
    const text = await read('/legal/expansion/2', answers());

    assert.ok(text.indexOf('Foreign ownership') < text.indexOf('Formation cost'));
    assert.match(text, /Above the limit\nThe intended 100% is above the 49% limit\.\nRead on Aug 24, 2026/);
    // Where the place itself gives no answer, what was found stands rather than a sentence about it.
    assert.match(text, /Not known\nIt depends on the authority\.\nRead on/);
});

test('costs under different conditions are not set against each other, and a converted one says what was quoted', async () => {
    const text = await read('/legal/expansion/2', answers());

    assert.match(text, /Formation cost ?These hold under different conditions\./);
    assert.match(text, /1,450\.000 ?KWD ?Estimate\nA licence and a notary\.\nOn the mainland/);
    assert.match(text, /1,171\.314 ?KWD ?Estimate\nQuoted as ?14,000\.00 ?AED\nA free-zone package\.\nIn a free zone/);
    assert.match(text, /converted at the exchange rates of First Trading, each on the day it was read/);
    assert.ok(!/cheap|better place|recommend/i.test(text.replace('neither better', '')), 'the page prefers a place');
});

test('a gap in the comparison asks for that place and that subject, and a reader who may not write is offered none', async () => {
    await read('/legal/expansion/2', answers(), {}, async (page) => {
        const gap = page.all('button').find((one) => one.props['aria-label']?.startsWith('Record what was found, '));

        assert.ok(gap, 'a gap cannot be filled');
        await page.fire(gap, 'click');
        assert.match(page.text(), /Hatched: nobody has looked it up\. Press it to record what you find\./);
    });
    await read('/legal/expansion/2', answers(), { permissions: ['legal.view'] }, (page) => {
        assert.ok(!page.all('button').some((one) => one.props['aria-label']?.startsWith('Record what was found')), 'a reader is offered what would be refused');
        assert.match(page.text(), /Hatched: nobody has looked it up\.(?! Press)/);
    });
});

test('a long comparison is folded by part, and each part says how much it holds', async () => {
    const long = matrix();
    const cost = long.data.dimensions.filter(({ group }) => group === 'cost');
    long.data.dimensions = [...long.data.dimensions, ...Array.from({ length: 9 }, (_, at) => ({ ...cost[0], dimension: `more_${at}` }))];

    await read('/legal/expansion/2', answers({ '/legal/expansion-studies/2/comparison': long }), {}, async (page) => {
        const part = () => page.all('button').find((one) => one.text().startsWith('What it costs'));

        assert.equal(part().props['aria-expanded'], false);
        assert.match(part().text(), new RegExp(`${cost.length + 9} subjects`));
        assert.match(page.text(), /Foreign ownership/, 'whether it can be done is not folded');
        // The answers in short stand over the comparison, so the part itself is read from its heading on.
        const reasons = () => page.text().slice(page.text().indexOf('The places side by side'));
        assert.doesNotMatch(reasons(), /\nFormation cost/);
        await page.click(part().text());
        assert.match(reasons(), /\nFormation cost/);
    });
});

test('a cost no rate converts is shown as it was quoted, with the reason, and never as nothing', async () => {
    const text = await read('/legal/expansion/2', answers());

    assert.match(text, /1,900\.00 ?GBP\nNo exchange rate is on file for Aug 24, 2026, so it is shown as quoted\.\nClosing through an agent\.\nNot checked by an expert/);
    assert.ok(!text.includes('A long generic sentence.'));
});

test('a tax is read from the rules, a silent rule is not a tax of nought, and what nobody looked up is said once', async () => {
    const text = await read('/legal/expansion/2', answers());

    assert.match(text, /Tax on profits\n9% on the profit/);
    assert.match(text, /The rules on file state no tax rate/);
    assert.match(text, /say nothing about: Excise\. That does not mean nothing is charged\./);
    assert.match(text, /Nobody has looked these up for any of the places: Banking\. That does not mean there is no requirement\./);
    assert.match(text, /The rules on file say nothing here about: Reliefs and exemptions\. Whether the law does is not known\./);
});

test('a requirement names the market that calls for it, and the ones set aside are counted', async () => {
    const text = await read('/legal/expansion/2', answers());

    assert.match(text, /A certificate of origin\. ?For Iraq/);
    assert.match(text, /One more requirement concerns markets this study does not name: Iran\./);
});

test('nothing on the page promises anything, and what the rules leave unsaid is told topic by topic', async () => {
    const text = await read('/legal/expansion/2', answers());

    assert.match(text, /This is not advice and guarantees nothing\./);
    assert.match(text, /Topic\nKuwait\nDubai\nTax on sales\n2 rules\nSays nothing\n?.*None of these places has an approved rule on: Data and privacy\./s);
    assert.match(text, /Version 2\nChanged: the places, the number of employees/);
});

test('a company not yet formed is told what to find out about each place, with what every remark rests on', async () => {
    await read('/legal/expansion/2', answers(), {}, (page) => {
        const text = page.text();
        const links = page.all('a').map((link) => link.props.href);

        assert.match(text, /What to find out or do next\nEach of these follows from what is on file about the place\.\nKuwait\nRecord what was found\nThe owners want to hold 100%/);
        assert.match(text, /This study\nShare they want to hold: 100%\nFound\nForeign ownership: Up to 49% without a licence for more\.\nRead on Aug 24, 2026 in Example schedule, page 4\nNot checked by an expert\nExample company law, 2025, Article 9 ?Waiting to be accepted\nApproved rule\nExample ownership rule\nVersion 2026\.1, in force since Jan 0?1, 2026\nExample company law, 2025, Article 9\n/);
        for (const address of ['/legal/rules/versions/5', '/legal/sources/12', `/legal/jurisdictions/${OMAN}`]) assert.ok(links.some((href) => href?.startsWith(address)), `${address} is not opened`);

        // Nothing left open is not a place approved of, and one nobody reviewed has nothing to record beside the others.
        assert.match(text, /Dubai\nRecord what was found\nWhat is on file leaves nothing open here that this study asks about\. That does not mean the company would be allowed or safe there\./);
        assert.match(text, /Oman\nNobody has reviewed what is on file for Oman\.\nWhat this rests on ?1\nOn file\nOman\nNobody has reviewed its rules/);
        assert.ok(!text.includes('From the company\'s own file'), 'a company not yet formed has a file');
    });
});

test('what follows is worked out by the rules of the day chosen, as the comparison is', async () => {
    await read('/legal/expansion/2', answers(), {}, async (page) => {
        await page.fill('Rules in force on', '2027-06-01');

        const last = (path) => page.asked.filter((request) => request.path === path).at(-1).query.get('as_of');
        assert.deepEqual([last('/legal/expansion-studies/2/comparison'), last('/legal/expansion-studies/2/recommendations')], ['2027-06-01', '2027-06-01']);
    });
});

test('what is said of the file of the company names the facts it rests on, and never what they hold', async () => {
    const company = one({ is_about_a_prospect: false, legal_entity_id: 1, legal_entity: 'First Trading' });
    const claimed = { key: 'verify_a_claimed_activity', statement: 'An activity is claimed and nobody has checked it.', statement_ar: 'نشاط مُدّعى لم يتحقق منه أحد.', rests_on: [{ legal_entity_fact_id: 8, fact_key: 'actual_activity', provenance: 'asserted', is_sensitive: false }] };
    const about = { data: { ...suggestions.data, state: 'derived', reason: null, reason_ar: null, recommendations: [claimed] }, meta: suggestions.meta };
    const text = await read('/legal/expansion/2', answers({ '/legal/expansion-studies/2': company, '/legal/expansion-studies/2/recommendations': about }));

    assert.match(text, /An activity is claimed and nobody has checked it\.\nWhat this rests on ?1\nCompany file\nActivity carried on\nTold to us/);
});

test('an older version says so, and only the latest can be changed', async () => {
    const older = one({ versions: versions.map((version) => ({ ...version, is_this: version.id === 2 })).concat({ id: 5, version: 3, is_this: false, changed: ['title'], author: 'Owner', recorded_at: '2026-12-22T10:00:00Z' }) });
    const text = await read('/legal/expansion/2', answers({ '/legal/expansion-studies/2': older }));

    assert.match(text, /This is version 2\. The question has changed since\. ?Open the latest version/);
    assert.ok(!text.includes('Change the question'));
});

test('changing the question saves a new version that keeps what was not touched', async () => {
    await read('/legal/expansion/2', answers({ 'POST /legal/expansion-studies': { data: study({ id: 8 }) }, '/legal/expansion-studies/8': one({ id: 8 }), '/legal/expansion-studies/8/comparison': matrix(), '/legal/expansion-studies/8/recommendations': suggestions }), {}, async (page) => {
        await page.click('Change the question');
        await page.fill('Employees expected', '20');
        await page.click('Save as a new version');

        const { body } = sent(page);
        assert.equal(body.revises_id, 2);
        assert.equal(body.title, 'Where to open next');
        assert.deepEqual(body.jurisdiction_ids, [KUWAIT, DUBAI, OMAN]);
        assert.deepEqual([body.profile.headcount, body.profile.residence_needed, body.profile.turnover_band], ['20', true, { low: '120000', high: '300000' }]);
        assert.equal(page.where().path, '/legal/expansion/8');
    });
});

test('what was found is written down for a place and a subject, with the day and where it was read', async () => {
    await read('/legal/expansion/2', answers({ [`PUT /legal/jurisdictions/${DUBAI}/research/formation_cost`]: { data: {} } }), {}, async (page) => {
        await page.click('Record what was found');
        assert.ok(!page.all('option').some((option) => option.textContent === 'Taxes'), 'a tax is offered for somebody to type');
        await page.fill('Place', String(DUBAI));
        await page.fill('Subject', 'formation_cost');
        await page.fill('What was found (In English)', 'A free-zone package.');
        await page.fill('What was found (In Arabic)', 'باقة منطقة حرة.');
        await page.fill('How the cost is known', 'range');
        await page.fill('From', '14,000');
        await page.fill('To', '22,000');
        await page.fill('Currency', 'AED');
        await page.fill('Where in the country it holds', 'free_zone');
        await page.fill('Where it was read', 'Example schedule, page 4');
        await page.fill('Read on', '2026-12-20');
        await page.fill('How it is known', 'observed');
        await page.click('Save');

        assert.deepEqual(sent(page).body, {
            statement: 'A free-zone package.', statement_ar: 'باقة منطقة حرة.', amount_low: '14000', amount_high: '22000', currency: 'AED',
            zone: 'free_zone', source_locator: 'Example schedule, page 4', as_of: '2026-12-20', provenance: 'observed', needs_expert_verification: true,
        });
    });
});

test('a finding can say what it assumes and which official text it was read in', async () => {
    await read('/legal/expansion/2', answers({
        [`PUT /legal/jurisdictions/${DUBAI}/research/banking`]: { data: {} },
        '/legal/choices/accepted-texts': { data: [{ id: 44, name: 'Example banking circular', name_ar: 'تعميم مصرفي (مثال)', version_label: '2026', country_code: 'AE', effective_from: null }], meta: { has_more: false } },
    }), {}, async (page) => {
        await page.click('Record what was found about Dubai');
        await page.fill('Subject', 'banking');
        await page.fill('What was found (In English)', 'A resident manager is asked for.');
        await page.fill('What was found (In Arabic)', 'يُطلب مدير مقيم.');
        await page.fill('It assumes that (In English)', 'One owner.');
        await page.fill('It assumes that (In Arabic)', 'مالك واحد.');
        await page.fill('Where it was read', 'Page 2');
        await page.fill('Official text it was read in', 'banking');
        await page.until(() => page.all('button').some((piece) => piece.text().startsWith('Example banking circular')));
        await page.fire(page.all('button').find((piece) => piece.text().startsWith('Example banking circular')), 'click');
        await page.fill('How it is known', 'observed');
        await page.click('Save');

        const { path, body } = sent(page);
        assert.equal(path, `/legal/jurisdictions/${DUBAI}/research/banking`, 'the place it was opened from is not the one it is kept for');
        assert.deepEqual([body.assumptions, body.legal_source_version_id], [[{ en: 'One owner.', ar: 'مالك واحد.' }], 44]);
    });
});

/** Correcting one word used to erase both: the server keeps a finding whole, as it was sent. */
test('correcting an answer keeps what it assumes and the text it was read in, and both are shown', async () => {
    const known = matrix();
    Object.assign(known.data.dimensions[2].cells[KUWAIT], { assumptions: [{ en: 'No licence for more.', ar: 'دون ترخيص إضافي.' }], legal_source_version_id: 31, source: textOf() });

    await read('/legal/expansion/2', answers({ '/legal/expansion-studies/2/comparison': known, [`PUT /legal/jurisdictions/${KUWAIT}/research/foreign_ownership`]: { data: {} } }), {}, async (page) => {
        const text = page.text();
        assert.match(text, /Assumes\nNo licence for more\.\nRead in\nExample schedule, page 4\nOfficial text\nExample company law, 2025, Article 9\nWaiting to be accepted/);
        assert.ok(page.all('a').some((link) => link.props.href?.startsWith('/legal/sources/12')), 'the text is not opened');

        // The first answer of the table is the one about who may own it, in Kuwait.
        await page.click('Correct this');
        await page.fill('What was found (In English)', 'Up to 49%.');
        await page.click('Save');

        const { body } = sent(page);
        assert.deepEqual([body.statement, body.assumptions, body.legal_source_version_id], ['Up to 49%.', [{ en: 'No licence for more.', ar: 'دون ترخيص إضافي.' }], 31]);
    });
});

test('a reader without the financial exposure is told a cost is withheld, once, and is not asked to rewrite it', async () => {
    const withheld = matrix();
    for (const place of [KUWAIT, DUBAI]) {
        const cost = withheld.data.dimensions[0].cells[place];
        Object.assign(cost, { figure: unavailable('not_permitted'), unavailable: unavailable('not_permitted'), native_figure: null, breakdown: null });
    }
    const text = await read('/legal/expansion/2', answers({ '/legal/expansion-studies/2/comparison': withheld }), { permissions: ['legal.view', 'legal.manage_jurisdictions'] });

    assert.match(text, /Withheld\nA licence and a notary\./);
    assert.equal(text.match(/Costs are withheld\. Your role does not include the financial exposure\./g).length, 1);
    const cost = text.slice(text.indexOf('Formation cost'), text.indexOf('Dissolution'));
    assert.ok(!cost.includes('Correct this'), 'a cost they cannot see can be written over');
    assert.ok(text.includes('Correct this'), 'what they can see cannot be corrected');
});

test('the page reads right in Arabic, with every figure kept in order', async () => {
    const page = await openPage('/legal/expansion/2', { answers: answers(), locale: 'ar' });
    try {
        assert.deepEqual(page.driftingFigures(), []);
        assert.match(page.text(), /لدى مكانين من أصل 3 قواعد مُراجَعة مسجَّلة/);
        assert.match(page.text(), /9% على الربح/);
        assert.match(page.text(), /تجارة المستلزمات الطبية بالجملة/);
        assert.ok(!/[٠-٩]/.test(page.text()), 'Arabic-Indic digits');
    } finally {
        page.close();
    }
});

test('a place that has no answer in a whole part for two reasons says both, each beside its own subject', async () => {
    const costs = async (given) => {
        const text = await read('/legal/expansion/2', answers({ '/legal/expansion-studies/2/comparison': given }));

        return text.slice(text.indexOf('Formation cost', text.indexOf('subject by subject')), text.indexOf('What is taxed'));
    };
    const without = (dissolution) => {
        const given = matrix();
        given.data.dimensions[0].cells[DUBAI] = uncovered('formation_cost');
        Object.assign(given.data.dimensions[1].cells, { [KUWAIT]: found('dissolution', 'Closing through an agent.'), [DUBAI]: dissolution });

        return given;
    };

    assert.equal((await costs(without(uncovered('dissolution')))).match(/No reviewed rules on file/g).length, 1, 'one reason is said once beside all of them');
    const both = await costs(without(cell('dissolution')));
    assert.match(both, /No reviewed rules on file[\s\S]*Dissolution[\s\S]*Nobody has looked this up/);
});
