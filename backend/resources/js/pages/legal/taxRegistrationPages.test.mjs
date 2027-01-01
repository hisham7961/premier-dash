/*
 * The tax registrations opened and read: where the entity is registered, where the rules say it may
 * owe tax and what an adviser concluded, and which tax matters an approved rule covers.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../testing/openPage.mjs';
import { legalEntities } from '../../testing/legal.mjs';

const kuwait = { id: 7, code: 'KW', name: 'Kuwait', name_ar: 'الكويت' };
const emirates = { id: 8, code: 'AE', name: 'United Arab Emirates', name_ar: 'الإمارات العربية المتحدة' };

const registration = (over = {}) => ({
    id: 3, domain: 'vat', label: 'Value added tax', label_ar: 'ضريبة القيمة المضافة', jurisdiction: kuwait, authority: null, number: 'EXAMPLE-VAT-9',
    status: 'active', stands: 'in_force', registered_on: '2023-01-15', effective_from: '2023-01-01', effective_to: null, filing_period_days: null,
    verified: true, files_as_a_group: false, evidence: { state: 'borne_out', held_by: [] }, ...over,
});
const matter = (over = {}) => ({
    domain: 'vat', label: 'Value added tax', label_ar: 'ضريبة القيمة المضافة', group: 'taxes', waits_for: 'rule', state: 'rule_in_force',
    why: null, why_ar: null, rules: [], recorded: null, ...over,
});
const rule = (over = {}) => ({ rule_key: 'vat.standard', title: 'Tax on sales (example)', title_ar: 'ضريبة المبيعات (مثال)', rule_version_id: 9, place: 'Kuwait', place_ar: 'الكويت', contested: false, ...over });
const form = (over = {}) => ({
    form: 'EXAMPLE-FORM-1', frequency: 'year', applies: 'yes', needs: [], rule_key: 'us.form', rule_version_id: 15,
    title: 'Report the owner abroad (example)', title_ar: 'الإبلاغ عن المالك في الخارج (مثال)', place: 'United States', place_ar: 'الولايات المتحدة', ...over,
});
const answer = (over = {}) => ({
    id: 12, question: 'economic_nexus', about: { type: 'country', id: 8 }, status: 'review_required', outcome: 'nexus_indicated', jurisdiction_id: 8, jurisdiction: emirates,
    rule_version_id: 118, treaty_version_id: null, reasons: [{ key: 'a_rule_indicates_it', names: [], text: 'An approved rule indicates it. Whether it is so is for a qualified adviser to say.', text_ar: 'تشير قاعدة معتمدة إلى ذلك، والقول الفصل لمستشار مؤهَّل.' }],
    reviewer: { permission: 'legal.approve_actions', label: 'Approve external legal actions', label_ar: 'اعتماد الإجراءات القانونية الخارجية' },
    rules: [], facts_used: [], as_of: '2026-12-22', covers_from: null, determined_at: '2026-12-22T09:00:00Z', engine_version: '1', is_current: true,
    conclusion: null, approval: null, supplier: null, ...over,
});

const NOTES = {
    coverage_note: 'Not covered means that nobody has approved a rule on it here.', coverage_note_ar: '«غير مشمول» تعني أن أحداً لم يعتمد قاعدة بشأنه هنا.',
    standing_note: 'Whether it is so is for a qualified adviser to conclude.', standing_note_ar: 'أما الحكم بذلك فلمستشار مؤهَّل.',
};
const register = (data = {}, meta = {}) => ({
    data: { registrations: [registration()], companies: [], domains: [matter()], us_classification: null, forms: [], determinations: [], findings: [], ...data },
    meta: {
        as_of: '2026-12-22', reads_every_book: true, may_read_recorded: true, may_ask: true, may_conclude: true, rules_contested: [], asks_us_classification: false, us_classifications: [],
        findings_period: { from: '2025-12-23', to: '2026-12-22' }, ...NOTES, ...meta,
    },
});

/** Opens a page about entity 1 with this answer, reads it, and closes it. */
async function read(path, given, options = {}, look = () => {}) {
    const page = await openPage(path, {
        ...options, answers: { '/legal/entities': legalEntities({ jurisdiction_id: 7, ...options.entity }), '/legal/entities/1/tax-registrations': given, ...options.answers },
    });
    try {
        await look(page);

        return page.text();
    } finally {
        page.close();
    }
}
const PLAIN = '/legal/tax-registrations';
const STANDING = '/legal/tax-registrations/standing';
const MATTERS = '/legal/tax-registrations/matters';

/* ── Registrations ────────────────────────────────────────────────────────────────────── */

