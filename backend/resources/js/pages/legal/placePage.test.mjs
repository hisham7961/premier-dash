/*
 * The page of one place: the exchange rates its authority publishes, read, corrected and decided on.
 * Every place, text and rate is invented.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../testing/openPage.mjs';
import { legalEntities } from '../../testing/legal.mjs';
import { worded } from '../../testing/legalDuty.mjs';

const RATES = '/legal/jurisdictions/1/exchange-rates';
const READS = ['legal.view'];
const KEEPS = ['legal.view', 'legal.manage_jurisdictions'];
const DECIDES = ['legal.view', 'legal.approve_rules'];

const place = {
    data: {
        id: 1, code: 'KW', name: 'Example Land', name_ar: 'بلد المثال', level_name: worded('country', 'Country', 'دولة'), parent_id: null,
        currency_code: 'KWD', timezone: 'Asia/Kuwait', fiscal_year_start_month: null, fiscal_year_start_day: null, notes: null,
        is_active: true, switched_off: null, children: [], lineage: [{ id: 1, name: 'Example Land', name_ar: 'بلد المثال' }], authorities: [],
    },
    meta: { dependents: { records_total: 1, knowledge_total: 0 }, authority_kinds: [] },
};
const law = {
    data: {
        topics: [], summary: { in_force: 0, of: 14, in_preparation: 0, invented: 0 }, published: null,
        support: { ...worded('none', 'Nothing on record', 'لا شيء مسجَّل'), means: worded('none', 'Nobody has written its law down.', 'لم يكتب أحد قانونه.') },
    },
};

const rate = (over = {}) => ({
    of_amount: '100', of_currency: 'USD', in_amount: '30.75', in_currency: 'KWD', holds_from: '2026-12-01', holds_to: '2026-12-31',
    said: { en: '100 USD = 30.75 KWD from 1 Dec 2026 to 31 Dec 2026', ar: '100 USD = 30.75 KWD من 1 ديسمبر 2026 إلى 31 ديسمبر 2026' }, ...over,
});
const list = (over = {}) => ({
    id: 7, state: worded('proposed', 'Waiting for a decision', 'بانتظار القرار'), rates: [rate()],
    text: { source_version_id: 31, source_id: 21, name: 'Example customs rates', name_ar: 'أسعار الجمارك التجريبية', version: 'December 2026', is_accepted: true, was_compared: true },
    source_locator: 'Table 2', recorded_by: 'Example officer', recorded_at: '2026-12-01T08:00:00+00:00', decided_by: null, decided_at: null, decision_note: null,
    withdrawn_by: null, withdrawn_at: null, withdrawn_because: null, request: null, ...over,
});
const lists = (rows, over = {}) => ({ data: rows, meta: { jurisdiction: { id: 1 }, total: rows.length, page: 1, per_page: 20, pages: 1, ...over } });

async function visit(rows, { answers = {}, permissions = READS, locale = 'en' } = {}, look = () => {}) {
    const page = await openPage('/legal/jurisdictions/1', { permissions, locale, answers: {
        '/legal/entities': legalEntities(), '/legal/jurisdictions/1': place, '/legal/jurisdictions/1/coverage': law,
        '/legal/rules/in-force': { data: { governing: [], ambiguous: [] } }, '/legal/jurisdictions/1/forms-of-company': { data: { forms: [], unsettled: [] } },
        '/legal/jurisdictions/1/rule-research': { data: [], meta: { may_ask: false, no_model: null, texts: [], subjects: [] } },
        '/legal/jurisdictions/1/source-searches': { data: [], meta: { may_ask: false, missing: [], needs: null, total: 0, page: 1, per_page: 10, pages: 1 } },
        '/legal/jurisdictions/1/discoveries': { data: [], meta: { may_ask: false, subjects: [], sites: [], total: 0, current_page: 1, per_page: 10, last_page: 1 } },
        [RATES]: Array.isArray(rows) ? lists(rows) : rows, ...answers,
    } });
    try {
        await look(page);

        return page.text();
    } finally {
        page.close();
    }
}

const sent = (page, method) => page.asked.filter((request) => request.method === method).at(-1);
/** The button of an open dialog, which says the same as the one that opened it. */
const confirm = (page, label) => page.fire(page.all('footer').flatMap((footer) => footer.all('button')).find((one) => one.text() === label), 'click');

test('the rates an authority publishes are shown as printed, with their text and who decided', async () => {
    const used = list({ state: worded('approved', 'In use', 'مستخدم'), decided_by: 'Example reviewer', decided_at: '2026-12-02T08:00:00+00:00' });
    const text = await visit([used], {}, (page) => {
        assert.ok(page.all('a').some((link) => link.props.href === '/legal/sources/21'), 'the text opens');
        assert.ok(!page.text().includes('Record exchange rates'), 'a reader writes nothing');
        assert.ok(!page.text().includes('Take back'));
    });

    assert.match(text, /Exchange rates it publishes\nUsed only where a rule asks for the rate the authority publishes\./);
    assert.match(text, /Example customs rates December 2026/);
    assert.match(text, /100 USD = 30\.75 KWD from 1 Dec 2026 to 31 Dec 2026/);
    assert.match(text, /Found at Table 2/);
    assert.match(text, /Recorded by Example officer/);
    assert.match(text, /Approved by Example reviewer/);
    assert.match(text, /In use/);
});

