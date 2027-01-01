/*
 * What crosses a border, opened and read: that an address is not an export, that a rule and not
 * this page answers a question of tax, that two ledgers are set side by side and never netted, and
 * that a treaty nobody looked for is not a treaty that does not exist.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { legalChoices, legalEntities, estimate, money, unavailable } from '../../testing/legal.mjs';
import { useNarrow } from '../../composables/useNarrow.js';
import { inOrder, press, times, visit, written } from '../../testing/visit.mjs';

const KUWAIT = { id: 1, code: 'KW', level: 'country', country_code: 'KW', name: 'Kuwait', name_ar: 'الكويت' };
const EMIRATES = { id: 2, code: 'AE', level: 'country', country_code: 'AE', name: 'United Arab Emirates', name_ar: 'الإمارات العربية المتحدة' };
const PLACES = { '/legal/jurisdictions': { data: [KUWAIT, EMIRATES] } };
const sum = (amount, currency = 'KWD') => ({ amount, currency, decimals: 3 });
const note = { note: 'What the page rests on.', note_ar: 'ما تستند إليه الصفحة.' };
const stamp = (over = {}) => ({ provenance: 'verified', is_confirmed: true, effective_from: '2026-01-01', effective_to: null, source_note: null, ...over });
const read = (path, answers, options = {}, look = undefined) => visit(`/legal/cross-border${path}`, { '/legal/entities': legalEntities({ jurisdiction: KUWAIT }), ...answers }, options, look);
const refused = () => new Response(JSON.stringify({ message: 'No.' }), { status: 403, headers: { 'Content-Type': 'application/json' } });

const answered = (question, over = {}) => ({
    id: 5, question, about: { type: 'invoice', id: 41 }, status: 'determined', outcome: null, jurisdiction_id: 1, jurisdiction: KUWAIT, rule_version_id: 33, treaty_version_id: null,
    reasons: [], reviewer: null, rules: [], facts_used: [], as_of: '2026-11-10', determined_at: null, engine_version: '1', is_current: true, conclusion: null, ...over,
});

/* ── Supplies ─────────────────────────────────────────────────────────────────────────── */

const nowhere = { supplier_country: null, customer_country: null, storage_country: null, dispatch_country: null, destination_country: null };
const outline = (id, over = {}) => ({
    about: 'invoice', id, moves: null, direction: 'undetermined', missing: ['supply_kind'], countries: { ...nowhere, supplier_country: 'KW', customer_country: 'AE' },
    document: { name: `INV/SYN/${id}`, type: 'out_invoice', date: '2026-11-10', company: { id: 1, name: 'First Trading' }, counterparty: 'Example Buyer', amount: sum('1250.500') },
    is_described: false, is_confirmed: false, answers: [], obligations: 0, ...over,
});
const supplies = (rows, over = {}) => ({
    data: rows, classes: [],
    meta: {
        total: rows.length, per_page: 25, current_page: 1, last_page: 1, from: '2026-10-01', to: '2026-12-31',
        directions: { export: 0, import: 0, domestic: 0, between_other_countries: 0, undetermined: rows.length },
        same_country: 7, companies: 1, books_are_whole: true, names_withheld: false, amounts_withheld: false, ...note, ...over,
    },
});

test('a customer’s address abroad does not make a sale an export, and what crossed no border is counted', async () => {
    const text = await read('', { '/legal/entities/1/crossings': supplies([outline(41)]) });

    assert.match(text, /Supplies whose direction is not settled\n1/);
    assert.match(text, /Export, import, inside one country, between other countries: none/);
    inOrder(text, 'INV/SYN/41', 'Customer invoice', 'Example Buyer', 'Between Kuwait and United Arab Emirates', 'Not settled', '1,250.500');
    assert.match(text, /7 more are between two parties in one country and are not listed\./);
});

test('the list is searched, narrowed and paged on the server', async () => {
    const first = supplies([outline(41)], { total: 60, last_page: 3 });
    await read('', { '/legal/entities/1/crossings': first }, {}, async (page) => {
        await page.fill('Direction', 'export');
        await page.click('Next');

        const asked = page.asked.filter(({ path }) => path.endsWith('/crossings')).map(({ query }) => [query.get('direction'), query.get('page')]);
        assert.deepEqual(asked, [[null, '1'], ['export', '1'], ['export', '2']]);
    });
});

test('names and amounts somebody may not see are said to be withheld, and are not shown as nothing', async () => {
    const hidden = outline(41, { document: { ...outline(41).document, counterparty: null, amount: null } });
    const text = await read('', { '/legal/entities/1/crossings': supplies([hidden], { names_withheld: true, amounts_withheld: true }) });

    /* Each is said once and not in every row, and neither has a column of dashes. */
    assert.match(text, /Names are withheld\./);
    assert.match(text, /Amounts are withheld\./);
    assert.doesNotMatch(text, /0\.000|Not recorded|\nAmount\n|\nOther side\n/);
});

const supply = (over = {}) => ({
    data: {
        ...outline(41, { moves: 'goods', missing: ['destination_country'], is_described: true, countries: { ...nowhere, supplier_country: 'KW', customer_country: 'AE', dispatch_country: 'KW' } }),
        title: null, record_kind: 'supply', on: '2026-11-10', stated_place: null,
        values: [
            { field: 'supply_kind', value: 'goods', source: { table: 'cross_border_facts', id: 3, provenance: 'asserted' } },
            { field: 'supplier_country', value: 'KW', source: { table: 'legal_entities', id: 1, provenance: 'verified' } },
            { field: 'destination_country', value: null, source: null },
        ],
        description: { id: 3, supply_kind: 'goods', supplier_country: 'KW', customer_country: 'AE', storage_country: null, dispatch_country: 'KW', destination_country: null, customer_is_a_business: true, data_category: null, place_of_supply_country: null, ...stamp({ provenance: 'asserted', is_confirmed: false }) },
        proposals: [], earlier: [], products: [{ product_id: 9, name: 'Synthetic Cream 50 ml', reference: 'SYN-9', books_type: 'consu', classification: null }],
        questions: ['place_of_supply', 'customs_and_origin'],
        answers: [
            answered('place_of_supply', { outcome: 'KW', rules: [{ rule_version_id: 33, title: 'Where goods leave from', title_ar: 'من حيث تُشحن', version_label: '2026.1', jurisdiction: KUWAIT, answer: 'yes', says: 'dispatch_country', names: null, about: null, gaps: [] }] }),
            answered('customs_and_origin', {
                status: 'undetermined', jurisdiction: null, jurisdiction_id: null,
                reasons: [{ key: 'something_is_not_recorded', names: ['destination_country'], text: 'Not recorded yet: where it was sent to.', text_ar: 'لم يُسجَّل بعد: البلد الذي أُرسل إليه.' }],
                reviewer: { permission: 'legal.manage_obligations', label: 'Manage obligations', label_ar: 'إدارة الالتزامات' },
            }),
        ],
        obligations: [], ...over,
    },
    meta: { legal_entity_id: 1, ...note },
});

test('each question has its own answer: one the rules settled, and one that says what is missing and whose it is', async () => {
    const text = await read('/documents/41', { '/legal/entities/1/crossings/documents/41': supply() });

    inOrder(text, 'Where it is taxed', 'Settled by the rules', 'Kuwait', 'Where goods leave from', 'Covers this case');
    inOrder(text, 'Customs and origin', 'Not settled', 'No answer yet', 'Not recorded yet: where it was sent to.', 'For somebody who may: Manage obligations.');
    // What a person recorded and what the books say are told apart, and a blank stays unknown.
    inOrder(text, 'Sent to', 'Not known', 'What moves', 'Goods', 'Recorded by a person', 'Supplier in', 'Kuwait', 'From the books', 'Stored in', 'Not known');
    inOrder(text, 'Synthetic Cream 50 ml', 'Not classified');
    assert.match(text, /None\. A duty follows only from an approved rule of the country concerned\./);
});

