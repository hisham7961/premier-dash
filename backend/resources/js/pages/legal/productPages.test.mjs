/*
 * Products and their markets, opened and read: that nothing reads as allowed which nobody recorded,
 * that a proposal is not a verdict, and that a person's details stay with those who may see them.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { legalEntities, legalChoices, productPriorities } from '../../testing/legal.mjs';
import { openPage } from '../../testing/openPage.mjs';
import { inOrder, times, visit } from '../../testing/visit.mjs';

const KUWAIT = { id: 1, code: 'KW', name: 'Kuwait', name_ar: 'الكويت' };
const OMAN = { id: 2, code: 'OM', name: 'Oman', name_ar: 'عُمان' };

const status = (over = {}) => ({
    status: 'registered', permits_marketing: true, reason: 'An approved registration is in force.', reason_ar: 'يوجد تسجيل معتمد نافذ.',
    caveats: [], expires_on: '2028-02-15', holder_name: 'Example holder', holder_is_recorded: true, ...over,
});

const requirement = (over = {}) => ({
    rule_id: 1, rule_key: 'fixture.product.first', rule_version_id: 11, title: 'Registration before sale', title_ar: 'التسجيل قبل البيع',
    subject: 'registration', requirement: 'market_registration', names: null, limit: null, unit: null, state: 'met',
    finding: 'held', finding_text: 'The document is in the file.', finding_text_ar: 'الوثيقة في الملف.', evidence: null, gaps: [], ...over,
});

/** What the reports say of a product beside its files: nothing sold and nothing held, and the reader may see it. */
const quantity = (value, over = {}) => ({ state: 'ok', value, meta: { units: ['Units'] }, ...over });
const sales = (over = {}) => ({ from: '2025-12-23', to: '2026-12-22', read_from: null, withheld: null, unread: [], ...over });
const traded = (over = {}) => ({ sold: quantity('0'), flag: null, country: null, stock: quantity('0'), warehouses: [], ...over });
const trade = (over = {}) => ({ sales: sales(), stock: { withheld: null }, countries: [], ...over });

const SAFETY = ['safety_assessment', 'safety_data_sheet', 'stability_report', 'challenge_test', 'clinical_evidence', 'hazard_and_warning_data', 'product_information_file'];

const classed = (over = {}) => ({
    id: 11, scheme: 'EXAMPLE', code: 'EX-1', source_version_id: 3, source: 'Example text', source_url: null, effective_from: null, effective_to: null,
    standing: 'now', replaced_by_id: null, taken_back_because: null, recorded_at: null, ...over,
});

const file = (over = {}) => ({
    data: {
        id: 7, product_id: 39, company_id: 1, legal_entity_id: 1, legal_entity: 'First Trading Company W.L.L.', role: 'importer', market: KUWAIT,
        status: status(), supports_selling: 'yes', restrictions: [], schemes_asked_for: [], classifications: [classed()],
        research: { state: 'researched', note: 'Read in the example register.', note_ar: 'قُرئ في السجل.', researched_at: '2026-12-01' },
        requirements: { researched: true, rows: [requirement()], outstanding: 0, ambiguous: [] },
        documents: [], parties: [], site_certification: { state: 'not_recorded', finding_text: 'No site.', finding_text_ar: 'لا موقع.', certificates: [] },
        formulation: null, label: { edition: null, languages: [], describes_the_current_formulation: null, reviewed_against: 0, findings: [], faces: [] },
        claims: [], safety: SAFETY.map((kind) => ({ kind, state: 'absent', document_id: null, reviewed_on: null, review_due_on: null, required_by: null, title: null, summary: null, reviewed_by: null, document: null })),
        expiry: [], tasks: [], parties_withheld: false, product: { id: 39, name: 'Example Hand Gel 50ml', reference: 'EX-39' },
        trade: { ...traded(), sales: sales(), stock_withheld: null }, ...over,
    },
});

const summary = (over = {}) => ({
    data: {
        as_of: '2026-12-22', products: 84, products_on_file: 1, files: 1, statuses: { registered: 1 }, expiring: [], expiring_total: 0, expiring_within_days: 90,
        open_recalls: 0, open_reports: 0, ...over,
    },
});
const paging = { total: 2, per_page: 25, current_page: 1, last_page: 1, from: 1, to: 2, sort: 'name', direction: 'asc' };
const products = {
    data: [
        { id: 39, name: 'Example Hand Gel 50ml', reference: 'EX-39', markets: [{ jurisdiction_id: 1, state: 'registered', files: [] }], sold_without: [] },
        { id: 40, name: 'Example Gauze', reference: 'EX-40', markets: [], sold_without: [] },
    ],
    meta: { ...paging, markets: [KUWAIT, OMAN], markets_total: 2, sales: sales() },
};

