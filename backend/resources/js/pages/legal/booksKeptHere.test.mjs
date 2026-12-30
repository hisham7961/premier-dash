/*
 * The books a company keeps here, on its own page: what is on its way into them, how far a month is
 * known to be complete, and who may do what.
 *
 * What is held here: a step is offered only where the server says this reader may take it, what is
 * approved is what was on the screen, and a month that is not complete says why in words.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { recordOf } from '../../testing/company.mjs';
import { inOrder, press, visit, written } from '../../testing/visit.mjs';

const named = (name) => ({ name, name_ar: name });
const NOTHING = { hand_in: false, review: false, approve: false, send_back: false, change: false, put_away: false };
const ALL = { prepare: true, record: true, review: true, approve: true, export: true };
const entry = (id, over) => ({
    id, kind: 'entry', state: 'reviewed', state_name: named('Waiting for approval'), digest: `digest-${id}`, date: '2026-03-04', amount: '1200.0000', currency: 'KWD',
    debit: { code: '1000', name: 'Bank' }, credit: { code: '4000', name: 'Sales' }, description: `March rent ${id}`, prepared_by: 'First clerk', may: NOTHING, ...over,
});
const march = {
    month: '2026-03', state: 'partial', state_name: named('Partial'), reasons: [{ code: 'not_there', ...named('Rent is expected here and is not there.') }], approved_by: null, approved_at: null,
};
const books = ({ rights = ALL, hand = {}, may = {}, months = [march], ...over } = {}) => recordOf({
    company: { source: 'standalone', company_links: [], own_books: { are_read: true, have_entries: false } },
    '/books/records': { data: { mine: [], of_others: [], to_review: [], to_approve: [], ...hand } },
    '/books/completeness': { data: months, meta: {
        year: 2026, years: [2026], currency: 'KWD', rights, accounts: [{ code: '1000', name: 'Bank' }],
        expected: [{ id: 5, kind: 'balance', code: '1000', name: 'Bank', every_months: 1, from: '2026-01', until: null, said_by: 'Second clerk', said_at: '2026-04-01T09:00:00Z' }],
        proposed: [{ kind: 'entry', code: null, name: 'Rent', every_months: 1, from: '2026-04', in_months: 3 }],
    } },
    '/books/completeness/2026-03': { data: {
        ...march, digest: 'digest-of-march', items: [{ id: 5, what: 'balance', code: '1000', name: 'Bank', met: false, accepted: false }],
        balances: [{ id: 9, code: '1000', name: 'Bank', amount: '1000.0000', currency: 'KWD', side: 'debit', on: '2026-03-31', agrees: false, off_by: '200.0000', document: null, entered_by: 'First clerk' }],
        gaps: [{ id: 7, what: 'One invoice has not come.', state: 'open', state_name: named('Open'), opened_by: 'First clerk' }],
        may: { put: false, approve: false, take_back: false, ...may },
    } },
    ...over,
});
const buttons = (page) => page.all('button').map((one) => one.text());

test('each record offers the step the server says, and what is approved is what was read', async () => {
    const answers = books({
        hand: {
            to_approve: [entry(11, { may: { ...NOTHING, approve: true, send_back: true }, reviewed_by: 'Second clerk', reviewed_at: '2026-04-02T09:00:00Z' })],
            mine: [entry(12, { state: 'sent_back', state_name: named('Sent back'), sent_back: { by: 'Second clerk', at: '2026-04-02T09:00:00Z', reason: 'The invoice says 1,250.' } })],
        },
        'POST /legal/entities/1/books/11/approve': { data: {} },
    });

    await visit('/legal/entities/1/money', answers, {}, async (page) => {
        inOrder(page.text(), 'On its way into the books', 'Waiting for approval', 'March rent 11', 'Reviewed by Second clerk, Apr 2, 2026', 'Yours', 'March rent 12', 'Sent back by Second clerk, Apr 2, 2026: The invoice says 1,250.');
        assert.equal(buttons(page).filter((text) => text === 'Approve').length, 1);
        assert.ok(!buttons(page).includes('Hand in'));
        await page.click('Approve');
        await press(page, 'Approve');
        assert.deepEqual(written(page), [['POST /legal/entities/1/books/11/approve', { seen_digest: 'digest-11' }]]);
    });
});

test('a month that is not complete says why, and a reader is offered nothing to do', async () => {
    const none = { prepare: false, record: false, review: false, approve: false, export: false };

    await visit('/legal/entities/1/money', books({ rights: none }), {}, async (page) => {
        inOrder(page.text(), 'How complete the books are', 'March 2026', 'Partial', 'Rent is expected here and is not there.', 'What to expect', 'A paper that shows its balance, every month', 'Seen in earlier months', 'Seen in 3 months of the last year');
        for (const act of ['Expect this', 'Say what to expect', 'Stop expecting this', 'Approve as complete']) assert.ok(!buttons(page).includes(act), act);
    });
});

test('a year of the books is twelve months in the order of time, each called by its name and state, and what the marks mean is told once with how many', async () => {
    const months = Array.from({ length: 12 }, (_, n) => ({
        ...march, month: `2026-${String(n + 1).padStart(2, '0')}`, ...(n === 2 ? {} : { state: 'no_data', state_name: named('Nothing on record'), reasons: [] }),
    })).reverse();

    const empty = { data: { ...months[0], digest: 'digest-of-december', items: [], balances: [], gaps: [], may: { put: false, approve: false, take_back: false } } };

    await visit('/legal/entities/1/money', books({ months, '/books/completeness/2026-12': empty }), {}, async (page) => {
        inOrder(page.text(), 'How complete the books are', 'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec', 'Nothing on record', '11', 'Partial', '1');
        // The latest month that is not in order stands open; another is opened by what it is called.
        inOrder(page.text(), 'Partial', 'December 2026', 'Nothing on record');
        await page.click('March 2026, Partial');
        inOrder(page.text(), 'Dec', 'March 2026', 'Partial', 'Rent is expected here and is not there.');
        assert.doesNotMatch(page.text(), /December 2026/);
    });
});

test('who does what is asked for only by whoever may give a right, and approving is not theirs to give', async () => {
    const rights = {
        data: {
            people: [{ id: 3, name: 'First clerk', is_owner: false, holds: ['books.prepare'] }, { id: 4, name: 'The owner', is_owner: true, holds: [] }],
            grants: [], rule: { one_person_reviews_and_approves: false, because: null, said_by: null }, closed_accounts: null,
        },
        meta: { permissions: [{ key: 'books.prepare', ...named('Prepare entries') }, { key: 'books.approve', ...named('Approve entries') }], may_give: ['books.prepare'], may_say_who_answers: false, accounts: [] },
    };
    const answers = books({ '/books/rights': rights });

    await visit('/legal/entities/1/money', answers, { permissions: ['legal.view', 'finance.view'] }, (page) => assert.ok(!page.asked.some(({ path }) => path.endsWith('/books/rights'))));
    await visit('/legal/entities/1/money', answers, { permissions: ['legal.view', 'finance.view', 'admin.manage_users'] }, async (page) => {
        inOrder(page.text(), 'Who does what in these books', 'First clerk', 'Prepare entries', 'The owner', 'Owner, may do everything', 'Two different people');
        await page.click('Give somebody a right');
        const offered = page.all('option').map((one) => one.text());
        assert.ok(offered.includes('Prepare entries') && !offered.includes('Approve entries') && !offered.includes('The owner'));
    });
});
