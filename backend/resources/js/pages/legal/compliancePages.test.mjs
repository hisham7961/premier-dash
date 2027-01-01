/*
 * The pages of the compliance registers, controls and tools, opened and read.
 *
 * One set of pages draws every area from what the server declares, so each test here is about one
 * thing a reader could be misled by, and not about one area.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../testing/openPage.mjs';
import { legalEntities } from '../../testing/legal.mjs';
import {
    UNDECIDED, WORDS, area, areaPage, areas, choices, closedArea, country, dueItem, dueItems, permit, permits, recordPage, records, refusal, requirement, requirementPage, requirements,
} from '../../testing/compliance.mjs';

const OF = '/legal/entities/1';
const AREA = `${OF}/compliance-modules/licences_permits`;

/** Opens a page about entity 1 with these answers, looks at it, and closes it. */
async function look(path, answers, options, at) {
    const page = await openPage(path, { ...options, answers: { '/legal/entities': legalEntities(), ...choices, ...answers } });
    try {
        await at(page);
    } finally {
        page.close();
    }
}

const landing = ({ modules = [area()], due = dueItems(), asked = requirements() } = {}) => ({
    '/legal/compliance-modules': areas(...modules), [`${OF}/compliance-due-items`]: due, [`${OF}/compliance-requirements`]: asked,
});
/** An area's page, its registers answered from `entries`. */
const areaAnswers = ({ page = {}, rows = [], due = dueItems(), entries = [permit()] } = {}) => ({
    [AREA]: areaPage({ rows, ...page }), [`${OF}/compliance-due-items`]: due, [`${OF}/compliance-requirements`]: requirements(...rows), [`${OF}/compliance-records`]: records(...entries),
});

const times = (text, sentence) => text.split(sentence).length - 1;
const linkTo = (page, words) => page.all('a').find((link) => link.text().includes(words));
const buttons = (page) => page.all('button').map((button) => button.text().trim());

/* ── The front page of a workspace ────────────────────────────────────────────────────── */

test('it leads with the dates that have passed, and counts what each kind of asker wants apart', async () => {
    const rows = [
        requirement(), requirement({ id: 3, status: 'met', title: 'Renew the storage permit' }),
        requirement({ id: 4, source_class: 'contract', title: 'Tell the client of an incident' }), requirement({ id: 5, source_class: 'guidance', title: 'Follow the example guide', status: 'not_applicable' }),
    ];

    await look('/legal/controls', landing({
        modules: [area({ requirements: { unknown: 1, met: 1 }, entries: { live: 2, expired: 1 } })],
        due: dueItems([dueItem(), dueItem({ key: 'record:6:ends_on', subject_id: 6, title: 'Lease', due_on: '2027-01-10', days_left: 19, overdue: false })], { withheld: 2, not_confirmed: 1 }),
        asked: requirements(...rows),
    }), {}, async (page) => {
        const text = page.text();

        // The days lead as one line; what is past is counted and named beside it, and what comes next under that.
        assert.match(text, /Dates\n1 more falls due within 90 days\./);
        assert.match(text, /Dates already passed\n1\nTrade licence 2026 ?15 days ago/);
        assert.match(text, /What comes next\nLease ?in 19 days/);
        assert.match(text, /1 entry read from a document is not confirmed, so its date is not counted\./);
        assert.match(text, /2 more are in areas you may not open\./);
        assert.match(text, /Law ?1 of 2 met ?Not assessed: 1/, 'nobody having looked is not a pass');
        assert.match(text, /Contract ?0 of 1 met/);
        assert.match(text, /Guidance, not binding ?Does not apply: 1/, 'what does not apply is not owed');
        assert.doesNotMatch(text, /of 4 met|of 3 met/, 'the groups are never one figure');
        assert.equal(linkTo(page, 'Trade licence 2026').props.href, '/legal/controls/licences_permits/records/5?entity=1');
        assert.deepEqual(page.asked.filter(({ path }) => path.startsWith('/legal/entities/1/compliance-') || path === '/legal/compliance-modules').map(({ query }) => query.get('workspace')), ['controls', 'controls', 'controls']);
    });
});

test('an area nobody has looked into is not known, and its reason is said once for all of them', async () => {
    await look('/legal/technology', landing({
        modules: [area({ key: 'hosting', label: 'Hosting', applicability: UNDECIDED }), area({ key: 'cybersecurity', label: 'Cybersecurity', applicability: UNDECIDED })],
    }), {}, async (page) => {
        const text = page.text();

        assert.match(text, /Not known\nNothing on record decides this yet\.\nHosting\nCybersecurity\n/);
        assert.doesNotMatch(text, /Nothing waits in/, 'nobody knowing whether an area applies is not nothing waiting in it');
        assert.equal(times(text, 'Nothing on record decides this yet.'), 1);
        assert.match(text, /That is not the same as owing nothing\./);
        assert.match(text, /Dates\nNothing falls due\.\nDates already passed: 0\n/);
    });
});

test('an area the reader may not open is named, says why, and leads nowhere', async () => {
    await look('/legal/controls', landing({ modules: [area(), closedArea({ key: 'banking_kyc', label: 'Banking, KYC and KYB' })] }), { permissions: ['legal.view'] }, async (page) => {
        assert.match(page.text(), /Banking, KYC and KYB\nYou do not have the permission this needs\./);
        assert.equal(linkTo(page, 'Banking, KYC and KYB'), undefined);
        assert.ok(linkTo(page, 'Licences and permits'));
    });

    await look('/legal/controls/licences_permits', { ...areaAnswers(), [AREA]: () => new Response('{}', { status: 403 }) }, { permissions: ['legal.view'] }, async (page) => {
        assert.doesNotMatch(page.text(), /Trade licence|Permit number/);
    });
});

/* ── One area ─────────────────────────────────────────────────────────────────────────── */

const missing = { type: 'storage', label: 'Storage permit', label_ar: 'تصريح تخزين', jurisdiction: { id: 1, name: 'Kuwait', name_ar: 'الكويت' }, state: 'missing', because: null, because_label: null, because_label_ar: null, requirement_id: 2, activity_codes: [], records: [], lacking: [] };

