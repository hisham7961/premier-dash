/*
 * The audit pages of the Legal & Compliance Center, opened and read.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../testing/openPage.mjs';
import { legalEntities } from '../../testing/legal.mjs';
import { knownByNumber } from '../../lib/legalAudit.js';

const BOOKS = '/legal/entities/1/books-audit';
const COMPARISONS = '/legal/entities/1/audit-runs';

/** Opens a page about entity 1 with these answers, reads it, and closes it. */
async function read(path, answers, options = {}, look = () => {}) {
    const page = await openPage(path, { ...options, answers: { '/legal/entities': legalEntities(), ...answers } });
    try {
        await look(page);

        return page.text();
    } finally {
        page.close();
    }
}

const times = (text, sentence) => text.split(sentence).length - 1;
const refusal = (status, body) => new Response(JSON.stringify(body), { status });

/* ── What the server sends ────────────────────────────────────────────────────────────── */

const said = {
    not_an_audit_opinion: 'A set of checks against recorded data.',
    not_an_audit_opinion_ar: 'مجموعة فحوص على بيانات مسجَّلة.',
    source_is_read_only: 'The audit never writes to the source.',
    source_is_read_only_ar: 'لا يكتب التدقيق في المصدر أبداً.',
};
const may = (over = {}) => ({ run: true, act: true, export: true, classify: true, ...over });
const company = { id: 1, name: 'First Trading', currency_code: 'KWD' };
const notHeld = ['Bank statements are not mirrored.', 'كشوف البنك غير منسوخة.'];
const notStated = ['Nobody has said which accounts are whose.', 'لم يحدّد أحد غرض الحسابات.'];

const check = (key, over = {}) => ({
    check: key, title: `Check ${key}`, title_ar: `فحص ${key}`, severity: 'notable', confidence: 'warning',
    state: 'clean', code: null, reason: null, reason_ar: null, examined: 1200, affected: 0, capped: false,
    conditions: [], unjudged: [], affected_periods: [], open: 0, explained: 0, new: 0, ...over,
});
const unread = (key, [reason, reasonAr], code = 'source_not_held') => check(key, { state: 'not_checked', code, reason, reason_ar: reasonAr, examined: null });

const run = (over = {}) => ({
    id: 40, company_id: 1, span: 'recent', state: 'complete', from: '2025-12-01', to: '2026-12-22', starts_at: 'usual_window',
    earliest_record: '2024-10-02', checks_asked: 6, checks_settled: 6, opened_by: null,
    opened_at: '2026-12-22T02:10:00Z', finished_at: '2026-12-22T02:11:00Z', ...over,
});

const checks = [
    check('possible_duplicates', { state: 'found', severity: 'notable', affected: 12, open: 9, explained: 1, new: 2 }),
    check('payment_status', { state: 'found', severity: 'urgent', confidence: 'confirmed', affected: 3, open: 3 }),
    check('entries_balance'),
    unread('bank_statements', notHeld),
    unread('fixed_assets', notHeld),
    unread('loans', notStated, 'accounts_not_named'),
    unread('exchange_rates', ['Every entry is in the currency of the books.', 'كل القيود بعملة الدفاتر.'], 'nothing_to_examine'),
];

const books = (over = {}, meta = {}) => ({
    data: {
        companies: [company], companies_not_open: 0, company, last_run: run(), history_run: null, running: [],
        open: 12, urgent: 3, new: 2, explained: 1, checks, withheld: [], ...over,
    },
    meta: { ...said, may: may(), ...meta },
});

const audit = (answer, options, look, more = {}) => read('/legal/audit', { [BOOKS]: answer, ...more }, options, look);

/* ── What is open now ─────────────────────────────────────────────────────────────────── */

test('what is open leads, the worst of it first, and what nobody could look at stands beside it', async () => {
    const text = await audit(books());

    assert.match(text, /Open findings\n12\n2 are new since the run before\./);
    assert.match(text, /3 of them should not wait\.\n3Check payment_status\n/, 'and what should not wait is named beside it');
    assert.match(text, /3 of 7 checks could be made\n1 more has been explained\nLooked at on Dec 22, 2026/);
    assert.ok(text.indexOf('Check payment_status') < text.indexOf('Check possible_duplicates'), 'the urgent one comes first');
    assert.match(text, /What could not be looked at\nNone of this is reported as right\.\nCheck bank_statements, Check fixed_assets\nBank statements are not mirrored\./);
    assert.equal(times(text, 'Bank statements are not mirrored.'), 1, 'two checks share the reason, and it is said once');
    assert.match(text, /Worth a look1\n(.*\n)*?Check possible_duplicates2 new, 1 explained\n?Open: 9/, 'how grave they are is said once over those that are');
    assert.match(text, /Should not wait1\n(.*\n)*?Check payment_status\n?Open: 3/, 'none new and none explained is not said of every row');
    assert.match(text, /1 check found nothing/);
    assert.match(text, /1 check had nothing of its kind to look at/);
    assert.match(text, /They are not an audit opinion/);
});

test('a check that was made and left something unjudged says how much of what', async () => {
    const partly = checks.map((row) => (row.check === 'entries_balance' ? { ...row, unjudged: leftOut } : row));
    const text = await audit(books({ checks: partly }));

    assert.match(text, /1 check left something unjudged\nCheck entries_balance\n51\n?Documents compared by their totals only\.\n?The time of posting is not copied from Odoo\./);
    assert.match(text, /1 check found nothing/, 'it is still among those that found nothing');
    assert.doesNotMatch(await audit(books()), /unjudged/, 'and nothing is said where nothing was left');
});

test('a check whose findings are all explained is not counted among those that found nothing', async () => {
    const rows = [check('payment_status', { state: 'found', severity: 'urgent', affected: 3, open: 3 }), check('possible_duplicates', { state: 'found', affected: 2, explained: 2 }), check('entries_balance')];
    const text = await audit(books({ open: 3, urgent: 3, new: 0, explained: 2, checks: rows }));

    assert.match(text, /\n?Explained ?\n?1/);
    assert.match(text, /Found nothing ?\n?1/);
});

test('books nobody has looked at do not read as books with nothing open', async () => {
    const empty = books({ last_run: null, open: 0, urgent: 0, new: 0, explained: 0, checks: checks.map((row) => ({ ...row, state: 'not_attempted', open: 0, explained: 0, new: 0 })) });
    let started = false;

    const text = await audit(() => (started ? books({ ...empty.data, running: [run({ id: 41, state: 'open', checks_settled: 2, finished_at: null })] }) : empty), {}, async (page) => {
        assert.match(page.text(), /Nobody has looked at these books yet/);
        assert.doesNotMatch(page.text(), /\n0\n|found nothing|Nothing is open/);

        await page.click('Run the checks now');
        assert.deepEqual(page.asked.find((request) => request.method === 'POST').body, { company_id: 1, span: 'recent' });
    }, { [`POST ${BOOKS}/sweeps`]: () => { started = true; return { data: run({ id: 41, state: 'open' }), meta: said }; } });

    assert.match(text, /The checks are running: 2 of 6 done\./);
    assert.doesNotMatch(text, /Run the checks now/, 'one run at a time');
});

test('a run under way can be stopped, and what it settled is kept', async () => {
    const running = run({ id: 41, state: 'open', checks_settled: 4, finished_at: null });
    let stopped = false;

    await audit(() => books({ running: stopped ? [] : [running] }), {}, async (page) => {
        await page.click('Stop');
        assert.ok(page.asked.some((request) => request.method === 'POST' && request.path === `${BOOKS}/sweeps/41/stop`));
        assert.doesNotMatch(page.text(), /The checks are running/);
    }, { [`POST ${BOOKS}/sweeps/41/stop`]: () => { stopped = true; return { data: { ...running, state: 'abandoned' }, meta: said }; } });
});

