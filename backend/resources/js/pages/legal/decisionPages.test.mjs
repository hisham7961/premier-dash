/*
 * What a company's bodies decided, opened and read.
 *
 * One truth runs through all of it: a decision kept here has done nothing in law until an authority
 * registered it, and the two are never drawn as one.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import en from '../../i18n/en.js';
import { act, fact, place, proof, recordOf, refusal } from '../../testing/company.mjs';
import { inOrder, press, times, visit, written } from '../../testing/visit.mjs';

const READER = ['legal.view'];
const AT = '/legal/governance/7?entity=1';
const URL = '/legal/entities/1/governance-acts';
const chips = (page) => page.all('span')
    .map((piece) => [piece.text(), /chip--(\w+)/.exec([piece.props.class].flat().join(' '))?.[1]]).filter(([, tone]) => tone);
const decision = (one, over = {}, options = {}, look = () => {}) => visit(AT, recordOf({ '/governance-acts/7': { data: one }, ...over }), options, look);
const detail = (key, name, type, value, more = {}) => ({ key, name, name_ar: `${name} بالعربية`, type, required: false, choices: [], value, named: null, ...more });

/* ── The register ────────────────────────────────────────────────────────────────────── */

test('the register says of each decision how far it has come, and never that a decision is a registration', async () => {
    const acts = [
        act({ id: 1, title: 'Draft one', record_state: 'drafted', effect: 'draft' }),
        act({ id: 2, title: 'Not yet', effect: 'awaiting_registration' }),
        act({ id: 3, title: 'Done', effect: 'registered' }),
        act({ id: 4, title: 'Turned down', effect: 'refused' }),
        act({ id: 5, title: 'Undone', record_state: 'withdrawn' }),
    ];
    const text = await visit('/legal/governance', recordOf({ '/governance-acts': { data: acts } }), {}, (page) => {
        assert.deepEqual(chips(page).slice(0, 5), [
            ['Draft', 'neutral'], ['Not registered yet', 'warning'], ['Registered by the authority', 'positive'], ['Refused by the authority', 'danger'], ['Taken back', 'neutral'],
        ]);
    });
    inOrder(text, 'Draft one', 'Change of capital, Nov 20, 2026', 'Not yet', 'Done', 'Turned down', 'Undone');
});

test('what waits beside the decisions of a company is said of all of them, and never of a list that was narrowed or did not come', async () => {
    const waits = act({ id: 1, title: 'Draft one', record_state: 'drafted', effect: 'draft' });
    const at = '/legal/entities/1/decisions';

    await visit(at, recordOf({ '/governance-acts': ({ query }) => ({ data: query.get('kind') ? [] : [waits] }) }), {}, async (page) => {
        assert.equal(times(page.text(), 'Draft one'), 2);
        await page.fill('Kind of decision', 'shareholder_meeting');
        assert.equal(times(page.text(), 'Draft one'), 1, 'it waits still, whatever the list is narrowed to');
    });
    const text = await visit(at, recordOf({ '/governance-acts': () => new Response('{}', { status: 500 }) }));
    assert.match(text, /Something went wrong/);
    assert.ok(!text.includes(en.legal.folder.waitsNone), text);
});

test('narrowing the register is asked of the server, and nothing found is not nothing on record', async () => {
    const answers = recordOf({ '/governance-acts': ({ query }) => ({ data: query.get('kind') ? [] : [act()] }) });

    await visit('/legal/governance', answers, {}, async (page) => {
        await page.fill('Kind of decision', 'shareholder_meeting');
        assert.equal(page.asked.at(-1).query.get('kind'), 'shareholder_meeting');
        assert.doesNotMatch(page.text(), /No decision is on record\./);
    });
    assert.match(await visit('/legal/governance', recordOf()), /No decision is on record\./);
});