test('an area sets what is required beside what is held, and lists its entries with what is wrong', async () => {
    const expired = permit({ standing: 'expired', standing_label: 'Expired', days_left: -15, values: { ends_on: '2026-12-07' }, missing: ['permit_number'], findings: [{ key: 'example', en: 'The certificate names another address.', ar: 'تذكر الشهادة عنواناً آخر.' }] });

    await look('/legal/controls/licences_permits', areaAnswers({ page: { registers: [permits({ entries: { live: 1, expired: 1 } })], held: [missing] }, rows: [requirement()], entries: [expired] }), {}, async (page) => {
        const text = page.text();

        assert.match(text, /Required, and held ?\n?Kuwait\n ?Storage permit\n ?Missing/);
        assert.match(text, /The certificate names another address\./);
        assert.match(text, /Expired/);
        assert.equal(linkTo(page, 'Storage permit').props.href, '/legal/controls/licences_permits/requirements/2?entity=1');
        assert.equal(linkTo(page, 'Example Gazette'), undefined);
        assert.match(text, /Example Gazette, Article 4/, 'a duty of law says where it is written');
    });
});

/** Four markets: one with rules, one nobody has looked into, one still in draft and one nobody has verified. */
const markets = [
    country('Kuwait', 'الكويت', { rows: [requirement({ status: 'met' }), requirement({ id: 3, status: 'not_met' }), requirement({ id: 4 }), requirement({ id: 5, source_class: 'contract' })] }),
    country('Germany', 'ألمانيا', { state: 'no_approved_rule_version', drafts: 12, rows: [requirement({ id: 6, source_class: 'contract', status: 'met' })] }),
    country('France', 'فرنسا'),
    country('Oman', 'عُمان', { state: 'market_not_verified' }),
    country('Bahrain', 'البحرين', { state: 'approved_versions_disagree', rows: [requirement({ id: 7, status: 'met' })] }),
];

test('each market says what it asks for, and one nobody has a rule for is not left out', async () => {
    const page = { panels: ['markets'], follows_the_market: true, coverage: markets };

    await look('/legal/controls/licences_permits', areaAnswers({ page }), {}, async (at) => {
        const text = at.text();

        assert.match(text, /Kuwait\nLaw ?1 of 3 met ?Not assessed: 1 ?Not met: 1\nContract ?0 of 1 met/, 'a law and a contract are never one figure');
        assert.match(text, /Germany\nContract ?1 of 1 met ?\nNo approved rule covers this market, so what its law asks is not known\. Drafts waiting for approval: 12\./, 'a contract that is met says nothing about the law');
        assert.match(text, /France\nApproved rules cover this market\. Nothing has been listed from them yet\./);
        assert.match(text, /Oman\nNobody has verified that the business sells here, so its rules are not applied\./);
        assert.match(text, /Bahrain\nLaw ?1 of 1 met ?\nTwo approved versions of one rule are both in force today, so nothing is concluded from either\./);
        assert.equal(times(text, 'Germany'), 1, 'the same thing is not said twice on the page');
    });
});

test('a form says what is needed before it asks the server, and puts the server\'s own sentence beside its field', async () => {
    let answer = () => refusal({ code: 'invalid:ends_on', field: 'ends_on', en: 'It ends before it starts.', ar: 'ينتهي قبل أن يبدأ.' }, { code: 'limit', field: null, en: 'The register is closed for this year.', ar: 'السجل مغلق لهذه السنة.' });

    await look('/legal/controls/licences_permits', {
        ...areaAnswers({ page: { registers: [permits({ entries: { live: 1 } })] } }), [`POST ${OF}/compliance-records`]: () => answer(),
    }, {}, async (page) => {
        const writes = () => page.asked.filter((request) => request.method === 'POST');

        await page.click('Add');
        assert.match(page.text(), /It can be saved now, and is called incomplete until these are filled in: Permit number, Expires on\./);
        assert.match(page.text(), /Can be added: [^\n]*Valid from/, 'what may wait is named in one line');
        assert.doesNotMatch(page.text(), /Can be added: [^\n]*(Name in|Type|Permit number|Expires on)/, 'and nothing the entry needs is among it');
        await page.click('Save');
        assert.equal(times(page.text(), 'This is needed.'), 2, 'its name and its type');
        assert.equal(writes().length, 0);

        await page.fill('Name in English', 'Storage permit 2027');
        await page.fill('Type', 'storage');
        await page.fill('Valid from', '2027-06-01');
        await page.fill('Expires on', '2027-01-01');
        await page.click('Save');

        assert.match(page.text(), /Expires on ?\n?.*\n?It ends before it starts\./);
        assert.match(page.text(), /The register is closed for this year\./);
        assert.deepEqual(writes()[0].body, {
            kind: 'permit', label: 'Storage permit 2027', label_ar: null, jurisdiction_id: null, owner_user_id: null, legal_document_id: null,
            fields: { permit_type: 'storage', permit_number: null, starts_on: '2027-06-01', ends_on: '2027-01-01' },
        });

        answer = () => ({ data: permit({ id: 8 }) });
        const before = page.asked.filter((request) => request.path === AREA).length;
        await page.fill('Expires on', '2028-01-01');
        await page.click('Save');
        assert.doesNotMatch(page.text(), /It ends before it starts\.|Name in English/, 'the form is put away');
        assert.equal(page.asked.filter((request) => request.path === AREA).length, before + 1, 'and the page asks again');
    });
});

test('somebody who may only read is offered nothing to write', async () => {
    await look('/legal/controls/licences_permits', areaAnswers({ page: { registers: [permits({ entries: { live: 1 } })] }, rows: [requirement()] }), { permissions: ['legal.view'] }, async (page) => {
        const offered = buttons(page);
        for (const written of ['Add', 'Add a requirement', 'Check the approved rules again']) assert.ok(!offered.includes(written), written);
    });
});

test('a company that is only planned is told what would apply, and is not asked for it', async () => {
    const planned = { '/legal/entities': legalEntities({ kind: 'planned', status: 'draft', company_links: [] }) };

    await look('/legal/controls', { ...landing(), ...planned }, {}, async (page) => {
        assert.match(page.text(), /Would apply\nLicences and permits\n/);
        assert.match(page.text(), /This company does not exist yet, so nothing is asked of it\./);
    });
    await look('/legal/controls/licences_permits', { ...areaAnswers(), ...planned }, {}, async (page) => {
        assert.match(page.text(), /Would apply/);
        assert.ok(!buttons(page).includes('Check the approved rules again'));
    });
});

test('an approved rule whose duties were not listed yet is work outstanding, not an empty page', async () => {
    await look('/legal/controls/licences_permits', { ...areaAnswers(), [`POST ${OF}/compliance-requirements/derivation`]: { data: { added: 1, changed: 0, retired: 0 } } }, {}, async (page) => {
        assert.match(page.text(), /what it asks for has not been listed yet/);
        await page.click('Check the approved rules again');
        assert.ok(page.asked.some((request) => request.path.endsWith('/compliance-requirements/derivation')));
    });
});