test('a description is corrected with what is known, and the rules are asked by somebody', async () => {
    await read('/documents/41', {
        '/legal/entities/1/crossings/documents/41': supply(),
        'POST /legal/entities/1/crossings/documents/41/description': supply(),
        'POST /legal/entities/1/crossings/documents/41/determination': supply(),
        ...PLACES,
    }, {}, async (page) => {
        await page.click('Correct the description');
        await page.fill('Sent to', 'AE');
        await page.click('Save');
        await page.click('Ask the rules again');

        const [described, asked] = written(page);
        assert.equal(described[0], 'POST /legal/entities/1/crossings/documents/41/description');
        assert.equal(described[1].destination_country, 'AE');
        assert.equal(described[1].storage_country ?? null, null);
        assert.equal(asked[0], 'POST /legal/entities/1/crossings/documents/41/determination');
    });
});

test('what a model suggested stands apart, and is accepted or left out by a person', async () => {
    const suggestion = { ...supply().data.description, id: 8, destination_country: 'AE', provenance: 'ai_proposed', is_confirmed: false };
    await read('/documents/41', {
        '/legal/entities/1/crossings/documents/41': supply({ proposals: [suggestion] }),
        'POST /legal/entities/1/crossings/records/8/confirmation': supply(),
        'POST /legal/entities/1/crossings/records/8/end': supply(),
    }, {}, async (page) => {
        inOrder(page.text(), 'Suggested by a model', 'No rule reads a suggestion until a person accepts it.');

        await page.click('Accept');
        await page.fill('Checked against', 'Bill of lading SYN-2');
        await press(page, 'Confirm');
        await page.click('Leave out');
        await press(page, 'Leave out');

        const [accepted, left] = written(page);
        assert.deepEqual(accepted, ['POST /legal/entities/1/crossings/records/8/confirmation', { checked_against: 'Bill of lading SYN-2' }]);
        assert.equal(left[0], 'POST /legal/entities/1/crossings/records/8/end');
    });
});

test('an invoice leads to what crossed a border with it, for those who may open the center', async () => {
    const invoice = { data: { id: 41, number: 'INV/SYN/41', company_id: 1, state: 'posted', move_type: 'out_invoice', payment_state: 'paid', items: [], currency: 'KWD', currency_decimals: 3 } };
    const open = (permissions) => visit('/invoices/41', { '/invoices/41': invoice }, { permissions });

    assert.match(await open(['finance.view', 'sales.view', 'legal.view']), /What crossed a border, and what the rules say/);
    assert.doesNotMatch(await open(['finance.view', 'sales.view']), /What crossed a border/);
});

test('a supply leads back to the document it was read from, for those who may open the books', async () => {
    const open = (permissions) => read('/documents/41', { '/legal/entities/1/crossings/documents/41': supply() }, { permissions });

    assert.match(await open(['legal.view', 'finance.view']), /The document as the books hold it/);
    assert.doesNotMatch(await open(['legal.view']), /The document as the books hold it/);
});

/* ── What is sold ─────────────────────────────────────────────────────────────────────── */

const sold = (classification) => ({ product_id: 9, name: 'Synthetic Cream 50 ml', reference: 'SYN-9', books_type: 'combo', classification });
const kinds = (rows) => ({ data: rows, meta: { total: rows.length, per_page: 25, current_page: 1, last_page: 1, as_of: '2026-12-22', classified: rows.filter((row) => row.classification).length, ...note } });

test('an entity whose books hold no product is said to have none, and only a search that finds nothing says so', async () => {
    const path = '/legal/entities/1/crossings/classifications';
    const none = await read('/classifications', { [path]: kinds([]) });
    assert.match(none, /No products\./);
    assert.doesNotMatch(none, /Nothing matches this search|Name or reference/);

    assert.match(await read('/classifications?search=zz', { [path]: kinds([]) }), /Nothing matches this search/);

    await read('/classifications', { [path]: kinds([sold(null)]) }, {}, async (page) => {
        inOrder(page.text(), 'What each one is', 'Show', 'Everything sold', 'Synthetic Cream 50 ml');
        await page.fill('Show', 'classified');
        assert.ok(page.asked.some((one) => one.path === path && one.query.get('only') === 'classified'));
    });
});

test('the type in the books is not what something is for tax, and a classification says what it rests on', async () => {
    const path = '/legal/entities/1/crossings/classifications';
    const text = await read('/classifications', { [path]: kinds([sold(null)]) });
    assert.match(text, /Products with a kind on record\n0/);
    inOrder(text, 'Synthetic Cream 50 ml', 'Combination', 'Not classified');

    await read('/classifications', { [path]: kinds([sold(null)]), [`POST ${path}`]: kinds([]), '/legal/choices/accepted-texts': { data: [], meta: { has_more: false } } }, {}, async (page) => {
        await page.click('Classify');
        await page.fill('For tax and customs', 'goods');
        await page.fill('Rests on', 'The customs tariff, heading SYN');
        await page.click('Save');

        const [[address, body]] = written(page);
        assert.equal(address, `POST ${path}`);
        assert.deepEqual([body.product_id, body.kind, body.basis], [9, 'goods', 'The customs tariff, heading SYN']);
    });
});

/* ── Presence abroad ──────────────────────────────────────────────────────────────────── */

const team = { id: 1, jurisdiction_id: 2, kind: 'personnel', description: 'Sales team', legal_entity_establishment_id: null, has_premises: null, personnel_count: 4, days_present: 190, agent_concludes_contracts: null, ...stamp({ provenance: 'asserted', is_confirmed: false }) };
const exposed = (over = {}) => answered('permanent_establishment', {
    id: 8, about: { type: 'country', id: 2 }, status: 'review_required', outcome: 'exposure_indicated', jurisdiction: EMIRATES, jurisdiction_id: 2,
    reasons: [{ key: 'a_rule_indicates_exposure', names: [], text: 'Whether an establishment exists is for a qualified adviser to say.', text_ar: 'أما وجود منشأة دائمة فيقرره مستشار مؤهل.' }],
    reviewer: { permission: 'legal.approve_actions', label: 'Approve external legal actions', label_ar: 'اعتماد الإجراءات القانونية الخارجية' }, approval: null, ...over,
});
const presences = (answer = exposed(), over = {}) => ({
    data: [{ jurisdiction: EMIRATES, presences: [team], premises: [], answer, obligations: [] }],
    meta: { as_of: '2026-12-22', countries: 1, not_asked: answer === null ? 1 : 0, to_review: answer === null ? 0 : 1, proposals: [], ...note, ...over },
});

test('a rule indicates exposure and never says that there is an establishment', async () => {
    const text = await read('/presence', { '/legal/entities/1/presences': presences() });

    assert.match(text, /Countries for an adviser to look at\n1/);
    inOrder(text, 'A taxable presence', 'Needs a person', 'A rule indicates exposure', 'for a qualified adviser to say', 'People working there: Sales team', '4 people', '190 days there');
    // Nobody recorded whether there are premises or who signs, so neither is said.
    assert.doesNotMatch(text, /No premises|Signs|There is (an|no) establishment/);
});

test('a country nobody asked the rules about says so, and is not one with no exposure', async () => {
    const text = await read('/presence', { '/legal/entities/1/presences': presences(null) });

    assert.match(text, /Nobody has asked the rules about this yet\./);
    assert.doesNotMatch(text, /no exposure/i);
});

