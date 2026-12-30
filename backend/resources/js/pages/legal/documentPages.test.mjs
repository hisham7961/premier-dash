/*
 * The register of papers and one paper, opened and read.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../testing/openPage.mjs';
import { fromOutside } from '../../testing/legal.mjs';
import { aroundPapers, ends, paper, paperRow, papers, readClause, readValue } from '../../testing/legalPapers.mjs';

const LIST = '/legal/entities/1/documents';
const ONE = '/legal/entities/1/documents/1';
const refuse = (status, body) => () => new Response(JSON.stringify(body), { status });

/** Opens a page about papers with these answers, reads it, and closes it. */
async function read(path, answers, options = {}, look = () => {}) {
    const page = await openPage(path, { ...options, answers: { ...aroundPapers, ...answers } });
    try {
        await look(page);

        return page.text();
    } finally {
        page.close();
    }
}
const register = (answer, options, look) => read('/legal/documents', { [LIST]: answer }, options, look);
const record = (answer, options, look, more = {}) => read('/legal/documents/1', { [ONE]: answer, ...more }, options, look);
const last = (page, path) => page.asked.filter((request) => request.path === path).at(-1);
/** What the register was last asked for, beside the companies every request names. */
const narrowedBy = (page) => Object.fromEntries([...last(page, LIST).query].filter(([name]) => name !== 'companies[]'));
const times = (text, sentence) => text.split(sentence).length - 1;

/* ── The register ─────────────────────────────────────────────────────────────────────── */

test('each figure above the register opens the papers it counted, and an empty filter is not sent', async () => {
    const answer = papers([paperRow()], { summary: { total: 9, current: 8, lapsed: 1, lapsing: 2, awaiting_review: 4, on_hold: 1 } });

    await register(answer, {}, async (page) => {
        assert.deepEqual(narrowedBy(page), {});

        const views = page.all('button').filter((one) => /^(?:\d+(To check|Ending within 60 days|In use|Under a legal hold)|Ended\d+)$/.test(one.text().replace(/\s*\n\s*/g, '')));
        assert.equal(views.length, 5);
        const lapsed = views.find((one) => one.text().includes('Ended'));
        assert.match(lapsed.text(), /1/, 'the view says how many it holds');
        await page.fire(lapsed, 'click');

        assert.deepEqual(narrowedBy(page), { state: 'active', expiry: 'lapsed', authoritative_expiry: '1' });
    });
});

test('a paper says when it ends only when it is of a kind that ends', async () => {
    const text = await register(papers([
        paperRow({ id: 1 }),
        paperRow({ id: 2, title: 'Branch licence', expiry: ends() }),
        paperRow({ id: 3, title: 'Audit of 2025', classification: 'audit_report', expiry: ends() }),
        paperRow({ id: 4, title: 'Old licence', expiry: ends('2026-12-10', -12) }),
        paperRow({ id: 5, title: 'Read licence', expiry: ends('2027-01-31', null, { proposed: true, provenance: 'ai_proposed' }) }),
    ]));

    assert.match(text, /Trade licence[\s\S]*In 40 days/);
    assert.equal(times(text, 'No end date'), 1, 'an audit report has no end date to be missing');
    assert.match(text, /12 days ago/);
    assert.match(text, /Read licence[\s\S]*Jan 31, 2027\nRead from the document, not confirmed/);
});

test('a filter brings its own rows, starts from the first page, and leaves the counts where they are', async () => {
    const answer = ({ query }) => (query.get('q')
        ? papers([paperRow({ title: 'Found by its words', matched_in: ['text'] })], { summary: { total: 9 } })
        : papers([paperRow()], { summary: { total: 9 } }));

    await register(answer, {}, async (page) => {
        await page.fill('Search', 'renewal notice');
        await page.until(() => last(page, LIST).query.get('q') === 'renewal notice');

        assert.equal(last(page, LIST).query.get('q'), 'renewal notice');
        assert.match(page.text(), /Found by its words/);
        assert.equal(page.where().query.q, 'renewal notice');
    });
});

test('an empty register says what would fill it, and a search that found nothing says so instead', async () => {
    const empty = await register(papers([]), { permissions: ['legal.view'] });
    assert.match(empty, /No documents yet/);
    assert.ok(!empty.includes('Search'), 'there is nothing to search');

    const nothing = await read('/legal/documents?q=zz', { [LIST]: papers([], { summary: { total: 4 } }) });
    assert.match(nothing, /Documents found\n[\s\S]*Show all\nNo document matches\nChange the search/);
});

