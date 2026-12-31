/*
 * One letter, opened, read and acted on, and the requests to approve one.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../testing/openPage.mjs';
import { fromOutside, fromTheOfficer } from '../../testing/legal.mjs';
import {
    answerDraft, aroundLetters, askedApproval, due, letter, ourLetter, paper, paperRow, papers,
} from '../../testing/legalPapers.mjs';

const ENTITY = '/legal/entities/1';
const THEIRS = `${ENTITY}/correspondence/1`;
const OURS = `${ENTITY}/correspondence/2`;

async function read(path, answers, options = {}, look = () => {}) {
    const page = await openPage(path, { ...options, answers: { ...aroundLetters, '/workforce/mine/work-behind': { data: [] }, ...answers } });
    try {
        await look(page);

        return page.text();
    } finally {
        page.close();
    }
}
const theirs = (answer, options, look, more = {}) => read('/legal/correspondence/1?entity=1', { [THEIRS]: answer, ...more }, options, look);
const ours = (answer, options, look, more = {}) => read('/legal/correspondence/2?entity=1', { [OURS]: answer, ...more }, options, look);
const last = (page, path, method = 'POST') => page.asked.filter((request) => request.path === path && request.method === method).at(-1);
const sent = (page) => page.asked.filter((request) => request.method !== 'GET');
const NEEDED = 'This is needed.';
const refuse = (status, body) => () => new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } });
const dialog = (page) => page.all('div').find((piece) => piece.props.role === 'dialog');
/** The last button of this name: a dialog's own, where the page beneath has the same one. */
const press = (page, name) => {
    const button = page.all('button').filter((one) => one.text() === name).at(-1);
    assert.ok(button, `there is no button "${name}"`);

    return page.fire(button, 'click');
};
/** Fills a field of the dialog that is open. */
async function answer(page, label, value) {
    const caption = dialog(page).all('label').find((piece) => piece.text().startsWith(label));
    assert.ok(caption, `the dialog asks for no "${label}"`);
    const field = ['input', 'select', 'textarea'].flatMap((tag) => dialog(page).all(tag)).find((piece) => piece.props.id === caption.props.for);

    if (field.tag === 'select') field.options.forEach((option) => { option.selected = String(option._value ?? option.props.value) === String(value); });
    Object.assign(field, { value, _value: value });
    await page.fire(field, 'input');
    await page.fire(field, 'change');
}

/* ── A letter from an authority ───────────────────────────────────────────────────────── */

test('a confirmed day leads with how long is left, and says how it was counted', async () => {
    const text = await theirs(letter());

    assert.match(text, /Days left to answer\n18\nAnswer by Jan 9, 2027/);
    assert.match(text, /Please reply within 21 days of receipt\.\nPage 2, line 3\nCounted as 21 days from the day it was received, Dec 19, 2026\./);
    assert.match(text, /does not say whether these are working days/);
    assert.match(await theirs(letter({ deadline: due('2026-12-18', -4) })), /Days late\n4/);
});

test('a day nobody confirmed is not counted from, and confirming it sends the day that was shown', async () => {
    const unread = letter({ deadline: due('2026-12-31', null, 'unconfirmed'), response_due_state: 'stated', response_due_at: '2026-12-30T21:00:00+00:00', response_due_reviewed_at: null, deadline_actionable: false });

    await theirs(unread, {}, async (page) => {
        assert.match(page.text(), /Day to answer by\nDec 31, 2026\nRead from the letter, not confirmed/);
        assert.ok(!page.text().includes('Days left'));

        await page.click('Confirm this day');
        assert.deepEqual(last(page, `${THEIRS}/extraction-review`).body, { field: 'response_due_at', saw_value: '2026-12-30T21:00:00+00:00' });
        assert.match(page.text(), /Days left to answer\n18/);
    }, { [`POST ${THEIRS}/extraction-review`]: letter() });
});