test('a reader is offered what they may do and told what their role leaves out', async () => {
    const answer = books(
        { withheld: [{ check: 'owner_movements', title: 'What moved between the company and its owners', title_ar: 'ما انتقل بين الشركة وملاكها' }] },
        { may: may({ run: false, act: false, export: false, classify: false }) },
    );
    const text = await audit(answer, { permissions: ['legal.view'] });

    assert.match(text, /1 check is not open to your role\nWhat moved between the company and its owners/);
    assert.doesNotMatch(text, /Run the checks now|Download|Say what each account is for/);

    const stock = unread('stock', ['No account is named as one for stock.', 'لم يُسمَّ أي حساب على أنه للمخزون.'], 'accounts_not_named');
    const settling = await audit(books({ checks: [...checks, stock] }));

    assert.equal(times(settling, 'Say what each account is for'), 1, 'somebody who can settle it is taken there, from one place for them all');

    const other = unread('related_parties', ['No related party is on record.', 'لا طرف ذا علاقة مسجَّلاً.'], 'not_classified');
    const elsewhere = await audit(books({ checks: [check('entries_balance'), other] }));

    assert.doesNotMatch(elsewhere, /Say what each account is for/, 'naming accounts settles nothing for a check another thing is missing for');
});

test('one company is read at a time, and the entity\'s others are chosen and never added up', async () => {
    const second = { id: 7, name: 'Second Trading', currency_code: 'AED' };
    const entity = legalEntities({ company_links: [1, 7].map((id) => ({ id, company_id: id, company_name: `Company ${id}`, link_state: 'verified' })) });
    const answer = ({ query }) => books(Number(query.get('company_id')) === 7
        ? { companies: [company, second], company: second, open: 4 }
        : { companies: [company, second], companies_not_open: 1 });

    await read('/legal/audit', { '/legal/entities': entity, [BOOKS]: answer }, { companies: [company, second] }, async (page) => {
        assert.match(page.text(), /1 more company of this entity is not open to you\./);
        await page.fill('Company', 7);
        assert.match(page.text(), /Open findings\n4\n/);
        assert.equal(page.where().query.company, '7');
    });

    // One it answers for, and that this reader does not hold, is not asked for.
    await read('/legal/audit?company=7', { '/legal/entities': entity, [BOOKS]: answer }, {}, (page) => {
        assert.match(page.text(), /Open findings\n12\n/);
    });

    // One the reader does not hold is not answered for by the books of another.
    assert.match(await read('/legal/audit?company=99', { [BOOKS]: books() }, {}, (page) => {
        assert.deepEqual(page.asked.filter(({ path }) => path === BOOKS), []);
    }), /This link is about a company you cannot open/);
});

/** A reader looking at the first of their two companies, each with a legal entity of its own. */
function lookingAtTheFirst(answers) {
    const [first, second] = legalEntities({}, { name: 'Second Trading L.L.C.', company_links: [{ id: 2, company_id: 7, company_name: 'Second Trading', link_state: 'verified' }] }).data;

    return {
        '/auth/me': {
            user: {
                id: 1, name: 'Test reader', is_owner: true, permissions: [], security: { must_change_password: false, two_factor_enabled: true },
                preferences: { locale: 'en', reporting_currency: 'KWD' },
                companies: [{ id: 1, name: 'First Trading' }, { id: 7, name: 'Second Trading' }], selected_company_ids: [1],
            },
            demo_mode: false,
            server_time: '2026-12-22T09:00:00Z',
        },
        // The server offers the entities of the companies chosen at the top, or the one asked for by its number.
        '/legal/entities': ({ query }) => ({ ...legalEntities(), data: query.getAll('companies[]').includes('7') || query.has('entities[]') ? [second] : [first] }),
        ...answers,
    };
}
const ofTheSecond = (path) => path.replace('/entities/1/', '/entities/2/');

test('an address naming a company the reader holds and is not looking at opens on that company', async () => {
    const answers = lookingAtTheFirst({
        [BOOKS]: books(),
        [ofTheSecond(BOOKS)]: books({ company: { id: 7, name: 'Second Trading', currency_code: 'AED' }, open: 4 }),
    });

    await read('/legal/audit?entity=2&company=7', answers, {}, (page) => {
        assert.match(page.text(), /Second Trading L\.L\.C\.[\s\S]*Open findings\n4\n/);
        assert.ok(!page.asked.some(({ path }) => path === BOOKS), 'the first entity is not asked about on the way');
    });
    await read('/legal/audit?entity=2&company=99', answers, {}, (page) => {
        assert.ok(page.asked.every(({ query }) => !['companies[]', 'company_id'].some((name) => query.getAll(name).includes('99'))), 'a company the reader does not hold is not asked for');
        assert.match(page.text(), /Second Trading L\.L\.C\.[\s\S]*Open findings\n4\n/, 'and the entity is still the one that was named');
    });
});

test('an entity with no books says so, and a failure can be tried again', async () => {
    const none = books({ companies: [], company: null, last_run: null, checks: [] });
    assert.match(await audit(none), /No books to look at\nNo company that you may open is linked to this legal entity\./);

    let tries = 0;
    await audit(() => { tries += 1; return tries === 1 ? refusal(500, {}) : books(); }, {}, async (page) => {
        await page.click('Try again');
        assert.match(page.text(), /Open findings\n12/);
    });
});

test('the file is made by the server, and a kind it cannot make is said', async () => {
    await audit(books(), {}, async (page) => {
        await page.click('Download');
        await page.fill('Which findings', 'explained');
        await page.fill('Kind of file', 'pdf');
        await page.fire(page.all('button').filter((button) => button.text() === 'Download').at(-1), 'click');

        assert.deepEqual(page.asked.at(-1).body, { company_id: 1, state: 'explained', format: 'pdf' });
        assert.match(page.text(), /This server cannot make a PDF\. Choose Excel or CSV\./);
    }, { [`POST ${BOOKS}/export`]: () => refusal(503, { error: 'pdf_unavailable', message: 'No browser.', formats: ['csv', 'xlsx'] }) });
});

/* ── One check ────────────────────────────────────────────────────────────────────────── */

const about = {
    check: 'payment_status', title: 'Payment state against what is owed', title_ar: 'حالة السداد مقابل المستحق',
    severity: 'urgent', confidence: 'confirmed', method: 'Each document is read twice.', method_ar: 'يُقرأ كل مستند مرتين.',
    remediation: 'Open the document in Odoo and look at its reconciliation.', remediation_ar: 'افتح المستند في أودو وراجع تسويته.',
};
const line = (id, over = {}) => ({
    id, check: 'payment_status', title: about.title, title_ar: about.title_ar, severity: 'urgent', confidence: 'confirmed',
    condition: 'settled_but_owed', note: 'It is marked paid and 40.500 is still owed.', note_ar: 'مسجَّل مدفوعاً وما زال 40.500 مستحقاً.',
    kind: 'invoice', reference: `INV/2026/${id}`, date: '2026-03-04', amount: '-40.500000', currency: 'KWD', currency_decimals: 3, affected_periods: ['2026-03'],
    state: 'open', new: false, first_seen_at: '2026-12-01T02:10:00Z', last_seen_at: '2026-12-22T02:10:00Z', gone_at: null, reopened_at: null,
    link: { type: 'invoice', id: 900 + id }, ...over,
});
const ran = (over = {}) => ({
    from: '2025-12-01', to: '2026-12-22', finished_at: '2026-12-22T02:11:00Z',
    state: 'found', code: null, reason: null, reason_ar: null, examined: 1200, unjudged: [], ...over,
});
const list = (rows, over = {}) => ({ data: rows, meta: { ...said, may: may(), check: about, looked_at: ran(), company, page: 1, per_page: 25, total: rows.length, last_page: 1, ...over } });
const leftOut = [
    { count: 51, en: 'Documents compared by their totals only.', ar: 'مستندات قورنت بإجمالياتها فقط.' },
    { count: null, en: 'The time of posting is not copied from Odoo.', ar: 'وقت الترحيل لا يُنسَخ من أودو.' },
];