const READER = ['legal.view'];

const readFile = (answer, options, look, more = {}) => visit('/legal/products/files/7', { '/legal/product-files/7': answer, ...more }, options, look);

/* ── The list ─────────────────────────────────────────────────────────────────────────── */

test('a product nobody opened a file for is not recorded anywhere, and that is not called permission', async () => {
    const text = await visit('/legal/products', { '/legal/product-summary': summary(), '/legal/product-priorities': productPriorities(), '/legal/products': products });

    assert.match(text, /Products with a market file\n1/);
    assert.match(text, /83 are not recorded in any market\. That does not mean they may be sold\./);
    // One product is registered in one of two markets. The markets looked at are named under the list, and what is not named beside a product is not recorded.
    assert.match(text, /The markets looked at are Kuwait, Oman\. One that is not named beside a product is not recorded: no file of it is open there, and that is not permission to sell it\./);
    assert.doesNotMatch(text, /Oman\s*(Registered|Not recorded)/);
    assert.equal(text.match(/Kuwait\s*Registered$/gm).length, 1);
    assert.equal(times(text, 'Registered'), 2, 'the word over the count of files, and the one product');
    assert.doesNotMatch(text, /allowed|compliant/i);
});

test('the list is searched, narrowed and paged on the server, and a new question begins at the first page', async () => {
    const answers = {
        '/legal/product-summary': summary(),
        '/legal/product-priorities': productPriorities(),
        '/legal/products': { ...products, meta: { ...products.meta, total: 84, last_page: 4, current_page: 3 } },
        '/legal/choices/view': legalChoices(),
    };
    await visit('/legal/products?page=3', answers, {}, async (page) => {
        const last = (path = '/legal/products') => page.asked.filter((request) => request.path === path).at(-1).query;
        assert.equal(last().get('page'), '3');

        await page.click('Every country');
        await page.fill('Country', '2');
        await page.click('Apply');
        assert.deepEqual([last().get('jurisdiction_id'), last().get('page')], ['2', '1']);
        // What leads the page is about the same country as the list under it.
        assert.equal(last('/legal/product-summary').get('jurisdiction_id'), '2');
        assert.equal(last('/legal/product-priorities').get('jurisdiction_id'), '2');
        assert.match(page.text(), /Shown for\nOman/);
    });
});

/* ── Whose missing paper comes first ──────────────────────────────────────────────────── */

const lack = (over = {}) => ({ file_id: 7, market: KUWAIT, what: 'registration', status: 'no_record_held', state: null, expires_on: null, rule: null, ...over });
const outlook = (over = {}) => ({ company_id: 1, company: 'First Trading Company', per_day: '9.677', unit: 'boxes', order: '46.774', order_by: '2026-12-22', runs_out_on: '2026-12-28', ...over });
const sold = (over = {}) => ({ id: 39, name: 'Example Hand Gel 50ml', reference: 'EX-39', sales: { rank: 5, share: '6.9767' }, running_low: false, outlook: [], lacks: [], ...over });

/** One to order now, the one that sells most, and one that sells with no file at all. */
const lacking = (over = {}) => productPriorities({
    on_file: {
        total: 7,
        rows: [
            sold({ outlook: [outlook()], lacks: [lack(), lack({ what: 'licence', status: null, state: 'not_recorded', rule: { title: 'Fixture licence rule', title_ar: null, version_id: 3 } })] }),
            sold({ id: 40, name: 'Example Gauze', reference: null, sales: { rank: 1, share: '38.7597' }, outlook: [outlook({ per_day: '0.323', order: null, order_by: '2027-02-01', runs_out_on: null })], lacks: [lack({ file_id: 8, status: 'registration_incomplete', expires_on: '2026-03-31' })] }),
        ],
    },
    without_a_file: { total: 1, rows: [sold({ id: 41, name: 'Example Balm', reference: null, sales: { rank: 3, share: '15.5039' }, running_low: true })] },
    ...over,
});
const seeTo = (answer, options, look) => visit('/legal/products', { '/legal/product-summary': summary(), '/legal/products': products, '/legal/product-priorities': answer }, options, look);

