/*
 * The filing register and one filing, opened and read: what is next, what one still needs, what it
 * says, its documents and signatures, and what was handed in and heard back.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { inOrder, times, visit as open, written } from '../../testing/visit.mjs';
import { fromOutside, fromTheOfficer } from '../../testing/legal.mjs';

/** Every page is also read for a word nobody wrote: a key that has no sentence prints itself. */
const visit = (path, answers, options, look = () => {}) => open(path, answers, options, async (page) => {
    await look(page);
    assert.deepEqual(page.text().match(/\blegal\.\w+\.\w+/g) ?? [], []);
});

const openForm = (page) => page.all('div').find((piece) => piece.props.role === 'dialog');

/** The button of the form that is open. The page behind it may have one that says the same. */
async function press(page, label) {
    const button = openForm(page)?.all('button').find((piece) => piece.text().trim() === label);
    assert.ok(button, `no open form has a button that says "${label}"`);
    await page.fire(button, 'click');
}
const attach = (page, file) => page.fire(page.all('input').find((piece) => piece.props.type === 'file'), 'change', { target: { files: [file] } });

const DISCLAIMER = { en: 'Approving a filing here sends it to nobody.', ar: 'اعتماد الإقرار هنا لا يرسله إلى أي جهة.' };
const STATUSES = {
    draft: ['Draft', 'مسوّدة'], in_review: ['In review', 'قيد المراجعة'], approved: ['Approved, not submitted', 'معتمد ولم يُقدَّم'],
    submitted: ['Submitted, no answer yet', 'قُدِّم ولم يصل رد'], accepted: ['Accepted by the authority', 'قبلته الجهة'], rejected: ['Rejected by the authority', 'رفضته الجهة'],
};

const row = (id, status, over = {}) => ({
    id, version: 1, status, status_label: STATUSES[status][0], status_label_ar: STATUSES[status][1],
    legal_entity_id: 1, legal_entity: 'First Trading W.L.L.', legal_entity_ar: 'الأولى للتجارة ذ.م.م', company_id: 1, company: 'First Trading',
    jurisdiction_name: 'Exampleland', jurisdiction_name_ar: 'بلد المثال', authority_id: 4, authority: 'Example Returns Office', authority_ar: 'مكتب الإقرارات المثال',
    legal_obligation_id: 7, obligation: 'Example return', obligation_ar: 'إقرار مثال', due_on: '2099-01-30',
    form_definition_id: 3, form: 'Example form, version 1', form_ar: 'نموذج مثال، الإصدار 1', form_code: 'EX-1',
    period_from: '2098-10-01', period_to: '2098-12-31', period: 'October to December 2098', period_ar: 'أكتوبر إلى ديسمبر 2098',
    supersedes_id: null, amended_by_id: null, amendment_reason: null, opened_by: 'Example accountant', opened_at: '2026-12-11T06:00:00Z', ...over,
});

const register = (rows, meta = {}) => ({
    data: rows,
    meta: {
        total: rows.length, per_page: 50, current_page: 1, last_page: 1, books_not_shown: [], books_closed: 0, sending_is_open: false, disclaimer: DISCLAIMER,
        statuses: Object.entries(STATUSES).map(([key, [label, label_ar]]) => ({ key, label, label_ar })),
        next: rows.find(({ status }) => !['submitted', 'accepted', 'rejected'].includes(status)) ?? null, ...meta,
    },
});

const check = (key, ...reasons) => ({ key, met: reasons.length === 0, reasons: reasons.map(([code, message, message_ar = message]) => ({ code, message, message_ar })) });
const line = (key, label, value, over = {}) => ({
    key, label, label_ar: `${label} ع`, section: null, section_ar: null, type: 'money', state: 'filled', state_label: null, state_label_ar: null, source: 'figure',
    required: true, value, currency: 'KWD', why: null, why_ar: null, basis: null, basis_ar: null, differs_from: null, ...over,
});
const blank = (key, label, over = {}) => line(key, label, null, {
    type: 'text', currency: null, source: 'answer', state: 'unanswered', state_label: 'Not filled in', state_label_ar: 'لم يُعبّأ',
    why: 'Somebody has to fill this in.', why_ar: 'على أحدهم تعبئة هذه الخانة.', ...over,
});
const document = (id, over = {}) => ({
    id, format: 'pdf', language: 'en', class: 'draft', class_label: 'Draft, not filed with anybody', class_label_ar: 'مسوّدة لم تُقدَّم إلى أي جهة',
    taxonomy: null, taxonomy_ar: null, made_by: 'Example accountant', made_at: '2026-12-12T06:00:00Z', sha256: 'a', bytes: 56160,
    validation: { outcome: 'complete', outcome_label: 'Every field is filled', outcome_label_ar: 'كل الخانات معبّأة', checked_by: 'Premier 1', findings: [] },
    download_url: `/x/${id}`, withheld: false, is_current: true, is_approved: false, ...over,
});
const request = (id, operation, status, over = {}) => ({
    id, operation, label: operation, status, document_id: 9, requested_by: 'Example accountant', requested_at: '2026-12-13T06:00:00Z',
    decided_by: 'Example owner', decided_at: '2026-12-14T06:00:00Z', qualification: 'Finance manager', note: null, stands: status === 'approved', ...over,
});
const submission = (over = {}) => ({
    id: 5, document_id: 9, channel: 'manual', submitted_at: '2026-12-15T06:00:00Z', submitted_on: '2026-12-15', submitted_by: 'Example accountant', reference: 'EX-77', receipt: null, note: null,
    outcome: null, outcome_on: null, outcome_reason: null, outcome_source: null, outcome_paper: null, outcome_recorded_by: null, outcome_recorded_at: null, ...over,
});

