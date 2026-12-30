import test from 'node:test';
import assert from 'node:assert/strict';
import { UNCHOSEN, keysNeeded, notChosen, openWith, plainNumber, sendable, stillNeeded } from './formFields.js';

test('a figure typed on an Arabic keyboard or pasted with commas is one plain decimal', () => {
    assert.equal(plainNumber('١٢٬٣٤٥٫٦٧٨'), '12345.678');
    assert.equal(plainNumber(' 12,345.678 '), '12345.678');
    assert.equal(plainNumber('۴۰'), '40');
    assert.equal(plainNumber(null), '');
    // A comma that parts no thousands may be a decimal point. Dropped, 100,5 would be sent as 1005.
    assert.equal(plainNumber('100,5'), '100,5');
    assert.equal(plainNumber('1,234,567'), '1234567');
    assert.deepEqual(sendable([{ key: 'sure', type: 'share' }], { sure: '12,5' }), { sure: '12,5' });
});

test('a comma that could mean either thing is left for the server to refuse', () => {
    for (const typed of ['1,5', '49,50', '1,0000', '12,34,567', '1,,000']) assert.equal(plainNumber(typed), typed);
    assert.equal(plainNumber('١٬٥'), '1,5');
    assert.equal(plainNumber('1,234,567.50'), '1234567.50');

    const share = [{ key: 'confidence', type: 'share' }];
    assert.deepEqual(sendable(share, { confidence: '80' }), { confidence: 0.8 });
    assert.deepEqual(sendable(share, { confidence: '8,5' }), { confidence: '8,5' });
});

const fields = [
    { key: 'title', type: 'both' },
    { key: 'penalty', type: 'money', currency: 'penalty_currency', startCurrency: 'KWD', when: (values) => values.basis !== '' },
    { key: 'basis', type: 'choice' },
    { key: 'confidence', type: 'share' },
    { key: 'insured', type: 'yes_no' },
    { key: 'documents', type: 'several' },
];

test('a box left empty is not sent, and neither is one that is not on show', () => {
    const values = openWith(fields);
    assert.deepEqual(sendable(fields, values), {});

    values.penalty = '100';
    assert.deepEqual(sendable(fields, values), {}, 'its field is not on show');

    Object.assign(values, { basis: 'assumed', title: ' Late ', title_ar: 'متأخر', confidence: '57', insured: 'no', documents: ['a'] });
    assert.deepEqual(sendable(fields, values), {
        title: 'Late', title_ar: 'متأخر', penalty: '100', penalty_currency: 'KWD', basis: 'assumed', confidence: 0.57, insured: false, documents: ['a'],
    });
});

test('a currency with no amount beside it says nothing', () => {
    assert.deepEqual(sendable(fields, { ...openWith(fields), basis: 'assumed', penalty_currency: 'AED' }), { basis: 'assumed' });
});

test('what a record holds is shown in its box, and a box emptied is taken away rather than left as it was', () => {
    const held = { title: 'Late', title_ar: 'متأخر', confidence: '0.5700', insured: false, documents: ['a'], penalty: '100', penalty_currency: 'KWD', basis: 'assumed' };
    const values = openWith(fields, held);

    assert.deepEqual([values.confidence, values.insured], ['57', 'no']);
    assert.deepEqual(sendable(fields, values, held), { ...held, confidence: 0.57 });

    Object.assign(values, { confidence: '', documents: [], penalty: '' });
    const body = sendable(fields, values, held);
    assert.deepEqual([body.confidence, body.documents, body.penalty, body.penalty_currency], [null, [], null, null]);
});

test('a stored figure is read in its box as it is read on a page, and goes back as it came where nobody touched it', () => {
    const asked = [{ key: 'low', type: 'number' }, { key: 'high', type: 'number' }, { key: 'rate', type: 'percent' }, { key: 'days', type: 'number' }, { key: 'code', type: 'code' }];
    const held = { low: '18.000000', high: '22.500000', rate: '4.0000', days: 100, code: '1.10' };
    const values = openWith(asked, held);
    assert.deepEqual(values, { low: '18', high: '22.5', rate: '4', days: 100, code: '1.10' });
    assert.deepEqual(sendable(asked, values, held), { low: '18.000000', high: '22.500000', rate: '4.0000', days: '100', code: '1.10' });
    assert.deepEqual(sendable(asked, { ...values, low: '19', rate: '' }, held), { low: '19', high: '22.500000', rate: null, days: '100', code: '1.10' });
    assert.deepEqual([openWith(asked, { low: '0.000' }).low, openWith(asked, { low: '-0.50' }).low, openWith(asked, { low: '1,5' }).low], ['0', '-0.5', '1,5']);
});

test('a record that was picked is sent as the server named it, and one let go is taken away', () => {
    const asked = [{ key: 'party_id', type: 'pick', search: async () => [{ value: 7, label: 'Example Trading' }] }];
    const values = openWith(asked);
    assert.deepEqual(sendable(asked, values), {});

    values.party_id = 7;
    assert.deepEqual(sendable(asked, values), { party_id: 7 });
    assert.deepEqual(sendable(asked, { party_id: '' }, { party_id: 7 }), { party_id: null });
});