test('what has to be ordered now comes first, and each product says why it stands there and what it lacks', async () => {
    const text = await seeTo(lacking(), {}, async (page) => {
        assert.deepEqual(page.all('a').filter((link) => /Kuwait/.test(link.text())).map((link) => link.props.href), ['/legal/products/files/7', '/legal/products/files/7', '/legal/products/files/8']);

        // The rest is asked for from the server, and the rows stay while it answers.
        await page.click('Show more');
        assert.equal(page.asked.filter(({ path }) => path === '/legal/product-priorities').at(-1).query.get('limit'), '50');
    });

    inOrder(
        text, 'What has to be ordered now comes first, then what sells most.',
        'Example Hand Gel 50ml', 'To be ordered now: 46.774 boxes', 'Expected to sell about 9.677 boxes a day', 'The stock lasts until Dec 28, 2026', 'Number 5 of 5 by sales, 6.98% of them',
        'No registration on file', 'Health licence', 'Not on file', 'Fixture licence rule',
        'Example Gauze', 'Number 1 of 5 by sales, 38.76% of them', 'Next order around Feb 1, 2027', 'Incomplete', 'Valid until Mar 31, 2026',
        'Sold or running low, without a market file', 'What a market asks of them is not known.', 'Example Balm', 'At or below its stock threshold',
        'Sales are the confirmed orders from Dec 23, 2025 to Dec 22, 2026.',
    );
});

test('a reader who may not see the figures is told so, and nothing on the page explains the order by them', async () => {
    const withheld = { en: 'What sells most is not shown to you here. It needs the permission “View sales”.', ar: 'لا يظهر لك هنا أي المنتجات أكثر مبيعاً.' };
    const text = await seeTo(lacking({
        sales: { from: '2025-12-23', to: '2026-12-22', ranked: 0, read_from: null, withheld }, purchases: { withheld },
        on_file: { total: 1, rows: [sold({ sales: null, running_low: null, lacks: [lack()] })] }, without_a_file: null,
    }), { permissions: READER });

    inOrder(text, 'What is furthest from being in order comes first.', 'Example Hand Gel 50ml', 'No registration on file', withheld.en, 'Products that sell without a market file are left out');
    assert.equal(times(text, withheld.en), 1);
    assert.doesNotMatch(text, /Why it stands here|by sales|No confirmed order|Every product sold/);
});

test('two Odoo accounts are two lists, and a company of several is named beside what is said of it', async () => {
    const text = await seeTo(productPriorities(
        { name: 'Example account A', on_file: { total: 1, rows: [sold({ lacks: [lack()] })] } },
        { name: 'Example account B', companies: ['Second Company', 'Third Company'], on_file: { total: 1, rows: [sold({ id: 51, name: 'Example Mask', outlook: [outlook({ company: 'Third Company' })], lacks: [lack()] })] } },
    ), {});

    inOrder(text, 'Example account A', 'Example Hand Gel 50ml', 'Example account B', 'Second Company, Third Company', 'Example Mask', 'Third Company\nTo be ordered now');
    assert.match(text, /Every product sold in the past year or running low has a market file\./);
});

/* ── One market file ──────────────────────────────────────────────────────────────────── */

test('a file leads with how it stands and why, and says whether it supports selling', async () => {
    const good = await readFile(file());
    // Whether it may be sold is what the page is opened for, so it comes before the reason.
    assert.match(good, /Selling here\nSupported\nAn approved registration is in force\.\nHow it stands\nRegistered\n/);

    const waiting = await readFile(file({ supports_selling: 'no', status: status({ status: 'registration_in_progress', permits_marketing: false, reason: 'The authority has not decided.', expires_on: null }) }));
    assert.match(waiting, /Selling here\nNot supported\nThe authority has not decided\.\nHow it stands\nWith the authority\n/);
    assert.doesNotMatch(waiting, /^Supported$/m);
});

test('a registration alone does not make the page say that the file supports selling', async () => {
    const open = await readFile(file({ supports_selling: 'not_yet', requirements: { researched: true, outstanding: 2, ambiguous: [], rows: [requirement({ state: 'not_met' })] } }));
    assert.match(open, /Selling here\nNot yet\n2 things this market asks for are still open, so the file does not support selling it here yet\.\nHow it stands\nRegistered\n/);
    assert.match(open, /An approved registration is in force\./);

    const unread = await readFile(file({ supports_selling: 'unknown', requirements: { researched: false, rows: [], outstanding: 0, ambiguous: [] } }));
    assert.match(unread, /Selling here\nNot known\nWhat else this market asks for is not known, so the file cannot say that it may be sold here\./);
    for (const text of [open, unread]) assert.doesNotMatch(text, /^Supported$/m);
});

test('what is still open comes first, and a market without a rule is unknown and not without requirements', async () => {
    const text = await readFile(file({
        requirements: {
            researched: true, outstanding: 1, ambiguous: [],
            rows: [requirement(), requirement({ rule_version_id: 12, title: 'Arabic on the label', subject: 'label_language', names: 'ar', state: 'not_met', finding_text: 'The label does not carry that language.' })],
        },
    }));
    assert.ok(text.indexOf('Arabic on the label') < text.indexOf('Registration before sale'));
    assert.match(text, /One is still open\./);

    const unread = await readFile(file({ requirements: { researched: false, rows: [], outstanding: 0, ambiguous: [] } }));
    assert.match(unread, /what it asks for is unknown\. That is not the same as asking for nothing/);
    assert.doesNotMatch(unread, /Nothing is open/);
});