const NOTHING = { change: false, make_document: false, request_review: false, request_approval: false, record_submission: false, record_outcome: false, amend: false };
const whole = (id, status, { readiness = {}, may = {}, ...over } = {}) => ({
    ...row(id, status),
    readiness: { state: 'held', may_ask: [], checks: ['fields', 'document', 'validation', 'closes'].map((key) => check(key)), holding: [], closes: [], figures_moved: false, disclaimer: DISCLAIMER, ...readiness },
    lines: [line('B1', 'Tax on sales', '120.000')], lines_are: 'as_they_are_now', withheld: null, currency: 'KWD',
    documents: [], requests: [], waiting: null, submissions: [],
    versions: [{ id, version: 1, status, status_label: STATUSES[status][0], status_label_ar: STATUSES[status][1], supersedes_id: null, reason: null, opened_at: '2026-12-11T06:00:00Z' }],
    may: { ...NOTHING, formats: ['csv', 'xlsx', 'pdf', 'xml', 'json', 'xbrl', 'ixbrl'], taxonomy_formats: ['xbrl', 'ixbrl'], ...may },
    ...over,
});
const at = (id, one, more = {}) => ({ [`/legal/filings/${id}`]: { data: one }, ...more });

/* ── The register ─────────────────────────────────────────────────────────────────────── */

test('the next filing to hand in leads, and every other says where it stands', async () => {
    const answers = { '/legal/filings': register([row(1, 'draft'), row(2, 'approved', { version: 2, due_on: '2026-01-30' }), row(3, 'accepted', { due_on: '2026-04-30' })]) };

    const text = await visit('/legal/filings', answers, {}, (page) => assert.deepEqual(page.driftingFigures(), []));
    inOrder(text, 'Next to hand in', 'Jan 30, 2099', 'Example return', 'Example Returns Office', 'Draft', 'Every filing',
        'October to December 2098', 'Version 2', 'An amendment has no date of its own', 'Approved, not submitted', 'Apr 30, 2026', 'Accepted by the authority', DISCLAIMER.en);
    assert.ok(!text.includes('days ago'), 'neither an amendment nor a filing that was handed in is late');

    inOrder(await visit('/legal/filings', answers, { locale: 'ar' }, (page) => assert.deepEqual(page.driftingFigures(), [])),
        'أقرب إقرار للتقديم', 'إقرار مثال', 'مكتب الإقرارات المثال', 'كل الإقرارات', 'أكتوبر إلى ديسمبر 2098', 'قبلته الجهة', DISCLAIMER.ar);
});

test('the register narrows to one stage, and what is next stays where it is', async () => {
    await visit('/legal/filings', { '/legal/filings': ({ query }) => register(query.get('status') === 'accepted' ? [row(3, 'accepted')] : [row(1, 'draft'), row(3, 'accepted')], { next: row(1, 'draft') }) }, {}, async (page) => {
        await page.fill('Where it stands', 'accepted');
        assert.equal(page.where().query.status, 'accepted');
        inOrder(page.text(), 'Next to hand in', 'Jan 30, 2099', 'Every filing', 'Accepted by the authority');
        assert.equal(times(page.text(), 'October to December 2098'), 2, 'the lead and one row');
    });
});

test('a stage at which no filing stands keeps the register and the choice of the stage', async () => {
    await visit('/legal/filings', { '/legal/filings': ({ query }) => register(query.get('status') === 'rejected' ? [] : [row(1, 'draft')], { next: row(1, 'draft') }) }, {}, async (page) => {
        await page.fill('Where it stands', 'rejected');
        inOrder(page.text(), 'Every filing', 'No filing stands there now.');
        assert.doesNotMatch(page.text(), /No filing has been opened for this entity yet/);
        await page.fill('Where it stands', '');
        inOrder(page.text(), 'Every filing', 'October to December 2098');
    });
});

test('books the reader has not chosen are named, and nothing is said to be missing', async () => {
    const text = await visit('/legal/filings', { '/legal/filings': register([], { books_not_shown: ['Second Trading'] }) }, { permissions: ['legal.view'] });
    assert.match(text, /No filing has been opened for this entity yet/);
    assert.match(text, /Filings from the books of Second Trading are not listed/);
    assert.ok(!text.includes('Open a filing'), 'a reader opens none');
});