test('a check says what to do before it lists what it found', async () => {
    const other = { note: 'It is marked unpaid and nothing is owed.', note_ar: 'مسجَّل غير مدفوع ولا شيء مستحق.' };
    const text = await read('/legal/audit/checks/payment_status', { [`${BOOKS}/findings`]: list([line(1, { new: true }), line(2, other)]) }, {}, (page) => {
        const { query } = page.asked.at(-1);
        assert.deepEqual([query.get('check'), query.get('state')], ['payment_status', 'open']);
        assert.ok(page.all('a').some((link) => link.props.href === '/legal/audit/findings/1?entity=1&company=1'), 'the address says whose books it is in');
    });

    assert.match(text, /Payment state against what is owed/);
    assert.ok(text.indexOf('look at its reconciliation') < text.indexOf('INV/2026/1'));
    assert.match(text, /\nRecord\nDate\nAmount\n/);
    assert.match(text, /INV\/2026\/1 NewIt is marked paid and 40\.500 is still owed\.\nMar 4, 2026\n−40\.500 ?KWD/);
    assert.match(text, /INV\/2026\/2It is marked unpaid and nothing is owed\.\n/, 'two things were found, so each record says which');
    assert.doesNotMatch(text, /In each of these/);
});

test('what every record of a check says is said once over them, and a finding about no record says it itself', async () => {
    const opened = (rows) => read('/legal/audit/checks/payment_status', { [`${BOOKS}/findings`]: list(rows) });
    const note = { note: 'The ledger and the invoices differ for this month.', note_ar: 'يختلف الدفتر عن الفواتير في هذا الشهر.' };

    const months = await opened(['2026-03', '2026-04'].map((reference, at) => line(at + 1, { ...note, kind: 'month', reference, date: `${reference}-30`, link: null })));
    assert.match(months, /What was found\nIn each of these: The ledger and the invoices differ for this month\./);
    assert.equal(times(months, note.note), 1);
    assert.match(months, /\nMonth\nAmount\nMar 2026\n−40\.500/, 'the day a month ends on is not a second thing to read');
    assert.equal(times(months, 'First found: Dec 1, 2026, on every line.'), 1, 'one day for all of them is said once and takes no column');

    const apart = await opened([line(1, note), line(2, { ...note, first_seen_at: '2026-12-09T02:10:00Z' })]);
    assert.match(apart, /\nRecord\nDate\nAmount\nFirst found\n[\s\S]*\nDec 1, 2026\n[\s\S]*\nDec 9, 2026\n/, 'where the days differ each row says its own');

    const nameless = await opened([1, 2].map((id) => line(id, { ...note, kind: 'tax_setting', reference: '', date: null, amount: null, link: null })));
    assert.doesNotMatch(nameless, /In each of these|\nRecord\n/);
    assert.match(nameless, /What was found\n[\s\S]*\nFinding\n/, 'the column does not say again what stands over the table');
    assert.equal(times(nameless, note.note), 2, 'nothing else tells one row from the other');
});

test('a check keeps what was asked of it in the address, and says which kind of nothing it shows', async () => {
    const path = '/legal/audit/checks/payment_status?year=2025';
    const text = await read(path, { [`${BOOKS}/findings`]: list([]) }, {}, async (page) => {
        assert.deepEqual([page.asked.at(-1).query.get('from'), page.asked.at(-1).query.get('to')], ['2025-01-01', '2025-12-31']);
        assert.match(page.text(), /Only what concerns 2025/);

        await page.click('No longer found');
        assert.equal(page.where().query.state, 'gone');
        assert.equal(page.where().query.year, '2025');
        assert.equal(page.asked.at(-1).query.get('state'), 'gone');

        await page.click('Show every year');
        assert.equal(page.asked.at(-1).query.get('from'), null);
    });

    assert.match(text, /Nothing this check found has gone since\./);
});

test('an empty list is read by what the last run looked at, what it left, or why it could not look', async () => {
    const opened = (lookedAt, query = '') => read(`/legal/audit/checks/payment_status${query}`, { [`${BOOKS}/findings`]: list([], { looked_at: lookedAt }) });

    const looked = await opened(ran({ state: 'clean', unjudged: leftOut }));
    assert.match(looked, /Nothing is open from this check\./);
    assert.match(looked, /The last run\nDec 22, 2026, over Dec 1, 2025 – Dec 22, 2026\n1,200 looked at\.\nWhat it did not judge\n51\n?Documents compared by their totals only\.\n?The time of posting is not copied from Odoo\./);

    const could = await opened(ran({ state: 'not_checked', code: 'source_not_held', reason: notHeld[0], reason_ar: notHeld[1], examined: null }));
    assert.match(could, /The last run\nDec 22, 2026, over [^\n]*\nBank statements are not mirrored\./);
    assert.doesNotMatch(could, /looked at\.|did not judge/);

    assert.match(await opened(null), /The last run\nThis check has not been made on these books yet\./);
    assert.match(await opened(ran({ from: '2025-01-01', to: '2025-12-31' }), '?year=2025'), /The last run\nDec 22, 2026, over 2025\n1,200 looked at\./);
    assert.doesNotMatch(await opened(null, '?year=2025'), /The last run/, 'nobody looked back that far, which the list of years says');
});

test('a check nobody could make has no nought for its lead, and one that was made and found nothing has', async () => {
    const lead = async (lookedAt, query = '') => (await read(`/legal/audit/checks/payment_status${query}`, { [`${BOOKS}/findings`]: list([], { looked_at: lookedAt }) })).match(/\nOpen\n([^\n]*)\nFirst Trading/)?.[1];

    assert.equal(await lead(ran({ state: 'clean' })), '0');
    assert.equal(await lead(null), 'Not checked');
    assert.equal(await lead(ran({ state: 'not_checked', code: 'source_not_held', reason: notHeld[0], reason_ar: notHeld[1], examined: null })), 'Not checked');
    assert.equal(await lead(null, '?year=2025'), 'This year has not been looked at');
});

test('the largest amount of one page of findings is not called the largest of them all', async () => {
    const rows = [line(1), line(2, { amount: '90.000000' })];
    const open = (over) => read('/legal/audit/checks/payment_status', { [`${BOOKS}/findings`]: list(rows, over) });

    assert.match(await open({}), /The largest amount/);
    const paged = await open({ total: 60, last_page: 30, per_page: 2 });
    assert.match(paged, /The largest on this page of the list/);
    assert.doesNotMatch(paged, /The largest amount/);
});

test('a document is printed as a number, and an account or a month as a name', () => {
    const asNumber = (kind, reference) => knownByNumber({ kind, reference });

    assert.deepEqual([asNumber('invoice', 'INV/2026/1'), asNumber('series', 'BILL/2026-01/')], [true, true]);
    assert.deepEqual([asNumber('account', '690000 Fixture account'), asNumber('account_month', '230000 Fixture deferral'), asNumber('month', '2026-03')], [false, false, false]);
    assert.equal(asNumber('tax_setting', ''), false, 'a finding about no record is told by what was found');
});

test('an account found again in a later year stands under the earlier one, and whose amount it shows is said', async () => {
    const account = (periods) => list([line(1, { kind: 'account', reference: '690000 Fixture account', affected_periods: periods })]);
    const later = /What was found again in a later year shows that year's date and amount\./;
    const opened = (periods, path = '/legal/audit/checks/payment_status?year=2025') => read(path, { [`${BOOKS}/findings`]: account(periods) });

    assert.match(await opened(['2025-11', '2026-02']), later);
    assert.doesNotMatch(await opened(['2024-11', '2025-12']), later);
    assert.doesNotMatch(await opened(['2025-11', '2026-02'], '/legal/audit/checks/payment_status'), later, 'nobody asked for one year');
});