test('one entity registered in two countries shows two numbers, each with its own country', async () => {
    const text = await read(PLAIN, register({ registrations: [
        registration({ authority: { id: 2, name: 'Example Tax Authority', name_ar: 'هيئة ضرائب (مثال)' } }),
        registration({ id: 4, jurisdiction: emirates, number: 'EXAMPLE-AE-4410', effective_from: '2025-03-01' }),
    ] }));

    assert.match(text, /2 registrations in force/);
    assert.match(text, /Value added tax, Kuwait\s+Number\s+EXAMPLE-VAT-9\s+Example Tax Authority\s+Since Jan 1, 2023\./);
    assert.match(text, /Value added tax, United Arab Emirates\s+Number\s+EXAMPLE-AE-4410\s+Since Mar 1, 2025\./);
    assert.match(text, /Countries and states\s+2/);
    assert.doesNotMatch(text, /undefined|null|NaN/);
});

test('a registration that has ended or not begun is listed and does not count as in force', async () => {
    const text = await read(PLAIN, register({ registrations: [
        registration({ stands: 'ended', effective_to: '2024-06-30' }),
        registration({ id: 4, stands: 'not_yet', effective_from: '2027-01-01' }),
    ] }));

    assert.match(text, /No registration in force/);
    assert.match(text, /From Jan 1, 2023 to Jun 30, 2024\./);
    assert.match(text, /Not begun[\s\S]*From Jan 1, 2027\./);
    assert.match(text, /Countries and states\s+0/);
});

test('a number that Odoo does not hold, or that nobody checked, says so beside it', async () => {
    const differs = await read(PLAIN, register({ registrations: [registration({ verified: false, evidence: { state: 'another_number_is_held', held_by: [] } })] }));
    assert.match(differs, /Odoo holds a different number for this country\./);
    assert.match(differs, /Nobody has checked it against its certificate\./);

    const missing = await read(PLAIN, register({ registrations: [registration({ number: null, evidence: { state: 'no_number_recorded', held_by: [] } })] }));
    assert.match(missing, /No number is recorded\./);
    assert.doesNotMatch(missing, /Odoo holds/, 'a number nobody recorded is not one that disagrees');
});

test('what does not agree with Odoo is listed, and a setting nobody answered leads to where it is answered', async () => {
    await read(PLAIN, register({
        findings: [{ code: 'tax_recorded_where_not_registered', severity: 'high', company_id: 1, company: 'First Trading', title: 'Tax was recorded for a country with no registration', title_ar: 'ضريبة لدولة بلا تسجيل', detail: 'Odoo recorded tax of SA and nothing here registers for it.', detail_ar: 'سجّل أودو ضريبة في SA.', evidence: {} }],
        companies: [{ company_id: 1, company: 'First Trading', country_code: 'KW', state: 'unknown', registered: null, from: null, until: null }],
    }), {}, (page) => {
        assert.match(page.text(), /Differences from Odoo\s+1/);
        assert.match(page.text(), /Tax was recorded for a country with no registration\s+Odoo recorded tax of SA/);
        assert.match(page.text(), /Compared with what Odoo recorded from Dec 23, 2025 to Dec 22, 2026\./);
        assert.ok(page.all('a').some((link) => link.props.href === '/legal/tax' && /tax settings/i.test(link.text())));
    });
});

test('a reader who may not see recorded tax is told so, and is not told that everything agrees', async () => {
    const text = await read(PLAIN, register({ findings: null }, { may_read_recorded: false, findings_period: null }));

    assert.match(text, /Differences from Odoo\s+Not compared/);
    assert.match(text, /needs the permission/i);
    assert.doesNotMatch(text, /Nothing disagrees/i);
});

test('with none recorded the page says nobody recorded one, and where to record it', async () => {
    await read(PLAIN, register({ registrations: [] }), {}, (page) => {
        assert.match(page.text(), /No registration in force/);
        assert.doesNotMatch(page.text(), /not required|does not need/i);
        assert.ok(page.all('a').some((link) => link.props.href === '/legal/entities/1/who'));
    });
});

test('with none recorded and nothing to compare the page says both once, and begins on the company’s file', async () => {
    await read(PLAIN, register({ registrations: [], findings: null }, { may_read_recorded: false, findings_period: null }), {}, (page) => {
        assert.match(page.text(), /No registration in force/);
        assert.match(page.text(), /does not say that none is needed/);
        assert.match(page.text(), /needs the permission/i);
        assert.doesNotMatch(page.text(), /Countries and states/);
        assert.equal(page.all('a').filter((link) => link.props.href === '/legal/entities/1/who' && /Record it/.test(link.text())).length, 1);
    });
});

/* ── Where it owes tax ────────────────────────────────────────────────────────────────── */

