/*
 * The assistant: what is open stands in the address, an answer says what it rests on, and nothing goes without a question.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../testing/openPage.mjs';

const talk = (over = {}) => ({ id: 4, title: 'Revenue of last month', title_withheld: false, message_count: 2, last_message_at: '2026-12-21T09:00:00+00:00', goes_on: null, needed_for: null, ...over });
const asked = { id: 11, role: 'user', state: 'answered', content: 'How did revenue move?', blocks: [], sources: [], attachments: [] };
const answer = (over = {}) => ({
    id: 12, role: 'assistant', state: 'answered', content: null, tool_calls: 2, created_at: '2026-12-21T09:00:00+00:00',
    blocks: [
        { type: 'figures', items: [{ label: 'Revenue', value: '1,250.000 KWD' }, { label: 'Before', value: '1,100.000 KWD' }] },
        { type: 'paragraph', text: 'It rose.' },
        { type: 'note', tone: 'warning', text: 'Two invoices carry no currency and are not in it.' },
        { type: 'table', columns: [{ key: 'name', label: 'Customer', kind: 'dimension' }, { key: 'sum', label: 'Revenue', kind: 'metric' }], rows: [{ name: 'First Trading', sum: '700.000' }], total_rows: 1 },
    ],
    sources: [{ label: 'Sales of November', href: '/sales' }, { label: 'Somewhere else', href: 'https://example.test/' }], ...over,
});
const file = (over = {}) => ({ id: 30, name: 'statement.xlsx', extension: 'xlsx', bytes: 20480, rows: 5, sheets: 1, pages: null, readable: true, state: 'read', warnings: [], truncated: false, detail: 'Read.', ...over });

const ANSWERS = {
    '/ai/status': { data: { ready: true, blockers: [] } },
    '/ai/capabilities': { data: { attachments: { accepted_extensions: ['xlsx', 'pdf'], max_per_question: 4, max_per_conversation: 20, max_bytes: 10485760 }, voice: { input: false, output: false } } },
    '/ai/conversations': { data: [talk()], meta: { kept_days: null } },
    '/ai/conversations/4': { data: { ...talk(), messages: [asked, answer()], attachments: [] }, meta: { withheld: 0 } },
};

async function at(path, look, answers = {}, options = {}) {
    const page = await openPage(path, { answers: { ...ANSWERS, ...answers }, ...options });
    try {
        return await look(page);
    } finally {
        page.close();
    }
}
const sent = (page) => page.asked.filter(({ method }) => method !== 'GET').map(({ method, path }) => `${method} ${path}`);

test('with nothing open the box to ask in stands before the conversations held before', async () => {
    await at('/assistant', (page) => {
        const text = page.text();
        assert.ok(text.indexOf('Ask about the business') < text.indexOf('Revenue of last month'));
        assert.match(text, /Earlier\s*They stay until you delete them\./);
        assert.match(text, /Dec 21, 2026\s*2 turns/);
    });
});

test('an open conversation is in the address, and going back closes it', async () => {
    await at('/assistant', async (page) => {
        await page.fire(page.all('a').find((one) => one.text().includes('Revenue of last month')), 'click');
        assert.equal(page.where().query.conversation, '4');
        assert.match(page.text(), /How did revenue move\?/);
        await page.click('Earlier');
        assert.equal(page.where().query.conversation, undefined);
        assert.match(page.text(), /Ask about the business/);
    });
    await at('/assistant?conversation=4', (page) => assert.match(page.text(), /How did revenue move\?/));
});

test('an answer says what it rests on, and only a page of this application is a way', async () => {
    await at('/assistant?conversation=4', (page) => {
        const text = page.text();
        assert.match(text, /Two invoices carry no currency and are not in it\./);
        assert.match(text, /Rests on\s*Sales of November\s*Somewhere else/);
        assert.match(text, /2 lookups/);
        assert.deepEqual(page.all('a').filter((one) => /Sales of November|Somewhere else/.test(one.text())).map((one) => one.text().trim()), ['Sales of November']);
    });
    const nothing = { '/ai/conversations/4': { data: { ...talk(), messages: [asked, answer({ tool_calls: 0, sources: [] })], attachments: [] }, meta: { withheld: 1 } } };
    await at('/assistant?conversation=4', (page) => {
        assert.match(page.text(), /No record was read for this answer\./);
        assert.match(page.text(), /1 earlier turn covers something you no longer have access to/);
    }, nothing);
});

test('a conversation is deleted only once somebody has read what goes with it', async () => {
    let isThere = true;
    await at('/assistant?conversation=4', async (page) => {
        await page.click('Delete this conversation');
        assert.match(page.text(), /Delete this conversation and every turn in it\? This cannot be undone\./);
        assert.deepEqual(sent(page), []);
        await page.click('Delete');
        assert.deepEqual(sent(page), ['DELETE /ai/conversations/4']);
        assert.equal(page.where().query.conversation, undefined);
        assert.match(page.text(), /Nothing yet\. Ask a question and it will be kept here\./);
    }, { 'DELETE /ai/conversations/4': () => { isThere = false; return { data: {} }; }, '/ai/conversations': () => ({ data: isThere ? [talk()] : [], meta: { kept_days: null } }) });
});

test('a file that could not be read says so where the question is written, and the others wait behind one press', async () => {
    const files = [file(), file({ id: 31, name: 'scan.pdf', extension: 'pdf', rows: null, sheets: null, pages: 1, readable: false, state: 'unreadable', detail: 'It is a picture without words.' })];
    const answers = { '/ai/conversations/4': { data: { ...talk(), messages: [asked, answer()], attachments: files }, meta: { withheld: 0 } }, 'DELETE /ai/conversations/attachments/31': { data: {} } };
    await at('/assistant?conversation=4', async (page) => {
        assert.match(page.text(), /scan\.pdf/);
        assert.match(page.text(), /It is a picture without words\./);
        assert.doesNotMatch(page.text(), /statement\.xlsx/);
        await page.click('1 more file');
        assert.match(page.text(), /statement\.xlsx/);
        await page.click('Remove: scan.pdf');
        assert.match(page.text(), /Remove scan\.pdf from this conversation\? The file is deleted\./);
        assert.deepEqual(sent(page), []);
        await page.click('Remove');
        assert.deepEqual(sent(page), ['DELETE /ai/conversations/attachments/31']);
        assert.doesNotMatch(page.text(), /It is a picture without words\./);
    }, answers);
});

test('one that is gone says so, and the page is Arabic in Arabic', async () => {
    await at('/assistant?conversation=9', (page) => assert.match(page.text(), /This conversation is gone/), { '/ai/conversations/9': () => new Response('{}', { status: 404 }) });
    await at('/assistant?conversation=4', (page) => {
        assert.match(page.text(), /تستند إلى/);
        assert.deepEqual(page.driftingFigures(), []);
    }, {}, { locale: 'ar' });
});

test('what was asked is answered before the report it can be opened from', async () => {
    const report = { type: 'report', key: 'sales_by_customer', label: 'Sales by customer', label_ar: 'المبيعات حسب العميل', methodology: 'By the paying customer.', methodology_ar: 'حسب العميل الدافع.', href: '/reports?report=sales_by_customer', formats: [], can_export: false, parameters: {} };
    const answers = { '/ai/conversations/4': { data: { ...talk(), messages: [asked, answer({ blocks: [report, { type: 'paragraph', text: 'Five customers led.' }] })], attachments: [] }, meta: { withheld: 0 } } };
    await at('/assistant?conversation=4', (page) => {
        assert.match(page.text(), /Sales by customer/);
        assert.ok(page.text().indexOf('Five customers led.') < page.text().indexOf('Sales by customer'));
    }, answers);
});