/* ── One entry ────────────────────────────────────────────────────────────────────────── */

test('an entry says what is wrong with it before anything else, and offers only what the server allows', async () => {
    await look('/legal/controls/licences_permits/records/5', {
        [`${OF}/compliance-records/5`]: recordPage({ standing: 'incomplete', standing_label: 'Incomplete', missing: ['permit_number'], findings: [{ key: 'example', en: 'The certificate names another address.', ar: '' }], reference: null }),
    }, {}, async (page) => {
        const text = page.text();

        assert.match(text, /Trade licence 2026/);
        assert.match(text, /Still missing: Permit number\./);
        assert.ok(text.indexOf('Still missing') < text.indexOf('What it says'));
        const offered = buttons(page);
        assert.ok(offered.includes('Edit') && offered.includes('Mark as No longer used'));
        assert.ok(!offered.includes('Record a new version') && !offered.includes('Ask for a decision'));
    });
});

test('who an entry is about is withheld by name, and a form of it cannot write over what was withheld', async () => {
    const definition = permits({ names_people: true, holds_personal_data: true });
    const page = recordPage({ names_people: true, label: 'Workforce document', definition, retain_until: '2027-12-31' });
    page.data.fields[1] = { key: 'permit_number', value: '•••', withheld: true, erased: false };
    page.data.reference = null;

    await look('/legal/controls/licences_permits/records/5', { [`${OF}/compliance-records/5`]: page, [`PATCH ${OF}/compliance-records/5`]: { data: permit() } }, { permissions: ['legal.view', 'legal.manage_obligations'] }, async (at) => {
        assert.match(at.text(), /Permit number\nWithheld/);
        assert.doesNotMatch(at.text(), /•••/);

        await at.click('Edit');
        await at.click('Save');
        const sent = at.asked.find((request) => request.method === 'PATCH').body;
        assert.ok(!('permit_number' in sent.fields), 'the mask is never sent back as the number');
        assert.equal(sent.fields.permit_type, 'trade_licence');
    });
});

test('a notice is drafted and approved here, and nothing on the page delivers one', async () => {
    const notice = {
        id: 3, purpose: 'authority_notice', purpose_label: 'Notice to the authority', purpose_label_ar: 'إخطار الجهة', state: 'approved', state_label: 'Approved', state_label_ar: 'معتمد',
        language: 'en', jurisdiction: null, authority: null, recipient: 'Example Authority', body: 'On 1 December we found an example.', withheld: false, erased_at: null,
        approval: { id: 8, requested_by: 'Test reader', requested_at: '2026-12-02T09:00:00Z', decided_by: 'Example Reviewer', decided_at: '2026-12-03T09:00:00Z', note: null, expires_at: null },
        given_at: null, given_by_name: null, given_how: null, given_reference: null, proof: null, withdrawn_at: null, withdrawn_because: null, drafted_by: 'Test reader', drafted_at: '2026-12-01T09:00:00Z',
    };
    const words = { delivery_note: 'Nothing leaves from here.', delivery_note_ar: 'لا يخرج شيء من هنا.', means: [{ value: 'portal', label: 'On its portal', label_ar: 'عبر بوابتها' }], purposes: [{ value: 'authority_notice', label: 'Notice to the authority', label_ar: 'إخطار الجهة' }] };

    await look('/legal/controls/licences_permits/records/5', { [`${OF}/compliance-records/5`]: recordPage({ notices: words }) }, {}, async (page) => {
        assert.match(page.text(), /Nothing leaves from here\./);
    });

    const answer = recordPage({ notices: words });
    answer.data.notices = [notice];
    await look('/legal/controls/licences_permits/records/5', { [`${OF}/compliance-records/5`]: answer }, {}, async (page) => {
        assert.match(page.text(), /On 1 December we found an example\./);
        assert.match(page.text(), /Approved by Example Reviewer/);
        const offered = buttons(page);
        assert.ok(offered.includes('Record that it was given'));
        assert.ok(!offered.some((words) => /send|deliver|email/i.test(words)), offered.join(', '));
    });
});

/* ── One requirement ──────────────────────────────────────────────────────────────────── */

test('a requirement says who asks and where it is written, and a document alone changes no status', async () => {
    await look('/legal/controls/licences_permits/requirements/2', { [`${OF}/compliance-requirements/2`]: requirementPage({ due_on: '2027-01-31', due_is_set_by_law: true }) }, {}, async (page) => {
        const text = page.text();

        assert.match(text, /^Hold a storage permit\n[\s\S]*\nLaw\n/);
        assert.match(text, /Not assessed/);
        assert.match(text, /Example Gazette, version 2026\.01, Article 4|Example Gazette, Article 4/);
        assert.match(text, /Nobody has assessed it yet, so nobody can say whether it is met\./);
        assert.match(text, /A document changes no status\. An assessment does\./);
        assert.ok(!buttons(page).includes('It does not apply'), 'a duty of law is not set aside by hand');
    });
});

test('a requirement nobody has assessed says to a reader when it is looked at again', async () => {
    await look('/legal/controls/licences_permits/requirements/2', { [`${OF}/compliance-requirements/2`]: requirementPage({ next_review_on: '2027-02-10' }) }, { permissions: ['legal.view'] }, async (page) => {
        assert.match(page.text(), /To be looked at again on Feb 10, 2027\./);
    });
});

test('calling something met without a document is refused beside the documents', async () => {
    await look('/legal/controls/licences_permits/requirements/2', {
        [`${OF}/compliance-requirements/2`]: requirementPage(),
        [`POST ${OF}/compliance-requirements/2/assessments`]: () => refusal({ code: 'required:document_ids', field: 'document_ids', en: '“Document” is needed.', ar: 'يجب إدخال «المستند».' }),
    }, {}, async (page) => {
        await page.click('Record an assessment');
        await page.fill('Is it met?', 'met');
        await page.fill('Day it was looked at', '2026-12-20');
        await page.fill('What was looked at and what was found', 'The certificate on the wall.');
        await page.click('Save');

        assert.deepEqual(page.asked.at(-1).body, { outcome: 'met', assessed_on: '2026-12-20', note: 'The certificate on the wall.', document_ids: [], next_review_on: null });
        assert.match(page.text(), /Documents it was judged by[^]*“Document” is needed\./);
        assert.equal(times(page.text(), '“Document” is needed.'), 1, 'said beside its field and not a second time above the buttons');
        assert.doesNotMatch(page.text(), /first draft/, 'a copy that was replaced proves nothing about today');
    });
});