test('the same check answers about other days, with its figures month by month', async () => {
    const answer = {
        data: {
            company, from: '2026-01-01', to: '2026-02-28', not_checked: [], coverage: null,
            result: {
                affected: 2, examined: 2, unjudged: leftOut, evidence: ['2026-01', '2026-02'].map((reference) => ({ kind: 'month', reference, note: 'The two differ.', note_ar: 'يختلفان.', date: null, link: null })),
                figures: { table: {
                    title: 'Sales and the ledger', title_ar: 'المبيعات والدفتر', currency: 'KWD', currency_decimals: 3,
                    columns: [
                        { key: 'month', label: 'Month', label_ar: 'الشهر', kind: 'month' },
                        { key: 'invoiced', label: 'Invoiced', label_ar: 'المفوتر', kind: 'money' },
                        { key: 'days', label: 'Days', label_ar: 'الأيام', kind: 'count' },
                    ],
                    rows: [{ month: '2026-02', invoiced: '1250.500000', days: null }],
                } },
            },
        },
        meta: said,
    };

    const text = await read('/legal/audit/checks/payment_status', { [`${BOOKS}/findings`]: list([]), [`${BOOKS}/checks/payment_status`]: answer }, {}, async (page) => {
        await page.fill('From', '2026-01-01');
        await page.fill('To', '2026-02-28');
        await page.click('Look');
        const { query } = page.asked.at(-1);
        assert.deepEqual([query.get('company_id'), query.get('from'), query.get('to')], ['1', '2026-01-01', '2026-02-28']);
    });

    assert.match(text, /2 findings in this period\. 2 looked at\. In each of these: The two differ\./);
    assert.equal(times(text, 'The two differ.'), 1);
    assert.equal(times(text, 'Feb 2026'), 1, 'a month in the table is not listed under it again');
    assert.match(text, /Feb 2026\n1,250\.500 ?KWD\n—/);
    assert.match(text, /What it did not judge\n51\n?Documents compared by their totals only\./, 'and what it left out is under what it found');
});

test('a period that is too long is refused in words, and nothing stands in for an answer', async () => {
    const said = { message: 'Refused.', problems: ['period_is_longer_than_months:36'], details: [{ code: 'period_is_longer_than_months:36', en: 'Choose at most 36 months.', ar: 'اختر 36 شهراً على الأكثر.' }] };

    const text = await read('/legal/audit/checks/payment_status', { [`${BOOKS}/findings`]: list([]), [`${BOOKS}/checks/payment_status`]: () => refusal(422, said) }, {}, async (page) => {
        await page.click('Look');
    });

    assert.match(text, /Choose at most 36 months\./);
    assert.doesNotMatch(text, /Nothing was found in this period/);
});

test('a check of another role is forbidden and one that is nowhere is not here', async () => {
    const opened = (status) => read('/legal/audit/checks/owner_movements', { [`${BOOKS}/findings`]: () => refusal(status, {}) });

    assert.match(await opened(404), /This check is not here/);
    assert.doesNotMatch(await opened(403), /This check is not here|Nothing is open/);
});

/* ── One finding ──────────────────────────────────────────────────────────────────────── */

const FINDING = `${BOOKS}/findings/1`;
const finding = (over = {}) => ({
    data: {
        ...line(1), finding_type: 'payment_status', scope: { company_id: 1, other_company_id: null, from: '2026-03-01', to: '2026-03-31' },
        evidence: { kind: 'invoice', reference: 'INV/2026/1', values: [
            { label: 'Total', label_ar: 'الإجمالي', value: '1250.500000', kind: 'money', currency: 'KWD', currency_decimals: 3 },
            { label: 'Quantity', label_ar: 'الكمية', value: '12.500000', kind: 'quantity', currency: null, currency_decimals: null },
            { label: 'State', label_ar: 'الحالة', value: 'Paid', value_ar: 'مدفوعة', kind: 'text', currency: null },
            { label: 'Salary', label_ar: 'الراتب', value: null, kind: 'money', currency: null, withheld: true },
        ] },
        method: about.method, method_ar: about.method_ar, remediation: about.remediation, remediation_ar: about.remediation_ar,
        party: { name: 'A customer', withheld: false }, other_link: null, company, other_company: null, explanation: null, requests: [],
        may_be_asked: [{ id: 5, name: 'The bookkeeper' }], ...over,
    },
    meta: { ...said, may: may() },
});

test('a finding shows the record, what the books say, and what to do about it', async () => {
    const text = await read('/legal/audit/findings/1', { [FINDING]: finding() }, {}, (page) => {
        assert.ok(page.all('a').some((link) => link.props.href === '/invoices/901?company=1'), 'the invoice is not opened with the company of the books it is in');
    });

    assert.match(text, /Should not wait Open\nIt is marked paid and 40\.500 is still owed\./);
    assert.match(text, /Total\n1,250\.500 ?KWD\nQuantity\n12\.5\nState\nPaid\nSalary\nYour role does not show this/);
    assert.match(text, /Months concerned\nMar 2026/);
    assert.match(text, /The records say so/);
    assert.match(text, /look at its reconciliation/);
});

test('a long run of months is told by its first and its last', async () => {
    const months = ['2025-01', '2025-11', '2025-12', '2026-01', '2026-03', '2026-04'];
    const text = await read('/legal/audit/findings/1', { [FINDING]: finding({ affected_periods: months }) });

    assert.match(text, /Months concerned\nJan 2025, Nov 2025 to Jan 2026, Mar 2026, Apr 2026\n/);
});

test('a name kept from this reader is said to be kept, and so is a name the books do not hold', async () => {
    assert.match(await read('/legal/audit/findings/1', { [FINDING]: finding({ party: { name: null, withheld: true } }) }), /With\nYour role does not show who it is with/);
    assert.match(await read('/legal/audit/findings/1', { [FINDING]: finding({ party: { name: null, withheld: false } }) }), /With\nThe name is not in the books/);
});

test('asking for it to be put right opens a task and says nothing goes to Odoo', async () => {
    let asked = false;
    const request = { id: 3, state: 'requested', note: 'Undo the reconciliation.', withheld: false, requested_by: 'Test reader', requested_at: '2026-12-22T09:00:00Z', task: { id: 8, state: 'open', assigned_to: 'The bookkeeper', target_on: '2027-01-15' } };

    const text = await read('/legal/audit/findings/1', {
        [FINDING]: () => finding({ requests: asked ? [request] : [] }),
        [`POST ${FINDING}/remediation-requests`]: () => { asked = true; return { data: request, meta: said }; },
    }, {}, async (page) => {
        await page.click('Ask for it to be put right');
        assert.match(page.text(), /Nothing is sent to Odoo: whoever takes it on makes the change there\./);

        await page.fill('What should be done', 'Undo the reconciliation.');
        await page.fill('Who', 5);
        await page.fill('By', '2027-01-15');
        await page.fire(page.all('button').filter((button) => button.text() === 'Ask for it to be put right').at(-1), 'click');

        assert.deepEqual(page.asked.find((one) => one.method === 'POST').body, { note: 'Undo the reconciliation.', assign_to: 5, target_on: '2027-01-15' });
    });

    assert.match(text, /What has been asked for\nUndo the reconciliation\.\nTest reader, Dec 22, 2026\nNot started ?The bookkeeper ?By Jan 15, 2027/);
});

test('an explanation is recorded, shown for the amount it was written about, and taken back', async () => {
    const words = (stands) => ({ words: 'Paid in cash at the branch.', withheld: false, by: 'The bookkeeper', at: '2026-12-20T09:00:00Z', amount: '-40.500000', stands });

    await read('/legal/audit/findings/1', { [FINDING]: finding(), [`PUT ${FINDING}/explanation`]: finding({ state: 'explained', explanation: words(true) }) }, {}, async (page) => {
        await page.click('Say why it is right');
        await page.fill('Why it is right as it is', 'Paid in cash at the branch.');
        await page.fire(page.all('button').filter((button) => button.text() === 'Say why it is right').at(-1), 'click');
        assert.deepEqual(page.asked.find((one) => one.method === 'PUT').body, { explanation: 'Paid in cash at the branch.' });
    });

    const explained = await read('/legal/audit/findings/1', { [FINDING]: finding({ state: 'explained', explanation: words(true) }), [`DELETE ${FINDING}/explanation`]: finding() }, {}, async (page) => {
        await page.click('Take the explanation back');
        assert.ok(page.asked.some((one) => one.method === 'DELETE'));
    });
    assert.match(explained, /Paid in cash at the branch\.\nThe bookkeeper, Dec 20, 2026/);

    assert.match(
        await read('/legal/audit/findings/1', { [FINDING]: finding({ explanation: words(false) }) }),
        /This was said of another amount, so the finding is open again\./,
    );
});

