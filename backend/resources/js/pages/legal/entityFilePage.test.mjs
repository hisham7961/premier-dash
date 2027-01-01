/*
 * A company's records brought in from a file whose columns go by names nobody here knows: what is
 * asked about each, and that what was said of them is what is read and what is taken in.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import en from '../../i18n/en.js';
import ar from '../../i18n/ar.js';
import { fact, recordOf, refusal } from '../../testing/company.mjs';
import { inOrder, offers, visit, written } from '../../testing/visit.mjs';

const FILE = '/legal/entities/1/facts/from-file';
const said = en.legal.fromFile;
const inArabic = ar.legal.fromFile;

const called = (name, arabic, more = {}) => ({ name, name_ar: arabic, ...more });
const field = (key, name, arabic) => called(name, arabic, { key, choices: [] });
/** What a file of records has to say. Two of its kinds call something of theirs by one name. */
const needs = {
    data: {
        most_rows: 500,
        columns: [
            called('Kind of record', 'نوع السجل', { key: 'fact', needed: true }), called('True since', 'بداية السريان', { key: 'effective_from', needed: true }),
            called('Document number', 'رقم المستند', { key: 'paper', needed: false }),
        ],
        kinds: [
            called('Directors', 'المديرون', { key: 'director', sensitive: true, needs: [field('name', 'Name', 'الاسم')], may_have: [field('role', 'Role', 'الصفة')] }),
            called('Licences', 'التراخيص', { key: 'licence', sensitive: false, needs: [field('label', 'Name', 'الاسم')], may_have: [field('number', 'Number', 'الرقم')] }),
        ],
    },
};

const wrong = (code, column, line = 1) => ({ line, code, column: called(column, column), text: `Wrong: ${code}.`, text_ar: `خطأ: ${code}.` });
const answer = (columns, over = {}) => ({
    data: {
        holds: 'facts', file_name: 'records.csv', file_sha256: 'the-digest', counts: { read: 0, new: 0, already_here: 0, refused: 0 }, may_be_taken_in: false,
        problems: [], rows: [], columns: columns.map(([letter, heading, is = null]) => ({ letter, heading, read_as: is })), ...over,
    },
});
/** A file with two columns nobody here knows, read as far as the request says what they are. */
function looked({ body }) {
    const columns = [['C', 'Called', body['columns[C]'] ?? null], ['D', 'Remarks', body['columns[D]'] ?? null]];
    const unknown = columns.filter(([, , is]) => is === null);

    return unknown.length > 0
        ? answer(columns, { problems: unknown.map(([, heading]) => wrong('no_such_heading', heading)) })
        : answer(columns, {
            counts: { read: 1, new: 1, already_here: 0, refused: 0 }, may_be_taken_in: true,
            rows: [{ line: 2, state: 'new', problems: [], shown: fact('licence', { label: 'Trade licence' }) }],
        });
}
const taken = { data: { holds: 'facts', counts: { read: 1, new: 1, already_here: 0, refused: 0 }, may_be_taken_in: true, document: { id: 12, title: 'File of company records', title_ar: 'ملف بيانات الشركة' } } };

const open = (answers, look, options = {}) => visit('/legal/entities/1/from-file', { ...recordOf(), [FILE]: needs, [`POST ${FILE}/look`]: looked, ...answers }, options, look);
const submit = (page) => page.fire(page.all('form')[0], 'submit');
async function lookAt(page) {
    await page.fire(page.all('input').find(({ props }) => props.type === 'file'), 'change', { target: { files: [new File(['a table'], 'records.csv')] } });
    await submit(page);
}
/** What went with the file, each time it was sent. */
const sentWithIt = (page) => written(page).map(([, { file, ...more }]) => { assert.equal(file.name, 'records.csv'); return more; });
const choicesOf = (page) => page.all('select')[0].options.map((option) => option.text());