test('a requirement of another entity is not here, and the page says so without its words', async () => {
    await look('/legal/controls/licences_permits/requirements/9', { [`${OF}/compliance-requirements/9`]: () => new Response('{}', { status: 404 }) }, {}, async (page) => {
        assert.match(page.text(), /This requirement is not here/);
        assert.doesNotMatch(page.text(), /Record an assessment|Not assessed/);
    });
});

/* ── Names compared with lists ────────────────────────────────────────────────────────── */

const screening = area({ key: 'sanctions_screening', label: 'Sanctions screening', panels: ['screening'], record_kinds: [], required_permission: 'legal.view_sensitive_parties' });
const noList = { state: 'blocked', detail: 'No official list is connected.', detail_ar: 'لا توجد قائمة رسمية متصلة.' };
const run = (over = {}) => ({
    id: 1, subject_kind: 'counterparty', subject_label: 'Example Traders', outcome: 'blocked', because: 'No list is on file.', because_ar: 'لا توجد قائمة.', list: null,
    compared_from: null, left_out: 0, potential_matches: null, matches: [], ran_at: '2026-12-20T09:00:00Z', ran_by: 'Test reader', ...over,
});
const runs = (rows, position) => ({
    data: rows,
    meta: {
        legal_entity_id: 1, position, lists: [], source: noList, on_file: 2, likeness_from: '0.45',
        words: {
            outcomes: [{ value: 'blocked', label: 'Nothing was compared', label_ar: 'لم تجرِ مقارنة' }, { value: 'completed', label: 'Compared', label_ar: 'جرت المقارنة' }],
            subject_kinds: [{ value: 'counterparty', label: 'Customer or supplier', label_ar: 'عميل أو مورد' }],
            adjudications: [{ value: 'pending', label: 'To decide', label_ar: 'بانتظار القرار' }, { value: 'confirmed', label: 'The same one', label_ar: 'هو نفسه' }, { value: 'dismissed', label: 'Somebody else', label_ar: 'شخص آخر' }],
        },
    },
});
const screeningAnswers = (list) => ({
    [`${OF}/compliance-modules/sanctions_screening`]: areaPage({ ...screening, requirements: {}, entries: {}, waiting: {} }), [`${OF}/compliance-due-items`]: dueItems(), [`${OF}/compliance-requirements`]: requirements(),
    [`${OF}/sanctions-runs`]: list, '/legal/sanctions-lists': { data: [], meta: { stale_after_days: 30, columns: [], source: noList, note: '', note_ar: '' } },
});
const neverRan = { state: 'unavailable', value: null, reason: 'no_activity', detail: 'No comparison reached a list.', detail_ar: 'لم تصل أي مقارنة إلى قائمة.', meta: { runs_that_searched_a_dated_list: 0, runs_that_reached_no_usable_list: 1, potential_matches_awaiting_a_person: 0 } };

test('whoever is on a list is counted where no decision is shown, and a comparison that found nobody says what it left out', async () => {
    const list = runs([run({ outcome: 'completed', potential_matches: 0, because: 'The list bears no date.', because_ar: 'القائمة بلا تاريخ.' })], neverRan);
    list.meta = { ...list.meta, listed: 1, decisions: [] };

    await look('/legal/controls/sanctions_screening', screeningAnswers(list), {}, async (page) => {
        assert.match(page.text(), /1 party on a sanctions list/);
        assert.match(page.text(), /Example Traders[\s\S]*Compared ?\n? ?The list bears no date\./);
    });
});

test('a comparison that reached no list is not a clear result, and no name is ever called clear', async () => {
    await look('/legal/controls/sanctions_screening', { ...screeningAnswers(runs([run()], neverRan)), [`POST ${OF}/sanctions-runs`]: { data: [run({ id: 2 })] } }, {}, async (page) => {
        const text = page.text();

        assert.match(text, /1 reached no usable list, so nothing was compared\./);
        assert.match(text, /Finding no similar name on a list does not clear anybody\./);
        assert.match(text, /No list is on file, so no name can be compared\./);
        assert.match(text, /Example Traders ?Customer or supplier ?\n?Nothing was compared ?\n?Not compared ?\n?No list is on file\./);
        assert.doesNotMatch(text, /Similar names waiting for a person\n0/, 'nothing compared is not nothing found');
        assert.doesNotMatch(text, /no match|is clear|cleared/i);
    });
});

test('an area led by its cases or its comparisons says whether it applies and what falls due, also where that did not come', async () => {
    const disputes = area({ key: 'disputes', label: 'Disputes', panels: ['cases'], record_kinds: [] });
    const at = (list, due = dueItems([dueItem()])) => ({
        [`${OF}/compliance-modules/disputes`]: { ...areaPage(disputes), data: { ...areaPage(disputes).data, on_file: { registrations: [], cases: { open: 0, next_hearing_on: null } } } },
        [`${OF}/compliance-due-items`]: due, [`${OF}/compliance-requirements`]: requirements(), '/legal/cases': list, [`${OF}/cases`]: list,
    });
    const failed = () => new Response('{}', { status: 500 });
    const ofACase = dueItem({ key: 'legal_case:3', subject: 'legal_case', subject_id: 3, title: 'Example hearing' });

    for (const list of [{ data: [], meta: {} }, failed]) {
        await look('/legal/controls/disputes', at(list, dueItems([dueItem(), ofACase])), {}, async (page) => {
            const text = page.text();

            assert.match(text, /Applies here/);
            assert.match(text, /Dates already passed\nTrade licence 2026 ?15 days ago/);
            assert.doesNotMatch(text, /Example hearing/, 'a case has its days in the list of cases');
        });
    }
    await look('/legal/controls/sanctions_screening', { ...screeningAnswers(runs([run()], neverRan)), [`${OF}/sanctions-runs`]: failed }, {}, async (page) => assert.match(page.text(), /Applies here/));
});

/* ── Workflows ────────────────────────────────────────────────────────────────────────── */