test('a conclusion is asked for in its own words, and recorded only with the approval of those words', async () => {
    const path = '/legal/entities/1/presences';
    const words = async (page, then) => {
        await page.fill('Conclusion', 'not_established');
        await page.fill('Reasons', 'The adviser found no fixed place.');
        await press(page, then);
    };

    await read('/presence', { [path]: presences(), [`POST ${path}/answers/8/conclusion-request`]: { data: { approval_id: 77 } } }, {}, async (page) => {
        await page.click('Ask for approval');
        await words(page, 'Send the request');
        assert.deepEqual(written(page), [[`POST ${path}/answers/8/conclusion-request`, { conclusion: 'not_established', why: 'The adviser found no fixed place.' }]]);
    });

    const approved = { id: 77, status: 'approved', asked: { conclusion: 'not_established', why: 'The adviser found no fixed place.' } };
    await read('/presence', { [path]: presences(exposed({ approval: approved })), [`POST ${path}/answers/8/conclusion`]: presences() }, {}, async (page) => {
        await page.click('Record the conclusion');
        assert.match(page.text(), /What was approved: There is no establishment\..*The adviser found no fixed place\./s);
        await press(page, 'Record the conclusion');
        assert.deepEqual(written(page), [[`POST ${path}/answers/8/conclusion`, { conclusion: 'not_established', why: 'The adviser found no fixed place.', approval_id: 77 }]]);
    });
});

/* ── Related parties ──────────────────────────────────────────────────────────────────── */

const party = (over = {}) => ({
    id: 6, name: 'Second Trading FZ', name_withheld: false, basis: 'common_ownership', basis_note: null, counterparty: { id: 30, name: 'Second Trading FZ', country_code: 'AE', odoo_connection_id: 1 },
    entity: { id: 2, name: 'Second Trading FZ', name_ar: 'الثانية للتجارة' }, link: { id: 1, state: 'in_force' }, legal_document_id: null, stands: true, recorded_by: 'Owner', ...stamp(),
    facts: [{ id: 4, kind: 'tax_residency', country_code: 'AE', holds: null, withheld: false, legal_document_id: null, ...stamp() }],
    dealings: [{ flow: 'sold', currency: 'KWD', count: 2, amount: sum('3150.000') }], ...over,
});
const register = (rows = [party()]) => ({ data: rows, meta: { from: '2026-10-01', to: '2026-12-31', books_are_whole: true, names_withheld: false, amounts_withheld: false, proposals: [], bases: [], ...note } });

const entry = (id, name, amount, over = {}) => ({ what: 'document', id, name, reference: null, on: '2026-11-26', reverses: false, state: 'posted', company: { id: 1, name: 'First Trading' }, amount: sum(amount), ...over });
const books = (recorded, count) => [{ odoo_connection: { id: 1, name: 'Primary' }, currency: 'KWD', count, recorded: sum(recorded), unmatched_count: 0, unmatched: sum('0.000') }];
const flow = (name, over = {}) => ({ flow: name, ours: [], theirs: [], differences: [], to_look_at: 0, total: 0, rows: [], ...over });
const ledgers = (over = {}) => ({
    data: {
        other_side: { is_open: true, entity: { id: 2 }, link_id: 1, purpose: 'Agree the balances', since: '2026-01-01' }, not_known: [],
        flows: [
            flow('sold', {
                ours: books('4980.000', 2), theirs: books('1890.000', 1), differences: [{ currency: 'KWD', difference: money('3090.000') }], to_look_at: 2, total: 3,
                rows: [
                    { ours: entry(51, 'INV/SYN/51', '3000.000'), theirs: null, basis: null, link_id: null, why: ['not_found_on_the_other_side'] },
                    { ours: entry(52, 'INV/SYN/52', '1980.000'), theirs: entry(72, 'BILL/SYN/72', '1890.000'), basis: 'same_reference', link_id: null, why: ['the_amounts_differ'] },
                    { ours: null, theirs: entry(73, 'BILL/SYN/73', '3000.000'), basis: null, link_id: null, why: ['not_found_on_this_side'] },
                ],
            }),
            flow('bought'), flow('received'), flow('paid'),
        ], ...over,
    },
    meta: { from: '2026-10-01', to: '2026-12-31', books_are_whole: true, amounts_withheld: false, ...note },
});
const PARTY = '/legal/entities/1/related-parties';

test('what is on record about a party is said where the two ledgers did not come', async () => {
    const answers = { [`${PARTY}/6/ledgers`]: () => new Response('{}', { status: 500 }), [PARTY]: register() };

    await read('/related-parties/6', answers, {}, (page) => {
        inOrder(page.text(), 'Something went wrong', 'The declaration', 'Common ownership', 'United Arab Emirates');
        const acts = page.all('button').map((one) => one.text().trim());
        assert.ok(acts.includes('Correct the entry') && acts.includes('Record a fact'), `${acts}`);
    });
});

test('the two ledgers stand side by side with their difference, and nothing is taken away from either', async () => {
    const text = await read('/related-parties/6', { [`${PARTY}/6/ledgers`]: ledgers(), [PARTY]: register() });

    assert.match(text, /Entries that do not agree\n2/);
    inOrder(text, 'The two ledgers', 'Sold to them', '4,980.000', '2 entries', '1,890.000', '1 entry', '3,090.000');
    inOrder(text, 'What does not agree', 'INV/SYN/51', 'Not found', 'Nothing like it was found on the other side.', 'INV/SYN/52', '1,980.000', 'BILL/SYN/72', '1,890.000', 'The amounts differ.', 'One quotes the other’s number');
    // A movement neither side recorded is not a row of noughts.
    assert.doesNotMatch(text, /Bought from them|Paid to them/);
});

test('the other end of an entry is chosen by a person among the entries that miss one', async () => {
    await read('/related-parties/6', { [`${PARTY}/6/ledgers`]: ledgers(), [PARTY]: register(), [`POST ${PARTY}/6/pairs`]: ledgers() }, {}, async (page) => {
        await page.click('Pair it');
        await page.fill('The other end', '73');
        await press(page, 'Pair it');

        assert.deepEqual(written(page), [[`POST ${PARTY}/6/pairs`, { what: 'document', ours: 51, theirs: 73 }]]);
    });
});

test('a side that is not open is said once, and nothing of it is shown', async () => {
    const own = flow('sold', { ours: books('3000.000', 1), theirs: null, differences: null, total: 1, rows: [{ ours: entry(51, 'INV/SYN/51', '3000.000'), theirs: null, basis: null, link_id: null, why: [] }] });
    const text = await read('/related-parties/6', {
        [PARTY]: register(),
        [`${PARTY}/6/ledgers`]: ledgers({
            other_side: { is_open: false, entity: null, link_id: null, purpose: null, since: null },
            not_known: [{ side: 'theirs', key: 'not_open', text: 'The other side is not open to you.', text_ar: 'الطرف الآخر غير متاح لك.' }],
            flows: [own, flow('bought'), flow('received'), flow('paid')],
        }),
    });

    assert.match(text, /Entries on this side\n1/);
    assert.equal(times(text, 'The other side is not open to you.'), 1);
    assert.match(text, /This entity’s ledger/);
    assert.doesNotMatch(text, /Difference|Not found|do not agree/);
});

test('a side that is open and names nobody is not known, and is not a side with nothing', async () => {
    const sold = flow('sold', { ours: books('4980.000', 2), theirs: null, differences: null, total: 1, rows: [{ ours: entry(51, 'INV/SYN/51', '4980.000'), theirs: null, basis: null, link_id: null, why: [] }] });
    const text = await read('/related-parties/6', {
        [PARTY]: register(),
        [`${PARTY}/6/ledgers`]: ledgers({
            not_known: [{ side: 'theirs', key: 'nobody_is_named', text: 'Nothing in their books names this entity.', text_ar: 'لا يُسمّي أي قيد في دفاترهم هذا الكيان.' }],
            flows: [sold, flow('bought'), flow('received'), flow('paid')],
        }),
    });

    inOrder(text, 'The two ledgers', 'Sold to them', '4,980.000', 'Not known');
    assert.match(text, /Nothing in their books names this entity\./);
    assert.doesNotMatch(text, /Nothing recorded/);
});