test('a column nobody here knows is asked about, and what is said of it goes with the file each time', async () => {
    await open({ [`POST ${FILE}`]: taken }, async (page) => {
        await lookAt(page);
        inOrder(page.text(), said.notRead, said.columns.body, said.columns.title, 'Column C: ', 'Called', 'Column D: ', 'Remarks', said.wrong, 'Wrong: no_such_heading.');
        assert.ok(!page.text().includes(said.whole), 'nothing has to be put right in the file for that');
        assert.deepEqual(choicesOf(page).slice(1), [said.columns.leaveOut, 'Kind of record', 'True since', 'Document number', 'Name', 'Role', 'Number'], 'a name two kinds share stands there once');

        // One is said. The other is still asked about, and what was said stays.
        await page.fill('Column C', 'Name');
        await submit(page);
        assert.deepEqual(page.all('select').map(({ value }) => value), ['Name', '']);

        await page.fill('Column D', 'left_out');
        await submit(page);
        inOrder(page.text(), '1 record will be added', 'Trade licence');
        assert.deepEqual(offers(page, said.take), [said.take]);

        // What is taken in is what was looked at. Something said since is read first.
        await page.fill('Column C', 'Number');
        assert.deepEqual(offers(page, said.take), []);
        await page.fill('Column C', 'Name');
        await page.click(said.take);

        assert.deepEqual(sentWithIt(page), [
            {}, { 'columns[C]': 'Name' }, { 'columns[C]': 'Name', 'columns[D]': 'left_out' },
            { file_sha256: 'the-digest', 'columns[C]': 'Name', 'columns[D]': 'left_out' },
        ]);
        assert.match(page.text(), /1 record was added/);
        assert.ok(!page.text().includes(said.columns.title));
    });
});

test('a second column of one name, and one with no name, are told by their letters', async () => {
    const twice = answer([['D', 'Name']], { problems: [wrong('twice', 'Name')] });
    // Only once the rows are read does it show that something stands under no name.
    const unnamed = answer([['D', 'Name', 'left_out'], ['E', '']], {
        counts: { read: 1, new: 0, already_here: 0, refused: 1 }, rows: [{ line: 2, state: 'refused', shown: null, problems: [wrong('no_heading', 'E', 2)] }],
    });

    await open({ [`POST ${FILE}/look`]: ({ body }) => (body['columns[D]'] ? unnamed : twice) }, async (page) => {
        await lookAt(page);
        inOrder(page.text(), said.notRead, said.columns.body, 'Column D: ', 'Name', said.wrong, 'Wrong: twice.');

        await page.fill('Column D', 'left_out');
        await submit(page);
        inOrder(page.text(), '1 row needs another look', said.columns.body, 'Column D: ', 'Column E, without a name', said.wrong, 'Wrong: no_heading.');
        assert.deepEqual(page.all('select').map(({ value }) => value), ['left_out', '']);
    });
});

test('a file that could not be read again says why, and what was said of its columns stays', async () => {
    let asked = 0;
    const once = (request) => { asked += 1; return asked === 1 ? looked(request) : refusal(['too_large:file', 'This file is larger than 5 MB.']); };

    await open({ [`POST ${FILE}/look`]: once }, async (page) => {
        await lookAt(page);
        await page.fill('Column C', 'Name');
        await submit(page);
        inOrder(page.text(), said.columns.title, 'Column C: ', 'This file is larger than 5 MB.', said.columns.again);
        assert.deepEqual(page.all('select').map(({ value }) => value), ['Name', '']);

        // Another file is another question, and nothing of this one is said about it.
        await page.fire(page.all('input').find(({ props }) => props.type === 'file'), 'change', { target: { files: [new File(['another'], 'records.csv')] } });
        await page.fire(page.all('form').at(-1), 'submit');
        assert.ok(!page.text().includes(said.columns.title));
    });
});

test('a file whose columns are all known is asked nothing about them', async () => {
    const read = answer([], { counts: { read: 1, new: 0, already_here: 0, refused: 1 }, rows: [{ line: 2, state: 'refused', shown: null, problems: [wrong('not_a_date', 'True since', 2)] }] });

    const text = await open({ [`POST ${FILE}/look`]: read }, lookAt);
    inOrder(text, '1 row needs another look', said.whole, said.wrong, 'Wrong: not_a_date.');
    assert.ok(!text.includes(said.columns.title));
});

test('in Arabic a column is said by its Arabic name', async () => {
    await open({}, async (page) => {
        await lookAt(page);
        inOrder(page.text(), inArabic.notRead, inArabic.columns.body, inArabic.columns.title, 'العمود C: ', 'Called');
        assert.deepEqual(choicesOf(page).slice(1), [inArabic.columns.leaveOut, 'نوع السجل', 'بداية السريان', 'رقم المستند', 'الاسم', 'الصفة', 'الرقم']);

        await page.fill('العمود C', 'الاسم');
        await page.fill('العمود D', 'left_out');
        await submit(page);
        assert.deepEqual(sentWithIt(page).at(-1), { 'columns[C]': 'الاسم', 'columns[D]': 'left_out' });
        assert.deepEqual(page.driftingFigures(), []);
    }, { locale: 'ar' });
});

test('a file can be chosen where what it needs did not come', async () => {
    await open({ [FILE]: () => new Response('{}', { status: 500 }) }, (page) => {
        assert.equal(page.all('input').filter(({ props }) => props.type === 'file').length, 1);
        assert.match(page.text(), new RegExp(said.choose));
    });
});