const workflowTool = area({ key: 'compliance_workflows', label: 'Workflows', label_ar: 'مسارات العمل', panels: ['workflows'], record_kinds: [] });
const workflowWords = {
    recurrences: [], run_states: [{ value: 'running', label: 'Under way', label_ar: 'جارٍ' }],
    step_states: [{ value: 'waiting', label: 'Not its turn yet', label_ar: 'لم يحن دورها' }, { value: 'current', label: 'Now', label_ar: 'الآن' }],
};
const duty = {
    id: 9, title: { en: 'Quarterly return', ar: 'الإقرار الربعي' }, rule_title: 'Quarterly return', rule_title_ar: 'الإقرار الربعي',
    period_start: '2026-10-01', period_end: '2026-12-31', due_on: '2027-01-28',
};
// Nobody's rule describes it, so it is called what somebody called it, and has a day and no period.
const byHand = { id: 10, title: { en: 'Renew the lease', ar: 'تجديد عقد الإيجار' }, rule_title: null, rule_title_ar: null, period_start: null, period_end: null, due_on: '2027-01-31' };
const step = (id, title, titleAr, state, over = {}) => ({
    id, position: id, title, title_ar: titleAr, detail: null, state, due_on: '2026-12-25', due_offset_days: 3, owner: null, evidence_wanted: null, needs_approval: false,
    evidence: [], note: null, carried_out_by: null, carried_out_at: null, approval: null, done_at: null, ...over,
});
const runOf = (id, about) => ({
    id, state: 'running', state_label: 'Under way', state_label_ar: 'جارٍ', started_on: '2026-12-22', period: null, ended_at: null, done: 0, of: 2, about,
    now: { title: 'Gather the figures', title_ar: 'جمع الأرقام', owner: null, due_on: '2026-12-25', overdue: false },
});
const forDuty = { subject: 'obligation', id: 9, module: null, title: 'Quarterly return', title_ar: 'الإقرار الربعي', link: '/legal/status/9?entity=1', period_start: '2026-10-01', period_end: '2026-12-31', withheld: false };
const outOfSight = { subject: 'record', id: null, module: null, title: '•••', title_ar: '•••', link: null, period_start: null, period_end: null, withheld: true };
const workflowAnswers = (under) => ({
    [`${OF}/compliance-modules/compliance_workflows`]: areaPage({ ...workflowTool, requirements: {}, entries: {}, waiting: {} }),
    [`${OF}/compliance-due-items`]: dueItems(), [`${OF}/compliance-requirements`]: requirements(), [`${OF}/compliance-records`]: records(),
    '/legal/obligations': { data: [duty, byHand] },
    [`${OF}/compliance-workflows`]: () => ({
        data: [{
            id: 2, module: 'licences_permits', title: 'Before a return', title_ar: 'قبل الإقرار', purpose: null, status: 'active', recurrence: null, starts_on: null, owner: null,
            steps: [step(1, 'Gather the figures', 'جمع الأرقام', 'waiting')], running: under().length, runs: under(),
        }],
        meta: { legal_entity_id: 1, words: workflowWords },
    }),
    [`${OF}/compliance-workflows/runs/4`]: {
        data: { ...runOf(4, forDuty), stopped_because: null, workflow: { id: 2, title: 'Before a return', title_ar: 'قبل الإقرار' }, steps: [step(1, 'Gather the figures', 'جمع الأرقام', 'current'), step(2, 'Have them read', 'مراجعتها', 'waiting', { evidence_wanted: 'The signed summary' })] },
        meta: { legal_entity_id: 1, words: workflowWords },
    },
});

test('a workflow is started for one duty, counted from a day, and says which duty it is for', async () => {
    let under = [];

    await look('/legal/controls/compliance_workflows', {
        ...workflowAnswers(() => under), [`POST ${OF}/compliance-workflows/2/runs`]: () => { under = [runOf(4, forDuty)]; return { data: { ...under[0], steps: [] } }; },
    }, {}, async (page) => {
        await page.click('Start it');
        const offered = page.all('option').map((option) => option.text().replace(/[\u2068\u2069]/g, ''));
        assert.deepEqual(['Quarterly return, Oct 1 – Dec 31, 2026', 'Renew the lease, Jan 31, 2027'].filter((name) => !offered.includes(name)), [], 'each is offered by what it is called');
        await page.fill('The duty it is for', '9');
        assert.match(page.text(), /Left empty, it counts from today\./);
        await page.fire(page.all('button').findLast((button) => button.text().trim() === 'Start it'), 'click');

        assert.deepEqual(page.asked.find(({ method }) => method === 'POST').body, { legal_obligation_id: 9, started_on: null });
        assert.match(page.text(), /For Quarterly return, Oct 1 – Dec 31, 2026/);
        assert.match(page.text(), /Asks for: The signed summary/, 'its steps are open');
    });
});

test('a workflow about something in a closed area says so and names nothing', async () => {
    await look('/legal/controls/compliance_workflows', workflowAnswers(() => [runOf(5, outOfSight)]), {}, async (page) => {
        assert.match(page.text(), /For something in an area you may not open/);
        assert.doesNotMatch(page.text(), /•••/);
    });
});

/* ── Reports ──────────────────────────────────────────────────────────────────────────── */

const column = (key, type, label, labelAr) => ({ key, type, label, label_ar: labelAr });
const reportColumns = [column('title', 'text', 'Requirement', 'المتطلب'), column('status', 'text', 'Status', 'الحالة'), column('due_on', 'date', 'Due', 'الموعد')];
const reportsArea = area({ key: 'compliance_reports', label: 'Reports', label_ar: 'التقارير', panels: ['reports'], record_kinds: [] });
const reportAnswers = ({ saved = [], meta = {}, entities = [] } = {}) => ({
    [`${OF}/compliance-modules/compliance_reports`]: areaPage({ ...reportsArea, requirements: {}, entries: {}, waiting: {} }),
    '/legal/compliance-modules': areas(reportsArea), [`${OF}/compliance-due-items`]: dueItems(), [`${OF}/compliance-requirements`]: requirements(),
    [`${OF}/compliance-reports`]: {
        data: {
            reports: [
                { key: 'requirements', label: 'Requirements', label_ar: 'المتطلبات', about: 'What is required.', about_ar: 'ما هو مطلوب.', columns: [...reportColumns, column('jurisdiction', 'text', 'Country', 'الدولة')], statuses: WORDS.statuses, period: 'Only what falls due in the period.', period_ar: 'ما يستحق خلال الفترة فقط.', counts_documents: true },
                { key: 'dates', label: 'Dates to meet', label_ar: 'مواعيد', about: 'What falls due.', about_ar: 'ما يستحق.', columns: reportColumns, statuses: [], period: 'Only dates inside the period.', period_ar: 'المواعيد الواقعة ضمن الفترة فقط.', counts_documents: false },
            ],
            saved,
        },
        meta: { formats: ['csv'], entities, documents: [{ value: 'with', label: 'With documents', label_ar: 'لها مستندات' }, { value: 'without', label: 'Without any document', label_ar: 'بلا أي مستند' }] },
    },
    [`${OF}/compliance-reports/requirements`]: {
        data: { dataset: 'requirements', columns: reportColumns, rows: [[{ en: 'Keep a register', ar: 'الاحتفاظ بسجل' }, { en: 'Not assessed', ar: 'لم يُقيَّم' }, '2027-01-31']] },
        meta: { legal_entity_id: 1, total: 1, page: 1, per_page: 50, pages: 1, withheld: 2, undated: 1, ...meta },
    },
    [`${OF}/compliance-reports/dates`]: {
        data: { dataset: 'dates', columns: reportColumns, rows: [] }, meta: { legal_entity_id: 1, total: 0, page: 1, per_page: 50, pages: 1, withheld: 0, undated: 0 },
    },
});