test('an empty register is not read as no filing where some books are closed to the reader', async () => {
    const closed = 'Filings from books that are not open to you are not listed.';
    const answers = (rows, books_closed) => ({
        '/legal/filings': register(rows, { books_closed }),
        '/legal/entities/1/filing-options': { data: { planned: false, books: [], books_not_shown: [], books_closed, obligations: [] } },
    });
    const begin = async (page) => {
        await page.click('Open a filing');
        assert.match(openForm(page).text(), /books are not open to you/);
        assert.ok(!openForm(page).text().includes('No company’s books are confirmed'));
    };

    const none = await visit('/legal/filings', answers([], 1), {}, begin);
    assert.equal(times(none, closed), 1, none);
    assert.ok(!none.includes('No filing has been opened'), 'one may be there that they are not shown');
    inOrder(await visit('/legal/filings', answers([row(3, 'accepted')], 1)), 'Example return', closed);
    assert.ok(!(await visit('/legal/filings', answers([row(3, 'accepted')], 0))).includes(closed));
});

test('a filing is opened from what is owed, and each choice narrows the next', async () => {
    const forms = [{ id: 3, code: 'EX-1', version: '1', title: 'Example form', title_ar: 'نموذج مثال', effective_from: '2026-01-01', effective_to: null }];
    const duty = (id, title, over = {}) => ({
        id, title, title_ar: title, jurisdiction: 'Exampleland', jurisdiction_ar: 'بلد المثال', applicability: 'yes', period_from: '2098-10-01', period_to: '2098-12-31',
        period: 'October to December 2098', period_ar: 'أكتوبر إلى ديسمبر 2098', due_on: '2099-01-30', form_code: null, filings: [],
        authorities: [{ id: 4, name: 'Example Returns Office', name_ar: 'مكتب', forms }, { id: 5, name: 'Example Registry', name_ar: 'سجل', forms: [] }], ...over,
    });
    const answers = {
        '/legal/filings': register([]),
        '/legal/entities/1/filing-options': { data: { planned: false, books: [{ id: 1, name: 'First Trading' }], books_not_shown: [], books_closed: 0, obligations: [duty(7, 'Example return'), duty(8, 'Already open', { filings: [{ id: 2, company_id: 1 }] })] } },
        'POST /legal/filings': { data: { id: 11 } },
        ...at(11, whole(11, 'draft')),
    };

    await visit('/legal/filings', answers, {}, async (page) => {
        await page.click('Open a filing');
        const form = openForm(page).text();
        assert.match(form, /Example return, October to December 2098 \(due Jan 30, 2099\)/);
        assert.ok(!form.includes('Already open') && !form.includes('From whose books'), 'one that is open is not offered, and one set of books is not a choice');
        await page.fill('Authority', '5');
        assert.match(openForm(page).text(), /Nobody has described this authority’s form here/);
        await page.fill('Authority', '4');
        await press(page, 'Open the filing');

        assert.deepEqual(written(page), [['POST /legal/filings', { legal_obligation_id: 7, authority_id: 4, company_id: 1, form_definition_id: 3 }]]);
        assert.equal(page.where().path, '/legal/filings/11');
    });
});

/* ── One that is being prepared ───────────────────────────────────────────────────────── */

const draft = (over = {}) => whole(1, 'draft', {
    readiness: {
        checks: [
            check('fields', ['unanswered:C1', 'Name of the person declaring: Somebody has to fill this in.']),
            check('document', ['no_document', 'No document has been made from it yet.']),
            check('validation', ['nothing_to_check', 'There is no document to check yet.']),
            check('closes', ['close_not_approved', 'The close of October 2098 is not approved. And much more.'], ['never_closed', 'No close has been opened for December 2098.']),
        ],
        holding: ['fields', 'document', 'validation', 'closes'],
        closes: [
            { id: 21, name: 'October 2098', name_ar: 'أكتوبر 2098', status: 'in_review', status_label: 'In review', status_label_ar: 'قيد المراجعة', stands: false, holds: true },
            { id: 22, name: 'November 2098', name_ar: 'نوفمبر 2098', status: 'approved', status_label: 'Approved', status_label_ar: 'معتمدة', stands: true, holds: false },
        ],
    },
    lines: [
        line('B1', 'Tax on sales', '73115.884', { section: 'Tax for the period', section_ar: 'ضريبة الفترة', basis: 'Each kind of sale at its approved rate.', basis_ar: 'كل نوع بنسبته المعتمدة.' }),
        line('B2', 'Tax to recover', null, { section: 'Tax for the period', section_ar: 'ضريبة الفترة', state: 'unavailable', state_label: 'Not available', state_label_ar: 'غير متوفر', why: 'No approved rule says how much.', why_ar: 'لا قاعدة معتمدة تبيّن المقدار.' }),
        blank('C1', 'Name of the person declaring', { section: 'Declaration', section_ar: 'الإقرار' }),
        line('C2', 'Their position', 'Head of accounts', { type: 'text', currency: null, source: 'answer', section: 'Declaration', section_ar: 'الإقرار' }),
    ],
    may: { change: true, make_document: true }, ...over,
});

