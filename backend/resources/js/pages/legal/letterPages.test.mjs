/*
 * The inbox of letters and one letter, opened and read.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../testing/openPage.mjs';
import { aroundLetters, due, letter, letterRow, letters, mailboxes } from '../../testing/legalPapers.mjs';

const LIST = '/legal/entities/1/correspondence';

/** Opens a page about letters with these answers, reads it, and closes it. */
async function read(path, answers, options = {}, look = () => {}) {
    const page = await openPage(path, { ...options, answers: { ...aroundLetters, ...answers } });
    try {
        await look(page);

        return page.text();
    } finally {
        page.close();
    }
}
const inbox = (answer, options, look, more = {}) => read('/legal/correspondence', { [LIST]: answer, ...more }, options, look);
const last = (page, path) => page.asked.filter((request) => request.path === path).at(-1);
const narrowedBy = (page) => Object.fromEntries([...last(page, LIST).query].filter(([name]) => name !== 'companies[]'));
const times = (text, sentence) => text.split(sentence).length - 1;
/** Fills a field of the dialog that is open, where the page beneath has one of the same name. */
async function answer(page, label, value) {
    const dialog = page.all('div').find((piece) => piece.props.role === 'dialog');
    const caption = dialog.all('label').find((piece) => piece.text().startsWith(label));
    assert.ok(caption, `the dialog asks for no "${label}"`);
    const field = ['input', 'select', 'textarea'].flatMap((tag) => dialog.all(tag)).find((piece) => piece.props.id === caption.props.for);

    if (field.tag === 'select') field.options.forEach((option) => { option.selected = String(option._value ?? option.props.value) === String(value); });
    Object.assign(field, { value, _value: value });
    await page.fire(field, 'input');
    await page.fire(field, 'change');
}

/* ── The inbox ────────────────────────────────────────────────────────────────────────── */

test('the inbox leads with the next letter to answer, and counts the days it is late as late', async () => {
    const first = letterRow({ subject: 'Late renewal', deadline: due('2026-12-18', -4), severity: 'critical' });
    const text = await inbox(letters([first], { next: first, summary: { overdue: 1 } }));

    assert.match(text, /Days late with the next answer\n4\nLate renewal\nExample Commercial Registry\nAnswer by Dec 18, 2026\nCritical/);
    assert.ok(!text.includes('-4'), 'a day that has gone is not a negative number of days left');

    const ahead = letterRow();
    assert.match(await inbox(letters([ahead], { next: ahead })), /Days left to answer the next letter\n18/);
});

test('no day is given where nobody has confirmed one', async () => {
    const read = letterRow({ deadline: due('2026-12-31', null, 'unconfirmed') });
    const text = await inbox(letters([read], { summary: { deadline_not_settled: 1 } }));

    assert.match(text, /Letters waiting for an answer\n1\nNone of them has a confirmed day to answer by\./);
    assert.match(text, /Dec 31, 2026\nRead from the letter, not confirmed/);
    assert.match(await inbox(letters([letterRow({ answered: true, deadline: due(null, null, 'answered') })], { summary: { unanswered: 0 } })),
        /Nothing is waiting for an answer\./);
});

test('a letter of ours, and one already answered, are not said to be late or serious', async () => {
    const text = await inbox(letters([
        letterRow({ id: 2, subject: 'Our reply', direction: 'outgoing', state: 'sent', severity: null, deadline: due(null, null, 'not_ours') }),
        letterRow({ id: 3, subject: 'Old request', severity: 'high', answered: true, deadline: due(null, null, 'answered') }),
    ], { summary: { unanswered: 0 } }));

    assert.match(text, /Our reply\nFrom us\nInformation request/);
    assert.match(text, /No answer is due/);
    assert.match(text, /Answered/);
    assert.equal(times(text, 'High'), 1, 'only the filter offers it');
});

/** The heading a round way is named by. */
const headed = (page, id) => page.all('h2').find((head) => head.props.id === id)?.text() ?? '';

test('each figure above the letters opens the letters it counted', async () => {
    const answer = letters([letterRow()], { summary: { total: 9, unanswered: 5, overdue: 1, due_soon: 1, deadline_not_settled: 2, replies_in_preparation: 2 } });
    const asks = {
        Unanswered: { unanswered: '1' },
        Overdue: { deadline: 'overdue' },
        'Due within 14 days': { deadline: 'due', due_within_days: '14' },
        'Day not settled': { deadline_open: '1' },
        'Replies being written': { in_preparation: '1' },
    };

    await inbox(answer, {}, async (page) => {
        for (const [name, query] of Object.entries(asks)) {
            await page.fire(page.all('a').find((link) => (link.props['aria-labelledby'] ? headed(page, link.props['aria-labelledby']) : link.text()).startsWith(name)), 'click');
            assert.deepEqual(narrowedBy(page), query, name);
            assert.match(page.text(), new RegExp(`${name}\nShow all`), 'the list says which letters it holds');
        }
    });
});