test('one reason that holds for every change of standing is said once', async () => {
    const none = { ready: false, act_id: null, problems: ['no_lifecycle_act_for_this_move'] };
    const read = (lifecycle) => visit('/legal/governance', recordOf({
        '/governance-standing': { data: { existence: { ready: true, supported: true, act_id: 1, proof_id: 1, problems: [] }, lifecycle }, meta: {} },
    }));

    const same = await read({ dormant: none, suspended: none, liquidating: none, dissolved: none });
    assert.equal(times(same, 'No decision on record names such a change.'), 1);
    assert.doesNotMatch(same, /Dormant|Suspended/, 'it holds for all of them, so none is singled out');

    const some = await read({ dormant: { ready: true, act_id: 4, problems: [] }, liquidating: none, dissolved: { ...none, problems: ['a_dissolution_needs_the_registrar_and_not_only_the_board'] } });
    inOrder(some, 'Dormant A decision on record names this.', 'In liquidation No decision on record names such a change.', 'Dissolved A company is dissolved when the registrar strikes it off');
});

test('who may sign is what was decided, with its limit in its own currency, and a name somebody may not see stays withheld', async () => {
    const one = {
        act_id: 1, kind: 'signatory_authority', masked: false, state: 'in_force', state_name: { name: 'In force', name_ar: 'سارية' }, from: '2024-01-15', to: '2027-03-12',
        ended_because: { text: 'It ran its term', text_ar: 'انتهت مدتها' }, holder: 'Example Director', delegator: null, role: 'Managing director', scope: 'Bank instructions',
        signs: 'alone', signs_name: { name: 'Alone', name_ar: 'منفردا' }, jointly_with: null, limit: { amount: '50000.500', currency: 'KWD' },
    };
    const text = await visit('/legal/governance', recordOf({ '/authorities': { data: [one] } }));
    inOrder(text, 'It gives nobody access to this platform.', 'Example Director', 'May sign, Managing director', 'In force', 'Bank instructions', 'Alone', '50,000.5 KWD', 'Mar 12, 2027');
    assert.doesNotMatch(text, /It ran its term/, 'a term that will end has not ended yet');

    const hidden = { ...one, masked: true, holder: null, role: null, scope: null, signs: null, signs_name: null, limit: null };
    assert.match(await visit('/legal/governance', recordOf({ '/authorities': { data: [hidden] } }), { permissions: READER }), /Name withheld/);
});

/* ── One decision ────────────────────────────────────────────────────────────────────── */

test('a decision on record says that it has no effect in law, and says otherwise only when an authority registered it', async () => {
    const waiting = await decision(act({ registrations: [proof({ outcome: 'filed', standing: false, registered_on: null, authority_reference: null, instrument_kind: null })] }), {}, {}, (page) => {
        assert.deepEqual(chips(page), [], 'an answer still awaited is not one that was taken back');
        assert.ok(page.all('h2').some((head) => head.text().trim() === 'Not registered yet'), 'how far it has come heads a tile of its own');
    });
    inOrder(waiting, 'It has no effect in law until the authority registers it.', 'What the authority did', 'Filed, no answer yet', 'Example Registry, Dec 1, 2026');
    assert.doesNotMatch(waiting, /Registered with/);

    const done = await decision(act({ effect: 'registered', registrations: [proof()] }));
    inOrder(done, 'Registered by the authority', 'An authority has registered this.', 'Registered with Example Registry', 'EXAMPLE-REG-1', 'Certificate');

    const undone = await decision(act({ registrations: [proof({ standing: false, withdrawn_at: '2026-12-15T08:00:00Z', withdrawal_reason: 'Wrong company' })] }), {}, {}, (page) => {
        assert.ok(!page.all('button').some((button) => button.text() === 'Take this answer back'), 'it is taken back once');
    });
    inOrder(undone, 'Registered with Example Registry', 'Taken back', 'Wrong company');
});