test('a filing says what it still needs, with a way to each thing, and then what it says', async () => {
    const text = await visit('/legal/filings/1', at(1, draft()), {}, (page) => {
        assert.deepEqual(page.driftingFigures(), []);
        assert.deepEqual(page.all('a').map((link) => link.props.href).filter((href) => href?.startsWith('/legal/closing/')), ['/legal/closing/21'], 'a close that stands holds nothing');
    });

    inOrder(text, 'Example return', 'Government filings', 'First Trading W.L.L.', 'October to December 2098', 'Not ready for review', '4 things are still missing.', 'Jan 30, 2099',
        'What it needs', 'Every field is settled', '1 field is still open. It is marked on the form.', 'No document has been made from it yet.',
        'The books behind it are closed', 'No close has been opened for December 2098.', 'October 2098', 'In review',
        'Tax for the period', 'B1', 'Tax on sales', 'Each kind of sale at its approved rate.', '73,115.884 KWD', 'Not available', 'No approved rule says how much.',
        'Declaration', 'C1', 'Not filled in', 'Head of accounts', DISCLAIMER.en);
    assert.ok(!text.includes('There is no document to check yet') && !text.includes('And much more'), 'one missing document is said once, and a close speaks for itself');

    inOrder(await visit('/legal/filings/1', at(1, draft()), { locale: 'ar' }, (page) => assert.deepEqual(page.driftingFigures(), [])),
        'إقرار مثال', 'أكتوبر إلى ديسمبر 2098', 'غير جاهز للمراجعة', 'تنقصه', 'بقيت خانة واحدة', 'أكتوبر 2098', 'قيد المراجعة', 'ضريبة الفترة', 'لا قاعدة معتمدة تبيّن المقدار.', DISCLAIMER.ar);
});

test('a filing the legal officer opened says so, and names nobody for opening it', async () => {
    const mark = fromTheOfficer({ because: { code: 'filings', en: 'Filings to prepare', ar: 'إقرارات يلزم تجهيزها' } });
    const text = await visit('/legal/filings/1', at(1, draft({ opened_by: null, from_the_officer: mark })), {}, (page) => {
        assert.equal(page.all('a').filter((link) => link.props.href === mark.run.to).length, 1);
    });

    inOrder(text, 'Opened', 'Dec 11, 2026', 'Made by the legal officer on Dec 20, 2026, while it went through: Filings to prepare.', 'Open the run');
    assert.ok(!text.includes('Dec 11, 2026, by'));
    assert.match(await visit('/legal/filings/1', at(1, draft())), /Dec 11, 2026, by Example accountant/);
});

test('the answers only a person can give are filled in together', async () => {
    await visit('/legal/filings/1', at(1, draft(), { 'PUT /legal/filings/1/answers': { data: {} } }), {}, async (page) => {
        await page.click('Fill in the answers');
        const form = openForm(page).text();
        assert.ok(!form.includes('Tax on sales'), 'a figure is not typed in');
        await page.fill('Name of the person declaring', 'Example Signatory');
        await press(page, 'Save');
        assert.deepEqual(written(page), [['PUT /legal/filings/1/answers', { answers: { C1: 'Example Signatory', C2: 'Head of accounts' } }]]);
    });
});

test('a document is made in a format, and one written in a taxonomy names an approved version', async () => {
    const versions = { data: [
        { id: 2, title: 'Example taxonomy', title_ar: 'تصنيف مثال', version: '2098', status: 'approved', effective_from: '2098-01-01', effective_to: null },
        { id: 3, title: 'Example taxonomy', title_ar: 'تصنيف مثال', version: '2099', status: 'draft', effective_from: '2098-01-01', effective_to: null },
        { id: 4, title: 'Example taxonomy', title_ar: 'تصنيف مثال', version: '2097', status: 'approved', effective_from: '2097-01-01', effective_to: '2097-12-31' },
    ] };
    const answers = at(1, draft(), { 'POST /legal/filings/1/documents': { data: {} }, '/legal/taxonomies': versions });

    await visit('/legal/filings/1?view=documents', answers, {}, async (page) => {
        assert.match(page.text(), /No document has been made from this filing yet/);
        await page.click('Make a document');
        await press(page, 'Make a document');
        await page.click('Make a document');
        await page.fill('Format', 'xbrl');
        const form = openForm(page).text();
        assert.match(form, /Example taxonomy, version 2098/);
        assert.ok(!form.includes('2099') && !form.includes('2097'), 'neither a draft nor a version of another year');
        await press(page, 'Make a document');
        assert.deepEqual(written(page), [
            ['POST /legal/filings/1/documents', { format: 'pdf' }],
            ['POST /legal/filings/1/documents', { format: 'xbrl', taxonomy_id: 2 }],
        ]);
    });
});