test('a day in working days is not counted, and only a person can set one', async () => {
    const uncounted = letter({
        deadline: due(null, null, 'not_counted', { counted: { days: 10, day_type: 'working', runs_from: 'receipt', from: '2026-12-19' } }),
        response_due_state: 'unknown', response_due_at: null, response_due_reviewed_at: null,
    });

    await theirs(uncounted, {}, async (page) => {
        assert.ok(!page.text().includes('Confirm this day'), 'there is no day to confirm');
        await page.click('Set the day');
        await answer(page, 'Day to answer by', '2027-01-04');
        await press(page, 'Save');
        assert.deepEqual(last(page, `${THEIRS}/extraction-review`).body, { field: 'response_due_at', saw_value: null, value: '2027-01-04' });
    }, { [`POST ${THEIRS}/extraction-review`]: letter() });
});

test('what a letter asks for is confirmed as the words that were shown', async () => {
    const open = letter({ requested_action_reviewed_at: null, demand_actionable: false });

    await theirs(open, {}, async (page) => {
        assert.match(page.text(), /Copied from the letter\. Nobody has confirmed it yet\./);
        await page.click('This is what it asks');
        assert.deepEqual(last(page, `${THEIRS}/extraction-review`).body, { field: 'requested_action', saw_value: 'Please provide the audited statements.' });
    }, { [`POST ${THEIRS}/extraction-review`]: letter() });

    await theirs(open, {}, async (page) => {
        await page.click('This is what it asks');
        assert.match(page.text(), /This changed after you opened it/);
    }, { [`POST ${THEIRS}/extraction-review`]: refuse(422, { message: 'Changed.', message_ar: 'تغيّر.', problems: ['stale:requested_action'] }) });
});

const item = (over = {}) => ({
    id: 7, title: 'Audited statements', title_ar: 'القوائم المدققة', is_required: true, state: 'outstanding', is_answered: false, document: null, note: null,
    quote: null, cited_page: null, cited_line: null, decided_by: null, decided_at: null, ...over,
});

test('an item is found only with a document, and a list with nothing on it claims nothing', async () => {
    assert.match(await theirs(letter()), /Nothing is listed yet\. That does not mean the letter asks for nothing\./);

    const listed = letter({ requirements: [item(), item({ id: 8, title: 'Contact', is_required: false })], checklist: { required: 1, satisfied: 0, missing: 0, outstanding: 1, complete: false } });
    await theirs(listed, {}, async (page) => {
        assert.match(page.text(), /0 of 1 required items found/);
        await page.click('Choose its document');
        await press(page, 'Save');
        assert.ok(dialog(page).text().includes(NEEDED) && sent(page).length === 0, 'nothing is chosen yet, and the box says so');

        const paper = dialog(page).all('input').find((one) => one.props.type === 'radio' && String(one.props.value) === '4');
        await page.fire(paper, 'change');
        await press(page, 'Save');
        assert.deepEqual(last(page, `${THEIRS}/requirements/7`, 'PATCH').body, { state: 'satisfied', legal_document_id: 4, note: null });
    }, { [`${ENTITY}/documents`]: papers([paperRow({ id: 4, title: 'Audit report' })]), [`PATCH ${THEIRS}/requirements/7`]: letter() });
});

test('an item leaves the list only after what follows is said and somebody says yes', async () => {
    const listed = letter({ requirements: [item()], checklist: { required: 1, satisfied: 0, missing: 0, outstanding: 1, complete: false } });
    await theirs(listed, {}, async (page) => {
        await page.click('Remove');
        assert.equal(last(page, `${THEIRS}/requirements/7`, 'DELETE'), undefined, 'nothing is sent before the question is answered');
        assert.match(dialog(page).text(), /It leaves the list, and is no longer asked for with the answer\./);

        await press(page, 'Remove');
        assert.ok(last(page, `${THEIRS}/requirements/7`, 'DELETE'));
    }, { [`DELETE ${THEIRS}/requirements/7`]: letter() });
});