test('an amount stands with its currency, a place by its name, and nothing is printed twice', async () => {
    const text = await decision(act({
        details: [
            detail('direction', 'What changes', 'choice', 'increase', { choices: [{ key: 'increase', name: 'Increase', name_ar: 'زيادة' }] }),
            detail('currency', 'Currency', 'currency', 'KWD'), detail('previous_amount', 'Earlier amount', 'amount', '100000'), detail('new_amount', 'New amount', 'amount', '150000.250'),
            detail('target_jurisdiction', 'Place chosen', 'jurisdiction', 'AE-DU', { named: { name: 'Dubai', name_ar: 'دبي' } }),
            detail('study_id', 'Study behind it', 'study', 12, { named: { name: 'Gulf study', name_ar: 'دراسة الخليج' } }),
            detail('document_ids', 'Its documents', 'documents', [4]),
        ],
        documents: [{ id: 4, title: 'Signed minutes', title_ar: 'المحضر', title_masked: false }],
    }));

    inOrder(text, 'What changes', 'Increase', 'Earlier amount', '100,000 KWD', 'New amount', '150,000.25 KWD', 'Place chosen', 'Dubai', 'Study behind it', 'Gulf study', 'Signed minutes');
    assert.doesNotMatch(text, /AE-DU|^Currency$/m);
    assert.equal(times(text, 'Its documents'), 1);
});

test('a meeting says whether enough shares were there, and that it is not known where no rule says how many', async () => {
    const holding = fact('shareholder', { name: 'Example One', percentage: '60' });
    const unknown = (text, because) => ({ state: 'unknown', text, text_ar: `${text} بالعربية`, because: { text: because, text_ar: `${because} بالعربية` } });
    const meeting = {
        held_on: '2026-04-26', notice_on: '2026-04-05', notice_days: 21, agenda: [], represented: { state: 'known', percentage: '60', because: null },
        attendance: [{ name: null, holding, percentage: '60', represented_by: null }, { name: 'Example Two', holding: null, percentage: null, represented_by: 'Example Attorney' }],
        quorum: unknown('Whether there was a quorum is not known', 'No approved rule says how many it takes.'),
        notice: unknown('Whether notice was given in time is not known', 'No approved rule says how much notice is needed.'),
    };
    const text = await decision(act({ kind: 'shareholder_meeting', meeting, details: [detail('notice_on', 'Notice given on', 'date', '2026-04-05')] }));

    inOrder(text, 'Held on', 'Apr 26, 2026', 'Called on', 'Apr 5, 2026 (21 days before)', 'Shares represented', '60%', 'Whether there was a quorum is not known', 'No approved rule says how many it takes.', 'Example One60%', 'Example Tworepresented by Example Attorney');
    assert.doesNotMatch(text, /Notice given on/, 'the day it was called is said once');
});

test('what is protected about a decision is withheld from a reader, and where it stands is not', async () => {
    const text = await decision(act({ masked: true, title: null, title_ar: null, particulars: null, details: [], registrations: [proof()], effect: 'registered' }), {}, { permissions: READER });

    inOrder(text, 'Change of capital', 'Title withheld', 'Its details are withheld.', 'Registered by the authority', 'Registered with Example Registry');
    for (const verb of ['Write one that replaces it', 'Take this decision back', 'Enter an answer', 'Take this answer back']) assert.ok(!text.includes(verb), verb);
});