test('every document says what it is, what its checks found and which one the filing stands on', async () => {
    const one = whole(1, 'draft', { documents: [
        document(9, { is_approved: true }),
        document(8, { format: 'ixbrl', language: 'ar', is_current: false, taxonomy: 'Example taxonomy, version 2098', taxonomy_ar: 'تصنيف مثال', validation: { outcome: 'invalid', outcome_label: 'Failed a check', outcome_label_ar: 'لم يجتز فحصاً', checked_by: 'Premier 1', findings: [{ rule: 'sum', message: 'The parts do not add up to the total.', message_ar: 'لا يساوي مجموع الأجزاء الإجمالي.' }] } }),
        document(7, { format: 'csv', is_current: false, withheld: true, download_url: null }),
        document(6, { format: 'xlsx', is_current: false, download_url: null }),
    ] });

    await visit('/legal/filings/1?view=documents', at(1, one), {}, (page) => {
        inOrder(page.text(), 'PDF, in English', 'Draft, not filed with anybody', 'Made by', '55 KB', 'Every field is filled', 'Approved',
            'iXBRL, in Arabic', 'Written in', 'Failed a check', 'The parts do not add up to the total.', 'An earlier one',
            'CSV', 'It holds figures your role does not open', 'XLSX', 'The file is no longer kept');
        assert.equal(page.all('button').filter((piece) => piece.text().trim() === 'Download').length, 2, 'only what can be downloaded offers to be');
    });
});

test('a document is offered to somebody from outside only where their engagement gives them copies', async () => {
    const one = whole(1, 'draft', { documents: [document(9)] });

    for (const [may, offers] of [[[], 0], [['reports.export'], 1]]) {
        await visit('/legal/filings/1?view=documents&entity=1', at(1, one, { '/auth/me': fromOutside(['filings'], ...may) }), {}, (page) => {
            assert.match(page.text(), /PDF, in English/);
            assert.equal(page.all('button').filter((piece) => piece.text().trim() === 'Download').length, offers);
        });
    }
});

/* ── Signing ──────────────────────────────────────────────────────────────────────────── */

test('whoever may decide signs the document they were shown, or sends it back with a reason', async () => {
    const waiting = { id: 40, operation: 'legal.filing.review', label: '', digest: 'd'.repeat(64), requested_by: 'Example accountant', requested_at: '2026-12-13T06:00:00Z', may_decide: true };
    const one = whole(1, 'in_review', { waiting, documents: [document(9)], requests: [request(40, 'legal.filing.review', 'pending', { decided_by: null, decided_at: null, qualification: null })] });
    const answers = at(1, one, { 'POST /legal/filings/1/review/decision': { data: {} } });

    await visit('/legal/filings/1', answers, {}, async (page) => {
        inOrder(page.text(), 'Waiting for the review', 'asked for the review on Dec 13, 2026');
        await page.click('Record the review');
        await page.fill('You sign as', 'Finance manager');
        await press(page, 'Record the review');
        await page.click('Send it back');
        await page.fill('What has to change', 'The name is wrong.');
        await press(page, 'Send it back');
        assert.deepEqual(written(page), [
            ['POST /legal/filings/1/review/decision', { decision: 'approve', seen_digest: 'd'.repeat(64), qualification: 'Finance manager' }],
            ['POST /legal/filings/1/review/decision', { decision: 'refuse', seen_digest: 'd'.repeat(64), note: 'The name is wrong.' }],
        ]);
    });

    const watching = await visit('/legal/filings/1', at(1, { ...one, waiting: { ...waiting, may_decide: false } }), { permissions: ['legal.view'] });
    assert.ok(!watching.includes('Record the review') && !watching.includes('Send it back'));
});

test('a review can be asked for while the books are still open, and the final approval says what it waits for', async () => {
    const closes = { checks: [check('fields'), check('document'), check('validation'), check('closes', ['never_closed', 'No close has been opened for December 2098.'])], holding: ['closes'] };
    const answers = at(1, whole(1, 'draft', { documents: [document(9)], readiness: { ...closes, may_ask: ['legal.filing.review'] }, may: { change: true, request_review: true } }), { 'POST /legal/filings/1/review': { data: {} } });

    await visit('/legal/filings/1', answers, {}, async (page) => {
        inOrder(page.text(), 'Ready for review', 'The final approval also waits for the books behind it to be closed.');
        await page.click('Ask for a review');
        await press(page, 'Ask for a review');
        assert.deepEqual(written(page), [['POST /legal/filings/1/review', {}]]);
    });

    const reviewed = whole(1, 'in_review', { readiness: closes, documents: [document(9)], requests: [request(41, 'legal.filing.review', 'approved')] });
    inOrder(await visit('/legal/filings/1?view=signing', at(1, reviewed)), 'Reviewed, not ready to approve', 'reviewed it on Dec 14, 2026', 'What has been signed', 'Review', 'Finance manager', 'Covers the document the filing has now', 'Signed');
});