test('an item whose document cannot go with the letter is still to be found, and says why where it may', async () => {
    const found = (document) => letter({ requirements: [item({ state: 'satisfied', document })], checklist: { required: 1, satisfied: 0, missing: 0, outstanding: 1, complete: false } });

    const counsel = await theirs(found({ id: 4, title: 'Advice of counsel', title_ar: 'رأي المستشار', is_privileged: true }));
    assert.match(counsel, /0 of 1 required items found/);
    assert.match(counsel, /The document chosen for it is privileged, so it does not go with the letter\./);

    // Somebody who is not told about the paper is not told that it is privileged either.
    const clerk = await theirs(found(null));
    assert.match(clerk, /The document chosen for it can no longer go with the letter\./);
    assert.ok(!clerk.includes('privileged'));
});

test('preparing an answer goes to the answer that was opened', async () => {
    await theirs(letter(), {}, async (page) => {
        await page.click('Prepare an answer');
        assert.equal(page.where().path, '/legal/correspondence/2');
        assert.match(page.text(), /Reply: Audited statements/);
    }, { [`POST ${THEIRS}/reply`]: ourLetter(), [OURS]: ourLetter() });
});

test('an answered letter offers no second answer, and a letter from them is closed and never accepted or refused', async () => {
    const text = await theirs(letter({ answered: true, deadline: due(null, null, 'answered') }));

    assert.ok(!text.includes('Prepare an answer'));
    assert.match(text, /Close it/);
    assert.ok(!/accepted it|refused it/.test(text));
});

test('a letter that is finished with says the day it had only where somebody confirmed it', async () => {
    const counted = { counted: { days: 21, day_type: 'unstated', runs_from: 'receipt', from: '2026-12-19' } };
    const text = await theirs(letter({ answered: true, deadline: due('2027-01-09', null, 'answered', counted) }));

    assert.match(text, /Day to answer by\nAnswered\nIt had to be answered by Jan 9, 2027\./);
    assert.match(text, /Counted as 21 days from the day it was received, Dec 19, 2026\./);

    const closed = await theirs(letter({ state: 'closed', response_due_reviewed_at: null, deadline: due('2027-01-09', null, 'closed', counted) }));
    assert.match(closed, /Day to answer by\nClosed/);
    for (const unsaid of ['Jan 9, 2027', 'Counted as', 'The day ends on']) assert.ok(!closed.includes(unsaid), unsaid);
});

test('a task is given to somebody by name, and finished with what was done', async () => {
    const task = { id: 3, title: 'Ask the auditor', detail: null, masked: false, state: 'open', is_settled: false, blocked_reason: null, assigned_to: 5, assignee_name: 'Example officer', target_on: '2026-12-31', statutory_due_on: null, deadline_absence: null, target_misses_the_deadline: false, completed_at: null, completion_note: null, completion_document_id: null };

    await theirs(letter({ tasks: [task] }), {}, async (page) => {
        assert.match(page.text(), /Ask the auditor\nOpen\nExample officer\nBy Dec 31, 2026/);
        await page.click('Give somebody a task');
        // Only whoever could open the letter is offered, so the letter is named to the list.
        const asked = last(page, '/legal/tasks/people', 'GET').query;
        assert.deepEqual(['kind', 'entity', 'letter'].map((key) => asked.get(key)), ['correspondence_action', '1', '1']);
        await answer(page, 'Task', 'Collect the signed copy');
        await answer(page, 'Who does it', '5');
        await press(page, 'Give the task');
        assert.deepEqual(last(page, `${THEIRS}/tasks`).body, { title: 'Collect the signed copy', assign_to: 5 });

        await page.click('Mark as done');
        await answer(page, 'What was done', 'The signed copy came in.');
        await press(page, 'Mark as done');
        assert.deepEqual(last(page, '/legal/tasks/3', 'PATCH').body, { state: 'done', completion_note: 'The signed copy came in.' });
    }, {
        '/legal/tasks/people': { data: [{ id: 5, name: 'Example officer' }] },
        [`POST ${THEIRS}/tasks`]: letter({ tasks: [task] }),
        'PATCH /legal/tasks/3': { data: { ...task, state: 'done' } },
    });
});