test('a limit on importing stands above a status that would otherwise read as clear', async () => {
    const text = await readFile(file({
        restrictions: [{ id: 1, kind: 'quota', summary: 'Up to 20 a year', summary_ar: 'حتى 20 في السنة', quota_quantity: '20.0000', quota_unit: 'boxes', effective_from: '2026-01-01', effective_to: null, in_force: true, rule_version_id: 9, rule_title: 'Import quota', rule_title_ar: 'حصة' }],
    }));

    assert.ok(text.indexOf('Import quota') < text.indexOf('How it stands'));
});

test('an approval with no expiry on record does not read as one that never ends', async () => {
    const paper = { id: 1, kind: 'market_registration', status: 'approved', number: 'EX-REG-1', authority: 'Example authority', authority_ar: 'هيئة', expires_on: null, matches_the_current_version: 'version_binding_unknown', document: null };
    const text = await readFile(file({ documents: [paper, { ...paper, id: 2, status: 'submitted', number: 'EX-REG-2' }] }));

    assert.equal(times(text, 'No expiry recorded'), 1);
    assert.equal(times(text, 'It does not say which version'), 2);
});

/* ── A verdict ────────────────────────────────────────────────────────────────────────── */

const offer = (approval) => ({
    id: 5, verdict: 'prohibited', state: 'suggested', provenance: 'ai_proposed', confidence: null, reasoning: 'It names the same words.', rule_version_id: 13,
    rule_title: 'Claims about germs', rule_title_ar: 'ادعاءات', decided_at: null, approval,
});
const claimed = (approval) => file({
    requirements: { researched: true, outstanding: 0, ambiguous: [], rows: [requirement({ rule_version_id: 13, title: 'Claims about germs', subject: 'claim', requirement: 'prohibited', state: 'for_a_person' })] },
    claims: [{ claim_id: 3, text: 'Kills germs', text_ar: 'يقتل الجراثيم', verdict: 'not_researched', in_force: null, suggested: approval === undefined ? [] : [offer(approval)] }],
});

test('a proposed verdict is not the verdict, whoever or whatever proposed it', async () => {
    const text = await readFile(claimed(null));

    assert.match(text, /Kills germs\nNot decided here/);
    assert.match(text, /Suggested: Prohibited ?Suggested by a model/);
    assert.match(text, /Ask for approval/);
    // Carrying it out is not offered before somebody else has agreed.
    assert.doesNotMatch(text, /\nApprove\b/);
});

test('an approved request is carried out with its own number, and a waiting one only leads to where it is decided', async () => {
    const waiting = await readFile(claimed({ id: 47, status: 'pending' }));
    assert.match(waiting, /Request 47 is waiting for a decision\. ?Open Approvals/);
    assert.doesNotMatch(waiting, /Ask for approval/);

    await readFile(claimed({ id: 47, status: 'approved' }), {}, async (page) => {
        await page.click('Approve');
        await page.click('Approve');
        const sent = page.asked.find((request) => request.method === 'POST');
        assert.deepEqual([sent?.path, sent?.body], ['/legal/product-files/7/verdicts/5/approve', { approval_id: 47 }]);
    }, { 'POST /legal/product-files/7/verdicts/5/approve': file() });
});

test('a verdict is what the chosen rule says and cannot be typed', async () => {
    await readFile(claimed(), {}, async (page) => {
        await page.click('Propose a verdict: Kills germs');
        assert.match(page.text(), /Claims about germs: Prohibited/);
        await page.fill('Rule, and what it says', 13);
        await page.fill('Reasoning', 'The same words.');
        await page.click('Save');

        const sent = page.asked.find((request) => request.method === 'POST');
        assert.deepEqual(sent.body, { legal_rule_version_id: '13', reasoning: 'The same words.', verdict: 'prohibited' });
    }, { 'POST /legal/product-files/7/claims/3/verdicts': file() });
});

test('without a rule about it neither a verdict nor a limit can be recorded, and the page says so', async () => {
    const text = await readFile(file({ claims: [{ claim_id: 3, text: 'Kills germs', text_ar: 'يقتل الجراثيم', verdict: 'not_researched', in_force: null, suggested: [] }] }));

    assert.match(text, /No approved rule in force here decides on claims, so no verdict can be proposed\./);
    assert.match(text, /no approved rule in force here limits imports/i);
    assert.doesNotMatch(text, /Propose a verdict|Record a limit/);
});

/* ── Who may do what ──────────────────────────────────────────────────────────────────── */

