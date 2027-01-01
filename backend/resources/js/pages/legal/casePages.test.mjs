/*
 * The case file and one case's own page, opened and read.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../testing/openPage.mjs';
import { legalEntities, money } from '../../testing/legal.mjs';

const row = (over = {}) => ({
    id: 3, legal_entity_id: 1, type: 'appeal', forum: 'court', posture: 'brought_by_us', stage: 'lodged', is_closed: false, is_proposal: false,
    title: 'Appeal against the refusal', title_ar: 'استئناف غرامة 5%', counterparty: 'Example Tax Authority', masked: false,
    jurisdiction_id: 1, jurisdiction: 'Kuwait', jurisdiction_ar: 'الكويت', authority: null, authority_ar: null, forum_name: 'Example Court', reference: 'APP-8',
    filed_on: '2026-12-17', hearing_on: null, decision_on: null, action_deadline: '2027-01-03', is_overdue: false,
    contests_case_id: 2, responsible: 'Owner', responsible_user_id: 9, risk_count: 1, recorded_at: '2026-12-17T09:00:00Z', ...over,
});

const violation = row({ id: 1, type: 'violation', forum: 'authority', posture: 'brought_against_us', stage: 'decided', is_closed: true, title: 'Penalty notice', title_ar: 'إشعار غرامة', forum_name: 'Example Tax Authority', filed_on: null, decision_on: '2026-10-23', action_deadline: null, contests_case_id: null });

const file = (rows, meta = {}) => ({
    data: rows,
    meta: { legal_entity_id: 1, count: rows.length, open: 2, overdue: 0, no_deadline: 1, proposals: 0, may_read_financial_exposure: true, may_read_parties: true, ...meta },
});

const step = (one, over = {}) => ({
    step: 'case', is_this: false, id: one.id, type: one.type, stage: one.stage, is_closed: one.is_closed, is_proposal: false, contests_case_id: one.contests_case_id,
    title: one.title, title_ar: one.title_ar, masked: false, filed_on: one.filed_on, decision_on: one.decision_on, action_deadline: one.action_deadline, is_overdue: one.is_overdue, ...over,
});

const penaltyStep = { step: 'penalty', id: 7, title: 'The return was late', title_ar: 'تأخّر الإقرار', masked: false, severity: 'critical', determination: 'determined', is_proposal: false, is_contested: true, penalty: { figure: money('4500.000'), basis: 'actual' }, exposure_withheld: false };

const chain = (over = {}) => ({
    contests: [], contested_by: [],
    risks: [{ link: 'contests_penalty', risk_id: 7, note: null, risk: null }],
    whole: [step(violation), penaltyStep, step(row({ id: 2, type: 'objection', stage: 'decided', is_closed: true, title: 'Objection to the amount', title_ar: 'اعتراض على المقدار', decision_on: '2026-12-04' })), step(row(), { is_this: true })],
    ...over,
});

const one = (over = {}) => ({
    data: { ...row(), description: 'The penalty is too high.', description_ar: 'الغرامة أعلى من 5% بكثير.', decision_summary: null, decision_summary_ar: null, decision_document: null, chain: chain(), fines: [], fine_on: [], may_move_to: ['under_review', 'decided', 'withdrawn'], ...over },
    meta: { may_read_financial_exposure: true, may_read_parties: true },
});

const answers = (over = {}) => ({
    '/legal/entities': legalEntities(),
    '/legal/entities/1/cases': file([row(), row({ id: 5, type: 'dispute', forum: 'between_the_parties', forum_name: null, posture: 'brought_against_us', stage: 'draft', title: 'Rent increase', title_ar: 'زيادة الإيجار', counterparty: null, action_deadline: null, contests_case_id: null, responsible: null })]),
    '/legal/entities/1/cases/3': one(),
    '/legal/entities/1/cases/3/history': { data: [{ id: 1, action: 'legal.case_opened', actor_name: 'Owner', changes: { type: { from: null, to: 'appeal' }, stage: { from: null, to: 'draft' } }, at: '2026-12-17T09:00:00Z' }] },
    '/legal/entities/1/cases/3/privileged-documents': { data: [] },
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

/* ── The file ─────────────────────────────────────────────────────────────────────────── */