test('a search that found nothing says how many papers it could not look through', async () => {
    const text = await read('/legal/documents?q=guarantee', { [LIST]: papers([], { summary: { total: 9 }, without_words_count: 3 }) });

    assert.match(text, /No document matches/);
    assert.match(text, /3 documents have no readable text, so the search covered only their titles, numbers and confirmed values\./);
});

test('what was withheld is said once, and only somebody who files papers may add one', async () => {
    const text = await register(papers(
        [paperRow({ id: 1, classification: 'contract', masked: true, title: '•••', title_ar: '•••', reference: '•••' }),
            paperRow({ id: 2, classification: 'contract', masked: true, title: '•••', title_ar: '•••', reference: null })],
        { parties_visible: false, not_searched_count: 2, withheld_count: 1 },
    ), { permissions: ['legal.view'] });

    assert.equal(times(text, 'Title withheld'), 2);
    assert.equal(times(text, 'Titles are withheld where they name a party you may not see.'), 1);
    assert.match(text, /2 documents were not searched/);
    assert.match(text, /1 document belongs to a company you no longer reach/);
    assert.ok(!text.includes('•••'));
    assert.ok(!text.includes('Add a document'));
});

test('a file is chosen before anything is sent, and one the server would refuse for its size is refused here', async () => {
    await register(papers([paperRow()]), {}, async (page) => {
        await page.click('Add a document');
        const chooser = page.all('input').find((input) => input.props.type === 'file');
        assert.equal(chooser.props.accept, '.pdf,.png');

        await page.click('Add');
        assert.match(page.text(), /Choose a file first\./);
        assert.ok(!page.asked.some((request) => request.method === 'POST'));

        await page.fire(chooser, 'change', { target: { files: [{ name: 'scan.pdf', size: 11 * 1024 * 1024 }] } });
        assert.match(page.text(), /scan\.pdf ?11 MB/);
        assert.match(page.text(), /too large/i);

        await page.fire(chooser, 'change', { target: { files: [{ name: 'licence.pdf', size: 1400000 }] } });
        assert.match(page.text(), /licence\.pdf ?1\.3 MB/);
        assert.ok(!/too large/i.test(page.text()));
    });
});

/* ── One paper ────────────────────────────────────────────────────────────────────────── */

test('a date read off a paper is shown as a date and not counted, until somebody confirms it', async () => {
    const proposed = ends('2027-01-31', null, { proposed: true, provenance: 'ai_proposed', position: 'lapsing' });
    const confirmed = { data: { ...paper().data, expiry: ends('2027-01-31', 40) } };

    await record(paper({ expiry: proposed }), {}, async (page) => {
        assert.match(page.text(), /End date\nJan 31, 2027\nThe date was read from the document\./);
        assert.ok(!page.text().includes('40'));

        await page.click('Confirm this date');
        assert.deepEqual(last(page, `${ONE}/expiry-verification`).body, { expires_on: '2027-01-31' });
        assert.match(page.text(), /Days until it ends\n40\nEnding within 60 days\nJan 31, 2027\nConfirmed by a person/);
        assert.ok(!page.text().includes('Confirm this date'));
        assert.equal(page.asked.filter((request) => request.path === ONE).length, 1, 'the answer is the paper as it now stands');
    }, { [`POST ${ONE}/expiry-verification`]: confirmed });
});

test('a value is confirmed with the hash it was shown with, and says who settled it', async () => {
    const settled = paper({ values: [readValue({ state: 'confirmed', decided_by: 'A. Clerk', decided_at: '2026-12-22T09:00:00+00:00' })] });

    await record(paper({ values: [readValue()] }), {}, async (page) => {
        assert.match(page.text(), /What it says\nRead from the file\. None of it counts until somebody confirms it\. Reading 1\. Certainty 90%\./);
        assert.match(page.text(), /EX-1234567\nLicence No: EX-1234567\nPage 1, line 2/);

        await page.click('Confirm');
        assert.deepEqual(last(page, `${ONE}/values/5/confirmation`).body, { value_sha256: '5a'.repeat(32) });
        assert.match(page.text(), /Confirmed/);
        assert.match(page.text(), /A\. Clerk, Dec 22, 2026/);
    }, { [`POST ${ONE}/values/5/confirmation`]: settled });
});