test('somebody who may only read is offered nothing to press, and is told that names are withheld', async () => {
    const text = await readFile(file({
        parties_withheld: true,
        parties: [
            { id: 1, role: 'manufacturer', in_force: true, effective_from: '2025-01-01', effective_to: null, party: { id: 1, name: '••••', country_code: 'DE', registration_number: null, withheld: true }, site: null, document: null },
            { id: 2, role: 'authorised_representative', in_force: true, effective_from: '2025-01-01', effective_to: null, party: { id: 2, name: '••••', country_code: null, registration_number: null, withheld: true }, site: null, document: null },
        ],
        ...{ claims: claimed(null).data.claims },
    }), { permissions: READER });

    assert.match(text, /Names are withheld\. They need the permission to see sensitive parties\./);
    // The country and that a holder is on record stay; the mask itself is not something to read.
    inOrder(text, 'Who answers for it here', 'Registration holder', 'Withheld', 'Manufacturer', 'Germany', 'Since Jan 1, 2025', 'Authorised representative', 'Withheld');
    assert.doesNotMatch(text, /•/);
    for (const act of ['Update what is known', 'Add a document', 'Add a party', 'Record a label', 'Add a safety document', 'Ask for approval', 'Turn down']) {
        assert.doesNotMatch(text, new RegExp(act), act);
    }
});

/* ── A form ───────────────────────────────────────────────────────────────────────────── */

const label = file({ label: { edition: 2, languages: ['en'], describes_the_current_formulation: false, reviewed_against: 1, findings: [], faces: [{ id: 1, language: 'en', elements: ['product_name'], text: 'Example', product_formulation_id: null, document: null }] } });

test('a label is added to the edition there is or begins the next, and the server’s reasons stay on the form', async () => {
    await readFile(label, {}, async (page) => {
        assert.match(page.text(), /Label Edition 2/);
        assert.match(page.text(), /It describes an earlier composition than the current one\./);

        await page.click('Record a label');
        await page.click('Save');
        assert.match(page.text(), /Still needed: Language\./);
        assert.equal(page.asked.some((request) => request.method === 'POST'), false);

        await page.fill('Edition', 3);
        await page.fill('Language', 'ar');
        await page.click('Save');
        assert.deepEqual(page.asked.find((request) => request.method === 'POST').body, { version: '3', language: 'ar' });
        assert.match(page.text(), /Tick what the label shows or type its words\./);
    }, {
        '/legal/products/39': { data: { id: 39, name: 'Example Hand Gel 50ml', formulations: [] } },
        'POST /legal/product-files/7/labels': () => new Response(JSON.stringify({
            message: 'This was not saved.', message_ar: 'لم يُحفظ.', problems: ['say_what_the_label_shows'],
            details: [{ code: 'say_what_the_label_shows', en: 'Tick what the label shows or type its words.', ar: 'حدد ما يظهر على الملصق أو اكتب نصه.' }],
        }), { status: 422 }),
    });
});

/* ── A report of harm ─────────────────────────────────────────────────────────────────── */

// No approved rule asks for anything here, which the page says in the server's words.
const FOLLOWS = { duties: [], duties_note: { code: 'no_approved_rule_names_an_authority_or_a_day', en: 'No approved rule names an authority or a day for this.', ar: 'لا قاعدة معتمدة تسمّي جهة أو موعداً لذلك.' }, letters: [], tasks: [] };

const report = (over = {}) => ({
    data: {
        id: 1, reference: 'AE-2026-0001', legal_entity_id: 1, company_id: 1, jurisdiction_id: 1, product_id: 39, product: 'Example Hand Gel 50ml', market: 'Kuwait', market_ar: 'الكويت', reported_on: '2026-12-13', occurred_on: null,
        source: 'consumer', severity: 'serious', state: 'under_assessment', batch: 'LOT-1',
        personal: { reporter_name: 'Example Reporter', reporter_contact: 'x@example.test', patient_description: null, narrative: 'An invented account.', assessment: null },
        personal_withheld: false, may_move_to: ['assessed', 'closed'], is_closed: false, assessed_at: null, recalls: [], ...FOLLOWS, corrections: [], ...over,
    },
});
const MASKED = Object.fromEntries(['reporter_name', 'reporter_contact', 'patient_description', 'narrative', 'assessment'].map((key) => [key, '••••']));

test('a report says that it exists to everybody and who it is about only to those who may know', async () => {
    const shown = await visit('/legal/products/reports/1', { '/legal/product-adverse-events/1': report() });
    assert.match(shown, /What happened\nAn invented account\./);
    // What nobody recorded is one line, and not a row for each of them.
    assert.match(shown, /Not recorded\nWho was affected, Conclusion/);
    // The day it happened and the line under the person; the piece of what holds nothing yet has a name of its own.
    assert.equal(times(shown.replace('Not recorded yet', ''), 'Not recorded'), 2);
    assert.match(shown, /Move it on/);

    const withheld = await visit('/legal/products/reports/1', { '/legal/product-adverse-events/1': report({ personal: MASKED, personal_withheld: true }) }, { permissions: ['legal.view', 'legal.manage_obligations'] });
    assert.match(withheld, /Report AE-2026-0001/);
    assert.match(withheld, /Seeing them needs the permission for reports of harm, and every opening is logged\./);
    assert.doesNotMatch(withheld, /••••|Example Reporter|invented account|Move it on/);
});