test('the file leads with the case to answer first, and a case with no deadline is not one with nothing due', async () => {
    const text = await read('/legal/cases', answers());

    assert.match(text, /Next deadline\nJan 0?3\nIn 12 days\nAppeal against the refusal\nAppeal: Lodged\nExample Court/);
    assert.match(text, /Open, no deadline recorded\n1/);
    assert.match(text, /Rent increase ?Dispute ?Brought against us ?Between the parties\nDraft\nNobody yet\nNo deadline recorded/);
});

test('a case can be opened where neither the days nor the list of them came', async () => {
    const failed = () => new Response(JSON.stringify({ error: 'server_error', message: 'Not now.', message_ar: 'ليس الآن.' }), { status: 500 });
    await read('/legal/cases', answers({ '/legal/entities/1/cases': failed }), {}, (page) => {
        assert.ok(page.all('button').some((one) => one.text() === 'Open a case'), page.text());
    });
});

test('what is chosen in the menus never changes what has to be answered first', async () => {
    const text = await read('/legal/cases?type=claim&show=closed', answers({
        '/legal/entities/1/cases': ({ query }) => (query.get('type') === 'claim' ? file([]) : file([row({ is_overdue: true, action_deadline: '2026-12-01' })], { overdue: 1 })),
    }));

    assert.match(text, /Deadline that has passed\nDec 0?1\n/);
    assert.match(text, /No recorded case matches these filters\./);
});

test('an entity with no open case says what that rests on', async () => {
    const text = await read('/legal/cases', answers({ '/legal/entities/1/cases': file([], { open: 0, no_deadline: 0 }) }));

    assert.match(text, /No case has been recorded for this entity\. Only what somebody has recorded is here\./);
    assert.match(text, /Open a case/);
    assert.doesNotMatch(text, /No case is open|All cases|Any stage/, 'said once: no lead of nought over it, and nothing to narrow');
});

test('no case open is not said of a case that is open without a deadline, nor the other way round', async () => {
    // The first list the page asks for is the one of what has to be answered; the closed case is in the file under it.
    let isHead = true;
    const closed = await read('/legal/cases', answers({ '/legal/entities/1/cases': () => {
        const rows = isHead ? [] : [violation];
        isHead = false;

        return file(rows, { open: 0, no_deadline: 0 });
    } }));
    assert.match(closed, /No case is open/);
    assert.doesNotMatch(closed, /No open case has a deadline recorded/);

    const undated = await read('/legal/cases', answers({ '/legal/entities/1/cases': file([row({ action_deadline: null })], { open: 1, no_deadline: 1 }) }));
    assert.match(undated, /No open case has a deadline recorded/);
    assert.doesNotMatch(undated, /No case is open/);
});

test('a page about one entity says which companies it is about wherever some are left out, and a record always', async () => {
    const both = { companies: [{ id: 1, name: 'First Trading' }, { id: 2, name: 'Second Trading' }] };

    for (const path of ['/legal/cases', '/legal/cases/3']) {
        assert.match(await read(path, answers(), { ...both, selected: [2] }), /Companies shown: ?Second Trading/, path);
    }
    // Several of them are not all of them either.
    const three = { companies: [...both.companies, { id: 3, name: 'Third Trading' }], selected: [1, 2] };
    assert.match(await read('/legal/cases', answers(), three), /Companies shown/);
    assert.doesNotMatch(await read('/legal/cases', answers(), three), /Companies shown: ?All companies/);
    assert.doesNotMatch(await read('/legal/cases', answers(), { ...both, selected: [1, 2] }), /Companies shown/, 'none is left out, and the entity is the choice');
    assert.match(await read('/legal/cases/3', answers(), { ...both, selected: [1, 2] }), /Companies shown: ?All companies/);
});