test('an approval that something changed under is said to be gone', async () => {
    const one = whole(1, 'approved', { readiness: { checks: [check('fields'), check('document', ['figures_moved', 'The figures changed. Make it again.']), check('validation'), check('closes')], holding: ['document'], figures_moved: true }, requests: [request(41, 'legal.filing.approve', 'approved', { stands: false })], may: { change: true, make_document: true, record_submission: true } });
    inOrder(await visit('/legal/filings/1', at(1, one)), 'The approval no longer stands', 'Something changed after', 'Make a document', 'The figures changed. Make it again.');

    const handing = await visit('/legal/filings/1?view=authority', at(1, one, { '/legal/filings/1/submission': MISSING }));
    inOrder(handing, 'What was approved has changed since, and nobody has recorded handing it in.', 'Sending it from here');
    assert.ok(!handing.includes('It is approved'), 'it was, and is not now');
});

/* ── With the authority ───────────────────────────────────────────────────────────────── */

const MISSING = { data: { may_be_sent: false, missing: [{ code: 'sending_is_off', message: 'Sending filings from this platform is switched off.', message_ar: 'إرسال الإقرارات من هذه المنصة متوقف.' }] } };
const approved = (over = {}) => whole(1, 'approved', {
    readiness: { state: 'ready_to_submit' }, documents: [document(9, { is_approved: true })], requests: [request(41, 'legal.filing.approve', 'approved')], may: { change: true, record_submission: true }, ...over,
});

test('an approved filing is recorded as handed in, with the receipt added on the way', async () => {
    const receipt = new File(['%PDF-1.4'], 'receipt 77.pdf', { type: 'application/pdf' });
    const answers = at(1, approved(), {
        '/legal/filings/1/submission': MISSING,
        '/legal/entities/1/documents': { data: [], meta: {} },
        'POST /legal/entities/1/documents': { data: { id: 90 } },
        'POST /legal/filings/1/submissions': { data: {} },
    });

    await visit('/legal/filings/1?view=authority', answers, {}, async (page) => {
        inOrder(page.text(), 'Approved, not submitted', 'Nobody has recorded handing it in.', 'It is approved and nobody has recorded handing it in.',
            'Sending it from here', 'This filing cannot be sent from this platform:', 'Sending filings from this platform is switched off.');
        assert.ok(!page.text().includes('Ask for approval to send it') && !page.text().includes('Versions'), 'one version is nothing to list');
        assert.equal(times(page.text(), 'Record that it was handed in'), 1, 'the next act is offered once');

        await page.click('Record that it was handed in');
        await page.fill('Handed in on', '2026-12-15');
        await page.fill('Reference', 'EX-77');
        await attach(page, receipt);
        await page.fill('What to call it (In Arabic)', 'إيصال 77');
        await press(page, 'Record that it was handed in');

        const [[, paper], recorded] = written(page);
        assert.deepEqual([paper.classification, paper.title, paper.title_ar, paper.file.name], ['government_correspondence', 'receipt 77', 'إيصال 77', 'receipt 77.pdf']);
        assert.deepEqual(recorded, ['POST /legal/filings/1/submissions', { submitted_at: '2026-12-15', submission_reference: 'EX-77', receipt_document_id: 90 }]);
    });
});

test('whoever has neither a number nor a receipt says so before it is recorded', async () => {
    const answers = at(1, approved(), {
        '/legal/filings/1/submission': MISSING,
        '/legal/entities/1/documents': { data: [], meta: {} },
        'POST /legal/filings/1/submissions': { data: {} },
    });

    await visit('/legal/filings/1?view=authority', answers, {}, async (page) => {
        const neither = 'I have neither a number from the authority nor its receipt';
        const unsaid = 'Something is still missing here.';

        await page.click('Record that it was handed in');
        await page.fill('Handed in on', '2026-12-15');
        await press(page, 'Record that it was handed in');
        assert.ok(openForm(page).text().includes(neither) && openForm(page).text().includes(unsaid) && written(page).length === 0, 'a day alone shows nothing');

        await page.fill('Reference', 'EX-77');
        assert.ok(!openForm(page).text().includes(neither) && !openForm(page).text().includes(unsaid), 'the number is enough');

        await page.fill('Reference', '');
        await page.fill(neither, true);
        await press(page, 'Record that it was handed in');
        assert.deepEqual(written(page).at(-1), ['POST /legal/filings/1/submissions', { submitted_at: '2026-12-15', nothing_to_show: true }]);
    });
});

test('what was recorded on somebody’s word says so, and a receipt that came later stands beside it', async () => {
    const handed = (over) => whole(1, 'submitted', { readiness: { state: 'handed_in' }, lines_are: 'as_filed', documents: [document(9, { is_approved: true })], submissions: [submission({ reference: null, nothing_to_show: true, ...over })] });
    const said = 'Whoever recorded it said they had neither a number nor a receipt';

    await visit('/legal/filings/1?view=authority', at(1, handed({}), { '/legal/filings/1/submission': MISSING }), {}, async (page) => {
        assert.ok(page.text().includes(said));
        assert.ok(!page.text().includes('No receipt is recorded') && !page.text().includes('No reference is recorded'), 'said once');
    });
    await visit('/legal/filings/1?view=authority', at(1, handed({ receipt: { id: 80, title: 'Receipt', title_ar: 'إيصال' } }), { '/legal/filings/1/submission': MISSING }), {}, async (page) => {
        inOrder(page.text(), said, 'Receipt:');
    });
});