test('a report is narrowed on the page, says what it had to leave out, and is kept as it was asked', async () => {
    await look('/legal/controls/compliance_reports', { ...reportAnswers(), [`POST ${OF}/compliance-reports/saved`]: { data: {} } }, {}, async (page) => {
        const asked = () => page.asked.filter(({ path }) => path === `${OF}/compliance-reports/requirements`);

        assert.match(page.text(), /1 line carries no day that would place it in the period, and is left out\./);
        assert.match(page.text(), /2 lines are withheld from you\./);
        assert.doesNotMatch(page.text(), /Only what falls due in the period\./, 'said once a period is chosen, and not before');
        assert.doesNotMatch(page.text(), /Other legal entities/, 'there is nobody to add');

        await page.fill('Documents', 'without');
        await page.fill('From', '2027-04-01');
        await page.fill('Until', '2027-06-30');
        assert.match(page.text(), /Only what falls due in the period\./);
        assert.deepEqual(['documents', 'from', 'to'].map((key) => asked().at(-1).query.get(key)), ['without', '2027-04-01', '2027-06-30']);

        await page.click('Keep this report');
        await page.fill('Name', 'Second quarter');
        await page.click('Save');
        const kept = page.asked.find(({ method }) => method === 'POST').body;
        assert.deepEqual([kept.dataset, kept.name, kept.documents, kept.from, kept.to], ['requirements', 'Second quarter', 'without', '2027-04-01', '2027-06-30']);

        // A period that ends before it begins is said to be one, and shows no list as its answer.
        const before = asked().length;
        await page.fill('Until', '2027-03-01');
        assert.match(page.text(), /This day comes before the first one\./);
        assert.doesNotMatch(page.text(), /Keep a register/);
        assert.ok(asked().slice(before).every(({ query }) => query.get('to') !== '2027-03-01'), 'the server is not asked for it');
        assert.equal(page.all('button').find((button) => button.text().trim() === 'CSV').props.disabled, true);
    });
});

test('another report is not asked about a country or papers it knows nothing of', async () => {
    await look('/legal/controls/compliance_reports', reportAnswers(), {}, async (page) => {
        await page.fill('Country', '1');
        await page.fill('Documents', 'with');
        await page.fill('From', '2027-04-01');
        await page.fill('Report', 'dates');

        // Left on, a choice whose field has gone would empty the list and nobody could see why.
        const { query } = page.asked.filter(({ path }) => path === `${OF}/compliance-reports/dates`).at(-1);
        assert.deepEqual([query.get('jurisdiction_id'), query.get('documents'), query.get('from')], [null, null, '2027-04-01']);
        assert.doesNotMatch(page.text(), /Country/);
    });
});

test('a kept report asks again exactly what it was kept with', async () => {
    const saved = [{ id: 4, name: 'Second quarter', dataset: 'requirements', columns: ['title', 'due_on'], filters: { from: '2027-04-01', to: '2027-06-30', documents: 'with' }, saved_by: 'Example Reviewer', saved_at: '2026-12-01T09:00:00Z' }];

    await look('/legal/controls/compliance_reports', reportAnswers({ saved }), { permissions: ['legal.view'] }, async (page) => {
        await page.click('Second quarter');
        const { query } = page.asked.filter(({ path }) => path === `${OF}/compliance-reports/requirements`).at(-1);
        assert.deepEqual([query.get('from'), query.get('to'), query.get('documents'), query.get('status')], ['2027-04-01', '2027-06-30', 'with', null]);
        assert.ok(!buttons(page).some((one) => one === 'Keep this report' || one === 'Remove' || one === 'CSV'), 'a reader neither keeps, removes nor downloads');
    });
});

test('a report about several entities is asked at their own address and says whose each line is', async () => {
    const [first, second] = [{ en: 'Example Trading LLC', ar: 'شركة المثال' }, { en: 'Example Second LLC', ar: 'شركة المثال الثانية' }];
    const answers = {
        ...reportAnswers({
            entities: [{ id: 2, label: second.en, label_ar: second.ar }],
            saved: [
                { id: 4, name: 'Both of us', dataset: 'dates', columns: ['title', 'status', 'due_on'], filters: { entities: [1, 2] }, entities_left_out: 0, saved_by: 'Example Reviewer', saved_at: '2026-12-01T09:00:00Z' },
                { id: 5, name: 'The whole group', dataset: 'dates', columns: ['title'], filters: {}, entities_left_out: 2, saved_by: 'Example Reviewer', saved_at: '2026-12-01T09:00:00Z' },
            ],
        }),
        '/legal/compliance-reports/dates': {
            data: {
                dataset: 'dates', columns: [column('entity', 'text', 'Legal entity', 'الكيان القانوني'), ...reportColumns],
                rows: [[first, { en: 'Early permit', ar: 'تصريح أول' }, null, '2027-01-10'], [second, { en: 'Later permit', ar: 'تصريح لاحق' }, null, '2027-01-20']],
            },
            meta: { legal_entity_ids: [1, 2], total: 2, page: 1, per_page: 50, pages: 1, withheld: 0, undated: 0 },
        },
        [`POST ${OF}/compliance-reports/saved`]: { data: {} },
    };

    await look('/legal/controls/compliance_reports', answers, {}, async (page) => {
        const together = () => page.asked.filter(({ path }) => path === '/legal/compliance-reports/dates');
        assert.match(page.text(), /It also covers 2 legal entities that are not open to you\./);
        assert.equal(together().length, 0, 'nobody asked about another entity yet');

        await page.click('Both of us');
        assert.deepEqual(together().at(-1).query.getAll('entities[]'), ['1', '2']);
        assert.match(page.text(), /Legal entity[\s\S]*Example Trading LLC[\s\S]*Early permit[\s\S]*Example Second LLC[\s\S]*Later permit/);

        await page.click('Keep this report');
        await page.fill('Name', 'Ours');
        await page.click('Save');
        assert.deepEqual(page.asked.find(({ method }) => method === 'POST').body.entities, [1, 2]);

        // Taken out again, the question is this entity's own and goes to its own address.
        const before = together().length;
        page.fire(page.all('button').find((one) => /Remove .*Example Second LLC/.test(one.props['aria-label'] ?? '')), 'click');
        await page.settle();
        assert.equal(together().length, before);
        const alone = page.asked.filter(({ path }) => path === `${OF}/compliance-reports/dates`).at(-1);
        assert.deepEqual(alone.query.getAll('entities[]'), [], 'an empty list would name no entity at all');
    });
});

