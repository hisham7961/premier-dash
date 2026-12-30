/* The pages of statements and tables: bringing one, explaining it, taking it in, taking it back, and what a reader is not told. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../../testing/openPage.mjs';
import { enterpriseCenter } from '../../../testing/enterprise.mjs';
import { byReason, columnsOf, linesOf } from '../../../lib/enterprise/files.js';

const both = (key, name, nameAr = `${name} بالعربية`) => ({ key, name, name_ar: nameAr });
const told = (code, level, text) => ({ code, level, text, text_ar: `${text} بالعربية` });
const source = { id: 5, name: 'Invented bank', kind: both('bank_account', 'Account at a bank'), currency: 'KWD', zone: 'Asia/Kuwait' };
const brief = (over = {}) => ({
    id: 9, name: 'march.csv', source, kind: both('bank_lines', 'Lines of an account'), format: both('csv', 'Table (CSV)'), state: both('looked', 'Waits for you'), why: null,
    rows: { read: 0, fresh: 0, changed: 0, same: 0, older: 0, refused: 0, gone: 0 }, from: '2026-03-01', to: '2026-03-31', account: null, looked: { by: 'Rana', at: '2026-04-01T08:00:00Z' }, taken: null, undone: null, ...over,
});
const whole = (over = {}) => ({
    data: {
        ...brief(), dataset: 'movements', may_read: true, digest: 'a'.repeat(64), kept_until: '2026-04-01T09:00:00Z', findings: [], may: ['take', 'let_go', 'shape'], because: null, undone_because: null, given: {}, asked: [], accounts: [], statements: [],
        seen: { read: 2, refused: 1, there: 0, currencies: { KWD: 2 }, lines: [{ line: 7, field: { name: 'Amount', name_ar: 'المبلغ' }, text: 'This is no amount.', text_ar: 'هذا ليس مبلغاً.' }] },
        sample: { columns: [{ ...both('booked_on', 'Booked on'), type: 'day', words: [] }, { ...both('amount', 'Amount'), type: 'money', words: [] }, { ...both('state', 'State'), type: 'one_of', words: [both('booked', 'Booked')] }], rows: [{ line: 2, values: { booked_on: '2026-03-13', amount: '500.250', state: 'booked' } }] },
        table: null, shape: null, ...over,
    },
});
const list = (over = {}) => ({ data: { files: [brief()], next: null, sources: [{ ...source, covered_to: '2026-02-28' }], source_kinds: [both('bank_account', 'Account at a bank')], kinds: [both('bank_lines', 'Lines of an account')], accepts: ['.csv', '.xlsx'], most_bytes: 12582912, most_rows: 250000, shapes: 0, ...over } });
const field = (key, type, more = {}) => ({ key, name: `The ${key}`, name_ar: `حقل ${key}`, type, is_required: false, words: [], ...more });
const kind = { data: { ...both('bank_lines', 'Lines of an account'), dataset: 'movements', needs: ['booked_on', 'amount'], asks: [], numbered: null, sums: {}, parts: [], fields: [field('booked_on', 'day'), field('amount', 'money'), field('state', 'one_of', { is_required: true, words: [both('booked', 'Booked'), both('pending', 'Pending')] })], days: [both('dmy', 'Day first'), both('mdy', 'Month first')], amounts: [both('point', 'A point before the fils')] } };

const open = (path, answers = {}, over = {}) => openPage(path, {
    companies: [{ id: 1, name: 'First' }, { id: 2, name: 'Second' }], selected: [1], ...over,
    answers: { '/enterprise/center': enterpriseCenter({ sources: { 7: 1 } }), '/enterprise/companies/7/files': list(), '/enterprise/companies/7/files/shapes': { data: [] }, ...answers },
});
const at = '/enterprise/integrations/files';
const file = '/enterprise/companies/7/files/9';

test('the list says what came, what it is about and up to when, and nothing is asked twice', async () => {
    const page = await open(`${at}?entity=7`);
    assert.match(page.text(), /march\.csv/);
    assert.match(page.text(), /Waits for you/);
    assert.match(page.text(), /Taken in up to Feb 28, 2026/);
    assert.match(page.text(), /No table has been explained yet/);
    page.close();
});

test('a source narrows the list where it stands on the days, and the file that waits leads to what it holds', async () => {
    const page = await open(`${at}?entity=7`);
    assert.ok(page.all('a').some((one) => one.props['aria-label'] === 'See what it holds: march.csv'));
    await page.click('Invented bank');
    assert.equal(page.asked.filter(({ path }) => path === '/enterprise/companies/7/files').at(-1).query.get('source'), '5');
    page.close();
});

test('without anything files are about, the first step is to add one', async () => {
    const page = await open(`${at}?entity=7`, { '/enterprise/companies/7/files': list({ files: [], sources: [] }), 'POST /enterprise/companies/7/files/sources': { data: source } });
    assert.match(page.text(), /No file has been brought for this company yet/);
    assert.doesNotMatch(page.text(), /Bring a file/);
    // An empty table to fill in is offered from the first day: that is how a first file is made.
    assert.match(page.text(), /Empty tables to fill in/);
    assert.ok(page.all('button').some((one) => one.props['aria-label'] === 'Download: Lines of an account'));
    await page.click('Add a source for files');
    await page.fill('Name', 'Invented bank');
    page.close();
});

test('a table is explained once, column by column, and goes back as it was meant', async () => {
    const proposal = { dataset: 'movements', headings: ['Date', 'In', 'Card'], columns: { booked_on: { from: ['Date'] }, amount: { from: ['In'] }, state: { is: 'booked' } }, children: [], key: null, days: null, amounts: 'point', currency: null, zone: 'Asia/Kuwait' };
    const page = await open(`${at}/9?entity=7`, {
        [file]: whole({
            digest: null, may: ['let_go', 'shape'], findings: [told('shape_needed', 'stops', 'Say once what the columns mean.')], sample: null, seen: null, table: { headings: ['Date', 'In', 'Card'], rows: [['03/04/2026', '5.5', '']] },
            shape: { proposal, open: [{ code: 'shape.days_open', about: '', text: 'Say how the dates are written.', text_ar: 'حدّد طريقة كتابة التواريخ.' }], days: ['dmy', 'mdy'], amounts: ['point'], headings_at: 1, left_out: ['Card'], used: null },
        }),
        '/enterprise/companies/7/files/kinds/bank_lines': kind, [`PUT ${file}/shape`]: whole(),
    });
    assert.match(page.text(), /Say how the dates are written/);
    assert.match(page.text(), /Never read: it holds numbers of cards/);
    await page.fill('How dates are written', 'dmy');
    await page.fill('Name for this table', 'Invented table');
    await page.click('Confirm and look through');
    const [put] = page.asked.filter(({ method }) => method === 'PUT');
    assert.deepEqual([put.body.kind, put.body.name, put.body.shape.days, put.body.shape.columns], ['bank_lines', 'Invented table', 'dmy', proposal.columns]);
    assert.match(page.text(), /The first lines, as they will be taken in/);
    page.close();
});

test('what has to be confirmed is confirmed point by point and with a reason, and only then taken in', async () => {
    const taken = whole({ state: both('taken', 'Taken in'), may: ['undo'], digest: null, sample: null, seen: null, kept_until: null, rows: { read: 2, fresh: 1, changed: 0, same: 1, older: 0, refused: 0, gone: 0 }, taken: { by: 'Rana', at: '2026-04-01T08:05:00Z' } });
    const page = await open(`${at}/9?entity=7`, { [file]: whole({ findings: [told('lines_refused', 'asks', '1 line will be left out.')] }), [`POST ${file}/take`]: taken, [`POST ${file}/undo`]: whole({ state: both('undone', 'Taken back'), may: [], digest: null }) });
    assert.match(page.text(), /500\.250/);
    assert.match(page.text(), /This is no amount/);
    assert.ok(page.all('button').find((one) => one.text().trim() === 'Take it in').props.disabled !== undefined);
    await page.fill('1 line will be left out.', true);
    await page.fill('Why it is taken in all the same', 'It is the total.');
    await page.click('Take it in');
    assert.deepEqual(page.asked.filter(({ method }) => method === 'POST')[0].body, { digest: 'a'.repeat(64), acknowledged: ['lines_refused'], because: 'It is the total.' });
    assert.match(page.text(), /Already there\s*1/);

    await page.click('Take it back');
    assert.match(page.text(), /What another file says too stays/);
    page.close();
});

test('whoever may not see the treasury learns that a file came, and nothing of it', async () => {
    const page = await open(`${at}/9?entity=7`, { [file]: whole({ may_read: false, digest: null, may: ['let_go'], sample: null, seen: null }) }, { locale: 'ar' });
    assert.match(page.text(), /لا يمكنك رؤية محتواه/);
    assert.doesNotMatch(page.text(), /500\.250|إدخال رغم/);
    page.close();
});

test('the lines of a file come to as many as were read, and what the server has not counted has no figure', () => {
    const none = { read: 0, fresh: 0, changed: 0, same: 0, older: 0, refused: 0, gone: 0 };
    const waits = linesOf({ state: { key: 'looked' }, rows: none, seen: { read: 12, there: 3, refused: 2 } });
    assert.deepEqual([waits.read, waits.parts.map(({ key, n, says }) => [key, n, says])], [12, [['rest', 7, false], ['same', 3, true], ['refused', 2, true]]]);
    const half = linesOf({ state: { key: 'stopped' }, rows: { ...none, read: 5, fresh: 4, refused: 1 }, seen: { read: 12, there: 0, refused: 1 } });
    assert.deepEqual(half.parts.map(({ key, n }) => [key, n]), [['fresh', 4], ['refused', 1], ['ahead', 7]]);
    const back = linesOf({ state: { key: 'undone' }, rows: { ...none, read: 4, fresh: 4, gone: 4 }, seen: null });
    assert.deepEqual([back.parts[0].look, back.beside], ['empty', [{ key: 'gone', n: 4 }]]);
    assert.equal(linesOf({ state: { key: 'looked' }, rows: none, seen: null }).read, null);
});

test('lines left out for one reason stand together, and a column that says one thing on every line is said once', () => {
    const why = (line, text) => ({ line, field: { name: 'Amount' }, text, text_ar: text });
    assert.deepEqual(byReason([why(7, 'No amount.'), why(9, 'No amount.'), why(11, 'Too long.')]).map(({ lines }) => lines), [[7, 9], [11]]);
    const columns = [{ key: 'day', type: 'day' }, { key: 'amount', type: 'money' }, { key: 'currency', type: 'currency' }, { key: 'note', type: 'text' }];
    const rows = ['1', '2', '3'].map((day, line) => ({ line, values: { day, amount: '5.000', currency: 'KWD', note: '' } }));
    const { differ, alike, blank } = columnsOf({ columns, rows });
    assert.deepEqual([differ, alike, blank].map((each) => each.map(({ key }) => key)), [['day', 'amount'], ['currency'], ['note']]);
    assert.equal(columnsOf({ columns, rows: rows.slice(0, 2) }).differ.length, 4);
});