test('a draft is asked for once, waits for a second person, and is put on record with their approval', async () => {
    const draft = (asked) => act({ record_state: 'drafted', effect: 'draft', asked });
    const answers = { [`POST ${URL}/7/recording`]: { data: {} }, [`POST ${URL}/7/record`]: { data: {} } };
    const buttons = (page) => page.all('button').map((button) => button.text());

    await decision(draft(null), answers, {}, async (page) => {
        await page.click('Ask for approval');
        await press(page, 'Ask for approval');
        assert.deepEqual(written(page), [[`POST ${URL}/7/recording`, {}]]);
    });
    const waiting = await decision(draft({ approval_id: 27, status: 'pending', is_this_version: true }), answers, {}, (page) => {
        assert.ok(!buttons(page).some((label) => ['Put on record', 'Ask for approval'].includes(label)));
    });
    assert.match(waiting, /Request 27 is waiting for a decision\. Open Approvals/);
    assert.match(waiting, /What it would decide/);
    assert.doesNotMatch(waiting, /What was decided/, 'a draft decided nothing');

    await decision(draft({ approval_id: 27, status: 'approved', is_this_version: true }), answers, {}, async (page) => {
        await page.click('Put on record');
        await press(page, 'Put on record');
        assert.deepEqual(written(page), [[`POST ${URL}/7/record`, { approval_id: 27 }]]);
    });
    // Somebody changed the draft after it was approved, so what was approved is not what is here.
    await decision(draft({ approval_id: 27, status: 'approved', is_this_version: false }), answers, {}, (page) => {
        assert.ok(buttons(page).includes('Ask for approval') && !buttons(page).includes('Put on record'));
    });
});

test('what an authority did is asked for in words and carried out from the approval alone', async () => {
    const path = `${URL}/7/registrations`;
    await decision(act(), { [`POST ${path}/attestation`]: () => refusal(['missing:registered_on', 'Say when it was registered.']) }, {}, async (page) => {
        await page.click('Enter an answer');
        await page.fill('What it did', 'filed');
        await page.fill('Authority', 'Example Registry');
        await page.fill('Filed on', '2026-12-01');
        await press(page, 'Ask for approval');
        assert.deepEqual(written(page).map(([where, body]) => [where.split('/').slice(-2).join('/'), body.outcome, body.external_party, body.filed_on]), [['registrations/attestation', 'filed', 'Example Registry', '2026-12-01']]);
        assert.match(page.text(), /Say when it was registered\./);
    });

    const request = { does: 'attest', approval_id: 31, status: 'approved', registration_id: null, reason: null, says: { outcome: 'registered', external_party: 'Example Registry', filed_on: null, registered_on: '2026-12-10', authority_reference: 'EXAMPLE-REG-1', instrument_kind: 'certificate', requirement: 'required' } };
    await decision(act({ requests: [request] }), { [`POST ${path}/attest`]: { data: {}, meta: { applied: { state: 'applied' } } } }, {}, async (page) => {
        inOrder(page.text(), 'Enter what the authority did', 'Registered', 'EXAMPLE-REG-1', 'Request 31 was approved.');
        await page.click('Enter what the authority did');
        await press(page, 'Enter what the authority did');
        assert.deepEqual(written(page), [[`POST ${path}/attest`, { approval_id: 31 }]], 'nothing is typed again, so nothing can differ from what was approved');
    });
});

test('a second certificate names the one it replaces, and only the later one speaks for the authority', async () => {
    const path = `POST ${URL}/7/registrations/attestation`;
    const [first, second] = [proof(), proof({ id: 4, authority_reference: 'EXAMPLE-REG-2', supersedes_registration_id: 3 })];

    await decision(act({ registrations: [first] }), { [path]: { data: {} } }, {}, async (page) => {
        await page.click('Enter an answer');
        await page.fill('What it did', 'registered');
        await page.fill('Authority', 'Example Registry');
        await page.fill('Registered on', '2026-12-10');
        await page.fill('Its number there', 'EXAMPLE-REG-2');
        await page.fill('What it issued', 'certificate');
        await page.fill('It takes the place of', '3');
        await page.fill('Does it have to be registered?', 'not_required');
        await press(page, 'Ask for approval');
        assert.match(page.text(), /Still needed: Filed on, Why not\./, 'both are asked for by the server');
        assert.deepEqual(written(page), []);

        await page.fill('Filed on', '2026-12-01');
        await page.fill('Why not', 'Advice of 3 December');
        await press(page, 'Ask for approval');
        const [[, body]] = written(page);
        assert.deepEqual([body.supersedes_registration_id, body.authority_reference, body.requirement_basis], [3, 'EXAMPLE-REG-2', 'Advice of 3 December']);
    });

    const replaced = await decision(act({ registrations: [first, second] }));
    inOrder(replaced, 'Registered with Example Registry', 'Replaced', 'EXAMPLE-REG-1', 'Registered with Example Registry', 'EXAMPLE-REG-2', 'It takes the place of', 'EXAMPLE-REG-1');
    assert.equal(times(replaced, 'Replaced'), 1);
    // The later one was taken back, so the first is the authority's word again.
    const given = await decision(act({ registrations: [first, { ...second, standing: false, withdrawn_at: '2026-12-15T08:00:00Z', withdrawal_reason: 'Copied wrongly' }] }));
    assert.equal(times(given, 'Replaced'), 0);
});