test('what happened is told newest first, under the day that comes next, with what shows it', async () => {
    const text = await theirs(letter({
        next_deadline: { correspondence_id: 1, deadline: due('2027-01-09', 18) },
        timeline: [
            ...letter().data.timeline,
            { kind: 'deadline_settled', correspondence_id: 1, at: '2026-12-20T08:00:00+00:00', by: 'Owner', on: '2027-01-09' },
            { kind: 'moved', correspondence_id: 1, at: '2026-12-21T08:00:00+00:00', by: null, from: 'sent', to: 'closed', approval_id: null, proof_kind: 'reference', proof_reference: 'EX-5512', proof_party: 'Example Post', proof_document_id: null },
        ],
    }));

    const told = text.slice(text.indexOf('What happened'));
    assert.match(told, /^What happened\nNext deadline in this exchange\nJan 9, 2027\n18 days left\nClosed\n[^\n]+\nDone by the platform\nShown by receipt EX-5512 from Example Post\nDeadline settled: Jan 9, 2027/);
    assert.match(told, /Received\n[^\n]+\nOwner\nShown by a document on file/);
});

test('a letter nobody could read, and one written to an assistant, both say so', async () => {
    const pictured = letter();
    pictured.data.paper.document.extraction_state = 'no_text_layer';
    pictured.data.paper.document.content_flags = ['instruction'];
    const text = await theirs(pictured);

    assert.match(text, /A picture, not read\nThe letter is kept, but its words could not be read\./);
    assert.match(text, /Has text written to an assistant\nSome of its words are written as orders to an assistant\. They are shown as part of the letter and nothing here follows them\./);
});

test('a letter whose paper was removed says so, and sends nobody to read it', async () => {
    const gone = letter();
    Object.assign(gone.data.paper.document, { bytes_discarded_at: '2026-12-20T23:35:00+00:00', may_download: false, content_flags: ['instruction'] });
    gone.data.evidence = [{ ...gone.data.paper.document, held_as: ['letter'] }];
    const text = await theirs(gone);

    assert.match(text, /File removed\nIts document was removed when its time ended\. What is recorded about the letter stays\./);
    assert.match(text, /The letter\nFile removed/);
    for (const untrue of ['Read it yourself', 'Has text written to an assistant', 'stays while a letter']) assert.ok(!text.includes(untrue), untrue);
});

test('a paper whose time ended is said to stay for as long as its letter is open', async () => {
    const kept = (waits) => letter({
        evidence: [12, 13].map((id) => ({ ...paperRow({ id, retain_until: '2026-12-20', removal_waits_for: waits }), held_as: [id === 12 ? 'letter' : 'enclosure'] })),
    });
    const why = 'A file whose time ended stays while a letter that needs it is still open.';
    const text = await theirs(kept('letter'));

    assert.match(text, /The letter\nIts time ended on Dec 20, 2026\.[\s\S]*Enclosure\nIts time ended on Dec 20, 2026\./);
    assert.equal(text.split(why).length - 1, 1, 'the reason is the same for both, and given once');

    const ahead = await theirs(kept(null));
    assert.ok(!ahead.includes('Its time ended') && !ahead.includes(why));
});