test('a value turned down says why, to whoever may read the line it came from', async () => {
    const turnedDown = (over = {}) => paper({
        values: [readValue({ state: 'rejected', decided_by: 'A. Clerk', decided_at: '2026-12-22T09:00:00+00:00', rejection_reason: 'That is last year’s number.', ...over })],
    });

    await record(paper({ values: [readValue()] }), {}, async (page) => {
        await page.click('Not right');
        await page.fill('Reason, if it helps the next reader', 'That is last year’s number.');
        await page.fire(page.all('button').filter((button) => button.text() === 'Not right').at(-1), 'click');
        assert.deepEqual(last(page, `${ONE}/values/5/rejection`).body, { value_sha256: '5a'.repeat(32), reason: 'That is last year’s number.' });
        assert.match(page.text(), /Marked not right/);
        assert.match(page.text(), /That is last year’s number\.\nA\. Clerk, Dec 22, 2026/);
    }, { [`POST ${ONE}/values/5/rejection`]: turnedDown() });

    const reader = await record(turnedDown({ quote: null, quote_withheld: true, rejection_reason: '•••' }), { permissions: ['legal.view'] });
    assert.ok(!reader.includes('•••'), 'the page says once that lines are withheld, and shows no mask');
});

test('what the server would not do is said in words, beside what was pressed', async () => {
    await record(paper({ values: [readValue()] }), {}, async (page) => {
        await page.click('Confirm');
        assert.match(page.text(), /Page 1, line 2\nThis changed after you opened it\. Look at it again before deciding\.\nConfirm/);
        assert.ok(!page.text().includes('stale'), 'the server’s own name for it is not for a reader');
    }, { [`POST ${ONE}/values/5/confirmation`]: refuse(422, { message: 'No.', problems: ['stale:value'] }) });
});

test('a clause is quoted with its place, what was not found is named, and only an agreed one becomes a duty', async () => {
    const clauses = [readClause(), readClause({ id: 9, clause: 'penalty', risky: true, review_state: 'confirmed', stated_on: null, stated_days: null, quote: 'Damages of 2% a week.' }),
        readClause({ id: 10, clause: 'termination', found: false, quote: null })];

    const text = await record(paper({ classification: 'contract', expiry: ends(), expires_on: null, clauses }), {}, undefined, { '/ai/capabilities': { data: {} } });

    assert.match(text, /Automatic renewal\nThis Agreement renews[^\n]*\nClause 1\.2: Page 1, line 8\nDate in the clause: Jul 10, 2027\nPeriod in the clause: 90 days/);
    assert.match(text, /Penalty\nPossible risk/);
    assert.match(text, /Searched for and not found: Termination\./);
    assert.equal(times(text, 'Record as an obligation'), 1);
    assert.ok(!text.includes('End date'), 'a contract of no stated end is not told that it lacks one');
});

test('somebody who may not see parties reads no name, no value and no quotation, and is told why once in each list', async () => {
    const hidden = { value: null, value_sha256: null, masked: true, quote: null, quote_withheld: true };
    const text = await record(paper({
        classification: 'contract', masked: true, title: '•••', title_ar: '•••', reference: '•••', original_name: '•••', may_download: false,
        values: [readValue(hidden), readValue({ ...hidden, id: 6, kind: 'first_party' })],
        clauses: [readClause({ quote: null, quote_withheld: true, review_note: '•••', review_state: 'confirmed' })],
    }), { permissions: ['legal.view', 'legal.manage_documents'] });

    assert.match(text, /^[\s\S]*Title withheld/);
    assert.equal(times(text, 'The words are withheld from you'), 2);
    assert.match(text, /Page 1, line 2/);
    assert.ok(!text.includes('•••'));
    assert.ok(!text.includes('Confirm\n'), 'nobody settles a value they were not shown');
    assert.ok(!text.includes('Download'));
});

test('somebody from outside is given a copy on their own pages, and the register is not asked for one', async () => {
    const reader = { '/auth/me': fromOutside(['documents'], 'legal.view_sensitive_parties', 'reports.export') };
    const theirs = '/legal/portal/entities/1/documents/1/download';

    await read('/legal/documents/1?entity=1', { [ONE]: paper(), [theirs]: () => new Response('a file'), ...reader }, {}, async (page) => {
        await page.click('Download');
        assert.deepEqual(page.asked.map(({ path }) => path).filter((path) => path.endsWith('/download')), [theirs]);
    });
});

test('a file that was set aside offers no download and no second reading, and one never scanned is not called safe', async () => {
    const aside = await record(paper({
        extraction_state: 'quarantined', scan_state: 'quarantined', may_download: false,
        file: { state: 'quarantined', readable: false, sentence: 'The scan found something in this file.', scan: { state: 'quarantined', engine: 'x', at: null, sentence: 'Set aside.' } },
    }));
    assert.match(aside, /Set aside by a malware scan\nThe scan found something in this file\./);
    assert.ok(!aside.includes('Download') && !aside.includes('Read it again'));

    const unscanned = await record(paper());
    assert.match(unscanned, /This file was not scanned for malware\./);
    assert.ok(!/safe|clean/i.test(unscanned));
});