test('what a rule indicates is shown as waiting for an adviser, under the country it is about', async () => {
    const text = await read(STANDING, register({ determinations: [answer(), answer({ id: 13, question: 'tax_residence', outcome: 'not_indicated', reasons: [] })] }));

    assert.match(text, /2 questions wait for an adviser/);
    assert.match(text, /Questions asked\s+2\s+Concluded\s+0/);
    assert.match(text, /United Arab Emirates\s+Tax owed through its dealings there/);
    assert.match(text, /Whether it is so is for a qualified adviser to conclude\./);
    assert.match(text, /Tax residence/);
});

test('nothing asked is not an answer, and somebody who may ask can', async () => {
    const page = await openPage(STANDING, { answers: {
        '/legal/entities': legalEntities({ jurisdiction_id: 7 }), '/legal/entities/1/tax-registrations': register(),
        '/legal/jurisdictions': { data: [{ ...kuwait, level: 'national', parent_id: null }, { ...emirates, level: 'national', parent_id: null }] },
        'POST /legal/entities/1/tax-standing': { data: { id: 14 } },
    } });
    try {
        assert.match(page.text(), /No question has been asked/);
        assert.doesNotMatch(page.text(), /not taxable|owes no tax/i);

        await page.click('Ask about a country');
        await page.fill('Question', 'economic_nexus');
        await page.fill('Country', '8');
        await page.click('Ask the rules');

        const sent = page.asked.find((request) => request.method === 'POST');
        assert.equal(sent.body.question, 'economic_nexus');
        assert.equal(String(sent.body.jurisdiction_id), '8');
        assert.equal(page.asked.filter((request) => request.path.endsWith('/tax-registrations')).length, 2, 'the page is read again');
    } finally {
        page.close();
    }
});

test('a conclusion is asked for with its reasons, and recorded in the words that were approved', async () => {
    await read(STANDING, register({ determinations: [answer()] }), { answers: { 'POST /legal/entities/1/tax-standing/12/conclusion-request': { data: { approval_id: 60 } } } }, async (page) => {
        await page.click('Ask for approval');
        await page.fill('Conclusion', 'not_established');
        await page.fill('Reasons', 'Nobody there signs for the company, on the lease and the payroll seen.');
        await page.click('Send the request');

        assert.deepEqual(page.asked.find((request) => request.method === 'POST').body, { conclusion: 'not_established', why: 'Nobody there signs for the company, on the lease and the payroll seen.' });
    });

    const approved = { id: 60, status: 'approved', asked: { conclusion: 'established', why: 'Two people there sign for the company.' } };
    await read(STANDING, register({ determinations: [answer({ approval: approved })] }), { answers: { 'POST /legal/entities/1/tax-standing/12/conclusion': { data: {} } } }, async (page) => {
        await page.click('Record the conclusion');
        assert.match(page.text(), /Two people there sign for the company\./);
        await page.click('Record the conclusion');

        assert.deepEqual(page.asked.find((request) => request.method === 'POST').body, { conclusion: 'established', why: 'Two people there sign for the company.', approval_id: 60 });
    });
});

test('what was concluded is said to be concluded, and offers no second conclusion', async () => {
    const conclusion = { conclusion: 'established', why: 'Two people there sign for the company.', concluded_at: '2026-12-01T10:00:00Z', concluded_by: 'adviser@example.test' };
    await read(STANDING, register({ determinations: [answer({ status: 'answered', conclusion })] }), {}, (page) => {
        assert.match(page.text(), /Every question has a conclusion/);
        assert.doesNotMatch(page.text(), /wait for an adviser|waits for an adviser/);
        assert.ok(!page.all('button').some((button) => /approval|conclusion/i.test(button.text())));
    });
});

test('a treaty is asked about a supplier, whose name is withheld from a reader who may not see it', async () => {
    const treaty = answer({ id: 15, question: 'treaty_entitlement', outcome: 'treaty_may_apply', jurisdiction: null, jurisdiction_id: null, supplier: { id: 66, name: null } });
    const text = await read(STANDING, register({ determinations: [treaty] }));

    assert.match(text, /Treaty rates for suppliers\s+(See the documents\s+)?.*A supplier whose name is withheld/s);
    assert.doesNotMatch(text, /66/);
});

test('a reader who may not record or conclude is offered neither', async () => {
    await read(STANDING, register({ determinations: [answer()] }, { may_ask: false, may_conclude: false }), {}, (page) => {
        assert.ok(!page.all('button').some((button) => /Ask about a country/.test(button.text())));
    });
});

/* ── Tax matters ──────────────────────────────────────────────────────────────────────── */