test('a reader who may only look is offered nothing to do, and another entity\'s finding is not here', async () => {
    const quiet = finding();
    quiet.meta.may = may({ act: false });

    assert.doesNotMatch(await read('/legal/audit/findings/1', { [FINDING]: quiet }), /Ask for it to be put right|Say why it is right/);
    assert.match(await read('/legal/audit/findings/1', { [FINDING]: () => refusal(404, {}) }), /This finding is not here/);
});

/* ── Past years ───────────────────────────────────────────────────────────────────────── */

const SWEEPS = `${BOOKS}/sweeps`;
const back = (over = {}) => run({ id: 50, span: 'history', from: '2023-03-01', to: '2026-12-22', starts_at: 'formation', checks_asked: 28, checks_settled: 28, ...over });
const stretch = (year, rows) => ({ from: year === 2023 ? '2023-03-01' : `${year}-01-01`, to: year === 2026 ? '2026-12-22' : `${year}-12-31`, checks: rows });
const outside = ['No record is held for this period.', 'لا سجلات محفوظة لهذه الفترة.'];

const wholeRun = (over = {}) => ({
    data: {
        ...back(), company, withheld: [], stretches: [
            stretch(2026, checks), stretch(2025, checks), stretch(2024, checks),
            stretch(2023, checks.map((row) => unread(row.check, outside, 'outside_coverage'))),
        ], ...over,
    },
    meta: { ...said, may: may() },
});
const runs = (rows) => ({ data: rows, meta: { ...said, may: may(), company_id: 1, formed_on: '2023-03-01', max_years: 40 } });

const years = (rows, more = {}, look) => read('/legal/audit?view=years', { [BOOKS]: books(), [SWEEPS]: runs(rows), [`${SWEEPS}/50`]: wholeRun(), ...more }, {}, look);

test('every year with records is in the table, and those without are named in one sentence', async () => {
    const text = await years([back()], {}, (page) => {
        assert.equal(page.asked.find((request) => request.path === SWEEPS).query.get('span'), 'history');
    });

    assert.match(text, /Years looked at\n3\nNo records are held for Mar 1 – Dec 31, 2023, so nothing could be looked at there\./);
    assert.match(text, /Starts on the day the entity was formed\nThe first record held is from Oct 2, 2024/);
    assert.match(text, /2024\n2\n1\n1\n3/);
    assert.equal(times(text, '2023'), 2, 'the day the run began and the sentence, and no row of noughts');
});

test('nobody having looked back is said, and looking back starts where the reader says', async () => {
    const text = await years([], { [`POST ${SWEEPS}`]: { data: back({ state: 'open' }), meta: said } }, async (page) => {
        assert.match(page.text(), /Nobody has looked back yet/);
        await page.click('Look back');
        assert.match(page.text(), /Leave it empty to start on Mar 1, 2023, the day the entity was formed\./);

        await page.fill('Starting on', '2024-01-01');
        await page.fire(page.all('button').filter((button) => button.text() === 'Look back').at(-1), 'click');
        assert.deepEqual(page.asked.find((one) => one.method === 'POST').body, { company_id: 1, span: 'history', from: '2024-01-01' });
    });

    assert.doesNotMatch(text, /\n0\n/);
});

test('a look back that was stopped shows what it settled and what it never reached', async () => {
    const stopped = back({ state: 'abandoned', checks_settled: 14 });
    const text = await years([stopped], {
        [`${SWEEPS}/50`]: wholeRun({ ...stopped, stretches: [stretch(2026, checks), stretch(2025, checks.map((row) => check(row.check, { state: 'not_attempted' })))] }),
    });

    assert.match(text, /Stopped on Dec 22, 2026/);
    assert.match(text, /Not reached/);
    assert.match(text, /2025\n0\n0\n0\n0\n7/);
});

test('a count that stopped at a limit says so wherever it stands, and a year nobody could look at has no nought', async () => {
    const answers = (rows) => ({ [SWEEPS]: runs([back()]), [`${SWEEPS}/50`]: wholeRun({ stretches: [stretch(2025, rows)] }) });
    await read('/legal/audit/years/2025', answers([check('payment_status', { state: 'found', severity: 'urgent', affected: 300, capped: true }), check('entries_balance')]), {}, (page) => {
        const figures = page.all('b').map((piece) => piece.text().replace('Findings: ', '').trim()).filter((text) => text.startsWith('300'));
        assert.deepEqual(figures, ['300 or more', '300 or more', '300 or more'], 'over its column, among those that should not wait, and in the list');
    });

    const unmade = await read('/legal/audit/years/2025', answers([unread('bank_statements', notHeld), check('entries_balance', { state: 'not_attempted' })]));
    assert.match(unmade, /Checks that found something\nThis year has not been looked at/);
});

test('one year opens on what every check said about it', async () => {
    const answers = { [SWEEPS]: runs([back()]), [`${SWEEPS}/50`]: wholeRun() };
    const text = await read('/legal/audit/years/2025', answers, {}, (page) => {
        assert.ok(page.all('a').some((link) => link.props.href === '/legal/audit/checks/payment_status?entity=1&company=1&year=2025'));
    });

    assert.match(text, /^The year 2025$/m, 'a title of figures alone would stand at the wrong side of an Arabic page');
    assert.match(text, /3 of 7 checks could be made in the books of First Trading/);
    assert.match(text, /What was found\n(.*\n)?Should not wait1\n(.*\n)*?Check payment_status\n?Findings: /, 'the gravest first, and what was counted is said to whoever hears the page');
    assert.match(await read('/legal/audit/years/2011', answers), /This year has not been looked at/);
});

/* ── The law of past periods ──────────────────────────────────────────────────────────── */

const law = { law_in_force_note: 'Each period is judged on its own rule.', law_in_force_note_ar: 'تُقاس كل فترة بقاعدتها.' };
const comparison = (over = {}) => ({
    id: 9, subject: 'sales_tax', state: 'complete', period_frequency: 'quarter', from_formation: true,
    is_carried: false, waits_for_somebody: false, time: { spent_seconds: 4, left_seconds: null },
    scope: { from: '2024-01-01', to: '2025-12-31', company_count: 1, currency: 'KWD' },
    formation_on_record: '2024-01-01', earliest_mirrored_document: '2024-10-02',
    period_counts: { total: 8, examined: 5, not_checked: 3, not_attempted: 0 }, opened_at: '2026-12-20T09:00:00Z', finished_at: '2026-12-20T09:01:00Z', ...over,
});
const before = ['This period ends before the earliest document held.', 'تنتهي هذه الفترة قبل أقدم مستند محفوظ.'];
const differs = (over = {}) => ({
    id: 71, finding_type: 'recorded_tax_differs_from_rule_in_force', finding_type_description: 'The two figures differ. Neither is said to be right.', finding_type_description_ar: 'يختلف الرقمان.',
    affected_periods: ['2025-Q3'], confidence: 'rule_applied', confidence_description: 'Worked out from an approved rule.', confidence_description_ar: 'محسوب من قاعدة معتمَدة.',
    remediation: 'Compare it with the return that was filed.', remediation_ar: 'قارِنه بالإقرار المقدَّم.',
    figures: { tax_recorded: '500.000', tax_estimated: '412.500', difference: '87.500000', sales_base: '10000.000' }, figures_state: 'ok', figures_reason: null, figures_reason_ar: null,
    currency: 'KWD', currency_decimals: 3, rules: [{ rule_version_id: 9, title: 'Standard rate', title_ar: 'النسبة الأساسية', version: '2025.01', from: '2025-07-01', to: '2025-09-30' }], requests: [], ...over,
});
const quarters = ['2024-Q1', '2024-Q2', '2024-Q3', '2024-Q4', '2025-Q1', '2025-Q2', '2025-Q3', '2025-Q4'];
const compared = (over = {}, meta = {}) => ({
    data: {
        ...comparison(), periods: quarters.map((key, at) => ({ key, state: at < 3 ? 'not_checked' : 'examined', findings_count: 0 })), findings: [differs(), differs({ id: 72, finding_type: 'period_precedes_mirrored_history', affected_periods: ['2024-Q1', '2024-Q2', '2024-Q3'], figures: {} })],
        not_checked: ['2024-Q1', '2024-Q2', '2024-Q3'].map((key) => ({ period_key: key, unavailable_reason: 'before_coverage', reason: before[0], reason_ar: before[1] })),
        not_attempted: [], withheld: [], ...over,
    },
    meta: { ...said, ...law, may: may(), ...meta },
});