test('a decision out of reach is not here, and says how to look for it', async () => {
    const missing = () => new Response(JSON.stringify({ message: 'Not found.' }), { status: 404 });
    assert.match(await visit(AT, recordOf({ '/governance-acts/7': missing })), /This decision is not among yours/);
});

test('writing one down asks what its kind asks, and sends what it holds apart from what stands around it', async () => {
    const answers = recordOf({ [`POST ${URL}`]: { data: act({ record_state: 'drafted', effect: 'draft' }) }, '/governance-acts/7': { data: act({ record_state: 'drafted', effect: 'draft' }) } });

    await visit('/legal/governance', answers, {}, async (page) => {
        await page.click('Write down a decision');
        await page.fill('Kind of decision', 'shareholder_meeting');
        await page.fill('Title (In English)', 'Yearly meeting');
        await page.fill('Title (In Arabic)', 'الاجتماع السنوي');
        await page.fill('Decided by', 'shareholders_extraordinary');
        await page.fill('How it was decided', 'meeting');
        await page.fill('Decided on', '2026-04-26');
        await page.fill('What was decided', 'The accounts');
        await press(page, 'Save the draft');

        const [[where, body]] = written(page);
        assert.equal(where, `POST ${URL}`);
        assert.deepEqual([body.kind, body.title, body.title_ar, body.particulars], ['shareholder_meeting', 'Yearly meeting', 'الاجتماع السنوي', { business: 'The accounts' }]);
        assert.equal(page.where().name, 'legal.decision');
    });
});

test('a decision is kept under its English title, and a draft without one is not sent', async () => {
    await visit('/legal/governance', recordOf({ [`POST ${URL}`]: { data: act({ record_state: 'drafted', effect: 'draft' }) } }), {}, async (page) => {
        await page.click('Write down a decision');
        await page.fill('Kind of decision', 'shareholder_meeting');
        await page.fill('Title (In Arabic)', 'الاجتماع السنوي');
        await press(page, 'Save the draft');

        assert.match(page.text(), /Still needed: [^\n]*Title \(In English\)/);
        assert.deepEqual(written(page), []);
    });
});

