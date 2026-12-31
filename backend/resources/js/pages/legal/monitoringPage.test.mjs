/*
 * What the center looks at by itself: what the last looks came to, and one subject look by look.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../testing/openPage.mjs';
import { legalEntities } from '../../testing/legal.mjs';
import { inOrder } from '../../testing/visit.mjs';
import { found, gap, lookAt, looks, subjectRow, subjects } from '../../testing/legalMonitoring.mjs';

const refused = (status) => () => new Response(JSON.stringify({ message: 'Refused' }), { status });

async function read(answer, { answers = {}, look = () => {}, path = '/legal/monitoring', ...options } = {}) {
    const page = await openPage(path, {
        permissions: ['legal.view'], ...options,
        answers: { '/legal/entities': legalEntities(), '/legal/monitoring/subjects': answer, ...answers },
    });
    try {
        await look(page);

        return page.text();
    } finally {
        page.close();
    }
}

const about = (subject) => `/legal/monitoring?subject=${subject}`;

test('the page counts the subjects where something was found, and says which looks were not whole', async () => {
    const text = await read(subjects([
        subjectRow('regulatory_changes'),
        subjectRow('sales', { last: null }),
        subjectRow('missing_invoices', { cadence: 'weekly', next: '2026-12-26', last: lookAt({ findings: [found(), found({ id: 8, what: 'purchases_wait_for_their_bill', how_many: 2, how_many_new: 2 })] }) }),
        subjectRow('financial_readiness', { cadence: 'monthly', last: lookAt({ subject: 'financial_readiness', not_looked: [gap()] }) }),
        subjectRow('annual_audit', { cadence: 'annual', last: lookAt({ subject: 'annual_audit', state: 'failed' }) }),
    ]));

    assert.match(text, /Subjects where something was found Last look, Dec 22, 2026\n1\nOut of 5 that are watched\n1 look did not finish\n1 look could not see everything\n1 subject has not been looked at yet\nPaid research is turned off/);
    assert.match(text, /Missing invoices\s*Every week\nConfirmed orders with no invoice: 12, 3 of them new\s*Goods received with no bill: 2, all new/);
    // Whose turn it is on a day to come is said once, under that day.
    assert.match(text, /Next look\nDec 23, 2026\n[^\n]*Sales[^\n]*\nDec 26, 2026\nMissing invoices/);
    // What did not finish is read first, then what could not see everything; what nobody looked at yet is one line of names.
    inOrder(text, 'Annual audit', 'Did not finish', 'Financial readiness', 'Missing invoices', 'Nothing found', 'Changes in the law', 'Not looked at yet', 'Sales');
});

test('where the looks are of different days each says its own day, what is in order as well, and none the day of the next one', async () => {
    const calm = (subject, day) => subjectRow(subject, { last: lookAt({ subject, started_at: `${day}T15:00:00+00:00` }) });
    const rows = [
        subjectRow('annual_audit', { cadence: 'annual', last: lookAt({ subject: 'annual_audit', state: 'failed', started_at: '2026-12-15T15:00:00+00:00' }) }),
        subjectRow('missing_invoices', { cadence: 'weekly', last: lookAt({ findings: [found()] }) }),
        calm('financial_readiness', '2026-12-01'), calm('regulatory_changes', '2026-12-22'), calm('sales', '2026-12-22'),
    ];
    const text = await read(subjects(rows));

    assert.match(text, /Annual audit\s*Every year, Dec 15, 2026\nDid not finish/);
    assert.match(text, /Missing invoices\s*Every week, Dec 22, 2026\n/);
    assert.match(text, /\nNothing found, Dec 22, 2026\nChanges in the law\nSales\nNothing found, Dec 0?1, 2026\nFinancial readiness\n/);
    assert.doesNotMatch(text, /Subjects where something was found Last look/, 'no one day is that of them all');

    const alike = await read(subjects([calm('regulatory_changes', '2026-12-22'), calm('sales', '2026-12-22')]));
    assert.match(alike, /Subjects where something was found Last look, Dec 22, 2026\n/);
    assert.match(alike, /\nNothing found ?2\nChanges in the law\nSales\n/, 'a day they share is said once, over them');

    // Two days are enough for each to need its own, in either language.
    const two = subjects([rows[0], ...rows.slice(3)]);
    assert.match(await read(two), /Annual audit\s*Every year, Dec 15, 2026\nDid not finish[\s\S]*\nNothing found, Dec 22, 2026\nChanges in the law\nSales\n/);
    const arabic = await read(two, { locale: 'ar', look: (page) => assert.deepEqual(page.driftingFigures(), []) });
    assert.match(arabic, /التدقيق السنوي\s*كل سنة، 15 ديسمبر 2026\nلم يكتمل[\s\S]*\nلم يُعثر على شيء، 22 ديسمبر 2026\nتغييرات القانون\nالمبيعات\n/);
});

test('nothing found is said only of a look that finished, and never without what it could not see', async () => {
    const text = await read(subjects([
        subjectRow('regulatory_changes', { last: lookAt({ subject: 'regulatory_changes', state: 'failed' }) }),
        subjectRow('sales', { last: lookAt({ subject: 'sales', state: 'refused' }) }),
        subjectRow('financial_readiness', { last: lookAt({ subject: 'financial_readiness', not_looked: [gap(), gap()] }) }),
        subjectRow('missing_invoices', { last: lookAt({ found: 2, findings: [], findings_withheld: 2 }) }),
    ]));

    assert.match(text, /Changes in the law\s*Every day\nDid not finish/);
    assert.match(text, /Sales\s*Every day\nWas not allowed to run/);
    assert.match(text, /Financial readiness\s*Every day\nNothing found\s*2 things could not be looked at/);
    // What a reader may not see is not nothing.
    assert.match(text, /Missing invoices\s*Every day\n2 findings are withheld from you/);
    // On its line and on its bead alike.
    assert.equal(text.match(/Nothing found/g).length, text.match(/Nothing found[\s.]*2 things could not be looked at/g).length);
});

test('a subject opens on its last look: what it found and where that is, what it missed and who was told', async () => {
    const last = lookAt({ findings: [found()], left_out: [gap({ why: { code: 'the_company_is_not_active', en: 'The company is not active in Odoo.', ar: 'الشركة غير نشطة في Odoo.' } })], told: { notices: 4, people: 2, attempts: 3, receipts: 1, by_channel: {} } });
    const before = lookAt({ id: 5, started_at: '2026-12-15T15:00:00+00:00' });
    const text = await read(subjects([subjectRow('missing_invoices', { cadence: 'weekly', next: '2026-12-26', last })]), {
        path: about('missing_invoices'), answers: { '/legal/monitoring/runs': looks([last, before], 61) },
        look: (page) => {
            const { query } = page.asked.at(-1);
            assert.deepEqual([query.get('entity'), query.get('subject')], ['1', 'missing_invoices']);
            assert.ok(page.all('a').some((a) => a.props.href === '/orders' && /^Confirmed orders with no invoice: 12, 3 of them new$/.test(a.text())));
        },
    });

    assert.match(text, /Everything that is watched\nEvery week, the next look is on Dec 26, 2026\nWhat it found Last look, Dec 22, 2026\nConfirmed orders/);
    assert.match(text, /What it could not see\nFirst company: The company is not active in Odoo\./);
    // Written, tried and arrived are three counts, and none of them stands for another.
    assert.match(text, /Who was told\nPeople told\n2\nNotices written\n4\nAttempts to deliver\n3\nDeliveries confirmed\n1/);
    assert.match(text, /About this look\nStarted\nDec 22, 2026.*\nWhy it ran\nOn schedule\nHow it ended\nFinished\nBooks it read\nFirst company/);
    assert.match(text, /Earlier looks\s*The latest 2 of 61 looks\.\s*Dec 15, 2026\s*Nothing found[^]*No notice was written\./);
    // Whether a model was asked belongs to the look that could have asked one.
    assert.doesNotMatch(text, /Paid research/);
});

test('a company the reader may not name is counted and not named', async () => {
    const last = lookAt({ companies_read_count: 3, not_looked: [gap({ company: null, is_company_withheld: true })] });
    const text = await read(subjects([subjectRow('missing_invoices', { last })]), { path: about('missing_invoices'), answers: { '/legal/monitoring/runs': looks([last]) } });

    assert.match(text, /Books it read\nFirst company, 2 more withheld from you/);
    assert.match(text, /What it could not see\nA company withheld from you: Orders have never been read/);
});

test('a look that did not finish says that nothing is known, and not that nothing was found', async () => {
    const last = lookAt({ state: 'failed', finished_at: null, why: { code: 'it_did_not_finish', en: 'It stopped before it finished. Nothing it would have found is known.', ar: 'توقف قبل أن يكتمل.' } });
    const text = await read(subjects([subjectRow('missing_invoices', { last })]), { path: about('missing_invoices'), answers: { '/legal/monitoring/runs': looks([last]) } });

    assert.match(text, /What it found Last look[^\n]*\nIt stopped before it finished\. Nothing it would have found is known\.\n[^]*Who was told/);
    assert.doesNotMatch(text, /Nothing found/);
});

test('statuses worked out again say how many of them moved', async () => {
    const again = (over) => lookAt({ subject: 're_evaluation', cause: { code: 'rule_change', en: 'A rule was put in force or taken back', ar: 'بدأ العمل بقاعدة أو سُحبت' }, ...over });
    const text = await read(subjects([subjectRow('sales')]), {
        path: about('re_evaluation'),
        answers: { '/legal/monitoring/runs': looks([again({ touched: [{ kind: 'legal_obligation', id: 4 }, { kind: 'legal_obligation', id: 6 }] }), again({ id: 3 })]) },
    });

    assert.match(text, /^[^]*Statuses worked out again\n[^]*What it found[^\n]*\n2 statuses were worked out again and moved/);
    assert.match(text, /Why it ran\nA rule was put in force or taken back/);
    assert.match(text, /Earlier looks\nDec 22, 2026\s*Every status was worked out again and none moved/);
});

test('one is opened from the list and left again, and a subject nobody knows shows the list', async () => {
    const answers = { '/legal/monitoring/runs': looks([]) };
    await read(subjects([subjectRow('sales')]), {
        answers,
        look: async (page) => {
            await page.click('Sales');
            assert.equal(page.where().query.subject, 'sales');
            assert.match(page.text(), /Nobody has looked at this yet/);
            await page.click('Everything that is watched');
            assert.equal(page.where().query.subject, undefined);
            assert.match(page.text(), /What is watched/);
        },
    });

    assert.match(await read(subjects([subjectRow('sales')]), { path: about('weather') }), /Subjects where something was found[^]*What is watched/);
});

test('an entity for which nothing is watched says why, and is not shown as one where nothing was found', async () => {
    const text = await read(subjects([subjectRow('sales', { next: null, last: null })], { is_watched: false }));

    assert.match(text, /Nothing is watched for this entity\nIt is planned or has been wound up, so no look is scheduled\./);
    assert.doesNotMatch(text, /Subjects where something was found/);
});

test('how often is changed only by whoever may, and a refusal and a failure are told apart', async () => {
    assert.doesNotMatch(await read(subjects([subjectRow('sales')])), /Change how often/);
    assert.match(await read(subjects([subjectRow('sales')], { may_change: true })), /Change how often/);
    assert.match(await read(refused(403)), /You do not have the permission this page needs/);
    assert.match(await read(refused(500)), /Try again/);
});

test('in Arabic the monitoring is Arabic, with Western digits that stay where they belong', async () => {
    const last = lookAt({ findings: [found()], not_looked: [gap()] });
    const arabic = { locale: 'ar', look: (page) => assert.deepEqual(page.driftingFigures(), []) };
    const list = await read(subjects([subjectRow('missing_invoices', { cadence: 'weekly', next: '2026-12-26', last })]), arabic);
    const one = await read(subjects([subjectRow('missing_invoices', { cadence: 'weekly', next: '2026-12-26', last })]), { ...arabic, path: about('missing_invoices'), answers: { '/legal/monitoring/runs': looks([last]) } });

    assert.match(list, /طلبات مؤكدة بلا فاتورة: 12، منها 3 جديدة\s*أمر واحد تعذّر فحصه/);
    assert.match(one, /كل أسبوع، الفحص القادم في 26 ديسمبر 2026/);
    for (const text of [list, one]) {
        assert.doesNotMatch(text, /[٠-٩]/);
        assert.doesNotMatch(text.replace(/First (Trading( Company)?|company)|Odoo/g, ''), /[A-Za-z]{4,}/);
    }
});