test('an empty inbox says how it fills, and a filter that found nothing says so instead', async () => {
    assert.match(await inbox(letters([])), /No letters yet\nRecord a letter when it arrives\./);

    const nothing = await read('/legal/correspondence?severity=high', { [LIST]: letters([], { summary: { total: 4 } }) });
    assert.match(nothing, /Letters found\nShow all\nNo letter matches/);
});

test('a search that found nothing says how many letters it could not look through', async () => {
    assert.match(await inbox(letters([], { without_words_count: 2, summary: { total: 5 } })),
        /2 letters have no document that could be read, so the search covered only what was written about them\./);
});

test('subjects are withheld with one reason, and a reader without the permission may record nothing', async () => {
    const held = { masked: true, subject: '•••', subject_ar: '•••', authority_reference: '•••', requested_action: '•••' };
    const text = await inbox(letters([letterRow({ id: 1, ...held }), letterRow({ id: 2, ...held }),
        { id: 3, legal_entity_id: 1, withheld: true, reason: 'It belongs to a company you no longer reach.', reason_ar: 'تخص شركة لم تعد تصل إليها.' }],
    { parties_visible: false, withheld_count: 1, not_searched_count: 2 }), { permissions: ['legal.view'] });

    assert.equal(times(text, 'Subject withheld'), 2);
    assert.equal(times(text, 'Subjects are withheld from you'), 1);
    assert.match(text, /It belongs to a company you no longer reach\./);
    assert.match(text, /2 letters were not searched/);
    assert.ok(!text.includes('•••'));
    assert.ok(!text.includes('Record a letter\n'));
});

test('no mailbox is said to be read, whatever mailboxes are named', async () => {
    const named = { id: 1, company_id: 1, company: 'Example Trading', address: 'letters@example.test', masked: false, state: 'authorised', authorised_by: 'Owner', authorised_at: '2026-12-22T09:00:00+00:00', withdrawn_at: null };

    await inbox(letters([letterRow()]), {}, async (page) => {
        assert.match(page.text(), /Company mailboxes\nNo mail service is connected\.\nExample Trading\nletters@example\.test\nAuthorised by Owner, Dec 22, 2026\. Not connected\./);
        await page.click('Withdraw');
        assert.equal(last(page, '/legal/mailboxes/1/withdrawal').method, 'POST');
        assert.equal(page.asked.filter((request) => request.path === '/legal/mailboxes' && request.method === 'GET').length, 2, 'the list is read again');
    }, { '/legal/mailboxes': mailboxes([named]), 'POST /legal/mailboxes/1/withdrawal': { data: {} } });

    const reader = await inbox(letters([letterRow()]), { permissions: ['legal.view'] }, () => {}, {
        '/legal/mailboxes': mailboxes([{ ...named, address: '•••', masked: true }], { may_authorise: false }),
    });
    assert.match(reader, /Example Trading\nAuthorised by Owner/);
    assert.ok(!reader.includes('•••') && !reader.includes('Authorise a mailbox'));
});

test('a letter that arrived is not recorded without something that shows it did', async () => {
    await inbox(letters([letterRow()]), {}, async (page) => {
        await page.click('Record a letter');
        assert.match(page.text(), /One language is enough\./, 'nothing says that a subject in one language will do');
        await page.click('Record it');
        assert.match(page.text(), /Choose the letter, or give its delivery reference\.\nChoose the kind of letter\.\nGive it a subject\./);
        assert.ok(!page.asked.some((request) => request.method === 'POST'));
    });
});

test('a letter with no copy is recorded by its delivery receipt, with the country of its authority', async () => {
    const opened = letter({ id: 44 });

    await inbox(letters([letterRow()]), {}, async (page) => {
        await page.click('Record a letter');
        await page.click('A receipt number');
        await answer(page, 'A receipt or tracking number', 'EX-9');
        await answer(page, 'Who issued it', 'Example Post');
        await answer(page, 'Dated', '2026-12-21');
        await answer(page, 'Kind of letter', 'penalty_notice');
        await answer(page, 'Authority', '2');
        await answer(page, 'Received on', '2026-12-21');
        await answer(page, 'Subject (In English)', 'Fine for a late return');
        await page.click('Record it');

        assert.deepEqual(last(page, LIST).body, {
            direction: 'incoming', classification: 'penalty_notice', authority_id: '2', jurisdiction_id: 1, received_on: '2026-12-21',
            subject: 'Fine for a late return', proof_reference: 'EX-9', proof_party: 'Example Post', proof_received_on: '2026-12-21',
        });
        assert.equal(page.where().path, '/legal/correspondence/44');
    }, { [`POST ${LIST}`]: opened, [`${LIST}/44`]: opened });
});