test('a comparison says how many periods it reached and why the others are not among them', async () => {
    const text = await read('/legal/audit/periods/9', { [`${COMPARISONS}/9`]: compared() }, {}, async (page) => {
        await page.click('Q3 2025');
        assert.match(page.text(), /Standard rate Version 2025\.01, Jul 1 – Sep 30, 2025/);
        assert.match(page.text(), /Compare it with the return that was filed\./);
    });

    assert.match(text, /Past periods compared\n5\n3 periods could not be compared\.\n/);
    assert.match(text, /Q3 2025\nThe tax on record differs from the rule in force then\.\n500\.000 ?KWD\n412\.500 ?KWD\n87\.500 ?KWD/);
    assert.match(text, /Periods that were not compared\nNone of this is reported as right\.\nQ1 2024, Q2 2024, Q3 2024\nThis period ends before the earliest document held\./);
    assert.equal(times(text, before[0]), 1);
    assert.doesNotMatch(text, /before the first record held/, 'the periods say that themselves, with their reason');

    const alike = await read('/legal/audit/periods/9', { [`${COMPARISONS}/9`]: compared({ findings: [differs(), differs({ id: 73, affected_periods: ['2025-Q4'] })] }) });
    assert.match(alike, /What was found\nIn each of these: The tax on record differs from the rule in force then\./);
    assert.match(alike, /Q3 2025\n500\.000 ?KWD\n412\.500 ?KWD\n87\.500 ?KWD\nQ4 2025\n500\.000/);
});

test('a comparison that could compare nothing does not say that no difference was found', async () => {
    const none = { ...comparison({ period_counts: { total: 3, examined: 0, not_checked: 3, not_attempted: 0 } }), findings: [] };
    const text = await read('/legal/audit/periods/9', { [`${COMPARISONS}/9`]: compared(none) });

    assert.match(text, /Past periods compared\n0\nNone of the 3 periods could be compared\./);
    assert.doesNotMatch(text, /What was found|No difference was found/);

    const some = { ...comparison(), findings: [] };
    assert.match(await read('/legal/audit/periods/9', { [`${COMPARISONS}/9`]: compared(some) }), /What was found\nNo difference was found in the periods that were compared\./);

    const listed = await read('/legal/audit?view=periods', { [COMPARISONS]: { data: [comparison(none)], meta: { ...said, ...law, may: may() } } });
    assert.match(listed, /Past periods compared\n0\nNone of the 3 periods could be compared\./);
});

test('the amounts of a comparison are withheld whole, and it says from whom', async () => {
    const kept = { figures: null, figures_state: 'not_permitted', figures_reason: 'Seeing them needs two rights.', figures_reason_ar: 'يتطلب عرضها صلاحيتين.', currency: null, currency_decimals: null };
    const text = await read('/legal/audit/periods/9', { [`${COMPARISONS}/9`]: compared({ findings: [differs(kept)] }) });

    assert.match(text, /What was found\nSeeing them needs two rights\./);
    assert.match(
        await read('/legal/audit/periods/9', { [`${COMPARISONS}/9`]: compared({ findings: [differs(kept), differs({ ...kept, id: 73, affected_periods: ['2025-Q4'] })] }) }),
        /In each of these: The tax on record differs from the rule in force then\. Seeing them needs two rights\./,
    );
    assert.doesNotMatch(text, /Tax on record\n|KWD/);
});

test('a comparison that was asked for goes on until every period is settled', async () => {
    const open = (left) => comparison({ state: left > 0 ? 'open' : 'complete', period_counts: { total: 8, examined: 8 - left, not_checked: 0, not_attempted: left } });
    let left = 4;

    await read('/legal/audit?view=periods', {
        [COMPARISONS]: { data: [], meta: { ...said, ...law, may: may() } },
        [`POST ${COMPARISONS}`]: { data: open(4), meta: said },
        [`${COMPARISONS}/9`]: () => compared({ ...open(left), findings: [], not_checked: [] }),
        [`POST ${COMPARISONS}/9/passes`]: () => { left -= 2; return { data: open(left), meta: said }; },
    }, {}, async (page) => {
        assert.match(page.text(), /No past period has been compared yet/);
        await page.click('Compare past periods');
        await page.fill('How long is a period', 'year');
        await page.fill('Up to', '2025-12-31');
        await page.fire(page.all('button').filter((button) => button.text() === 'Compare past periods').at(-1), 'click');

        assert.deepEqual(page.asked.find((one) => one.path === COMPARISONS && one.method === 'POST').body, { subject: 'sales_tax', frequency: 'year', to: '2025-12-31' });
        assert.equal(page.where().name, 'legal.audit.comparison');
        assert.equal(page.asked.filter((one) => one.path.endsWith('/passes')).length, 2);
        assert.match(page.text(), /Past periods compared\n8\n/);
        assert.doesNotMatch(page.text(), /Carry on/);
    });
});

test('an unfinished comparison opened later waits for somebody to carry it on', async () => {
    const open = { ...comparison({ state: 'open', period_counts: { total: 8, examined: 3, not_checked: 1, not_attempted: 4 } }), findings: [], not_checked: [] };

    const text = await read('/legal/audit/periods/9', { [`${COMPARISONS}/9`]: compared(open) });
    assert.match(text, /Comparing: 4 of 8 periods done\.\nCarry on/);

    const reader = await read('/legal/audit/periods/9', { [`${COMPARISONS}/9`]: compared(open, { may: may({ run: false, act: false }) }) });
    assert.doesNotMatch(reader, /Carry on/);
});