/* ── A recall ─────────────────────────────────────────────────────────────────────────── */

const recall = (over = {}) => ({
    data: {
        id: 1, reference: 'RC-2026-0001', legal_entity_id: 1, company_id: 1, product_id: 39, product: 'Example Hand Gel 50ml', kind: 'recall', title: 'A torn seal', state: 'investigating',
        is_settled: false, opened_at: '2026-12-22T10:00:00+00:00', settled_at: null, markets: [KUWAIT], batches: [{ batch: 'LOT-1', in_the_books: true }, { batch: 'LOT-9', in_the_books: false }],
        reason: 'An invented reason.', may_move_to: ['acting', 'not_needed'], adverse_event: null,
        history: [
            { action: 'opened', from_state: null, to_state: 'open', note: 'An invented reason.', by: 'First Person', at: '2026-12-22T10:00:00+00:00' },
            { action: 'moved', from_state: 'open', to_state: 'investigating', note: 'Held back.', by: 'Second Person', at: '2026-12-22T11:00:00+00:00' },
        ],
        ...FOLLOWS, texts: [{ id: 4, audience: 'customers', language: 'en', body: 'Please stop using it.', state: 'draft', approved_by: null, approved_at: null, approval: null }],
        transmission: 'blocked', transmission_note: 'This platform sends nothing.', transmission_note_ar: 'هذه المنصة لا ترسل شيئاً.', ...over,
    },
});

test('a case tells its whole story, names a batch the books do not hold, and says that nothing is sent', async () => {
    const text = await visit('/legal/products/recalls/1', { '/legal/product-recalls/1': recall(), '/legal/products/39/batches': batches() });

    // What can still be held back is the stock of its own batches, and what went out of them is said to be unknown.
    assert.match(text, /Still with us of its batches\nLOT-1\b/);
    assert.match(text, /1,719/);

    assert.match(text, /The books hold no batch named LOT-9 for this product\./);
    assert.doesNotMatch(text, /no batch named LOT-1 /);
    assert.match(text, /This platform sends nothing\./);
    assert.match(text, /Moved from Open to Investigating\nHeld back\.\nSecond Person/);
    assert.ok(text.indexOf('Moved from Open') < text.indexOf('First Person'), 'the latest decision first');
    assert.doesNotMatch(text, /\bSend\b/);
});

test('work is offered only to those who can open the case, and a closed case takes no more of it', async () => {
    await visit('/legal/products/recalls/1', {
        '/legal/product-recalls/1': recall(),
        '/legal/products/39/batches': batches(),
        '/legal/tasks/people': (request) => { assert.deepEqual(['kind', 'company'].map((key) => request.query.get(key)), ['recall_action', '1']); return { data: [{ id: 8, name: 'Third Person' }] }; },
        'POST /legal/product-recalls/1/tasks': recall(),
    }, {}, async (page) => {
        await page.click('Add a task');
        await page.fill('Task', 'Call the distributor');
        await page.fill('Responsible', 8);
        await page.click('Save');
        assert.deepEqual(page.asked.find((request) => request.method === 'POST').body, { title: 'Call the distributor', responsible_user_id: '8' });
    });

    const closed = await visit('/legal/products/recalls/1', { '/legal/product-recalls/1': recall({ is_settled: true, state: 'closed', may_move_to: [] }), '/legal/products/39/batches': batches() });
    assert.doesNotMatch(closed, /Add a task|Draft a text|Move the case on|Ask for approval/);
});

/* ── On the product's own page ────────────────────────────────────────────────────────── */

const inTheBooks = { '/products/39': { data: { id: 39, name: 'Example Hand Gel 50ml', sku: 'EX-39', active: true, currency: 'KWD', performance: { state: 'unavailable', reason: 'not_permitted' } }, meta: {} } };
const aboutIt = (files) => ({ '/legal/products/39': { data: { id: 39, name: 'Example Hand Gel 50ml', files, trade: trade() } } });

test('a product’s own page says where it stands in each market, and leads to the file', async () => {
    const held = { id: 7, role: 'importer', market: KUWAIT, status: status(), next_expiry: { what: 'document', id: 1, kind: 'market_registration', on: '2027-01-24', days: 33 }, trade: traded() };
    const text = await visit('/products/39', { ...inTheBooks, ...aboutIt([held]) }, {}, (page) => {
        assert.ok(page.all('a').some((link) => link.props.href === '/legal/products/files/7'));
    });
    assert.match(text, /Kuwait\nImporter\nRegistered\n33 days ?Market registration/);

    const unknown = await visit('/products/39', { ...inTheBooks, ...aboutIt([]) });
    assert.match(unknown, /This product is not recorded in any market\. That does not mean it may be sold\./);
});