test('an authority is taken back by naming it, and nothing offers to where none runs', async () => {
    const one = (act_id, holder, state) => ({
        act_id, kind: 'signatory_authority', masked: false, state, state_name: { name: 'In force', name_ar: 'سارية' }, from: '2024-01-15', to: null, ended_because: null,
        holder, delegator: null, role: null, scope: 'Bank instructions', signs: null, signs_name: null, jointly_with: null, limit: null,
    });
    const answers = recordOf({ '/authorities': { data: [one(4, 'Example Director', 'in_force'), one(5, 'Former Director', 'ended')] }, '/governance-acts/9': { data: act({ id: 9 }) }, [`POST ${URL}`]: { data: act({ id: 9 }) } });

    await visit('/legal/governance?entity=1', answers, {}, async (page) => {
        assert.equal(page.all('button').filter((button) => button.text() === 'Take this authority back').length, 1, 'what has ended cannot be ended again');
        await page.click('Take this authority back');
        const asked = page.all('div').find(({ props }) => String(props['aria-modal']) === 'true').text();
        assert.doesNotMatch(asked, /Its term begins/, 'what ends an authority has no term of its own');
        await page.fill('Title (In English)', 'Example Director no longer signs');
        await page.fill('Decided by', 'board');
        await page.fill('How it was decided', 'meeting');
        await page.fill('Decided on', '2026-11-28');
        await page.fill('First day without it', '2026-12-01');
        await page.fill('What was revoked', 'Bank instructions');
        await press(page, 'Save the draft');

        const [[where, body]] = written(page);
        assert.equal(where, `POST ${URL}`);
        assert.deepEqual([body.kind, body.supersedes_act_id, body.operative_from, body.particulars], ['authority_revocation', 4, '2026-12-01', { what_was_revoked: 'Bank instructions' }]);
    });

    // The list above the decisions narrows by every kind there is; the form offers what can be written.
    const offers = async (rows) => {
        const named = (page) => page.all('option').filter((option) => option.text() === 'Authority taken back').length;
        let more = 0;
        await visit('/legal/governance?entity=1', recordOf({ '/authorities': { data: rows } }), {}, async (page) => {
            const before = named(page);
            await page.click('Write down a decision');
            more = named(page) - before;
        });

        return more;
    };
    assert.deepEqual([await offers([one(4, 'Example Director', 'in_force')]), await offers([one(5, 'Former Director', 'ended')])], [1, 0]);
});

test('taking back a decision, or an answer to it, is carried out from the approval alone', async () => {
    const agreed = (does, more = {}) => ({ does, approval_id: 31, status: 'approved', registration_id: null, reason: 'It was entered twice', says: null, ...more });
    const one = act({ effect: 'registered', registrations: [proof({ id: 5 })], requests: [agreed('withdraw'), agreed('withdraw_proof', { registration_id: 5 })] });
    const answers = { [`POST ${URL}/7/withdraw`]: { data: {} }, [`POST ${URL}/7/registrations/5/withdraw`]: { data: {} } };

    await decision(one, answers, {}, async (page) => {
        assert.doesNotMatch(page.text(), /Take this answer back/, 'what was asked for already is not asked for again');
        await page.click('Take this decision back');
        await press(page, 'Take this decision back');
        await page.click('Take the answer back');
        await press(page, 'Take the answer back');
        assert.deepEqual(written(page), [[`POST ${URL}/7/withdraw`, { approval_id: 31 }], [`POST ${URL}/7/registrations/5/withdraw`, { approval_id: 31 }]]);
    });
});

test('an answer is taken back only by whoever may say what an authority did, and what that costs is told when it is asked and when it is done', async () => {
    const CLERK = ['legal.view', 'legal.manage_entities'];
    const buttons = (page) => page.all('button').map((button) => button.text().trim());
    const told = (page) => page.all('div').find(({ props }) => props.role === 'dialog')?.text() ?? '';
    const answered = (over = {}) => act({ effect: 'registered', registrations: [proof({ id: 5 })], ...over });
    const agreed = { does: 'withdraw_proof', approval_id: 31, status: 'approved', registration_id: 5, reason: 'It was entered twice', says: null };
    const costs = (text) => ({ data: {}, meta: { notices: ['x'], reasons: [{ key: 'x', text, text_ar: `${text} بالعربية` }] } });

    await decision(answered(), {}, { permissions: CLERK }, (page) => {
        assert.ok(buttons(page).includes('Enter an answer'), 'anybody who writes may ask for one to be entered');
        assert.ok(!buttons(page).includes('Take this answer back'));
    });
    await decision(answered({ requests: [agreed] }), {}, { permissions: CLERK }, (page) => {
        assert.match(page.text(), /Request 31 was approved\./);
        assert.ok(!buttons(page).includes('Take the answer back'), 'it is named, and not offered');
    });

    await decision(answered(), { [`POST ${URL}/7/registrations/5/withdrawal`]: costs('It would be the last proof.') }, {}, async (page) => {
        await page.click('Take this answer back');
        await page.fill('Why', 'It was entered twice');
        await press(page, 'Ask for approval');
        assert.match(told(page), /It would be the last proof\./);
        await press(page, 'Close');
        assert.equal(told(page), '');
    });
    await decision(answered({ requests: [agreed] }), { [`POST ${URL}/7/registrations/5/withdraw`]: costs('It was the last proof.') }, {}, async (page) => {
        await page.click('Take the answer back');
        await press(page, 'Take the answer back');
        assert.match(told(page), /It was the last proof\./);
    });
});