test('a paper that was added is not added twice when what it was for is refused', async () => {
    let tries = 0;
    const answers = at(1, approved(), {
        '/legal/filings/1/submission': MISSING,
        '/legal/entities/1/documents': { data: [], meta: {} },
        'POST /legal/entities/1/documents': { data: { id: 90 } },
        'POST /legal/filings/1/submissions': () => {
            tries += 1;

            return tries > 1 ? { data: {} } : new Response(JSON.stringify({ message: 'No.', details: [{ code: 'submitted_in_the_future', en: 'It cannot have been handed in at a time that has not come yet.', ar: 'لا يمكن.' }], problems: ['submitted_in_the_future'] }), { status: 422, headers: { 'Content-Type': 'application/json' } });
        },
    });

    await visit('/legal/filings/1?view=authority', answers, {}, async (page) => {
        await page.click('Record that it was handed in');
        await attach(page, new File(['x'], 'r.pdf'));
        await press(page, 'Record that it was handed in');
        assert.match(openForm(page).text(), /at a time that has not come yet/);
        await press(page, 'Record that it was handed in');
        assert.equal(written(page).filter(([what]) => what === 'POST /legal/entities/1/documents').length, 1);
        assert.equal(tries, 2);
    });
});

test('a rejection needs the authority’s reason, and its paper unless somebody was only told', async () => {
    const one = whole(1, 'submitted', { readiness: { state: 'handed_in' }, lines_are: 'as_filed', documents: [document(9, { is_approved: true })], submissions: [submission()], may: { record_outcome: true, amend: true } });
    const answers = at(1, one, {
        '/legal/filings/1/submission': MISSING,
        '/legal/entities/1/documents': { data: [{ id: 80, title: 'Answer to EX-77', title_ar: 'الرد على EX-77' }], meta: {} },
        'PUT /legal/filings/submissions/5/outcome': { data: {} },
    });

    await visit('/legal/filings/1?view=authority', answers, {}, async (page) => {
        inOrder(page.text(), 'Submitted, no answer yet', 'handed it in on Dec 15, 2026', 'Handed in on Dec 15, 2026', 'outside this platform', 'EX-77', 'No receipt is recorded', 'The authority has not answered yet');
        assert.ok(!page.text().includes('Sending it from here'), 'it has gone already');

        await page.click('Record the answer');
        await page.fill('The answer', 'rejected');
        await page.fill('Dated', '2026-12-20');
        await page.fill('The reason the authority gave', 'The name is wrong.');
        await press(page, 'Record the answer');
        assert.ok(openForm(page).text().includes('Choose a file first.') && written(page).length === 0, 'read from a paper that is not named');
        await page.fill('How it is known', 'manual_entry');
        assert.ok(!openForm(page).text().includes('The authority’s document'));
        assert.ok(!openForm(page).text().includes('Choose a file first.'));
        await page.fill('How it is known', 'authority_evidence');
        await page.fill('The authority’s document', '80');
        await press(page, 'Record the answer');
        assert.deepEqual(written(page), [['PUT /legal/filings/submissions/5/outcome', { outcome: 'rejected', outcome_on: '2026-12-20', outcome_reason: 'The name is wrong.', source: 'authority_evidence', document_id: 80 }]]);
    });
});

test('an answer somebody was only told of is recorded without a paper, and says how it is known', async () => {
    const one = whole(1, 'submitted', { readiness: { state: 'handed_in' }, lines_are: 'as_filed', documents: [document(9, { is_approved: true })], submissions: [submission()], may: { record_outcome: true, amend: true } });
    const answers = at(1, one, {
        '/legal/filings/1/submission': MISSING,
        '/legal/entities/1/documents': { data: [], meta: {} },
        'PUT /legal/filings/submissions/5/outcome': { data: {} },
    });

    await visit('/legal/filings/1?view=authority', answers, {}, async (page) => {
        await page.click('Record the answer');
        await page.fill('The answer', 'rejected');
        await page.fill('Dated', '2026-12-20');
        await page.fill('The reason the authority gave', 'The name is wrong.');
        await page.fill('How it is known', 'manual_entry');
        await press(page, 'Record the answer');
        assert.deepEqual(written(page), [['PUT /legal/filings/submissions/5/outcome', { outcome: 'rejected', outcome_on: '2026-12-20', outcome_reason: 'The name is wrong.', source: 'manual_entry' }]]);
    });
});