test('somebody without the legal center is not asked about it on the product’s page', async () => {
    const text = await visit('/products/39', inTheBooks, { permissions: ['products.view'] }, (page) => {
        assert.equal(page.asked.some((request) => request.path.startsWith('/legal/')), false);
    });

    assert.doesNotMatch(text, /Market files|not recorded in any market/);
});

/* ── One product, and the businesses behind it ────────────────────────────────────────── */

const place = { id: 5, code: 'KW', name: 'Kuwait', name_ar: 'الكويت' };
const version = (number, over = {}) => ({
    id: number, version: number, reason: number === 1 ? null : 'Less fragrance.', recorded_at: '2026-03-01T09:00:00+00:00', recorded_by: 'Owner', legal_entity_id: 1, legal_document_id: null, is_current: number === 2,
    ingredients: [{ name: 'Example fragrance', identifier: null, purpose: null, percentage: number === 1 ? '1.200000' : '0.800000' }], ...over,
});
const whole = {
    data: {
        id: 39, name: 'Example Hand Gel 50ml', reference: 'EX-39', barcode: null, brand: null, category: 'Consumables', company_id: 1, odoo_connection_id: 1,
        files: [{ id: 7, product_id: 39, company_id: 1, legal_entity_id: 1, legal_entity: 'First Trading', role: 'importer', market: place, status: status(), restrictions: [], next_expiry: { what: 'safety_document', id: 1, kind: 'safety_data_sheet', on: '2026-12-02', days: -20 }, trade: traded() }],
        formulations: [version(2), version(1)],
        claims: [{ id: 3, legal_entity_id: 1, text: 'Gentle on the skin', text_ar: 'لطيف على البشرة', retired_at: null, markets: [{ file_id: 7, jurisdiction_id: 5, verdict: 'not_researched' }] }],
        adverse_events: [], recalls: [], trade: trade(),
    },
};
const batches = (over) => ({ data: { state: 'tracked', state_text: null, state_text_ar: null, batches: [{ id: 1, name: 'LOT-1', expires_on: '2027-08-23', on_hand: '1719.0000', places: [{ location: 'WH2/Returns', quantity: '1719.0000' }], recalls: [] }], history: { available: false, reason: 'not_mirrored', text: 'How a batch moved is not copied here.', text_ar: 'لا يُنسخ هنا مسار الدفعة.' }, ...over } });
const openProduct = (answers = {}, options, look) => visit('/legal/products/39', { '/legal/products/39': whole, '/legal/products/39/batches': batches(), ...answers }, options, look);

test('one product shows its markets, what it is made of now and before, and where each batch is', async () => {
    const text = await openProduct();

    inOrder(text, 'Example Hand Gel 50ml', 'Files in force', 'Kuwait', 'Importer', 'Registered', 'Next to run out', 'Safety data sheet', 'Kuwait', '20 days ago');
    inOrder(text, 'Composition', 'Example fragrance', '0.8%', 'Earlier versions', 'Version 1', 'Version 2');
    inOrder(text, 'Gentle on the skin', 'Not decided here', 'Kuwait', 'LOT-1', '1,719', 'How a batch moved is not copied here.');
    assert.match(text, /Sales and stock/);
});

test('an account that does not track batches says so, and is not shown as a product without any', async () => {
    const text = await openProduct({ '/legal/products/39/batches': batches({ state: 'batch_tracking_is_not_enabled_for_this_account', state_text: 'Batches are not switched on in these books.', state_text_ar: 'تتبع الدفعات غير مفعَّل في هذه الدفاتر.', batches: [] }) });

    assert.match(text, /Batches are not switched on in these books\./);
});

const maker = (over = {}) => ({
    id: 1, name: 'Example Manufacturing GmbH', country_code: 'DE', registration_number: 'EX-HRB-1', withheld: false, legal_entity_id: 1, company_id: 1,
    sites: [{ id: 2, product_party_id: 1, name: 'Example plant 2', address: 'Example street 2', country_code: 'DE', withheld: false,
        certificates: [{ id: 4, kind: 'good_manufacturing_practice', standard_reference: 'EXAMPLE-GMP', number: 'GMP-77', issued_by: 'Example body', scope: null, issued_on: null, expires_on: '2027-02-18', withdrawn_on: null, in_force: true, document: null }] }], ...over,
});
const makers = (rows, meta = {}) => ({ '/legal/product-parties': { data: rows, meta: { total: rows.length, per_page: 25, current_page: 1, last_page: 1, names_withheld: false, search_ignored: false, ...meta } } });