test('a paper kept with a letter is asked for through the letter, and by somebody from outside on their own pages', async () => {
    const kept = letter({ evidence: [{ ...paperRow({ id: 12 }), held_as: ['letter'] }] });
    const here = `${THEIRS}/evidence/12/download`;
    const portal = '/legal/portal/entities/1/documents/12/download';
    const outside = { '/auth/me': fromOutside(['documents'], 'legal.view_sensitive_parties', 'reports.export') };

    for (const [address, more] of [[here, {}], [portal, outside]]) {
        await theirs(kept, {}, async (page) => {
            await page.click('Download');
            assert.deepEqual(page.asked.map(({ path }) => path).filter((path) => path.endsWith('/download')), [address]);
        }, { [address]: () => new Response('a file'), ...more });
    }
});

test('a reader who may not see who is named gets the day and the places, and nothing to press', async () => {
    const masked = '•••';
    const held = letter({
        masked: true, subject: masked, subject_ar: masked, authority_reference: masked, requested_action: masked, requested_action_ar: masked,
        requirements: [item({ title: masked, title_ar: masked, document: paperRow({ id: 4, masked: true, title: masked, title_ar: masked, may_download: false }), state: 'satisfied', is_answered: true })],
        evidence: [{ ...paperRow({ id: 12, masked: true, title: masked, title_ar: masked, may_download: false }), held_as: ['letter', 'proof'] }],
        timeline: [{ kind: 'item_satisfied', correspondence_id: 1, at: '2026-12-20T08:00:00+00:00', by: 'Owner', title: masked, title_ar: masked }],
    });
    const text = await theirs(held, { permissions: ['legal.view'] });

    assert.match(text, /^[\s\S]*Subject withheld/);
    assert.match(text, /Days left to answer\n18/);
    assert.match(text, /Item withheld\nFound\nTitle withheld/);
    assert.match(text, /Found: withheld from you/);
    assert.match(text, /The letter and Proof|The letter, Proof/);
    assert.ok(!text.includes(masked));
    for (const name of ['Change the day', 'Prepare an answer', 'Add an item', 'Give somebody a task', 'Edit', 'Download', 'Close it']) {
        assert.ok(!text.split('\n').includes(name), `${name} is offered to somebody who may only read`);
    }
});

/* ── Our answer ───────────────────────────────────────────────────────────────────────── */

test('an answer shows what each statement rests on, and which rest on nothing', async () => {
    const [greeting, statement] = answerDraft().paragraphs;
    const text = await ours(ourLetter({
        draft: answerDraft({
            unsupported: 1,
            paragraphs: [greeting, statement, { kind: 'statement', text: 'Revenue was 900.', text_ar: 'بلغت الإيرادات 900.', rests_on: [], supported: false, unsupported_because: [{ why: 'no_source' }] }],
        }),
    }));

    assert.match(text, /1 statement has no valid source/);
    assert.match(text, /Our licence is enclosed\.\nTrade licence, version 1\nLicence No: EX-1234567\nPage 1, line 2/);
    assert.match(text, /Revenue was 900\.\nNo valid source\nIt names no source\./);
    assert.match(text, /It is not legal advice\./);
});

test('an answer the legal officer drew up says so, and only the versions after its first name a person', async () => {
    const saved = (version, author, day) => ({ version, method: author ? 'written' : 'composed', author, by_the_officer: author === null, authored_at: `2026-12-${day}T09:00:00+00:00`, unsupported: 0, gaps: 0 });
    const text = await ours(ourLetter({
        from_the_officer: fromTheOfficer(),
        draft: answerDraft({ version: 2, versions: [saved(2, 'Example officer', 21), saved(1, null, 20)] }),
    }));

    assert.match(text, /Made by the legal officer on Dec 20, 2026, while it went through: Letters to answer\./);
    assert.match(text, /Version 2 by Example officer, Dec 21, 2026/);
    assert.match(text, /Version 1 by the legal officer, Dec 20, 2026/);
    assert.ok(!(await ours(ourLetter())).includes('the legal officer'), 'one a person began says nothing of it');
});