test('a party is related because somebody declared it, with what is known of it and what was checked', async () => {
    const unchecked = party({ provenance: 'asserted', is_confirmed: false });
    const text = await read('/related-parties', { [PARTY]: register([unchecked]), [`${PARTY}/transactions`]: { data: [], meta: { total: 0, per_page: 25, current_page: 1, last_page: 1, ...note } }, '/legal/intercompany-links': { data: [], meta: note } });

    assert.match(text, /Related parties on the register 1\n/);
    assert.match(text, /1 of them has not been checked against a document\./);
    inOrder(text, 'Second Trading FZ', 'Common ownership', 'Sold', '3,150.000', 'Not reviewed yet', '1 of them has not been checked', 'Second Trading FZ', 'Confirm');
    assert.doesNotMatch(text, /Stated, not confirmed/, 'that nobody checked it is said once, beside the act');
    assert.match(text, /No two entities are linked, so each ledger is shown from one side only\./);
});

test('a link between two entities waits for somebody else, and is put in force on their approval', async () => {
    const link = (over) => ({ data: [{ id: 3, entities: [{ id: 1, name: 'First', name_ar: 'الأولى' }, { id: 2, name: 'Second', name_ar: 'الثانية' }], state: 'requested', purpose: 'Agree the balances', approval_id: 90, approval: { id: 90, status: 'pending' }, ...over }], meta: note });
    const answers = (over) => ({ [PARTY]: register(), [`${PARTY}/transactions`]: { data: [], meta: { total: 0, per_page: 25, current_page: 1, last_page: 1, ...note } }, '/legal/intercompany-links': link(over), 'POST /legal/intercompany-links/3/approval': link({}) });

    const waiting = await read('/related-parties', answers({}));
    assert.match(waiting, /Waiting for approval/);
    assert.doesNotMatch(waiting, /Put in force/);

    await read('/related-parties', answers({ approval: { id: 90, status: 'approved' } }), {}, async (page) => {
        await page.click('Put in force');
        await press(page, 'Put in force');
        assert.deepEqual(written(page), [['POST /legal/intercompany-links/3/approval', { approval_id: 90 }]]);
    });
});

test('a link can name an entity whose company is not the one selected', async () => {
    const entities = [{ id: 1, name: 'First', name_ar: 'الأولى' }, { id: 2, name: 'Second', name_ar: 'الثانية' }];
    const answers = {
        [PARTY]: register(), [`${PARTY}/transactions`]: { data: [], meta: { total: 0, per_page: 25, current_page: 1, last_page: 1, ...note } },
        '/legal/intercompany-links': { data: [], meta: { ...note, entities } }, 'POST /legal/intercompany-links': { data: { id: 4, approval_id: 91, payload_digest: 'x' } },
    };

    await read('/related-parties', answers, {}, async (page) => {
        await page.click('Ask for a link');
        assert.match(page.text(), /Second/);
        await page.fill('The other', '2');
        await page.fill('What the link is for', 'Agree the balances');
        await press(page, 'Send the request');
        assert.deepEqual(written(page), [['POST /legal/intercompany-links', { legal_entity_id: '1', counterparty_legal_entity_id: '2', purpose: 'Agree the balances' }]]);
    });
});

/* ── Agreements ───────────────────────────────────────────────────────────────────────── */

const terms = { principal: null, annual_rate_percent: null, day_count: null, allocation_basis: null, price_basis: null, price_rate_percent: null, declared_on: null, payable_on: null, gross_amount: null, shareholding: null };
const loan = (over = {}) => ({
    id: 12, kind: 'loan', our_side: 'receiver', title: 'Working capital loan', covers: null, party: { id: 6, name: 'Second Trading FZ' }, currency: 'KWD', effective_from: '2026-01-01', effective_to: null, amounts_withheld: false,
    terms: { ...terms, principal: sum('100000.000'), annual_rate_percent: '4.5000', day_count: 'actual_365' }, status: 'review_required',
    reasons: [{ key: 'no_contract', names: [], text: 'There is no signed agreement on file.', text_ar: 'لا يوجد اتفاق موقَّع محفوظ.' }], missing: ['contract', 'rate_benchmark'], workpaper: null, answer: null,
    entries: [{ id: 1, kind: 'draw', on: '2026-01-15', period_from: null, period_to: null, amount: sum('100000.000'), note: null, shares: [] }], may_enter: ['draw', 'repayment'],
    worked_out: {
        from: '2026-10-01', to: '2026-12-31', total: estimate('1134.247', 'Simple interest at 4.5% a year.', 'فائدة بسيطة بنسبة 4.5% سنوياً.'), outstanding: money('100000.000'),
        stretches: [{ from: '2026-10-01', to: '2026-12-31', days: 92, balance: sum('100000.000'), interest: sum('1134.247') }], charges: [],
    },
    evidence: [{ id: 2, purpose: 'contract', side: 'theirs', what: 'document', withheld: true, target_id: null, name: null, name_ar: null, reference: null, on: null, amount: null, note: null }],
    withholding: null, ...over,
});
const LOAN = '/legal/entities/1/arrangements/12';

test('an agreement says which companies the page is about wherever some are left out, and not where none is', async () => {
    const both = { companies: [{ id: 1, name: 'First Trading' }, { id: 2, name: 'Second Trading' }] };
    const given = { [LOAN]: { data: loan(), meta: note } };

    assert.match(await read('/agreements/12', given, { ...both, selected: [2] }), /Companies shown: ?Second Trading/);
    assert.doesNotMatch(await read('/agreements/12', given, { ...both, selected: [1, 2] }), /Companies shown/);
});

test('a page of agreements that lack nothing does not say so for those on the other pages', async () => {
    const whole = { data: [loan({ status: 'documented', missing: [], reasons: [] })], meta: { ...note, to_review: 3, count: 30, total: 30, last_page: 2, current_page: 1, per_page: 25 } };
    const list = { '/legal/entities/1/arrangements': whole };

    assert.doesNotMatch(await read('/agreements', list), /Nothing is missing/);
    assert.match(await read('/agreements', { '/legal/entities/1/arrangements': { ...whole, meta: { ...whole.meta, to_review: 0 } } }), /Nothing is missing/);
});

test('an agreement says what it lacks, what it came to and how, and the other side’s file does not make up for ours', async () => {
    const text = await read('/agreements/12', { [LOAN]: { data: loan(), meta: note } });

    // What it came to stands in the head beside what stands behind it, what it lacks once beside the act that mends it, and what was agreed beside the papers.
    inOrder(text, 'Interest for the period', '1,134.247', 'Estimate', 'What stands behind it', 'Something is missing', 'Still owed at the end', '100,000.000 KWD', 'What it lacks', 'There is no signed agreement on file.', 'Attach a proof');
    assert.equal(times(text, 'There is no signed agreement on file.'), 1);
    inOrder(text, 'What it came to', 'Simple interest at 4.5% a year.', '92');
    inOrder(text, 'What was agreed', '4.5%', 'Actual days over 365');
    inOrder(text, 'What proves it', 'Signed agreement', 'Not on file', 'Attached from the other side, which is not open to you.');
    assert.match(text, /Nobody has worked it out for this agreement yet\./);
    assert.match(text, /Nobody has drawn up a file for its price\./);
});