test('what takes an authority back names it and replaces nothing, and the authority says that it was taken back', async () => {
    const back = act({ id: 8, kind: 'authority_revocation', title: 'No longer signs', operative_from: '2026-12-01', supersedes: act({ kind: 'signatory_authority', title: 'Signs for the branch' }) });
    const text = await visit('/legal/governance/8?entity=1', recordOf({ '/governance-acts/8': { data: back } }));
    inOrder(text, 'First day without it', 'Dec 1, 2026', 'Takes back', 'Signs for the branch');
    assert.doesNotMatch(text, /Its term begins|Replace the earlier one/);

    inOrder(await decision(act({ kind: 'signatory_authority', operative_from: '2024-01-10', ended_by: back })), 'Its term begins', 'Taken back by', 'No longer signs');
});

test('a form opens once what it offers is here, however slowly that comes', async () => {
    const base = recordOf();
    const slowly = Object.fromEntries(['/legal/jurisdictions', '/legal/governance-act-kinds', '/legal/tasks/people']
        .map((address) => [address, () => new Promise((resolve) => { setTimeout(() => resolve(base[address]), 5); })]));

    await visit('/legal/governance?entity=1', { ...base, ...slowly }, {}, async (page) => {
        await page.click('Write down a decision');
        assert.ok(page.all('div').some(({ props }) => String(props['aria-modal']) === 'true'), page.text());
    });
});

test('what a decision to expand led to is one thing of this company', async () => {
    const answers = recordOf({
        '/governance-acts/7': { data: act({ kind: 'expansion_decision', effect: 'awaiting_registration' }) }, [`POST ${URL}/7/outcome`]: { data: {} },
        '/establishments': { data: [place({ id: 44, name: 'Example branch abroad' })], meta: { warehouses: [] } },
    });
    await visit(AT, answers, {}, async (page) => {
        await page.click('Name what it led to');
        await page.fill('It led to', 'establishment:44');
        await press(page, 'Save');
        assert.deepEqual(written(page), [[`POST ${URL}/7/outcome`, { vehicle: 'establishment', id: 44 }]]);
    });
});

test('no figure drifts out of an Arabic decision', async () => {
    await decision(act({ details: [detail('new_amount', 'المبلغ', 'amount', '150000'), detail('currency', 'العملة', 'currency', 'KWD')], registrations: [proof()] }), {}, { locale: 'ar' }, (page) => {
        assert.deepEqual(page.driftingFigures(), []);
        assert.match(page.text(), /تاريخ|القرار/);
    });
});

test('where the register does not answer, a decision is still written and what the company rests on still stands', async () => {
    const broken = { '/governance-acts': () => new Response('{}', { status: 500 }) };
    const text = await visit('/legal/governance', recordOf(broken), {}, (page) => {
        assert.equal(page.all('button').filter((piece) => piece.text() === 'Write down a decision').length, 1);
    });
    assert.match(text, /Try again/);
    assert.match(text, /Its standing\nThe proof that it was formed is not on record/);
    await visit('/legal/governance', recordOf(broken), { permissions: READER }, (page) => {
        assert.ok(!page.all('button').some((piece) => piece.text() === 'Write down a decision'));
    });
});