test('whoever may see all of it takes what the registers rest on as one package', async () => {
    const evidence = area({ key: 'compliance_evidence', label: 'Evidence', label_ar: 'الأدلة', panels: ['evidence'], record_kinds: [] });
    const columns = [column('document', 'text', 'Document', 'المستند')];
    const making = `${OF}/compliance-reports/evidence-package`;
    const answers = (mayPackage) => ({
        [`${OF}/compliance-modules/compliance_evidence`]: areaPage({ ...evidence, requirements: {}, entries: {}, waiting: {} }),
        '/legal/compliance-modules': areas(evidence), [`${OF}/compliance-due-items`]: dueItems(), [`${OF}/compliance-requirements`]: requirements(),
        [`${OF}/compliance-reports`]: {
            data: { reports: [{ key: 'evidence', label: 'Evidence', label_ar: 'الأدلة', about: 'The documents relied on.', about_ar: 'المستندات التي جرى الاستناد إليها.', columns, statuses: [], period: '', period_ar: '', counts_documents: false }], saved: [] },
            meta: { formats: ['csv'], entities: [], documents: [], may_package: mayPackage },
        },
        [`${OF}/compliance-reports/evidence`]: { data: { dataset: 'evidence', columns, rows: [] }, meta: { legal_entity_id: 1, total: 0, page: 1, per_page: 50, pages: 1, withheld: 0, undated: 0 } },
        [`POST ${making}`]: { data: { download_url: 'https://fixtures.test/api/v1/exports/download/fixture-token' } },
        '/exports/download/fixture-token': () => new Response('fixture'),
    });

    // What the browser would be handed to save, by the name it is given.
    const saved = [];
    const { createElement } = document;
    document.createElement = (tag) => (tag === 'a' ? { click() { saved.push(this.download); }, remove() {} } : createElement(tag));
    try {
        await look('/legal/controls/compliance_evidence', answers(true), {}, async (page) => {
            assert.match(page.text(), /who opened the originals\. The originals stay here\./);
            await page.click('Download the package');
            assert.deepEqual(page.asked.filter(({ method }) => method === 'POST').map(({ path }) => path), [making]);
            assert.match(saved.join(), /^compliance-evidence-package-\d{4}-\d{2}-\d{2}\.zip$/);
        });
    } finally {
        document.createElement = createElement;
    }

    await look('/legal/controls/compliance_evidence', answers(false), {}, async (page) => {
        assert.doesNotMatch(page.text(), /Evidence package/);
    });
});

test('a file that takes long is watched where it was asked for, saved when it is there, and says why where it stops', async () => {
    const area_ = area({ key: 'compliance_reports', label: 'Reports', label_ar: 'التقارير', panels: ['reports'], record_kinds: [] });
    const columns = [column('label', 'text', 'Entry', 'القيد')];
    const row = (status, over = {}) => ({ data: { id: 7, format: 'csv', status, download_url: null, progress_rows: 0, ...over }, meta: { retention_hours: 48 } });
    const answers = (then) => ({
        [`${OF}/compliance-modules/compliance_reports`]: areaPage({ ...area_, requirements: {}, entries: {}, waiting: {} }), '/legal/compliance-modules': areas(area_),
        [`${OF}/compliance-due-items`]: dueItems(), [`${OF}/compliance-requirements`]: requirements(),
        [`${OF}/compliance-reports`]: {
            data: { reports: [{ key: 'requirements', label: 'Requirements', label_ar: 'المتطلبات', about: 'What is asked.', about_ar: 'ما هو مطلوب.', columns, statuses: [], period: '', period_ar: '', counts_documents: false }], saved: [] },
            meta: { formats: ['csv'], entities: [], documents: [], may_package: false },
        },
        [`${OF}/compliance-reports/requirements`]: { data: { dataset: 'requirements', columns, rows: [] }, meta: { legal_entity_id: 1, total: 9000, page: 1, per_page: 50, pages: 180, withheld: 0, undated: 0 } },
        [`POST ${OF}/compliance-reports/exports`]: row('queued'),
        '/exports/7': () => then.shift(),
        '/exports/download/fixture-token': () => new Response('fixture'),
    });
    const until = async (page, words) => {
        for (let tries = 0; tries < 60 && !words.test(page.text()); tries += 1) await new Promise((done) => { setTimeout(done, 100); });
        assert.match(page.text(), words);
    };

    const saved = [];
    const { createElement } = document;
    document.createElement = (tag) => (tag === 'a' ? { click() { saved.push(this.download); }, remove() {} } : createElement(tag));
    try {
        await look('/legal/controls/compliance_reports', answers([row('running', { progress_rows: 5000 }), row('completed', { download_url: 'https://fixtures.test/api/v1/exports/download/fixture-token' })]), {}, async (page) => {
            await page.click('Download as CSV');
            await until(page, /waiting its turn\..*kept for 48 hours under\s+Exports/s);
            await until(page, /being written\..*5,000/s);
            assert.deepEqual(saved, []);
            await until(page, /ready and was saved/);
            assert.match(saved.join(), /^compliance-requirements-\d{4}-\d{2}-\d{2}\.csv$/);
            assert.equal(page.asked.filter(({ method }) => method === 'POST').length, 1, 'the work was asked for again');
        });
        await look('/legal/controls/compliance_reports', answers([row('failed', { error: 'Your role no longer includes what this file would hold.', error_ar: 'لم تعد صلاحياتك تشمل ما كان سيحتويه هذا الملف.' })]), {}, async (page) => {
            await page.click('Download as CSV');
            await until(page, /The file was not made\. Your role no longer includes what this file would hold\./);
        });
        assert.equal(saved.length, 1);
    } finally {
        document.createElement = createElement;
    }
});

/* ── Arabic ───────────────────────────────────────────────────────────────────────────── */

/* ── What legal work costs ────────────────────────────────────────────────────────────── */