test('an amount somebody may not see leaves the entry and the count behind, and is said once', async () => {
    const hiddenEntry = (id, name) => ({ ...entry(id, name, '0'), amount: null });
    const closed = ledgers();
    closed.meta.amounts_withheld = true;
    closed.data.flows[0] = flow('sold', {
        ours: [{ ...books('0', 2)[0], recorded: null, unmatched: null }], theirs: [{ ...books('0', 1)[0], recorded: null, unmatched: null }],
        differences: [{ currency: 'KWD', difference: unavailable('permission', 'You may not see it.', 'لا يمكنك رؤيته.') }], to_look_at: 1, total: 1,
        rows: [{ ours: hiddenEntry(51, 'INV/SYN/51'), theirs: null, basis: null, link_id: null, why: ['not_found_on_the_other_side'] }],
    });
    const list = register([party({ dealings: [{ flow: 'sold', currency: 'KWD', count: 2, amount: null }] })]);
    list.meta.amounts_withheld = true;
    const hidden = loan({ amounts_withheld: true, terms: { ...terms, annual_rate_percent: '4.5000' }, entries: [{ ...loan().entries[0], amount: null }] });
    const done = { data: [{ ...hiddenEntry(51, 'INV/SYN/51'), flow: 'sold', party: { id: 6, name: 'Second Trading FZ' } }], meta: { total: 1, per_page: 25, current_page: 1, last_page: 1, amounts_withheld: true, ...note } };

    const pages = [
        [await read('/related-parties/6', { [`${PARTY}/6/ledgers`]: closed, [PARTY]: list }), /2 entries/],
        [await read('/related-parties', { [PARTY]: list, [`${PARTY}/transactions`]: done, '/legal/intercompany-links': { data: [], meta: note } }), /Sold\n2 entries|Sold2 entries/],
        [await read('/agreements/12', { [LOAN]: { data: hidden, meta: note } }), /Drawn/],
    ];
    for (const [text, stays] of pages) {
        assert.equal(times(text, 'Amounts are withheld.'), 1);
        assert.match(text, stays);
        assert.doesNotMatch(text, /Withheld\n|Difference|\nAmount\n/);
    }
});

test('nothing recorded under an agreement is not a fee of nought', async () => {
    const fee = loan({
        kind: 'management_fee', terms: { ...terms, price_basis: 'cost_plus', price_rate_percent: '5.0000' }, entries: [], may_enter: ['price_base'],
        worked_out: { from: '2026-10-01', to: '2026-12-31', total: unavailable('no_activity', 'Nothing was recorded under it in this period.', 'لم يُسجَّل شيء بموجبه في هذه الفترة.'), outstanding: null, stretches: [], charges: [] },
    });
    const text = await read('/agreements/12', { [LOAN]: { data: fee, meta: note } });

    inOrder(text, 'Fee for the period', 'Nothing was recorded under it in this period.');
    assert.doesNotMatch(text, /0\.000/);
});

const withheld = (over = {}) => ({
    ...answered('withholding', { status: 'determined', outcome: 'treaty_rate_applies' }), payment_kind: 'royalty', currency: 'KWD', figures_withheld: false,
    gross: sum('1000.000'), withholding: sum('150.000'), relief: sum('100.000'), withheld: sum('50.000'), net: sum('950.000'), domestic_rate: '15.0000', applied_rate: '5.0000',
    treaty: { standing: 'applied', title: 'Example treaty', title_ar: 'معاهدة مثال', version_label: '2020', article: '12', residence_relief: { method: 'credit', article: '23' } }, ...over,
});

test('tax withheld shows each step to what is paid, with the rate and the article it came from', async () => {
    const text = await read('/agreements/12', { [LOAN]: { data: loan({ withholding: withheld() }), meta: note } });

    inOrder(text, 'Tax withheld', 'The treaty rate applies', 'Before tax', '1,000.000', '150.000', '15% of the amount before tax', '100.000', 'Tax withheld', '50.000', '5% of the amount before tax', 'Left to pay', '950.000');
    assert.match(text, /Example treaty, version 2020, article 12/);
    assert.match(text, /credits the tax \(article 23\)/);
});

/* What the country of the one who receives gives back, by an invented rule and in invented amounts. */
const atHome = (over = {}) => ({
    place: { id: 1, code: 'KW', name: 'Kuwait', name_ar: 'الكويت' },
    rule: { version_id: 91, title: 'Credit for tax paid abroad (example)', title_ar: 'ائتمان عن ضريبة دُفعت في الخارج (مثال)' },
    says: { en: 'Tax paid abroad comes off, up to the tax here on the same income.', ar: 'تُخصم ضريبة الخارج بقدر الضريبة هنا على الدخل نفسه.' },
    rate: { version_id: 92, title: 'Tax on profit (example)', title_ar: 'ضريبة الأرباح (مثال)' }, percent: '10', costs: sum('400.000'),
    tax_here: sum('60.000'), most: sum('100.000'), given_back: sum('100.000'), still_due: sum('0.000'), off_the_rest: sum('40.000'), not_given_back: sum('50.000'),
    reasons: [], taken_as: { en: 'Taken as part of a profit taxed at one rate.', ar: 'محسوب جزءاً من ربح يخضع لنسبة واحدة.' }, ...over,
});
const received = (relief, over = {}) => loan({
    our_side: 'provider', we_pay: false,
    withholding: withheld({ gross: sum('1000.000'), withheld: sum('150.000'), net: sum('850.000'), treaty: { ...withheld().treaty, residence_relief: { method: null, article: null, at_home: relief } }, ...over }),
});

test('a payment received says what comes back at home, by which rule, and what is lost', async () => {
    const text = await read('/agreements/12', { [LOAN]: { data: received(atHome()), meta: note } });

    inOrder(
        text, 'What Kuwait gives back', 'Tax on it in Kuwait', '60.000', '10% of what is left after costs of 400.000 KWD', 'The most that can come back', '100.000', 'Comes back', '100.000',
        'Still due in Kuwait', '0.000', 'Of that, off the tax on the rest of the profit', '40.000', 'Does not come back', '50.000',
        'By the approved rule Credit for tax paid abroad (example).', 'up to the tax here on the same income', 'Taken as part of a profit taxed at one rate.',
    );

    const nothingLost = await read('/agreements/12', { [LOAN]: { data: received(atHome({ costs: null, off_the_rest: sum('0.000'), not_given_back: sum('0.000') })), meta: note } });
    assert.match(nothingLost, /10% of the payment/);
    assert.ok(!nothingLost.includes('Does not come back') && !nothingLost.includes('off the tax on the rest'), 'a line for nothing is not drawn');
});

test('what nobody can know is said with its reason and never as an amount', async () => {
    const none = { rule: null, says: null, rate: null, percent: null, costs: null, tax_here: null, most: null, given_back: null, still_due: null, off_the_rest: null, not_given_back: null, taken_as: null };
    const text = await read('/agreements/12', { [LOAN]: { data: received(atHome({
        ...none, reasons: [{ key: 'no_approved_rule_gives_it_back', names: [], text: 'No approved rule of Kuwait gives back tax paid in another country.', text_ar: 'لا قاعدة معتمدة في الكويت تعيد ضريبة دُفعت في بلد آخر.' }],
    })), meta: note } });

    inOrder(text, 'What Kuwait gives back', 'No approved rule of Kuwait gives back tax paid in another country.');
    assert.doesNotMatch(text, /Comes back|Still due in Kuwait|By the approved rule/);

    // Without the right to estimates the rule stays and its amounts go.
    const reader = await read('/agreements/12', { [LOAN]: { data: received(atHome({ ...none, rule: atHome().rule, says: atHome().says }), { figures_withheld: true, gross: null, withheld: null, net: null }), meta: note } });
    inOrder(reader, 'What Kuwait gives back', 'By the approved rule Credit for tax paid abroad (example).');
    assert.doesNotMatch(reader, /Comes back|Taken as part of/);
});