const MANY = [
    matter({ rules: [rule(), rule({ rule_version_id: 10, place: 'United Arab Emirates', place_ar: 'الإمارات العربية المتحدة', contested: true })] }),
    matter({ domain: 'sales_tax', label: 'Sales tax', label_ar: 'ضريبة المبيعات', state: 'not_covered' }),
    matter({ domain: 'payroll', label: 'Payroll taxes', label_ar: 'ضرائب الرواتب', state: 'no_source', why: 'No payroll source is connected. It is not nought.', why_ar: 'لا مصدر رواتب موصول. وليست صفراً.' }),
    matter({ domain: 'credits', label: 'Tax credits', label_ar: 'الائتمانات الضريبية', group: 'reliefs', waits_for: 'record', state: 'on_record' }),
];

test('a matter with no approved rule is not covered, which is never said to be nothing required', async () => {
    const text = await read(MATTERS, register({ domains: MANY }));

    assert.match(text, /1 of 4 matters/);
    assert.match(text, /Not covered means that nobody has approved a rule on it here\./);
    assert.match(text, /A record is missing\s+1\s+Not covered\s+1/);
    assert.match(text, /Payroll taxes\s+No payroll source is connected\. It is not nought\./);
    assert.match(text, /2 approved rules/);
    assert.match(text, /Tax on sales \(example\), United Arab Emirates, two versions are in force/);
});

test('each matter leads to where it is worked on, and to no page the reader may not open', async () => {
    const links = async (options) => {
        let found = [];
        await read(MATTERS, register({ domains: MANY }), options, (page) => { found = page.all('a').map((link) => link.props.href); });

        return found;
    };

    const everybody = await links({});
    assert.ok(everybody.includes('/legal/tax-position') && everybody.includes('/legal/other-taxes') && everybody.includes('/legal/tax-ledger/credits'));

    const reader = await links({ permissions: ['legal.view', 'tax.view_registrations'] });
    assert.ok(!reader.includes('/legal/tax-ledger/credits') && !reader.includes('/legal/tax-position'), 'an amount of tax takes another permission');
});

test('a form is named with the rule that asks for it, and one that cannot be answered says what is missing', async () => {
    const text = await read(MATTERS, register({ forms: [form(), form({ rule_version_id: 16, applies: 'unknown', needs: [{ key: 'us_tax_classification', label: 'How it is classified for US tax', label_ar: 'تصنيفه لأغراض الضريبة الأمريكية' }] })] }), { entity: { country_code: 'US' } });

    assert.match(text, /Report the owner abroad \(example\)\s+Form EXAMPLE-FORM-1, United States, every year\.\s+Applies/);
    assert.match(text, /Whether it applies is not known: How it is classified for US tax is not recorded\.\s+Not known/);
});

test('how the United States classifies it is asked where the server says that it is, and nowhere else', async () => {
    const said = { key: 'us_c_corporation', label: 'C corporation', label_ar: 'شركة مساهمة (C)', since: '2024-05-01', verified: false, basis: 'Read from the certificate of formation.' };
    const american = await read(MATTERS, register({ us_classification: said }, { asks_us_classification: true }));
    assert.match(american, /C corporation\s+Since May 1, 2024\./);
    assert.match(american, /Read from the certificate of formation\./);

    assert.match(await read(MATTERS, register({}, { asks_us_classification: true })), /Not recorded/);
    // The country alone says nothing to a screen.
    assert.doesNotMatch(await read(MATTERS, register(), { entity: { country_code: 'US' } }), /C corporation|Tax classification in the United States/);
});

/* ── In Arabic ────────────────────────────────────────────────────────────────────────── */

test('the three pages read in Arabic, with every figure held in place', async () => {
    const full = register({
        registrations: [registration({ authority: { id: 2, name: 'Example Tax Authority', name_ar: 'هيئة ضرائب (مثال)' } })],
        determinations: [answer()], domains: MANY, forms: [form()],
        findings: [{ code: 'x', severity: 'low', company_id: 1, company: 'First Trading', title: 'A difference', title_ar: 'فرق', detail: 'Checked to 2026-12-22.', detail_ar: 'فُحص حتى 2026-12-22 لشركة First Trading.', evidence: {} }],
    });

    for (const [path, expected] of [[PLAIN, /ضريبة القيمة المضافة، الكويت/], [STANDING, /سؤال واحد ينتظر مستشاراً/], [MATTERS, /غير مشمول/]]) {
        const text = await read(path, full, { locale: 'ar' }, (page) => assert.deepEqual(page.driftingFigures(), [], path));
        assert.match(text, expected);
        assert.deepEqual(text.match(/\b(?:legal|metric)\.[\w.]+|undefined/g) ?? [], [], 'no key is printed for its word');
    }
});