test('with no rates on record a reader is shown nothing, and whoever keeps the place what that means', async () => {
    assert.ok(!(await visit([])).includes('Exchange rates it publishes'));
    assert.match(await visit([], { permissions: KEEPS }), /None is on record\. A sale in another currency has no figure where a rule asks for the rate the authority publishes\./);
});

test('a waiting list says what stands before its approval, and is corrected as a whole', async () => {
    const waiting = list({ text: { ...list().text, was_compared: false } });

    await visit([waiting], { permissions: KEEPS, answers: { [`PUT ${RATES}/7`]: { data: list() } } }, async (page) => {
        assert.match(page.text(), /Nobody has compared the text with its original yet\. That comes before the approval\./);
        assert.ok(!page.text().includes('Approve'), 'who keeps the places does not decide');

        await page.click('Correct Example customs rates December 2026');
        await page.fill('Is worth', '30.80');
        await page.fill('Currency', 'usd');
        await confirm(page, 'Save');

        const { path, body } = sent(page, 'PUT');
        assert.equal(path, `${RATES}/7`);
        assert.equal(body.legal_source_version_id, 31);
        assert.deepEqual(body.rates, [{ of_amount: '100', of_currency: 'USD', in_amount: '30.80', in_currency: 'KWD', holds_from: '2026-12-01', holds_to: '2026-12-31' }]);
    });
});

test('a list is approved, refused with a reason, and one in use taken back with a reason', async () => {
    const answers = { [`POST ${RATES}/7/approve`]: { data: list() }, [`POST ${RATES}/7/refuse`]: { data: list() }, [`POST ${RATES}/7/withdraw`]: { data: list() } };

    await visit([list()], { permissions: DECIDES, answers }, async (page) => {
        await page.click('Approve the rates of Example customs rates December 2026');
        await confirm(page, 'Approve');
        assert.equal(sent(page, 'POST').path, `${RATES}/7/approve`);

        await page.click('Refuse the rates of Example customs rates December 2026');
        await page.fill('Why', 'It is the table of November.');
        await confirm(page, 'Refuse');
        assert.deepEqual([sent(page, 'POST').path, sent(page, 'POST').body], [`${RATES}/7/refuse`, { reason: 'It is the table of November.' }]);
    });

    await visit([list({ state: worded('approved', 'In use', 'مستخدم') })], { permissions: DECIDES, answers }, async (page) => {
        await page.click('Take back the rates of Example customs rates December 2026');
        await page.fill('Why', 'A figure was misread.');
        await confirm(page, 'Take back');
        assert.deepEqual([sent(page, 'POST').path, sent(page, 'POST').body], [`${RATES}/7/withdraw`, { reason: 'A figure was misread.' }]);
    });
});

test('a long list opens with its first rates, and earlier lists are a page further', async () => {
    const months = Array.from({ length: 8 }, (_, at) => rate({ said: { en: `rate number ${at + 1}`, ar: `سعر رقم ${at + 1}` } }));

    await visit(lists([list({ rates: months })], { total: 25, pages: 2 }), {}, async (page) => {
        assert.ok(!page.text().includes('rate number 6'));
        await page.click('Show 3 more rates');
        assert.match(page.text(), /rate number 8/);

        await page.click('Next');
        assert.equal(page.asked.filter(({ path }) => path === RATES).at(-1).query.get('page'), '2');
    });
});

test('in Arabic no figure of a rate drifts away from its currency', async () => {
    await visit([list()], { locale: 'ar', permissions: KEEPS }, (page) => {
        assert.deepEqual(page.driftingFigures(), []);
        assert.match(page.text(), /أسعار الصرف التي تنشرها/);
    });
});

test('a place whose law does not answer is corrected and switched off all the same', async () => {
    const broken = { '/legal/jurisdictions/1/coverage': () => new Response('{}', { status: 500 }) };
    const acts = (page) => page.all('button').map((piece) => piece.text());

    const text = await visit([], { answers: broken, permissions: KEEPS }, (page) => {
        for (const act of ['Correct', 'Switch off']) assert.equal(acts(page).filter((one) => one === act).length, 1, act);
    });
    assert.match(text, /Try again/);
    await visit([], { answers: broken }, (page) => assert.ok(!acts(page).includes('Switch off')));
    await visit([], { permissions: KEEPS }, (page) => assert.equal(acts(page).filter((one) => one === 'Switch off').length, 1, 'and once where the law answers'));
});