test('what it cost to earn is asked for a payment received, and for no other', async () => {
    const answers = (data) => ({ [LOAN]: { data, meta: note }, [`POST ${LOAN}/withholding`]: { data, meta: note } });

    await read('/agreements/12', answers(received(atHome())), {}, async (page) => {
        await page.click('Work it out again');
        await page.fill('Day it is paid', '2026-11-10');
        await page.fill('Amount before tax', '1000');
        await page.fill('What it cost to earn', '400');
        await press(page, 'Work out the tax');

        const [[address, body]] = written(page);
        assert.equal(address, `POST ${LOAN}/withholding`);
        assert.deepEqual([body.paid_on, body.gross, body.costs], ['2026-11-10', '1000', '400']);
    });
    for (const we_pay of [true, null]) {
        await read('/agreements/12', answers(loan({ we_pay, withholding: withheld() })), {}, async (page) => {
            await page.click('Work it out again');
            assert.match(page.text(), /Amount before tax/);
            assert.ok(!page.text().includes('What it cost to earn'));
        });
    }
});

test('without an approved rate no tax is stated, and no treaty on record is not no treaty', async () => {
    const none = { gross: null, withholding: null, relief: null, withheld: null, net: null, domestic_rate: null, applied_rate: null };
    const text = await read('/agreements/12', { [LOAN]: { data: loan({ withholding: withheld({
        ...none, status: 'undetermined', outcome: null, reasons: [{ key: 'no_rate', names: [], text: 'No approved rule gives a rate for this payment.', text_ar: 'لا تنصّ أي قاعدة معتمدة على نسبة لهذه الدفعة.' }],
        treaty: { standing: 'none_on_record', title: null, title_ar: null, version_label: null, article: null, residence_relief: null },
    }) }), meta: note } });

    inOrder(text, 'Tax withheld', 'Not settled', 'No answer yet', 'No approved rule gives a rate for this payment.', 'No treaty between the two countries is on record here. That does not mean there is none.');
    assert.doesNotMatch(text, /Before tax|Left to pay/);
});

test('an entry is a record of what happened, and taking it out is asked twice', async () => {
    await read('/agreements/12', { [LOAN]: { data: loan(), meta: note }, [`POST ${LOAN}/entries`]: { data: loan(), meta: note }, [`DELETE ${LOAN}/entries/1`]: { data: loan(), meta: note } }, {}, async (page) => {
        await page.click('Record an entry');
        await page.fill('Entry', 'repayment');
        await page.fill('Date', '2026-07-01');
        await page.fill('Amount', '20000');
        await page.click('Save');
        await page.click('Take out');
        assert.equal(written(page).length, 1);
        await press(page, 'Take out');

        const [[address, body], [removed]] = written(page);
        assert.equal(address, `POST ${LOAN}/entries`);
        assert.deepEqual([body.kind, body.entry_on, body.amount], ['repayment', '2026-07-01', '20000']);
        assert.equal(removed, `DELETE ${LOAN}/entries/1`);
    });
});

/* ── Transfer pricing ─────────────────────────────────────────────────────────────────── */

const file = (over = {}) => ({
    id: 21, version: 1, state: 'draft', category: 'goods', party: { id: 6, name: 'Second Trading FZ' }, arrangement: null, period_from: '2026-10-01', period_to: '2026-12-31',
    method: 'resale_price', tested_party: null, range_unit: 'percent', range_low: '18.000000', range_high: '26.000000', tested_result: '22.500000', conclusion: null, rule_version_ids: [32],
    drafted_by: 'Owner', drafted_at: '2026-12-20', approved_by: null, approved_at: null, ...over,
});
const wholeFile = (over = {}) => ({
    data: {
        ...file(), method_reason: null, benchmark_source: null, benchmark_document: null, transactions_left_out: 0, amounts_withheld: false, has_drifted: false, approval_id: null, approval: null,
        transactions: [{ what: 'document', id: 51, name: 'INV/SYN/51', on: '2026-11-26', flow: 'sold', currency: 'KWD', amount: sum('3000.000') }], totals: [{ flow: 'sold', currency: 'KWD', count: 1, amount: sum('3000.000') }],
        rules: [{ rule_version_id: 32, title: 'A file for related prices', title_ar: 'ملف لأسعار الأطراف المرتبطة', version_label: '2026.1', says: 'documentation_required', names: null }], jurisdiction: KUWAIT,
        versions: [{ id: 21, version: 1, state: 'draft' }], ...over,
    },
    meta: note,
});
const FILES = '/legal/entities/1/transfer-pricing';

test('a pricing file explains what the books hold, and what nobody stated is said', async () => {
    const list = await read('/transfer-pricing', { [FILES]: { data: [file(), file({ id: 20, version: 0, state: 'superseded' })], meta: note } });
    assert.match(list, /Files nobody has approved\n1/);
    inOrder(list, 'Out of 1 file for this period.', 'Goods', 'Second Trading FZ', 'Resale price', '22.5%', 'A draft');

    const text = await read('/transfer-pricing/21', { [`${FILES}/21`]: wholeFile() });
    inOrder(text, 'Goods with Second Trading FZ', 'A draft', 'Drawn up by Owner on Dec 20, 2026.');
    inOrder(text, 'Result tested', '22.5%', 'Conclusion', 'Not stated', '18% to 26%', 'Resale price', 'Side tested', 'Not stated', 'A file for related prices', 'A file is required', 'INV/SYN/51', '3,000.000');
});

test('a row that opens on a phone goes by the name the page draws, though no field of it is called so', async () => {
    const isSmall = useNarrow('row');
    isSmall.value = true;
    try {
        await read('/transfer-pricing', { [FILES]: { data: [file()], meta: note } }, {}, async (page) => {
            const names = page.all('td').filter((cell) => String(cell.props.class ?? '').includes('td--name')).map((cell) => cell.text());
            assert.equal(names.length, 1);
            inOrder(names[0], 'Goods', 'Second Trading FZ');
        });
    } finally {
        isSmall.value = false;
    }
});

/* Whoever typed the name of an agreement often named the other side in it. */
test('an agreement goes by its kind for somebody who may not be told whom it is with, and keeps its name when they correct it', async () => {
    const nameless = loan({ title: null, title_withheld: true, party: { id: 6, name: null } });
    const about = { category: 'loan', party: { id: 6, name: null }, arrangement: { id: 12, title: null, title_withheld: true } };
    const list = { data: [nameless], meta: { to_review: 1, kinds: [], names_withheld: true, amounts_withheld: false, ...note } };

    inOrder(await read('/agreements', { '/legal/entities/1/arrangements': list }), 'Loan', 'A related party', 'Names are withheld.');
    inOrder(await read('/transfer-pricing', { [FILES]: { data: [file(about)], meta: note } }), 'Loan', 'A related party');
    inOrder(await read('/transfer-pricing/21', { [`${FILES}/21`]: wholeFile(about) }), 'Loan with A related party', 'What it is about', 'Loan');

    const answers = {
        [LOAN]: { data: nameless, meta: note }, [`PATCH ${LOAN}`]: { data: nameless, meta: note },
        [PARTY]: register([party({ name: null, name_withheld: true, entity: null })]), '/legal/entities/1': { data: { id: 1, facts: [] } },
    };
    const text = await read('/agreements/12', answers, {}, async (page) => {
        await page.click('Correct the terms');
        assert.doesNotMatch(page.text(), /Name of the agreement/);
        await page.fill('Rate a year (%)', '6');
        await page.click('Save');

        const [[address, body]] = written(page);
        assert.deepEqual([address, body.annual_rate_percent, 'title' in body], [`PATCH ${LOAN}`, '6', false]);
    });
    assert.doesNotMatch(text, /null|undefined/);
});

test('a file whose books have moved, or that no rule asks for, says so before it is approved', async () => {
    const text = await read('/transfer-pricing/21', { [`${FILES}/21`]: wholeFile({ has_drifted: true, rules: [], transactions: [], totals: [], transactions_left_out: 2 }) });

    inOrder(text, 'The books or the rules have changed since it was drawn up.', 'No approved rule of this entity’s country asks for a file, so it cannot be approved yet.', 'Nothing of this kind was recorded with this party in the period.', '2 transactions of companies you cannot open are left out.');
});