test('a file whose time ended is said to be gone, and nothing is offered for it', async () => {
    const text = await record(paper({
        retain_until: '2026-12-20', bytes_discarded_at: '2026-12-21T23:35:00+00:00', bytes_available: false, may_download: false,
        encrypted_at_rest: null, values: [], clauses: [readClause({ review_state: 'confirmed', quote: null, review_note: 'Read with counsel.' })],
        classification_is_suggested: true,
        file: { state: 'removed', readable: false, sentence: 'What was read from it went with it.', scan: null },
    }));

    assert.match(text, /File removed\nWhat was read from it went with it\./);
    assert.match(text, /The file was removed on Dec 22, 2026, when its time ended\./);
    // Nothing about it is said as if it were still here, and nothing is offered that would be refused.
    for (const gone of ['Download', 'Read it again', 'Place a legal hold', 'Set the date', 'Encrypted', 'No number, date or name', 'not scanned', 'quoted from their place', 'It does not', 'Confirm the kind']) {
        assert.ok(!text.includes(gone), gone);
    }
    // What a person agreed with stays, and can still become a duty.
    assert.match(text, /Agreed[^]*Read with counsel\.[^]*Record as an obligation/);
    assert.match(text, /Add a newer version/);
});

test('a paper that tried to instruct the assistant says so to the person reading it', async () => {
    const text = await record(paper({ content_flags: ['instruction'], file: { warnings: ['This file contains text that tries to give the assistant instructions.'] } }));

    assert.match(text, /Has text written to an assistant\nThis file contains text that tries/);
});

test('a hold and a removal date are for whoever keeps the rules, and a reader sees why it is kept', async () => {
    const held = paper({ legal_hold: true, legal_hold_reason: 'A dispute with the lender.', legal_hold_at: '2026-12-22T09:00:00+00:00', legal_hold_by: 'Owner' });

    const clerk = await record(held, { permissions: ['legal.view', 'legal.manage_documents'] });
    assert.match(clerk, /Placed by Owner: A dispute with the lender\./);
    assert.ok(!clerk.includes('Lift the legal hold') && !clerk.includes('Set the date'));

    const reader = await record(paper({ ...held.data, legal_hold_reason: '•••', legal_hold_reason_withheld: true, file: held.data.file }), { permissions: ['legal.view'] });
    assert.match(reader, /Placed by Owner\. The reason is withheld from you\./);

    await record(held, {}, async (page) => {
        await page.click('Lift the legal hold');
        await page.fill('Reason', 'Settled on 20 December.');
        await page.fire(page.all('button').filter((button) => button.text() === 'Lift the legal hold').at(-1), 'click');
        assert.deepEqual(last(page, `${ONE}/hold`).body, { legal_hold: false, reason: 'Settled on 20 December.' });
        assert.match(page.text(), /Place a legal hold/);
    }, { [`POST ${ONE}/hold`]: paper() });
});

test('lifting a hold says first that the file goes the same night', async () => {
    const held = (over = {}) => paper({ legal_hold: true, legal_hold_reason: 'A dispute.', legal_hold_at: '2026-12-01T09:00:00+00:00', legal_hold_by: 'Owner', retain_until: '2026-12-20', removal_waits_for: 'hold', ...over });

    await record(held(), {}, async (page) => {
        assert.match(page.text(), /Its time ended on Dec 20, 2026\. Once the hold is lifted, the file is removed that night and this record stays\./);
        assert.ok(!page.text().includes('Kept until'));

        await page.click('Lift the legal hold');
        assert.match(page.text(), /Its time ended on Dec 20, 2026, so the file is removed tonight\. To keep it, set a later date first\./);
    });

    // Neither while its day is ahead, nor while something else keeps it, does lifting the hold cost the file.
    for (const [kept, said] of [[{ retain_until: '2027-12-20', removal_waits_for: null }, /Kept until Dec 20, 2027\./],
        [{ removal_waits_for: 'letter' }, /Its time ended on Dec 20, 2026\. The file stays while a letter that needs it is still open\./]]) {
        await record(held(kept), {}, async (page) => {
            assert.match(page.text(), said);

            await page.click('Lift the legal hold');
            assert.ok(!page.text().includes('tonight'));
        });
    }

    assert.match(await record(held({ legal_hold: false, removal_waits_for: 'purge' })), /Its time ended on Dec 20, 2026\. The file is removed tonight and this record stays\./);
});