test('an answer with a place still to be written is not put up for approval', async () => {
    const [greeting] = answerDraft().paragraphs;
    const unfinished = ourLetter({ draft: answerDraft({ gaps: 1, paragraphs: [greeting, { kind: 'gap', text: null, text_ar: null, about: { for: 'missing_item', title: 'Audited statements', title_ar: 'القوائم المدققة' }, rests_on: [], supported: null, unsupported_because: [] }] }) });

    await ours(unfinished, {}, async (page) => {
        assert.match(page.text(), /1 place is still to be written/);
        assert.match(page.text(), /what to say about an item that was not found, Audited statements/);
        assert.ok(!page.text().includes('Ask for approval'));
    });
});

const savedAs = (page, at, words) => {
    const field = page.all('textarea')[at];
    Object.assign(field, { value: words });

    return page.fire(field, 'input');
};

test('saving adds a version to the one that was read, and what was typed outlives somebody else\'s save', async () => {
    const offered = { [`${OURS}/sources`]: { data: { letter: true, documents: [], rules: [] }, meta: { more_documents: false } } };

    await ours(ourLetter(), {}, async (page) => {
        await page.click('Write');
        assert.equal(page.all('button').find((button) => button.text() === 'Save as a new version').props.disabled, true, 'nothing has changed yet');

        await savedAs(page, 0, 'We refer to your letter.');
        await page.click('Save as a new version');
        const { based_on_version: basedOn, paragraphs } = last(page, `${OURS}/drafts`).body;
        assert.equal(basedOn, 1);
        assert.deepEqual(paragraphs.map((one) => [one.kind, one.text]), [['wording', 'We refer to your letter.'], ['statement', 'Our licence is enclosed.']]);
        assert.deepEqual(paragraphs[1].rests_on, [{ kind: 'document', document_id: 1, quote: 'Licence No: EX-1234567' }], 'it says what it rests on and claims nothing about it');

        assert.match(page.text(), /Somebody saved another version while you were writing/);
        assert.equal(page.all('textarea')[0].value, 'We refer to your letter.');
    }, { ...offered, [`POST ${OURS}/drafts`]: refuse(422, { message: 'Changed.', message_ar: 'تغيّر.', problems: ['stale:draft'] }) });
});

test('a statement is given a source out of the papers of this file', async () => {
    await ours(ourLetter(), {}, async (page) => {
        await page.click('Write');
        await page.click('Say what it rests on');
        await answer(page, 'Document', '4');
        await answer(page, 'The passage, word for word', 'Signed on 3 March 2026');
        await press(page, 'Use this source');
        await press(page, 'Save as a new version');

        assert.deepEqual(last(page, `${OURS}/drafts`).body.paragraphs[1].rests_on.at(-1), { kind: 'document', document_id: 4, quote: 'Signed on 3 March 2026' });
    }, {
        [`${OURS}/sources`]: { data: { letter: true, documents: [{ id: 4, classification: 'audit_report', title: 'Audit report', title_ar: 'تقرير تدقيق', masked: false, version: 1, state: 'active' }], rules: [] }, meta: { more_documents: false } },
        [`${ENTITY}/documents/4`]: paper({ id: 4, title: 'Audit report' }),
        [`POST ${OURS}/drafts`]: ourLetter({ draft: answerDraft({ version: 2 }) }),
    });
});

const REQUEST = {
    ...askedApproval({ may_decide: true }), operation_label: 'Send a letter to an authority', subject_type: 'App\\Models\\LegalCorrespondence', subject_id: 2, subject_version: 'text 1',
    record: '/legal/correspondence/2?entity=1',
    legal_entity_id: 1, is_mine: false, needs_a_stated_qualification: false, needs_a_second_person: false, payload_withheld_because: null,
    events: [{ action: 'requested', actor: 'Example officer', note: null, at: '2026-12-21T10:00:00+00:00' }],
    payload: {
        correspondence_id: 2, legal_entity_id: 1, authority_id: 2, authority_reference: 'EX/2026/0412', replies_to_id: 1, direction: 'outgoing', classification: 'information_request',
        subject: 'Reply: Audited statements', subject_ar: 'رد: القوائم المدققة', requested_action: null,
        text: { version: 1, sha256: 'cd'.repeat(32), unsupported: 0, paragraphs: [{ en: 'Our licence is enclosed.', ar: 'نرفق رخصتنا.', supported: true }] },
        attachments: [{ document_id: 1, version: 1, sha256: 'ab'.repeat(32) }],
    },
};
const waiting = ourLetter({ approval: askedApproval({ may_decide: true }) });