test('a file is approved by the number of its own approval, and its argument goes back whole', async () => {
    await read('/transfer-pricing/21', { [`${FILES}/21`]: wholeFile({ approval: { id: 88, status: 'approved' } }), [`POST ${FILES}/21/approval`]: wholeFile(), [`PATCH ${FILES}/21`]: wholeFile() }, {}, async (page) => {
        await page.click('Record the approval');
        await press(page, 'Record the approval');
        await page.click('Change the argument');
        await page.fill('Conclusion', 'Inside the range.');
        await page.click('Save');

        const [approved, changed] = written(page);
        assert.deepEqual(approved, [`POST ${FILES}/21/approval`, { approval_id: 88 }]);
        assert.equal(changed[0], `PATCH ${FILES}/21`);
        assert.deepEqual([changed[1].method, changed[1].tested_result, changed[1].conclusion], ['resale_price', '22.500000', 'Inside the range.']);
    });
});

/* ── Treaties ─────────────────────────────────────────────────────────────────────────── */

const version = (over = {}) => ({
    id: 2, version_label: '2020', state: 'active', effective_from: '2020-01-01', effective_to: null, source: { legal_source_version_id: 5, name: 'Example gazette', is_accepted: true }, relief_method: 'credit', relief_article: '23', notes: null,
    rates: [{ payment_kind: 'dividend', article: '10', rate_percent: '5.0000', minimum_shareholding_percent: '25.0000', requires_beneficial_owner: true, condition_note: null }], approval_id: null, approval: null, ...over,
});
const treaty = (...versions) => ({ data: [{ id: 1, code: 'SYN-1', title: 'Example treaty', title_ar: 'معاهدة مثال', countries: [KUWAIT, EMIRATES], versions }], meta: { payment_kinds: [], relief_methods: [], ...note } });
const pairs = (coverage) => ({ data: [{ country: EMIRATES, coverage, treaties: [] }], meta: { country: KUWAIT, as_of: '2026-12-22', counts: { in_force: 0, recorded_and_not_in_force: 0, none_on_record: 1 }, ...note } });
const looked = (coverage, held) => ({ ...PLACES, '/legal/treaties/coverage': pairs(coverage), '/legal/treaties': held });

test('a pair of countries nobody looked at is not a pair without a treaty', async () => {
    const text = await read('/treaties', looked('none_on_record', { data: [], meta: { payment_kinds: [], relief_methods: [], ...note } }));

    assert.match(text, /Countries with a treaty in force on record\n0/);
    inOrder(text, 'United Arab Emirates', 'Nobody has looked');
    assert.match(text, /No treaty is on record\. Each one is entered from its official text and approved before any rate is used\./);
});

test('an entity in a part of a country is looked at from the whole of it, which is what a treaty binds', async () => {
    const dubai = { id: 3, code: 'AE-DU', level: 'emirate', country_code: 'AE', name: 'Dubai', name_ar: 'دبي' };
    const answers = { ...looked('none_on_record', treaty(version())), '/legal/entities': legalEntities({ jurisdiction: dubai }), '/legal/jurisdictions': { data: [KUWAIT, EMIRATES, { ...dubai, parent: EMIRATES }] } };

    await read('/treaties', answers, {}, (page) => {
        const asked = page.asked.filter(({ path }) => path === '/legal/treaties/coverage').map(({ query }) => query.get('jurisdiction_id'));
        assert.deepEqual(asked, ['2']);
    });
});

test('the country chosen here is the country of every other page, and one chosen there is kept here', async () => {
    const places = legalChoices().data.places.map((place) => ({ ...place, code: String(place.id), country_code: String(place.id) }));
    const answers = { ...looked('none_on_record', treaty(version())), '/legal/jurisdictions': { data: places }, '/legal/choices/view': legalChoices() };

    await read('/treaties', answers, {}, async (page) => {
        const last = () => page.asked.filter(({ path }) => path === '/legal/treaties/coverage').at(-1).query.get('jurisdiction_id');
        await page.fill('Seen from', '3');
        assert.equal(last(), '3');

        // A part of a country stands for the whole of it, because a treaty binds the whole.
        await page.narrow({ jurisdiction: 5 });
        assert.equal(last(), '3');
        await page.narrow({ jurisdiction: 2 });
        assert.equal(last(), '2');
    });
});

test('a rate is read with its article and its conditions, from a version that says how far it has come', async () => {
    const text = await read('/treaties', looked('in_force', treaty(version(), version({ id: 3, version_label: '2199', state: 'draft', effective_from: '2199-01-01', source: null }))));

    inOrder(text, 'Example treaty', 'In force', '2020', 'Since Jan 1, 2020', 'Example gazette', 'Tax paid abroad is credited (article 23)', 'Dividend', '5%', 'article 10', 'if at least 25% is held', 'if the income is the recipient’s own', '2199', 'A draft', 'From Jan 1, 2199', 'No text cited');
});

test('a version is checked, approved by somebody else and put in force, one step at a time', async () => {
    const steps = '/legal/treaties/1/versions/3';
    const at = (over) => looked('recorded_and_not_in_force', treaty(version({ id: 3, version_label: '2027', ...over })));

    await read('/treaties', { ...at({ state: 'draft' }), [`POST ${steps}/verification`]: {} }, {}, async (page) => {
        assert.doesNotMatch(page.text(), /Put in force|Ask for approval/);
        await page.click('Mark as checked');
        await press(page, 'Mark as checked');
        assert.deepEqual(written(page).map(([address]) => address), [`POST ${steps}/verification`]);
    });

    await read('/treaties', { ...at({ state: 'verified', approval: { id: 91, status: 'approved' } }), [`POST ${steps}/activation`]: {} }, {}, async (page) => {
        await page.click('Put in force');
        await press(page, 'Put in force');
        assert.deepEqual(written(page), [[`POST ${steps}/activation`, { approval_id: 91 }]]);
    });
});

/* ── Each entity ──────────────────────────────────────────────────────────────────────── */

const count = (value) => ({ state: 'ok', value });
const NO_PAYROLL = unavailable('base_not_mirrored', 'No payroll is read here.', 'لا تُقرأ الرواتب هنا.');
const NO_BOOKS = unavailable('no_company_in_scope', 'No company’s books are linked to it.', 'لا دفاتر شركة مربوطة به.');
const owes = (id, over = {}) => ({
    id, name: 'First Trading Company W.L.L.', name_ar: 'شركة الأولى للتجارة ذ.م.م', country_code: 'KW', currency: 'KWD',
    sales_tax: { recorded: money('120.500'), estimated: estimate('131.250') },
    other_taxes: { withholding: estimate('40.000'), digital_services: NO_PAYROLL, payroll: NO_PAYROLL, customs: NO_PAYROLL, corporate_income: NO_PAYROLL },
    penalties: { imposed: money('15.000'), potential: { state: 'range', low: '100.000', high: '300.000', currency: 'KWD', decimals: 3 } },
    duties: { in_breach: count(1), overdue: count(0), unknown: count(4) }, questions_open: count(2), ...over,
});
const dirham = (value) => money(value, { currency: 'AED', decimals: 2 });
const sister = (over = {}) => owes(2, {
    name: 'Second Trading FZ-LLC', name_ar: 'الثانية للتجارة م.م.ح', country_code: 'AE', currency: 'AED',
    sales_tax: { recorded: dirham('880.25'), estimated: NO_BOOKS }, penalties: { imposed: dirham('7.00'), potential: dirham('900.50') }, ...over,
});
const beside = (rows, over = {}) => ({
    data: rows,
    meta: {
        period: { from: '2026-10-01', to: '2026-12-31' }, is_consolidated: false, intercompany_not_eliminated: rows.length > 1, ...note,
        estimate_note: 'An estimate is not on a return.', estimate_note_ar: 'التقدير ليس في إقرار.', planned_left_out: 1,
        current_page: 1, last_page: 1, per_page: 5, total: rows.length, ...over,
    },
});
const COMPARED = '/legal/group-comparison';
const both = legalEntities({}, { id: 2, name: 'Second Trading FZ-LLC' });

