import test from 'node:test';
import assert from 'node:assert/strict';

globalThis.window = {};

const lib = await import('./compliance.js');
const forms = await import('./complianceForms.js');
const { permit, permits, WORDS } = await import('../testing/compliance.mjs');

const t = (key) => key;
const line = (key, value, over = {}) => ({ key, value, withheld: false, erased: false, ...over });
const plain = (text) => text.replace(/[\u2066-\u2069]/g, '');

test('a comma that groups thousands is dropped, and one that could be a decimal is sent as it was typed', () => {
    for (const [typed, read] of [['1,250.5', '1250.5'], ['1٬250٫5', '1250.5'], ['١٢٬٣٤٥٫٦٧٨', '12345.678'], ['1,250,000', '1250000'], ['-3,000', '-3000'], ['5', '5'], ['', '']]) {
        assert.equal(lib.figureTyped(typed), read);
    }
    // A hundred and a half to one person, a thousand and five without its comma: the server is asked, and refuses.
    for (const doubtful of ['100,5', '1,250,5', '12,34,567']) assert.equal(lib.figureTyped(doubtful), doubtful);
});

test('what a form sends is what each type of field holds, and an emptied field is sent as none', () => {
    const fields = [
        { key: 'note', type: 'text' }, { key: 'emptied', type: 'text' }, { key: 'seats', type: 'number' }, { key: 'cross_border', type: 'yes_no' }, { key: 'unsaid', type: 'yes_no' },
        { key: 'premium', type: 'amount' }, { key: 'no_premium', type: 'amount' }, { key: 'owner', type: 'person' }, { key: 'documents', type: 'documents' },
        { key: 'places', type: 'places' }, { key: 'found_at', type: 'moment' }, { key: 'on', type: 'date' },
    ];
    const values = {
        note: '  Kept  ', emptied: ' ', seats: '1,200', cross_border: 'no', unsaid: '',
        premium: { amount: '1,250.5', currency: 'KWD' }, no_premium: { amount: '', currency: 'KWD' }, owner: '3', documents: ['7', '9'],
        places: ['KW'], found_at: '2026-12-01T10:30', on: '2026-12-01',
    };

    assert.deepEqual(lib.formPayload(fields, values), {
        note: 'Kept', emptied: null, seats: 1200, cross_border: false, unsaid: null,
        premium: { amount: '1250.5', currency: 'KWD' }, no_premium: null, owner: 3, documents: [7, 9],
        places: ['KW'], found_at: '2026-12-01T10:30:00+03:00', on: '2026-12-01',
    });
});

test('a moment is typed and shown in the time of the business, also across a change of the clocks', () => {
    assert.equal(lib.momentFrom('2026-06-01T09:00', 'Asia/Kuwait'), '2026-06-01T09:00:00+03:00');
    assert.equal(lib.momentFrom('2026-07-01T09:00', 'Europe/Paris'), '2026-07-01T09:00:00+02:00');
    // An hour after the clocks went forward: the first guess at the offset is the one before it.
    assert.equal(lib.momentFrom('2026-03-29T03:30', 'Europe/Paris'), '2026-03-29T03:30:00+02:00');
    assert.equal(lib.momentToType('2026-06-01T06:00:00Z', 'Asia/Kuwait'), '2026-06-01T09:00');
    assert.equal(lib.momentFrom('yesterday'), null);
});

test('a withheld value is left out of a form, so that saving it cannot write the mask over it', () => {
    const fields = [{ key: 'name', type: 'text' }, { key: 'role', type: 'text' }, { key: 'scope', type: 'places' }];
    const values = lib.formValues(fields, [line('name', '•••', { withheld: true }), line('role', 'Processor'), line('scope', [{ code: 'KW', name: 'Kuwait' }])]);

    assert.deepEqual(values, { role: 'Processor', scope: ['KW'] });
    assert.deepEqual(lib.formPayload(fields, values), { role: 'Processor', scope: ['KW'] });
});

test('a list of nothing and a step without a name are no answer to a required field', () => {
    const fields = [{ key: 'documents', type: 'documents', required: true }, { key: 'steps', type: 'steps', required: true }, { key: 'title', type: 'text', required: true }, { key: 'note', type: 'note' }];

    assert.deepEqual(lib.leftEmpty(fields, { documents: [], steps: [lib.blankStep()], title: ' ', note: '' }), ['documents', 'steps', 'title']);
    assert.deepEqual(lib.leftEmpty(fields, { documents: ['7'], steps: [{ ...lib.blankStep(), title: 'Check' }], title: 'A', note: '' }), []);
});

test('a refusal is put beside the field it names, and the first sentence about a field is the one kept', () => {
    const details = [
        { code: 'required:document_ids', field: 'document_ids', en: 'A document is needed.', ar: 'المستند مطلوب.' },
        { code: 'invalid:fields.ends_on', field: 'fields.ends_on', en: 'It ends before it starts.', ar: 'ينتهي قبل أن يبدأ.' },
        { code: 'unknown:document_ids', field: 'document_ids', en: 'Another sentence.', ar: 'جملة أخرى.' },
        { code: 'entity_not_formed_yet', field: null, en: 'It does not exist yet.', ar: 'لم تتأسس بعد.' },
    ];

    assert.deepEqual(lib.besideFields({ payload: { details }, errors: null }, ['document_ids', 'ends_on'], 'en'), { document_ids: 'A document is needed.', ends_on: 'It ends before it starts.' });
    assert.deepEqual(lib.besideFields({ payload: { details }, errors: null }, ['ends_on'], 'ar'), { ends_on: 'ينتهي قبل أن يبدأ.' });
    assert.deepEqual(lib.besideFields(null, ['ends_on'], 'en'), {});
});