test('a maker is one record with its sites and what each is certified for', async () => {
    const text = await visit('/legal/products/parties', makers([maker()]));

    inOrder(text, 'Example Manufacturing GmbH', 'Germany', 'EX-HRB-1', 'Example plant 2', 'Example street 2', 'EXAMPLE-GMP', 'In force');
});

test('a maker can be added where the list of them did not come', async () => {
    const failed = { '/legal/product-parties': () => new Response('{}', { status: 500 }) };
    const acts = async (permissions) => {
        let found = null;
        await visit('/legal/products/parties', failed, permissions ? { permissions } : {}, (page) => { found = page.all('button').map((one) => one.text().trim()).filter((words) => words === 'Record a party').length; });

        return found;
    };

    assert.equal(await acts(), 1);
    assert.equal(await acts(READER), 0);
});

test('a maker whose name is withheld is shown by its country, and cannot be searched for by name', async () => {
    const hidden = maker({ name: '•••', registration_number: '•••', withheld: true });
    hidden.sites[0] = { ...hidden.sites[0], name: '•••', address: '•••', withheld: true };

    await visit('/legal/products/parties', makers([hidden, maker({ id: 9, name: '•••', country_code: null, registration_number: null, withheld: true, sites: [] })], { names_withheld: true }), { permissions: READER }, async (page) => {
        inOrder(page.text(), 'Germany', 'Site in Germany', 'EXAMPLE-GMP', 'Withheld', 'Names are withheld.');
        assert.doesNotMatch(page.text(), /•|Search|Add a site/);
    });
});

/* ── In Arabic, and when it is not there ──────────────────────────────────────────────── */

test('every page reads in Arabic, with its figures where they were written', async () => {
    const pages = [
        ['/legal/products', { '/legal/product-summary': summary({ expiring: [{ what: 'document', id: 1, kind: 'market_registration', on: '2026-12-10', days: -12, file_id: 7, product_id: 39, product: 'Example Hand Gel 50ml', market: 'Kuwait', market_ar: 'الكويت', role: 'importer' }], expiring_total: 1 }), '/legal/product-priorities': lacking(), '/legal/products': products }, /منذ 12 يوماً/],
        ['/legal/products/files/7', { '/legal/product-files/7': file({ requirements: { researched: true, outstanding: 2, ambiguous: [], rows: [requirement({ subject: 'ingredient', names: 'Example fragrance', limit: '1.000000', unit: 'percent' })] } }) }, /مطلبان ما زالا مفتوحين/],
        ['/legal/products/recalls/1', { '/legal/product-recalls/1': recall(), '/legal/products/39/batches': batches() }, /لا توجد في الدفاتر دفعة باسم LOT-9 لهذا المنتج/],
        ['/legal/products/reports/1', { '/legal/product-adverse-events/1': report() }, /البلاغ AE-2026-0001/],
        ['/legal/products/39', { '/legal/products/39': whole, '/legal/products/39/batches': batches() }, /المنتج: \S*Example Hand Gel 50ml/],
        ['/legal/products/parties', makers([maker()]), /سارية/],
    ];

    for (const [path, answers, says] of pages) {
        const text = await visit(path, answers, { locale: 'ar' }, async (page) => assert.deepEqual(page.driftingFigures(), [], path));
        assert.match(text, says);
        assert.doesNotMatch(text, /[٠-٩]|legal\.\w+\./, `${path} uses Western digits and has every word`);
    }
});

test('a file of another company says that it is not here, and not that something broke', async () => {
    const text = await readFile(() => new Response('{}', { status: 404 }));

    assert.match(text, /This market file is not here/);
    assert.match(text, /a company that is not selected above/);
});

test('the page of a lot leads to a case with its article, its batch and where it was seen, and nothing is sent by itself', async () => {
    const sent = [];
    const page = await openPage('/legal/products/recalls?new=1&entity=1&product=39&batch=L-1', { permissions: ['legal.view', 'legal.manage_obligations'], answers: { '/legal/entities': legalEntities(), '/legal/jurisdictions': { data: [KUWAIT] }, '/legal/products/39': { data: { id: 39, name: 'Example Hand Gel 50ml' } }, '/legal/product-recalls': { data: [], meta: { current_page: 1, last_page: 1, total: 0 } }, 'POST /legal/product-recalls': ({ body }) => { sent.push(body); return { data: { id: 1 } }; } } });
    const reason = page.all('textarea').map((one) => String(one.value ?? one._value ?? one.props.value)).join(' ');
    assert.match(reason, /Lot L-1\. Where its pieces lie/);
    assert.deepEqual(sent, []);
    page.close();
});