test('words typed in a picker with nothing chosen are said, and not dropped as if none had been meant', () => {
    const paper = { key: 'paper', type: 'pick', label: 'Document' };
    const fields = [paper, { key: 'signed', type: 'rows', label: 'Signed copies', of: [{ ...paper, key: 'id' }] }];

    assert.deepEqual(notChosen(fields, { paper: UNCHOSEN, signed: [{ id: 4 }, { id: UNCHOSEN }] }), ['Document', 'Signed copies']);
    assert.deepEqual(notChosen(fields, { paper: '', signed: [{ id: 4 }] }), []);
    assert.deepEqual(sendable([paper], { paper: UNCHOSEN }), {});
    // It is said once: as something to choose, and not as something missing as well.
    assert.deepEqual(stillNeeded([{ ...paper, required: true }], { paper: UNCHOSEN }), []);
});

test('an answer that another box has since taken off the list is no answer, and one that was never on it is kept', () => {
    const places = { KW: ['1'], AE: ['2', '3'] };
    const asked = [{ key: 'country', type: 'choice' }, { key: 'place', type: 'choice', options: ({ country }) => (places[country] ?? []).map((value) => ({ value, label: value })) }];

    assert.deepEqual(sendable(asked, { country: 'AE', place: '1' }), { country: 'AE' });
    assert.deepEqual(sendable(asked, { country: 'AE', place: '1' }, { country: 'KW', place: '1' }), { country: 'AE', place: null });
    assert.deepEqual(sendable(asked, { country: 'AE', place: '3' }, { country: 'KW', place: '1' }), { country: 'AE', place: '3' });
    assert.deepEqual(sendable(asked, { country: 'KW', place: '9' }, { country: 'KW', place: '9' }), { country: 'KW', place: '9' }, 'a place that is no longer offered to anybody');
});

test('what must be filled in and is not is named by its label, and only while it is asked for', () => {
    const asked = [
        { key: 'title', type: 'both', label: 'Title', required: true },
        { key: 'kind', type: 'choice', label: 'Kind', required: true },
        { key: 'rows', type: 'rows', label: 'Ingredients', required: true, of: [{ key: 'name', type: 'text' }] },
        { key: 'standard', type: 'text', label: 'Standard', required: true, when: ({ kind }) => kind === 'certificate' },
        { key: 'note', type: 'text', label: 'Note' },
    ];
    const values = openWith(asked);
    assert.deepEqual(stillNeeded(asked, values), ['Title', 'Kind', 'Ingredients']);

    Object.assign(values, { title_ar: 'عنوان', kind: 'certificate', rows: [{ name: 'Water' }] });
    assert.deepEqual(stillNeeded(asked, values), ['Standard'], 'one language is a title');
});

test('a name kept in English is asked for in English, and one that is enough in either language is not asked for twice', () => {
    const lacks = (required, written) => {
        const asked = [{ key: 'title', type: 'both', label: 'Title', required }];

        return stillNeeded(asked, { ...openWith(asked), ...written }, 'In English');
    };

    assert.deepEqual(lacks('english', {}), ['Title']);
    assert.deepEqual(lacks('english', { title_ar: 'عنوان' }), ['Title (In English)'], 'it is refused only after it was sent');
    assert.deepEqual(lacks('english', { title: 'Name' }), []);
    assert.deepEqual(lacks('either', { title_ar: 'عنوان' }), []);
    assert.deepEqual(lacks('either', { title: 'Name' }), []);
    assert.deepEqual(lacks('either', {}), ['Title']);
});

test('words are sent as they were chosen, a percentage as it is written, and a row nobody filled in not at all', () => {
    const asked = [
        { key: 'activities', type: 'words' },
        { key: 'share', type: 'percent' },
        { key: 'bands', type: 'rows', of: [{ key: 'headcount', type: 'number' }, { key: 'salary', type: 'number' }] },
    ];
    const values = openWith(asked);
    assert.deepEqual(values.bands, [{ headcount: '', salary: '' }], 'a list of rows opens with one to fill in');
    assert.deepEqual(sendable(asked, values), {});

    Object.assign(values, { activities: ['trading'], share: '49٫5', bands: [{ headcount: '3', salary: '12,000' }, { headcount: '', salary: '' }] });
    assert.deepEqual(sendable(asked, values), { activities: ['trading'], share: '49.5', bands: [{ headcount: '3', salary: '12000' }] });
});

test('what a row is known by goes back as it was read, and is not a row by itself', () => {
    const fields = [{ key: 'themes', type: 'rows', label: 'Themes', of: [{ key: 'key', type: 'kept' }, { key: 'name', type: 'text', label: 'Name' }] }];
    const values = openWith(fields, { themes: [{ key: 'north', name: 'North' }, { key: 'south', name: 'South' }] });
    values.themes[1].name = '';
    assert.deepEqual(sendable(fields, values, {}), { themes: [{ key: 'north', name: 'North' }] });
});

test('what is still needed is named by its box as well, so that it can be said there', () => {
    const asked = [{ key: 'title', label: 'Title', type: 'both', required: true }, { key: 'kind', label: 'Kind', type: 'choice', options: [], required: true }, { key: 'note', label: 'Note', type: 'long' }];

    assert.deepEqual(keysNeeded(asked, openWith(asked)), ['title', 'kind']);
    assert.deepEqual(keysNeeded(asked, { ...openWith(asked), title: 'A lease' }), ['kind']);
});