test('each entity owes its own: a column for every one of them, and no figure for them all', async () => {
    const text = await read('/entities', { [COMPARED]: beside([owes(1), sister()]) }, {}, (page) => {
        const heads = page.all('th').filter((cell) => cell.props.scope === 'col').map((cell) => cell.text().trim());
        assert.equal(heads.length, 3, `one heading for the lines and one for each entity, and not ${heads}`);
        assert.equal(page.asked.find(({ path }) => path === COMPARED).query.get('entities'), 'all');
    });

    inOrder(text, 'What each entity owes', 'First Trading Company W.L.L.', 'Kuwait, KWD', 'Second Trading FZ-LLC', 'United Arab Emirates, AED', 'What the page rests on.', 'Net sales tax on record');
    inOrder(text, 'Duties in breach', 'Cross-border questions to settle', 'Net sales tax on record');
    inOrder(text, 'Net sales tax on record', '120.500', 'KWD', '880.25', 'AED', 'Estimated withholding tax', 'Penalties imposed or agreed', '15.000', '7.00', '100.000', '900.50');
    inOrder(text, 'How to read this page', 'An estimate is not on a return.', 'One planned entity is not here.');
    // Neither what the two columns come to, nor a word for it.
    assert.doesNotMatch(text, /1,000\.75|22\.00|\nTotal\n|All entities/);
});

test('what no entity has a figure for is said once beneath with its reason, and has no line of its own', async () => {
    const text = await read('/entities', { [COMPARED]: beside([owes(1), sister()]) }, {}, (page) => {
        const lines = page.all('th').filter((cell) => cell.props.scope === 'row').map((cell) => cell.text().trim());
        assert.ok(! lines.includes('Estimated payroll tax'), `${lines}`);
        assert.ok(lines.includes('Estimated sales tax'));
    });

    // A reason that holds for one of them names it, and one that holds for them all does not.
    inOrder(text, 'Why some figures are missing', 'Estimated sales tax', 'No company’s books are linked to it.', 'Second Trading FZ-LLC', 'Estimated payroll tax', 'No payroll is read here.');
    assert.equal(times(text, 'No payroll is read here.'), 1);
    assert.equal(times(text, 'Second Trading FZ-LLC'), 3, 'once over what it has open, once over its amounts and once with its reason');
});

test('why the records give no figure waits to be asked, and what the reader may not see is open', async () => {
    const reasons = (entities) => read('/entities', { [COMPARED]: beside(entities) }, {}, (page) => {
        const [fold, ...others] = page.all('details').filter((one) => one.text().includes('Why some figures are missing'));
        assert.equal(others.length, 0);
        open = fold.props.open;
    });
    const withheld = unavailable('not_permitted', 'It needs the permission “View tax”.', 'يحتاج إلى صلاحية «عرض الضريبة».');
    let open = null;

    await reasons([owes(1), sister()]);
    assert.ok(! open);

    const text = await reasons([owes(1, { sales_tax: { recorded: withheld, estimated: estimate('131.250') } })]);
    assert.ok(open);
    inOrder(text, 'Why some figures are missing', 'Net sales tax on record', 'It needs the permission “View tax”.');
});

test('entities are set beside each other for who may combine, and others are answered for what is before them', async () => {
    const text = await read('/entities', { [COMPARED]: beside([owes(1)], { intercompany_not_eliminated: false, planned_left_out: 0 }) }, { permissions: ['legal.view'] }, (page) => {
        assert.equal(page.asked.find(({ path }) => path === COMPARED).query.get('entities'), null);
    });

    assert.match(text, /To set the entities of several companies beside each other takes the permission to combine companies\./);
    assert.doesNotMatch(text, /planned/);
});

test('a figure leads to the page of its own entity, and only where that page would show the same one', async () => {
    const leads = async (entities) => {
        let found = [];
        await visit('/legal/cross-border/entities', { '/legal/entities': entities, [COMPARED]: beside([owes(1), sister()]) }, {}, (page) => {
            found = page.all('a').map((link) => link.props.href).filter((href) => /\/legal\/tax-position\?/.test(href ?? ''));
        });

        return found;
    };

    assert.deepEqual([...new Set(await leads(both))], ['/legal/tax-position?entity=1', '/legal/tax-position?entity=2']);
    assert.deepEqual([...new Set(await leads(legalEntities()))], ['/legal/tax-position?entity=1']);
});

/* ── Everybody ────────────────────────────────────────────────────────────────────────── */

const PAGES = [
    ['', { '/legal/entities/1/crossings': supplies([outline(41)]) }],
    ['/documents/41', { '/legal/entities/1/crossings/documents/41': supply() }],
    ['/classifications', { '/legal/entities/1/crossings/classifications': kinds([sold(null)]) }],
    ['/presence', { '/legal/entities/1/presences': presences() }],
    ['/related-parties', { [PARTY]: register(), [`${PARTY}/transactions`]: { data: [], meta: { total: 0, per_page: 25, current_page: 1, last_page: 1, ...note } }, '/legal/intercompany-links': { data: [], meta: note } }],
    ['/related-parties/6', { [`${PARTY}/6/ledgers`]: ledgers(), [PARTY]: register() }],
    ['/agreements', { '/legal/entities/1/arrangements': { data: [loan()], meta: { to_review: 1, kinds: [], names_withheld: false, amounts_withheld: false, ...note } } }],
    ['/agreements/12', { [LOAN]: { data: loan({ withholding: withheld() }), meta: note } }],
    ['/agreements/12', { [LOAN]: { data: received(atHome({ reasons: [{ key: 'the_costs_of_earning_it_are_not_given', names: [], text: 'Costs of 400.000 KWD are taken off first.', text_ar: 'تُخصم أولاً تكاليف قدرها 400.000 KWD.' }] })), meta: note } }],
    ['/transfer-pricing', { [FILES]: { data: [file()], meta: note } }],
    ['/transfer-pricing/21', { [`${FILES}/21`]: wholeFile() }],
    ['/treaties', looked('in_force', treaty(version(), version({ id: 3, state: 'draft' })))],
    ['/entities', { [COMPARED]: beside([owes(1), sister()]) }],
];
/* What only opens, narrows or turns a page. */
const HARMLESS = /^(Previous|Next|Search|Clear|×|☰|▾|)$/;
const WRITES = /^(Describe|Correct|Confirm|Classify|Record|Ask|Accept|Leave out|End|Declare|Pair|Undo|Take|Attach|Detach|Work|Draw|Change|Save|Mark|Put|Add|Withdraw|Approve)/;

test('somebody who may only read is offered nothing to press on any of them', async () => {
    for (const [path, answers] of PAGES) {
        await read(path, answers, { permissions: ['legal.view'] }, (page) => {
            const offered = page.all('button').map((button) => button.text().trim()).filter((label) => ! HARMLESS.test(label) && WRITES.test(label));
            assert.deepEqual(offered, [], `${path || '/'} offers ${offered}`);
        });
    }
});

test('every page reads in Arabic, with its figures where they were written', async () => {
    for (const [path, answers] of PAGES) {
        const text = await read(path, answers, { locale: 'ar' }, (page) => assert.deepEqual(page.driftingFigures(), [], path));
        assert.match(text, /[؀-ۿ]/);
        assert.doesNotMatch(text, /[٠-٩]|legal\.[a-z]+\./i, path);
    }
});

test('somebody who may not open the center is told which permission it needs', async () => {
    const text = await read('', { '/legal/entities/1/crossings': refused });

    assert.match(text, /permission/i);
    assert.doesNotMatch(text, /Not settled\n0|No document in this period/);
});