const costs = area({ key: 'legal_cost_forecast', label: 'Legal costs', label_ar: 'التكاليف القانونية', panels: ['cost'], record_kinds: [], required_permission: 'legal.view_financial_exposure' });
const kwd = (value, over = {}) => ({ state: 'ok', value, currency: 'KWD', decimals: 3, ...over });
const costAnswers = (forecast) => ({
    [`${OF}/compliance-modules/legal_cost_forecast`]: areaPage({ ...costs, requirements: {}, entries: {}, waiting: {} }), [`${OF}/compliance-due-items`]: dueItems(), [`${OF}/compliance-requirements`]: requirements(),
    [`${OF}/legal-costs`]: { data: { currency: 'KWD', window: { from: '2026-01-01', to: '2026-12-22' }, incurred: kwd('18196.250'), committed: kwd('320.000'), forecast }, meta: { horizon_months: 3 } },
    [`${OF}/legal-cost-entries`]: { data: [], meta: { total: 0, page: 1, per_page: 50, pages: 1, categories: [], states: [] } },
    [`${OF}/cost-budget`]: { data: { year: 2026, subject: {}, books: [], expected: null, note: null }, meta: { years: [2025, 2026, 2027] } },
});
const estimated = kwd('2100.000', {
    state: 'estimated', basis: 'Worked out from ten recorded months.', basis_ar: 'محسوب من عشرة أشهر مسجَّلة.',
    meta: {
        method: 'naive',
        methods_considered: [
            { method: 'linear_trend', label: 'Straight-line trend', label_ar: 'الاتجاه الخطي', accuracy: { mae: null, reason: 'Too few months to hold any back.', reason_ar: 'الأشهر أقل من أن يُحجز بعضها للاختبار.' } },
            { method: 'naive', label: 'Last value repeated', label_ar: 'تكرار آخر قيمة', accuracy: { mae: '20.0000' } },
        ],
    },
});

test('an estimate of costs says which methods were tried, how wrong each has been, or why it was not tried', async () => {
    await look('/legal/controls/legal_cost_forecast', costAnswers(estimated), {}, async (page) => {
        const text = page.text();

        // The one used first, then the others with why each was not.
        assert.match(text, /Methods considered[^]*Last value repeated ?Used[^]*20\.000[^]*Straight-line trend ?Too few months to hold any back\./);
    });

    // With too short a record there is no estimate, and so no method to defend.
    const none = { state: 'unavailable', value: null, reason: 'insufficient_history', detail: 'Four months in a row are needed.', detail_ar: 'المطلوب أربعة أشهر متتالية.' };
    await look('/legal/controls/legal_cost_forecast', costAnswers(none), {}, async (page) => {
        assert.match(page.text(), /Four months in a row are needed\./);
        assert.doesNotMatch(page.text(), /Methods considered/);
    });
});

test('a budget of legal costs that was approved names its version and is not changed from there', async () => {
    const month = (at, over) => ({ id: at, period: { type: 'month', start: `2026-0${at}-01`, end: `2026-0${at}-28` }, budget: kwd('100.000'), actual: kwd('90.000'), status: 'on_track', alert_at_percent: 80, version: null, ...over });
    const one = (set, periods) => ({ ...costAnswers(estimated), [`${OF}/cost-budget`]: { data: { year: 2026, subject: {}, expected: null, note: null, books: [{ company: { id: 1, name: 'Invented Trading' }, currency: 'KWD', has_accounts: true, spent: kwd('180.000'), budgets: [{ set, year: { budget: kwd('200.000'), actual_to_date: kwd('180.000'), remaining: kwd('20.000'), consumption_percent: { state: 'ok', value: '90' } }, periods }] }] }, meta: { years: [2026] } } });
    const version = { id: 4, number: 2, legal_entity_id: 7, approved_at: '2026-06-20T08:00:00Z' };

    await look('/legal/controls/legal_cost_forecast', one(null, [month(1), month(2, { version })]), {}, async (page) => assert.match(page.text(), /Version 2, approved on Jun 20, 2026/));
    await look('/legal/controls/legal_cost_forecast', one({ via: 'plan', id: 3, cadence: 'monthly', amount: '100.000', currency: 'KWD', alert_at_percent: 80, note: null }, [month(1), month(2)]), {}, async (page) => assert.doesNotMatch(page.text(), /Version \d/));
});

test('in Arabic every page keeps its figures in place and uses the server\'s Arabic words', async () => {
    const rows = [requirement({ due_on: '2027-01-31' }), requirement({ id: 4, source_class: 'platform_rule' }), requirement({ id: 6, source_class: 'internal_policy', status: 'met' })];
    const read = (path, answers, expected) => look(path, answers, { locale: 'ar' }, async (page) => {
        for (const words of expected) assert.match(page.text(), words);
        assert.deepEqual(page.driftingFigures(), [], path);
        assert.doesNotMatch(page.text(), /[٠-٩]/, 'figures are written 12, not in Arabic-Indic digits');
        assert.doesNotMatch(page.text(), /legal\.compliance\./, 'every word has its translation');
    });

    await read('/legal/controls', landing({ modules: [area({ entries: { live: 12, expired: 3 }, requirements: { unknown: 2 } })], due: dueItems([dueItem()]), asked: requirements(...rows) }), [/الرخص والتصاريح/, /قانون/, /قاعدة منصة/]);
    await read('/legal/controls/licences_permits', areaAnswers({ page: { registers: [permits({ entries: { live: 1 } })], held: [missing] }, rows, due: dueItems([dueItem()]) }), [/تصريح تخزين/, /غير موجود/]);
    await read('/legal/controls/licences_permits', areaAnswers({ page: { panels: ['markets'], follows_the_market: true, coverage: markets } }), [/ألمانيا\n.*\nلا توجد قاعدة معتمدة تغطي هذا السوق/, /مسودات تنتظر الاعتماد: 12/]);
    await read('/legal/controls/compliance_reports', reportAnswers({ meta: { undated: 12 } }), [/12 سطراً لا تحمل تاريخاً/, /سطران محجوبان عنك/]);
    await read('/legal/controls/compliance_workflows', workflowAnswers(() => [runOf(4, forDuty)]), [/يخص الإقرار الربعي، /, /جمع الأرقام/]);
    await read('/legal/controls/legal_cost_forecast', costAnswers(estimated), [/الاتجاه الخطي/, /الأشهر أقل من أن يُحجز بعضها للاختبار/]);
    await read('/legal/controls/licences_permits/records/5', { [`${OF}/compliance-records/5`]: recordPage({ missing: ['permit_number'] }) }, [/الرخصة التجارية 2026/, /رقم التصريح/]);
    await read('/legal/controls/licences_permits/requirements/2', { [`${OF}/compliance-requirements/2`]: requirementPage({ due_on: '2027-01-31' }) }, [/حيازة تصريح تخزين/, /الجريدة التجريبية/]);
});