test('an objection cannot be sent without what it objects to, and a penalty and a decision are told apart', async () => {
    const given = answers({
        '/legal/jurisdictions': { data: [] },
        '/legal/tasks/people': { data: [] },
        '/legal/entities/1/risks': { data: [{ id: 7, title: 'The return was late', title_ar: 'تأخّر الإقرار', masked: false }], meta: {} },
        'POST /legal/entities/1/cases': ({ body }) => (body.description_ar ? { data: row() } : new Response(JSON.stringify({
            error: 'unprocessable', problems: ['missing:description_ar'], details: [{ code: 'missing:description_ar', en: 'Say it in Arabic as well.', ar: 'اذكره بالعربية أيضاً.' }],
        }), { status: 422 })),
    });

    await read('/legal/cases', given, {}, async (page) => {
        await page.click('Open a case');
        assert.ok(!page.text().includes('What it contests'), 'asked of a case that contests nothing');
        await page.fill('Kind of case', 'objection');
        await page.click('Open it');
        assert.match(page.text(), /Still needed: Which side we are on, What it contests, Title, What it is about, Where it is heard\./);
        assert.equal(sent(page), undefined, 'sent only to be refused');

        assert.match(page.text(), /The penalty for "The return was late"/);
        assert.match(page.text(), /Dispute: Rent increase/);
        await page.fill('Which side we are on', 'brought_by_us');
        await page.fill('What it contests', 'risk:7');
        await page.fill('Title (In English)', 'Against the penalty');
        await page.fill('What it is about (In English)', 'The return was on time.');
        await page.fill('Where it is heard', 'authority');
        await page.fill('Name of the authority or the court', 'Example Tax Authority');
        await page.click('Open it');
        assert.match(page.text(), /Say it in Arabic as well\./, 'the server’s own reason is not shown');

        await page.fill('What it is about (In Arabic)', 'قُدِّم الإقرار في موعده.');
        await page.click('Open it');
        assert.deepEqual(sent(page).body, {
            type: 'objection', posture: 'brought_by_us', contests_risk_id: 7, title: 'Against the penalty',
            description: 'The return was on time.', description_ar: 'قُدِّم الإقرار في موعده.', forum: 'authority', forum_name: 'Example Tax Authority',
        });
        assert.equal(page.where().path, '/legal/cases/3', 'the new case is not opened');
    });
});

/* ── One case ─────────────────────────────────────────────────────────────────────────── */

test('a case found by the search opens on its own page and not on the list', async () => {
    const text = await read('/legal/cases/3?entity=1', answers());

    assert.match(text, /The whole matter/);
    assert.ok(!text.includes('The case file'));
});

test('the matter is whole from any step of it: what was found, the penalty, the objection, the appeal', async () => {
    const text = await read('/legal/cases/3', answers());

    assert.match(text, /The whole matter\n[^\n]+\nLink a risk\nViolation\nPenalty notice\nDecided\nOct 23, 2026\nPenalty\nThe return was late\nThe case contests its penalty\n4,500\.000 ?KWD ?Imposed by an authority\nObjection\nObjection to the amount\nDecided\nDec 0?4, 2026\nAppeal\nAppeal against the refusal ?This case\nLodged\nAnswer by Jan 0?3, 2027/);
    assert.match(text, /Case opened: Appeal, Draft/);
});

test('an open case with no deadline on record does not read as one with nothing due', async () => {
    const text = await read('/legal/cases/3', answers({ '/legal/entities/1/cases/3': one({ action_deadline: null }) }));

    assert.match(text, /Answer by\nNo deadline recorded\n[^]*?\nLodged ?Nobody has recorded the day this has to be answered\. That does not mean there is none\./);
});