test('a decision is made on the words in both languages, and sends back the fingerprint of what was read', async () => {
    let decided = false;
    await ours(() => new Response(JSON.stringify(decided ? ourLetter({ state: 'approved', approval: askedApproval({ status: 'approved', decided_by: 'Owner', decided_at: '2026-12-22T09:00:00+00:00' }) }) : waiting), { status: 200 }), {}, async (page) => {
        await page.click('Read it and decide');
        const shown = dialog(page).text();
        assert.match(shown, /Send a letter to an authority/);
        assert.match(shown, /Our licence is enclosed\./);
        assert.match(shown, /نرفق رخصتنا\./);
        assert.match(shown, /Document 1, version 1/);
        assert.match(shown, /Approving asks for your password again\./);
        // The request as it was signed is there for whoever checks its fingerprint, folded away beneath the words.
        const [fold] = dialog(page).all('details');
        assert.ok(fold.text().includes('{') && !fold.props.open);
        assert.ok(!shown.replace(fold.text(), '').includes('{'), 'nobody decides on a page of code');

        decided = true;
        await answer(page, 'Note', 'Agreed.');
        await press(page, 'Approve');
        assert.deepEqual(last(page, '/legal/approvals/19/approval').body, { seen_digest: REQUEST.payload_digest, note: 'Agreed.' });
        assert.match(page.text(), /Approved by Owner/);
        assert.match(page.text(), /Record that it was sent/);
    }, { '/legal/approvals/19': { data: REQUEST, meta: {} }, 'POST /legal/approvals/19/approval': { data: { ...REQUEST, status: 'approved' } } });
});

test('a decision that was refused says why, and leaves the request open to read', async () => {
    await ours(waiting, {}, async (page) => {
        await page.click('Read it and decide');
        await press(page, 'Approve');
        assert.match(dialog(page).text(), /What is being decided changed after you opened it\./);
        assert.match(dialog(page).text(), /Our licence is enclosed\./);
    }, { '/legal/approvals/19': { data: REQUEST, meta: {} }, 'POST /legal/approvals/19/approval': refuse(422, { message: 'Refused.', problems: ['digest_mismatch'] }) });
});

test('sending is recorded against the approval, and only with what shows it', async () => {
    const approved = ourLetter({ state: 'approved', available_transitions: ['sent', 'withdrawn'], approval: askedApproval({ status: 'approved', decided_by: 'Owner', decided_at: '2026-12-22T09:00:00+00:00' }) });

    await ours(approved, {}, async (page) => {
        await page.click('Record that it was sent');
        assert.match(dialog(page).text(), /This platform does not send letters\. Send it yourself/);
        await press(page, 'Record');
        assert.ok(dialog(page).text().includes('Choose a file first.') && sent(page).length === 0, 'nothing shows it yet');

        await page.click('A receipt number');
        await answer(page, 'A receipt or tracking number', 'EX-5512');
        await answer(page, 'Who issued it', 'Example Post');
        await answer(page, 'Dated', '2026-12-22');
        assert.ok(!dialog(page).text().includes(NEEDED));
        await press(page, 'Record');
        assert.deepEqual(last(page, `${OURS}/state`).body, { to: 'sent', approval_id: 19, proof_reference: 'EX-5512', proof_party: 'Example Post', proof_received_on: '2026-12-22' });
    }, { [`POST ${OURS}/state`]: ourLetter({ state: 'sent', available_transitions: ['received', 'closed'] }) });
});