test('a date opens where it can be dealt with, on the entity it is about', () => {
    const item = (subject) => ({ subject, subject_id: 9, module: 'privacy' });

    assert.deepEqual(lib.placeOfDue(item('record'), 'technology', 3), { path: '/legal/technology/privacy/records/9', query: { entity: '3' } });
    assert.deepEqual(lib.placeOfDue(item('requirement'), 'controls', 3), { path: '/legal/controls/privacy/requirements/9', query: { entity: '3' } });
    assert.deepEqual(lib.placeOfDue(item('workflow_step'), 'controls', 3), { path: '/legal/controls/privacy', query: { entity: '3' } });
});

test('an entry about a person is called by what tells it apart, and a withheld name says it is withheld', () => {
    const kind = { ...permits(), names_people: true };
    const entry = permit({ names_people: true, label: 'Workforce document' });

    assert.equal(plain(lib.entryName(kind, entry, { t, locale: 'en' })), 'Trade licence', 'its reference is printed elsewhere');

    entry.fields[1].withheld = true;
    assert.equal(plain(lib.entryName(kind, entry, { t, locale: 'en' })), 'Trade licence, legal.compliance.nameWithheld');
    assert.equal(plain(lib.entryName(permits(), permit(), { t, locale: 'ar' })), 'الرخصة التجارية 2026');
});

test('a duty and its period keep their order in an Arabic line', () => {
    const about = { title: 'Return', title_ar: 'الإقرار', period_start: '2026-10-01', period_end: '2026-12-31', withheld: false };
    const words = lib.runIsFor((key, { what }) => `يخص ${what}`, about, 'ar');

    assert.match(plain(words), /^يخص الإقرار، .*2026$/);
    // An isolate holding nothing but isolates takes the direction of a Latin line, and turns them round.
    assert.doesNotMatch(words, /\u2068\u2068/);
    assert.equal(plain(lib.runIsFor((key, { what }) => `For ${what}`, { ...about, period_start: null, period_end: null }, 'en')), 'For Return');
});

test('nothing being asked has three reasons, and none of them is that all is well', () => {
    const undecided = { applicability: { state: 'unknown', evidence: [] } };
    const byRule = { applicability: { state: 'applicable', evidence: ['rule_version:12'] } };
    const byFact = { applicability: { state: 'applicable', evidence: ['fact:director'] } };

    assert.equal(lib.whyNothingAsked([undecided, byFact], { kind: 'registered' }), 'none');
    assert.equal(lib.whyNothingAsked([undecided, byRule], { kind: 'registered' }), 'notDrawnUp');
    assert.equal(lib.whyNothingAsked([byRule], { kind: 'planned' }), 'notFormed');
    assert.equal(lib.appliesWord('applicable', true), 'legal.compliance.applies.wouldApply');
    assert.equal(lib.appliesWord('unknown', true), 'legal.compliance.applies.unknown');
});

test('nobody types a duty of law in, and each kind of thing that asks wants its own proof', () => {
    const fields = forms.requirementFields(t, WORDS);
    const required = (asks) => fields.filter((field) => field.required && (!field.when || field.when({ source_class: asks }))).map((field) => field.key);

    assert.ok(!fields[0].options.some((one) => one.value === 'statute'));
    assert.deepEqual(required('contract'), ['source_class', 'title', 'counterparty', 'agreement_document_id']);
    assert.deepEqual(required('platform_rule'), ['source_class', 'title', 'platform', 'document_reference', 'document_retrieved_on']);
    assert.deepEqual(required('internal_policy'), ['source_class', 'title', 'approved_by_name', 'approved_on']);
    assert.deepEqual(required('guidance'), ['source_class', 'title', 'issuer']);
});

test('a duty of law keeps its words and the day the law set, whoever edits it', () => {
    const keys = (over) => forms.requirementEdits(t, { origin: 'entered', due_is_set_by_law: false, ...over }).map((field) => field.key);

    assert.deepEqual(keys(), ['title', 'title_ar', 'detail', 'owner_user_id', 'due_on', 'next_review_on']);
    assert.deepEqual(keys({ origin: 'derived', due_is_set_by_law: true }), ['detail', 'owner_user_id', 'next_review_on']);
});

test('an entry is sent in two halves, and what is about a person has no title to put a name in', () => {
    const kind = { ...permits(), names_people: true, holds_personal_data: true };
    const keys = forms.entryFields(kind, t).map((field) => field.key);

    assert.ok(!keys.includes('label'));
    assert.ok(forms.entryFields(kind, t).find((field) => field.key === 'retain_until').required);
    assert.deepEqual(forms.entryPayload({ label: 'A', permit_type: 'storage', owner_user_id: 3, ends_on: null }), {
        label: 'A', owner_user_id: 3, fields: { permit_type: 'storage', ends_on: null },
    });
});

test('a step nobody named is not sent, and an amount goes back to its two columns', () => {
    assert.deepEqual(forms.workflowPayload({ title: 'A', module_key: 'privacy', steps: [{ ...lib.blankStep(), title: ' Check ', due_offset_days: '5' }, lib.blankStep()] }), {
        title: 'A', module_key: 'privacy', steps: [{ title: 'Check', title_ar: null, due_offset_days: 5, evidence_wanted: null, needs_approval: false }],
    });
    assert.deepEqual(forms.costPayload({ category: 'other', amount: { amount: '100', currency: 'KWD' } }), { category: 'other', amount: '100', currency: 'KWD' });
    assert.deepEqual(forms.costPayload({ category: 'other', amount: null }), { category: 'other', amount: null, currency: null });
});