test('a decided case says what was decided, and the next step against it opens already knowing what it contests', async () => {
    const decided = one({ stage: 'decided', is_closed: true, decision_on: '2026-12-20', decision_summary: 'The penalty stands.', decision_summary_ar: 'الغرامة قائمة.', decision_document: 'DEC-9', may_move_to: [] });
    const given = answers({
        '/legal/entities/1/cases/3': decided,
        '/legal/entities/1/cases': file([row()]),
        '/legal/jurisdictions': { data: [] },
        '/legal/tasks/people': { data: [] },
        '/legal/entities/1/risks': { data: [], meta: {} },
        'POST /legal/entities/1/cases': { data: row({ id: 3 }) },
    });

    await read('/legal/cases/3', given, {}, async (page) => {
        assert.match(page.text(), /Decided on\nDec 20, 2026\nViolation[^\n]*\nObjection[^\n]*\nAppeal[^\n]*\nDecided\n[^]*What was decided\nThe penalty stands\.\nWhat it is about/);
        assert.ok(!page.text().includes('Record what happened next'), 'a closed case is offered another stage');
        await page.click('Appeal this decision');
        await page.fill('Title (In English)', 'Second appeal');
        await page.fill('What it is about (In English)', 'The first court did not read the receipt.');
        await page.fill('Where it is heard', 'between_the_parties');
        await page.click('Open it');
        assert.deepEqual(sent(page).body, {
            type: 'appeal', posture: 'brought_by_us', contests_case_id: 3, title: 'Second appeal', description: 'The first court did not read the receipt.',
            forum: 'between_the_parties', counterparty: 'Example Tax Authority', jurisdiction_id: '1',
        });
    });
});

test('a stage asks for the day it needs, and what was decided in both languages', async () => {
    await read('/legal/cases/3', answers({ 'POST /legal/entities/1/cases/3/stage': { data: row() } }), {}, async (page) => {
        await page.click('Record what happened next');
        assert.ok(!page.text().includes('Reference of the decision'));
        await page.fill('The case is now', 'decided');
        assert.ok(!page.text().includes('The day the next step has to be taken by.'), 'a decided case has no next step of its own');
        await page.fill('Decided on', '2026-12-21');
        await page.fill('What was decided (In English)', 'Upheld.');
        await page.fill('What was decided (In Arabic)', 'أُيِّدت.');
        await page.click('Record it');
        assert.deepEqual(sent(page).body, { stage: 'decided', decision_on: '2026-12-21', decision_summary: 'Upheld.', decision_summary_ar: 'أُيِّدت.' });
    });
});

test('a draft that stops being an objection stops contesting, and one that left the court loses its name', async () => {
    const draft = one({ type: 'objection', stage: 'draft', contests_case_id: 1 });

    await read('/legal/cases/3', answers({
        '/legal/entities/1/cases/3': draft,
        '/legal/entities/1/risks': { data: [], meta: {} },
        '/legal/tasks/people': { data: [] },
        '/legal/jurisdictions': { data: [] },
        'PATCH /legal/entities/1/cases/3': draft,
    }), { permissions: ['legal.view', 'legal.manage_obligations'] }, async (page) => {
        await page.click('Correct the draft');
        await page.fill('Kind of case', 'claim');
        await page.fill('Where it is heard', 'between_the_parties');
        await page.click('Save');

        const { body } = sent(page);
        assert.deepEqual([body.type, body.contests_case_id, body.forum_name], ['claim', null, null]);
        // Everything else is sent as it stood: the server reads a draft whole.
        assert.deepEqual([body.title, body.posture], ['Appeal against the refusal', 'brought_by_us']);
    });
});

test('privileged papers are asked for only by somebody who may read them, and nobody else learns there are any', async () => {
    await read('/legal/cases/3', answers(), { permissions: ['legal.view', 'legal.manage_obligations'] }, (page) => {
        assert.ok(!/privileged/i.test(page.text()));
        assert.ok(!page.asked.some(({ path }) => path.includes('privileged')), 'the request itself would be refused');
    });

    const paper = { id: 4, title: 'Advice', title_ar: 'رأي', classification_label: 'Legal opinion', classification_label_ar: 'رأي قانوني', privileged_by: 'Owner', privileged_at: '2026-12-17T09:00:00Z', privilege_reason: 'Written by counsel.' };
    const text = await read('/legal/cases/3', answers({ '/legal/entities/1/cases/3/privileged-documents': { data: [paper] } }), { permissions: ['legal.view', 'legal.view_privileged'] });
    assert.match(text, /Advice ?Written by counsel\.\nLegal opinion\nOwner, on Dec 17, 2026/);
    assert.ok(!text.includes('Mark a document as privileged'), 'an act that would be refused');
});

/** Without the marks that keep a figure whole in a line of Arabic. */
const plain = (words) => words.replace(/[\u2066-\u2069]/g, '');