/* What each year's law asked for, which the server works out by itself. */
const exampleland = { id: 3, code: 'XA', name: 'Exampleland', name_ar: 'بلد المثال' };
const duty = (over = {}) => ({
    from: '2024-01-01', to: '2024-03-31', happened_on: null, due_on: '2024-04-28', shown_on: '2024-04-20', shown_by: 'return', stands: 'on_record',
    rule_version_id: 9, followed: null, no_date: null, reason: null, missing: [], link: '/legal/status/31?entity=1', ...over,
});
const unshown = (over = {}) => differs({
    id: 81, finding_type: 'nothing_shows_a_duty_was_met', finding_type_description: 'Nothing on record shows that it was done.', finding_type_description_ar: 'لا شيء في السجل يبيّن أنه أُنجز.',
    affected_periods: ['2024'], remediation: 'Look for the return and put it to the duty.', remediation_ar: 'ابحث عن الإقرار وأرفقه بالالتزام.', figures: {}, currency: null, currency_decimals: null, ...over,
});
const inTheYear = {
    key: '2024',
    rules: [
        {
            rule_id: 5, kind: 'filing_requirement', title: 'Quarterly return', title_ar: 'الإقرار الربعي', jurisdiction: exampleland, counts: { on_record: 1, nothing_on_record: 1, after_its_day: 1 }, finding_ids: [81],
            duties: [
                duty(),
                duty({ from: '2024-04-01', to: '2024-06-30', due_on: '2024-07-28', shown_on: '2024-08-02', stands: 'after_its_day' }),
                duty({
                    from: '2024-07-01', to: '2024-09-30', due_on: '2024-10-28', shown_on: null, shown_by: null, stands: 'nothing_on_record', link: null,
                    reason: { code: 'a_return_was_prepared_and_not_handed_in', en: 'A return was prepared here, and nothing says that it was handed in.', ar: 'أُعدّ إقرار هنا، ولا شيء يقول إنه قُدّم.' },
                }),
            ],
        },
        {
            rule_id: 6, kind: 'filing_requirement', title: 'Yearly statement', title_ar: 'البيان السنوي', jurisdiction: exampleland, counts: { not_settled: 1 }, finding_ids: [],
            duties: [duty({
                to: '2024-12-31', due_on: null, shown_on: null, shown_by: null, stands: 'not_settled', link: null,
                no_date: { code: 'x', en: 'The rule counts from a day that is not recorded.', ar: 'تُحسب القاعدة من يوم غير مسجَّل.' },
                reason: { code: 'what_decides_it_is_not_on_record', en: 'Whether it was asked for turns on something that is not on record.', ar: 'يتوقف طلبه على أمر غير مسجَّل.' },
                missing: [{
                    stops: 'applicability', input: 'headcount', fact_key: null, called: { en: 'Number of employees', ar: 'عدد الموظفين' }, country: null, state: null,
                    why: { code: 'nobody_recorded_it', en: 'Nobody has recorded it.', ar: 'لم يسجّله أحد.' }, remediation: { code: 'y', en: 'Record it on the company.', ar: 'سجّله على الكيان.', path: '/legal/entities/1' },
                }],
            })],
        },
    ],
    gaps: [{ code: 'z', en: 'No approved rule of Farland is on file for 2024.', ar: 'لا قاعدة معتمَدة لبلد بعيد محفوظة لسنة 2024.', jurisdiction: exampleland, from: '2024-01-01', to: '2024-12-31' }],
};
const asked = (over = {}, meta = {}) => ({ query }) => compared({
    subject: 'duties', is_carried: true, period_frequency: 'year', period_counts: { total: 3, examined: 2, not_checked: 1, not_attempted: 0 }, time: { spent_seconds: 130, left_seconds: null },
    periods: [
        { key: '2023', start: '2023-01-01', end: '2023-12-31', state: 'not_checked', reason: 'No approved rule is on file for this year.', reason_ar: 'لا قاعدة معتمَدة محفوظة لهذه السنة.', findings_count: 0, compared: { counts: {}, gaps: 1, taxes: null } },
        { key: '2024', start: '2024-01-01', end: '2024-12-31', state: 'examined', reason: null, reason_ar: null, findings_count: 2, compared: { counts: { on_record: 1, after_its_day: 1, nothing_on_record: 1, not_settled: 1 }, gaps: 1, taxes: null } },
        { key: '2025', start: '2025-01-01', end: '2025-12-31', state: 'examined', reason: null, reason_ar: null, findings_count: 0, compared: { counts: { on_record: 4 }, gaps: 0, taxes: null } },
    ],
    findings: [unshown()],
    not_checked: [{ period_key: '2023', unavailable_reason: 'no_legal_coverage', reason: 'No approved rule is on file for this year.', reason_ar: 'لا قاعدة معتمَدة محفوظة لهذه السنة.' }],
    opened: query.has('period') ? (query.get('period') === '2024' ? inTheYear : { key: query.get('period'), rules: [], gaps: [] }) : null,
    ...over,
}, meta);

test('a year of duties is told by what its rules asked for, what is on record and what is not', async () => {
    const text = await read('/legal/audit/periods/9', { [`${COMPARISONS}/9`]: asked() }, {}, async (page) => {
        assert.equal(page.asked.filter(({ path }) => path === `${COMPARISONS}/9`).at(-1).query.get('period'), '2024', 'the latest year with something to look at is the one that is open');
        await page.click('What to do');
        assert.match(page.text(), /Look for the return and put it to the duty\./);
    });

    assert.match(text, /Duties with nothing on record\n1\n1 period could not be compared\.\n/);
    assert.match(text, /It took 2 minutes\./);
    assert.match(text, /Year by year\nPeriod\nNothing on record\nAfter its last day\nNot settled\nOn record\nCould not be asked\n2025\n0\n0\n0\n4\n0\n2024\n1\n1\n1\n1\n1\n/);
    assert.match(text, /What the law of 2024 asked for\nNothing on record does not mean that something was missed\./);
    assert.match(text, /Quarterly return\s*Exampleland, Q1 2024\nApr 28, 2024\nApr 20, 2024\nOn record\n/);
    assert.match(text, /Quarterly return\s*Exampleland, Q3 2024\nOct 28, 2024\n—\nNothing on record\s*A return was prepared here, and nothing says that it was handed in\.\nWhat to do\n/);
    assert.match(text, /Yearly statement\s*Exampleland, 2024\nNo date\n—\nNot settled\s*Whether it was asked for turns on something that is not on record\.\s*The rule counts from a day that is not recorded\./);
    assert.match(text, /No approved rule of Farland is on file for 2024\./);
    assert.match(text, /What is missing\n[^\n]+\nNumber of employees\nNobody has recorded it\. Record it on the company\./);
    assert.match(text, /Periods that were not compared\nNone of this is reported as right\.\n2023\nNo approved rule is on file for this year\./);
    assert.doesNotMatch(text, /What was found|No difference was found/, 'a duty is no amount that differs');

    const another = await read('/legal/audit/periods/9?year=2023', { [`${COMPARISONS}/9`]: asked() });
    assert.match(another, /What the law of 2023 asked for\n[^\n]+\nNo approved rule is on file for this year\./, 'a year without a rule says so and not that nothing was asked for');
});

test('what a reader is not shown of a year is said, and never counted as nothing', async () => {
    const reason = ['Whether a limit was passed is shown to whoever may see the sales.', 'يُعرض تجاوز الحد لمن يطّلع على المبيعات.'];
    const text = await read('/legal/audit/periods/9', { [`${COMPARISONS}/9`]: asked({ withheld: [{ what: 'registration_limits', needs: 'finance.view', reason: reason[0], reason_ar: reason[1] }] }) });
    assert.equal(times(text, reason[0]), 1);

    const none = asked({ period_counts: { total: 1, examined: 0, not_checked: 1, not_attempted: 0 }, periods: [asked()({ query: new URLSearchParams() }).data.periods[0]], findings: [] });
    const empty = await read('/legal/audit/periods/9', { [`${COMPARISONS}/9`]: none });
    assert.match(empty, /Duties with nothing on record\nThe period could not be compared\.\n/);
    assert.doesNotMatch(empty, /Duties with nothing on record\n0/, 'none is a figure, and nobody has one here');
});

test('a comparison the server carries goes on without its page, and says when it waits for somebody', async () => {
    const under = (over = {}) => ({ subject: 'withholding_tax', state: 'open', is_carried: true, findings: [], not_checked: [], periods: [], period_counts: { total: 8, examined: 2, not_checked: 0, not_attempted: 6 }, time: { spent_seconds: 40, left_seconds: 150 }, ...over });

    await read('/legal/audit/periods/9?going=1', { [`${COMPARISONS}/9`]: compared(under()) }, {}, (page) => {
        assert.match(page.text(), /Comparing: 2 of 8 periods done\.\nIt is worked out in the background and goes on when this page is closed\. It has worked for less than a minute so far\. At this pace it needs about 3 minutes more\./);
        assert.doesNotMatch(page.text(), /Carry on/);
        assert.ok(!page.asked.some(({ method }) => method === 'POST'), 'the page takes nothing forward');
    });

    let waits = true;
    await read('/legal/audit/periods/9', {
        [`${COMPARISONS}/9`]: () => compared(under({ waits_for_somebody: waits })),
        [`POST ${COMPARISONS}/9/passes`]: () => { waits = false; return { data: comparison(under()), meta: said }; },
    }, {}, async (page) => {
        assert.match(page.text(), /It stopped before it was done\./);
        await page.click('Carry on');
        assert.equal(page.asked.filter((one) => one.path.endsWith('/passes')).length, 1);
        assert.doesNotMatch(page.text(), /It stopped before it was done|Carry on/);
    });

    await read('/legal/audit?view=periods', { [COMPARISONS]: { data: [], meta: { ...said, ...law, may: may() } }, [`POST ${COMPARISONS}`]: { data: comparison(under()), meta: said }, [`${COMPARISONS}/9`]: compared(under()) }, {}, async (page) => {
        await page.click('Compare past periods');
        await page.fill('What to compare', 'duties');
        assert.doesNotMatch(page.text(), /How long is a period/, 'a law is asked about year by year');
        await page.fill('Up to', '2025-12-31');
        await page.fire(page.all('button').filter((button) => button.text() === 'Compare past periods').at(-1), 'click');
        assert.deepEqual(page.asked.find((one) => one.path === COMPARISONS && one.method === 'POST').body, { subject: 'duties', to: '2025-12-31' });
    });
});