test('an approval that no longer covers the letter does not let it go', async () => {
    const strayed = ourLetter({ state: 'approved', available_transitions: ['sent', 'withdrawn'], approval: askedApproval({ status: 'approved', covers_this_letter: false, decided_by: 'Owner', decided_at: '2026-12-22T09:00:00+00:00' }) });

    await ours(strayed, {}, async (page) => {
        assert.match(page.text(), /Approved\s+Do not send it\. The approval no longer covers it\./);
        assert.match(page.text(), /The letter is not what was approved\./);
        assert.ok(!page.text().includes('Send it yourself'));
        assert.ok(!page.text().includes('Record that it was sent'));
        await page.click('Change the approved words');
        await press(page, 'Change the approved words');
        assert.deepEqual(sent(page).map((request) => request.path), [`${OURS}/revision`]);
    }, { [`POST ${OURS}/revision`]: ourLetter() });

    const lapsed = await ours(ourLetter({ state: 'approved', approval: askedApproval({ status: 'approved', has_lapsed: true, expires_at: '2026-12-21T09:00:00+00:00', decided_by: 'Owner' }) }));
    assert.match(lapsed, /Do not send it\./);
    assert.match(lapsed, /The approval ran out on Dec 21, 2026/);
    assert.match(lapsed, /Ask for approval/);
});

test('somebody who only reads our answer is offered nothing to do with it', async () => {
    const text = await ours(ourLetter({ masked: true, subject: '•••', subject_ar: '•••', draft: answerDraft({ masked: true, paragraphs: [] }), approval: askedApproval({ request_note: '•••' }) }), { permissions: ['legal.view'] });

    assert.match(text, /The words of this answer are withheld from you\./);
    assert.ok(!text.includes('•••'));
    for (const name of ['Write', 'Ask for approval', 'Read it and decide', 'Withdraw it']) assert.ok(!text.split('\n').includes(name), name);
});

test('neither letter has its figures turned round for an Arabic reader', async () => {
    const look = (page) => {
        assert.deepEqual(page.driftingFigures(), []);
        assert.ok(!/[٠-٩]/.test(page.text()));
    };
    await theirs(letter({ requirements: [item()], next_deadline: { correspondence_id: 1, deadline: due('2027-01-09', 18) } }), { locale: 'ar' }, look);
    await ours(ourLetter({ approval: askedApproval({ status: 'approved', decided_by: 'Owner', decided_at: '2026-12-22T09:00:00+00:00', expires_at: '2026-12-23T09:00:00+00:00' }), state: 'approved' }), { locale: 'ar' }, look);
});

/* ── The list of approvals ────────────────────────────────────────────────────────────── */

test('the list of approvals names no part of the program, and opens a request in words', async () => {
    const { payload, events, payload_withheld_because, ...row } = REQUEST;
    const queue = { data: [row], meta: { note: 'Approving does not carry it out.', may_decide: [], pending: 1, statuses: [], operations: [] } };

    await read('/legal/approvals', { '/legal/approvals': queue, '/legal/approvals/19': { data: REQUEST, meta: {} }, 'POST /legal/approvals/19/refusal': refuse(403, { message: 'No.', problems: ['not_permitted'] }) }, {}, async (page) => {
        assert.ok(!page.text().includes('App\\Models'), 'a reader is not shown the name of a class');

        await page.click('Read and decide: Send a letter to an authority');
        assert.match(dialog(page).text(), /Open the letter/);
        assert.match(dialog(page).text(), /Our licence is enclosed\./);
        await press(page, 'Refuse');
        assert.deepEqual(last(page, '/legal/approvals/19/refusal').body, { seen_digest: REQUEST.payload_digest });
        assert.ok(!/not_permitted/.test(dialog(page).text()));
        assert.match(dialog(page).text(), /You do not have the authority to decide this\./);
    });
});