test('marking a paper says how many redacted copies were marked with it, and each is named as one', async () => {
    const paper = (over) => ({ id: 4, title: 'Advice', title_ar: 'رأي', classification_label: 'Legal opinion', classification_label_ar: 'رأي قانوني', privileged_by: 'Owner', privileged_at: '2026-12-17T09:00:00Z', privilege_reason: 'Written by counsel.', ...over });
    let marked = [];
    const given = (copies) => answers({
        '/legal/entities/1/cases/3/privileged-documents': () => ({ data: marked }),
        '/legal/entities/1/documents': { data: [{ id: 4, title: 'Advice', title_ar: 'رأي' }] },
        'POST /legal/entities/1/documents/4/privilege': () => {
            marked = [paper(), paper({ id: 9, title: 'Advice for the bank', is_redacted_copy: true })];

            return { data: { ...paper(), redacted_copies_marked: copies } };
        },
    });
    const mark = async (page) => {
        await page.click('Mark a document as privileged');
        assert.match(page.text(), /the redacted copies made from it are marked with it\./);
        await page.fill('Document', '4');
        await page.fill('Why it is privileged', 'Written by counsel.');
        await page.click('Mark it');

        return page.toasts();
    };
    const permissions = ['legal.view', 'legal.view_privileged', 'legal.manage_documents'];

    const text = await read('/legal/cases/3', given(1), { permissions }, async (page) => assert.deepEqual((await mark(page)).map(plain), ['Redacted copies marked with it: 1']));
    assert.match(text, /Advice for the bank ?A redacted copy ?Written by counsel\./);
    assert.ok(!/Advice ?A redacted copy/.test(text));

    marked = [];
    await read('/legal/cases/3', given(0), { permissions }, async (page) => assert.deepEqual(await mark(page), []));
});

test('a reader without the names or the money sees the shape of the matter and that the rest is withheld', async () => {
    const hidden = (item) => ({ ...item, title: null, title_ar: null, masked: true, ...(item.step === 'penalty' ? { penalty: null, exposure_withheld: true } : {}) });
    const text = await read('/legal/cases/3', answers({
        '/legal/entities/1/cases/3': one({ title: null, title_ar: null, counterparty: null, reference: null, description: null, description_ar: null, masked: true, chain: chain({ whole: chain().whole.map(hidden) }) }),
    }), { permissions: ['legal.view'] });

    assert.match(text, /Violation\nTitle withheld\nDecided/);
    assert.match(text, /Penalty\nTitle withheld\nThe case contests its penalty\nWithheld/);
    assert.ok(!/4,500|Example Tax Authority|Link a risk|Record what happened next/.test(text));
});

test('in Arabic both pages keep every figure whole and leave nothing in English', async () => {
    for (const path of ['/legal/cases', '/legal/cases/3']) {
        const text = await read(path, answers(), { locale: 'ar' }, (page) => assert.deepEqual(page.driftingFigures(), []));
        const ours = text.replace(/First Trading( Company W\.L\.L\.)?|Example (Tax Authority|Court)|Owner|KWD|APP/g, '');
        assert.ok(!/[a-z]{4,}/i.test(ours), `left in English: ${ours.match(/[a-z]{4,}[^\n]*/i)}`);
    }
});

test('a case half written is asked about before it is given up, and one nobody began is not', async () => {
    const given = answers({
        '/legal/jurisdictions': { data: [] },
        '/legal/tasks/people': { data: [] },
        '/legal/entities/1/risks': { data: [], meta: {} },
    });

    await read('/legal/cases', given, {}, async (page) => {
        await page.click('Open a case');
        await page.click('Cancel');
        assert.doesNotMatch(page.text(), /Leave without saving/);

        await page.click('Open a case');
        const words = page.all('textarea')[0] ?? page.all('input')[0];
        Object.assign(words, { value: 'What the letter says', _value: 'What the letter says' });
        await page.fire(words, 'input');
        await page.click('Cancel');
        assert.match(page.text(), /Leave without saving\?\nWhat you wrote in “Open a case” is not saved/);
        await page.click('Keep writing');
        assert.doesNotMatch(page.text(), /Leave without saving/);
        assert.ok(page.all('form').length > 0, 'the form is still there');
    });
});