test('what was answered says how it is known, and an amendment names the one it replaces', async () => {
    const versions = [
        { id: 1, version: 1, status: 'rejected', status_label: STATUSES.rejected[0], status_label_ar: STATUSES.rejected[1], supersedes_id: null, reason: null, opened_at: '2026-12-11T06:00:00Z' },
        { id: 2, version: 2, status: 'draft', status_label: 'Draft', status_label_ar: 'مسوّدة', supersedes_id: 1, reason: 'The office asked for another name.', opened_at: '2026-12-21T06:00:00Z' },
    ];
    const first = whole(1, 'rejected', {
        readiness: { state: 'handed_in', figures_moved: true }, lines_are: 'as_filed', versions, amended_by_id: 2,
        lines: [line('B1', 'Tax on sales', '120.000', { differs_from: { state: 'filled', value: '130.000', currency: 'KWD' } })],
        documents: [document(9, { is_approved: true })],
        submissions: [submission({ receipt: { id: 81, title: 'Receipt', title_ar: 'إيصال' }, outcome: 'rejected', outcome_on: '2026-12-20', outcome_reason: 'The name is wrong.', outcome_source: 'authority_evidence', outcome_paper: { id: 80, title: 'Answer to EX-77', title_ar: 'الرد' }, outcome_recorded_by: 'Example accountant', outcome_recorded_at: '2026-12-21T06:00:00Z' })],
    });
    const second = whole(2, 'draft', { version: 2, versions, supersedes_id: 1, amendment_reason: 'The office asked for another name.', may: { change: true } });
    const answers = { ...at(1, first), ...at(2, second), '/legal/filings/1/submission': MISSING, '/legal/filings/2/submission': MISSING };

    const text = await visit('/legal/filings/1', answers, {}, (page) => assert.ok(page.all('a').some((link) => link.props.href === '/legal/filings/2')));
    inOrder(text, 'Rejected by the authority', 'The name is wrong.', 'The books have changed since it was handed in.', 'A later version replaces this one.', 'As it was handed in.', '120.000 KWD', 'The books now say 130.000 KWD');

    inOrder(await visit('/legal/filings/1?view=authority', answers), 'Rejected, with an answer dated Dec 20, 2026', 'Read from the authority’s own document', 'Answer to EX-77',
        'Version 2', 'An amendment, opened on Dec 21, 2026', 'The office asked for another name.', 'Version 1', 'The original', 'The one you are reading');

    const amendment = await visit('/legal/filings/2', answers);
    inOrder(amendment, 'It replaces an earlier version, because:', 'The office asked for another name.');
    assert.ok(!amendment.includes('Jan 30, 2099'), 'the date was for the original');
});

test('a filing that was handed in is amended with a reason, and the new version is opened', async () => {
    const one = whole(1, 'accepted', { readiness: { state: 'handed_in' }, submissions: [submission({ outcome: 'accepted', outcome_on: '2026-12-20', outcome_source: 'manual_entry', outcome_recorded_by: 'Example accountant', outcome_recorded_at: '2026-12-21T06:00:00Z' })], may: { amend: true } });
    const answers = { ...at(1, one), ...at(2, whole(2, 'draft', { version: 2 })), '/legal/filings/1/submission': MISSING, 'POST /legal/filings/1/amendments': { data: { id: 2 } } };

    await visit('/legal/filings/1?view=authority', answers, {}, async (page) => {
        assert.match(page.text(), /Written down as told, without the authority’s document/);
        await page.click('Amend it');
        await page.fill('Why it is amended', 'An invoice was posted late.');
        await press(page, 'Amend it');
        assert.deepEqual(written(page), [['POST /legal/filings/1/amendments', { reason: 'An invoice was posted late.' }]]);
        assert.equal(page.where().path, '/legal/filings/2');
    });
});

/* ── Who may see what ─────────────────────────────────────────────────────────────────── */

test('somebody whose role does not open the figures is told so, and still sees where it stands', async () => {
    const one = draft({
        lines: null, withheld: { en: 'Your role does not include the figures in this filing.', ar: 'لا يتضمن دورك الأرقام الواردة في هذا الإقرار.' }, may: {},
        readiness: { checks: [check('fields', ['unavailable:B2', 'Tax to recover'], ['unanswered:C1', 'Name of the person declaring']), check('document'), check('validation', ['withheld', 'Your role does not include the figures in this filing.']), check('closes')], holding: ['fields', 'validation'], closes: [] },
    });
    const text = await visit('/legal/filings/1', at(1, one), { permissions: ['legal.view'] });

    inOrder(text, 'Not ready for review', 'Tax to recover', 'Name of the person declaring', 'What it says', 'Your role does not include the figures in this filing.');
    assert.ok(!text.includes('73,115.884') && !text.includes('Fill in the answers') && !text.includes('Make a document'));
});

test('a filing of a company the reader is not looking at is not here', async () => {
    const gone = () => new Response(JSON.stringify({ message: 'Not found' }), { status: 404, headers: { 'Content-Type': 'application/json' } });
    const text = await visit('/legal/filings/9', { '/legal/filings/9': gone });
    assert.match(text, /^Filing\n(?:[\s\S]*\n)?Government filings\nThis filing is not here/);
    inOrder(text, 'This filing is not here', 'It belongs to a company you are not looking at');
});