test('a paper says what it was held for before, and who took it out of use', async () => {
    const decided = (withheld) => (by, at, reason) => ({ by, at: `${at}T09:00:00+00:00`, reason: withheld ? null : reason, reason_withheld: withheld });
    const retired = (withheld = false) => {
        const by = decided(withheld);

        return paper({
            state: 'retired', retirement: by('Clerk', '2027-04-02', 'The branch was closed'),
            past_holds: [
                { placed: by('Owner', '2027-02-10', 'A claim by a supplier'), lifted: by('Clerk', '2027-03-05', 'It was settled'), ended_at: '2027-03-05T09:00:00+00:00' },
                { placed: by('Owner', '2027-01-04', 'An objection'), lifted: null, ended_at: '2027-02-10T09:00:00+00:00' },
            ],
        });
    };

    const clerk = await record(retired());
    assert.match(clerk, /This document is out of use\.\s+Taken out of use by Clerk on Apr 2, 2027: The branch was closed/);
    assert.match(clerk, /Earlier holds\s+From Feb 10, 2027 to Mar 5, 2027\s+Placed by Owner: A claim by a supplier\s+Lifted by Clerk: It was settled/);
    assert.match(clerk, /From Jan 4, 2027 to Feb 10, 2027\s+Placed by Owner: An objection\s+Another hold took its place\./);

    const reader = await record(retired(true), { permissions: ['legal.view'] });
    assert.match(reader, /Taken out of use by Clerk on Apr 2, 2027\. The reason is withheld from you\./);
    assert.match(reader, /to Mar 5, 2027\s+Placed by Owner\. The reason is withheld from you\.\s+Lifted by Clerk\./);

    // Nothing to tell of a paper nobody ever held.
    assert.ok(!(await record(paper())).includes('Earlier holds'));
});

test('whoever may read a privileged paper is told that it is one, why, and for which case', async () => {
    const privilege = { reason: 'Advice on the objection', by: 'Counsel', at: '2027-01-12T09:00:00+00:00', legal_case_id: 12 };
    const text = await record(paper({ is_privileged: true, privilege }), {}, (page) => {
        assert.equal(page.all('a').find((link) => link.text() === 'Open its case').props.href, '/legal/cases/12?entity=1');
    });

    assert.match(text, /Only people who may read privileged documents see this one\.\s+Marked as privileged by Counsel on Jan 12, 2027: Advice on the objection/);
    assert.ok(!(await record(paper())).includes('privileged'));

    // On a phone a row leaves out what is so of most papers. This is not, nor is any of the others.
    const uncommon = [{ is_privileged: true }, { legal_hold: true }, { content_flags: ['instructions'] }, { state: 'retired' }];
    const rows = [paperRow({ id: 1 }), ...uncommon.map((over, at) => paperRow({ id: at + 2, title: at === 0 ? 'Advice of counsel' : `Paper ${at + 2}`, ...over }))];
    const listed = await register(papers(rows), {}, (page) => {
        const files = page.all('div').filter((cell) => /\bstack\b/.test(cell.props.class) && /^Read\b/.test(cell.text()));

        assert.deepEqual(files.map((cell) => /\busual\b/.test(cell.props.class)), [true, false, false, false, false]);
    });
    assert.equal(times(listed, 'Privileged'), 1);
    assert.match(listed, /Advice of counsel[\s\S]*Privileged/);
});

test('a paper of another entity is not here, and one of a company since lost says which it is', async () => {
    const elsewhere = await record(refuse(404, { message: 'Not found.' }));
    assert.match(elsewhere, /This document is not here/);

    const lost = await record(refuse(403, { data: { id: 1, legal_entity_id: 1, state: 'withheld', withheld: true, reason: 'It names a company you no longer reach.', reason_ar: 'يخص شركة لم تعد ضمن صلاحيتك.' } }), { locale: 'ar' });
    assert.match(lost, /يخص شركة لم تعد ضمن صلاحيتك\./);
});

test('nothing an Arabic reader is shown has its figures turned round', async () => {
    await record(paper({
        values: [readValue(), readValue({ id: 6, key: 'document_period', kind: 'response', value: { days: 21, day_type: 'calendar', runs_from: 'receipt' }, confidence: '0.3000' })],
        clauses: [readClause()], links: [], renewal: { obligation_id: 3, due_on: '2027-01-10' },
    }), { locale: 'ar' }, (page) => {
        assert.deepEqual(page.driftingFigures(), []);
        assert.ok(!/[٠-٩]/.test(page.text()));
        assert.match(page.text(), /رخصة تجارية/);
    });

    await register(papers([paperRow(), paperRow({ id: 4, expiry: ends('2026-12-10', -12) })]), { locale: 'ar' }, (page) => {
        assert.deepEqual(page.driftingFigures(), []);
    });
});