test('a tax that agrees with its record is told beside one that does not, and one that was not settled gives its reason', async () => {
    const line = (over = {}) => ({ tax: 'corporate_income_tax', stands: 'on_record', beside: 'returns', reason: null, company: { id: 1, name: 'First Trading' }, jurisdiction: exampleland, ...over });
    const second = { id: 7, name: 'Second Trading' };
    const noRate = { code: 'x', en: 'No approved rule states a rate for this year.', ar: 'لا قاعدة معتمَدة تنص على نسبة لهذه السنة.' };
    const text = await read('/legal/audit/periods/9', { [`${COMPARISONS}/9`]: compared({
        subject: 'profit_tax', is_carried: true, period_frequency: 'financial_year', period_counts: { total: 3, examined: 2, not_checked: 1, not_attempted: 0 },
        periods: [
            { key: 'FY2023', start: '2022-07-01', end: '2023-06-30', state: 'not_checked', reason: noRate.en, reason_ar: noRate.ar, findings_count: 0, compared: { counts: { not_settled: 1 }, gaps: 0, taxes: [line({ stands: 'not_settled', beside: null, reason: noRate })] } },
            { key: 'FY2024', start: '2023-07-01', end: '2024-06-30', state: 'examined', reason: null, reason_ar: null, findings_count: 1, compared: { counts: {}, gaps: 0, taxes: [line(), line({ company: second, stands: 'differs' })] } },
            { key: 'FY2025', start: '2024-07-01', end: '2025-06-30', state: 'examined', reason: null, reason_ar: null, findings_count: 0, compared: { counts: {}, gaps: 0, taxes: [line({ stands: 'no_tax_came_out', beside: null }), line({ company: second, stands: 'not_settled', beside: null, reason: { code: 'y', en: 'Its books are not whole.', ar: 'دفاترها غير كاملة.' } })] } },
        ],
        findings: [differs({ finding_type: 'tax_on_record_differs_from_the_rules_of_then', affected_periods: ['FY2024'], evidence: [{ company_id: 7, jurisdiction_id: 3 }], figures: { tax_recorded: '500.000', tax_estimated: '412.500', difference: '87.500' } })],
        not_checked: [{ period_key: 'FY2023', unavailable_reason: 'x', reason: noRate.en, reason_ar: noRate.ar }],
    }) });

    assert.match(text, /Jul 0?1, 2023 – Jun 30, 2024\nSecond Trading, Exampleland\nThe amount on record differs from what the rules in force then give\.\n500\.000 ?KWD/, 'a financial year is known by its days, and the company is named where there are two');
    assert.match(text, /How the rest stood\nAmounts that agree say nothing about whether the return itself was right\./);
    assert.match(text, /Jun 30, 2024, First Trading, Exampleland\nIt agrees with the returns on record for the same days\./);
    assert.match(text, /Jun 30, 2025, First Trading, Exampleland\nThe rules in force then give no tax for these days, and none is on record\./);
    assert.match(text, /Second Trading, Exampleland\nIts books are not whole\./);
    assert.equal(times(text, noRate.en), 1, 'what a whole period lacks is said where it is listed');
    assert.doesNotMatch(text, /FY20/);
});

test('a finding, a comparison and the list of them open under the entity their address names', async () => {
    const there = lookingAtTheFirst({
        [ofTheSecond(FINDING)]: finding({ company: { id: 7, name: 'Second Trading', currency_code: 'AED' } }),
        [ofTheSecond(COMPARISONS)]: { data: [comparison()], meta: { ...said, ...law, may: may() } },
        [ofTheSecond(`${COMPARISONS}/9`)]: compared(),
    });
    const asksOnlyTheSecond = (page) => {
        const asked = page.asked.map(({ path }) => path).filter((path) => path.startsWith('/legal/entities/'));
        assert.ok(asked.length > 0 && asked.every((path) => path.startsWith('/legal/entities/2/')), asked.join('\n'));
    };

    assert.match(await read('/legal/audit/findings/1?entity=2&company=7', there, {}, (page) => {
        asksOnlyTheSecond(page);
        assert.ok(page.all('a').some((link) => link.props.href === '/legal/audit/checks/payment_status?entity=2&company=7'), 'the way back is to the same books');
    }), /It is marked paid and 40\.500 is still owed\./);

    assert.match(await read('/legal/audit/periods/9?entity=2&company=7', there, {}, asksOnlyTheSecond), /Past periods compared\n5\n/);

    await read('/legal/audit?view=periods&entity=2&company=7', there, {}, (page) => {
        asksOnlyTheSecond(page);
        assert.ok(page.all('a').some((link) => link.props.href === '/legal/audit/periods/9?entity=2&company=7'));
    });
});

/* ── In Arabic, and what no page here may say ─────────────────────────────────────────── */

const everyPage = [
    ['/legal/audit', { [BOOKS]: books({ withheld: [{ check: 'x', title: 'Owners', title_ar: 'الملاك' }] }) }],
    ['/legal/audit?view=years', { [BOOKS]: books(), [SWEEPS]: runs([back()]), [`${SWEEPS}/50`]: wholeRun() }],
    ['/legal/audit?view=periods', { [COMPARISONS]: { data: [comparison()], meta: { ...said, ...law, may: may() } } }],
    ['/legal/audit/years/2025', { [SWEEPS]: runs([back()]), [`${SWEEPS}/50`]: wholeRun() }],
    ['/legal/audit/checks/payment_status?year=2025', { [`${BOOKS}/findings`]: list([line(1), line(2)]) }],
    ['/legal/audit/findings/1', { [FINDING]: finding() }],
    ['/legal/audit/periods/9', { [`${COMPARISONS}/9`]: compared() }],
    ['/legal/audit/periods/9?period=2024', { [`${COMPARISONS}/9`]: asked() }],
];

test('every page reads in Arabic, with its figures whole', async () => {
    for (const [path, answers] of everyPage) {
        const text = await read(path, answers, { locale: 'ar' }, (page) => assert.deepEqual(page.driftingFigures(), [], path));

        assert.match(text, /[\u0600-\u06ff]/, path);
        assert.doesNotMatch(text, /legal\.audit\.|undefined|NaN/, path);
        assert.doesNotMatch(text, /\b(the|is|of|was|and)\b/, `${path} has a sentence that was never written in Arabic`);
        assert.doesNotMatch(text, /[\u0660-\u0669]/, `${path} mixes two sets of digits`);
    }
});

test('no page calls the books audited, clean or compliant', async () => {
    const clean = books({ open: 0, urgent: 0, new: 0, explained: 0, checks: checks.map((row) => (row.state === 'found' ? check(row.check) : row)) });

    for (const [path, answers] of [...everyPage, ['/legal/audit', { [BOOKS]: clean }]]) {
        const english = await read(path, answers);
        assert.doesNotMatch(english, /\b(audited|compliant|compliance status|certified|clean|all clear|in order)\b/i, path);
        assert.match(english, /not an audit opinion/i, `${path} says what it is not`);
    }
});
