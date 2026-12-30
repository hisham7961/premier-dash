/*
 * What to buy: decided for the quantity on the page, asked for where a second person has to approve
 * it, and answered for what was read and nothing else.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../testing/openPage.mjs';
import { offers, press, written } from '../testing/visit.mjs';

const [READ, MOVED] = ['a'.repeat(64), 'b'.repeat(64)];
const DECIDE = 'POST /analytics/reorder/decisions';

const suggestion = (over = {}) => ({
    product_id: 42, company_id: 1, product: 'Example Hand Gel 50ml', risk: 'critical', actionable: true, unit: null, on_hand: '50.000', cover_days: 10, reorder_point: '96.774',
    suggested_quantity: '46.774', depletion_date: '2026-12-28', estimated_cost: '70.161', cost_currency: 'KWD', reason: null, reason_ar: null, warnings: [],
    decision: null, decision_moved: null, waiting: null, ...over,
});
const stands = (over = {}) => ({
    status: 'approved', note: 'Call them', reference: 'LOCAL-77', decided_against: { quantity: '46.774' }, decided_by_name: 'Amal', decided_at: '2026-12-20T06:00:00+00:00', ...over,
});
const asks = (over = {}) => ({
    id: 75, operation: 'inventory.reorder.approve', subject_id: 42, status: 'pending', payload_digest: READ, summary: null, requested_by: 'Amal', requested_at: '2026-12-20T06:00:00+00:00',
    request_note: 'For the autumn', is_mine: false, may_decide: true, may_withdraw: true, needs_somebody_else: false, why_not_yours: null,
    asked: { unit: null, decision: 'approved', quantity: '46.774', reference: null }, ...over,
});
const REFUSED = { message: 'Nothing was changed.', message_ar: 'لم يتغيّر شيء.', problems: ['digest_mismatch'], details: [{ code: 'digest_mismatch', en: 'What you were shown has changed since.', ar: 'تغيّر ما عُرض عليك.' }] };
const refused = () => new Response(JSON.stringify(REFUSED), { status: 422 });

/** The page with this suggestion on it, and with the other one once something was sent and it is read again. */
async function withRow(first, then, answer, look, { takesTwo = false, mayDecide = true, ...options } = {}) {
    const list = (row) => ({ data: [row], meta: { risks: ['critical'], by_risk: { critical: 1 }, products_asked: 1, recommendations: 1, actionable: 1, can_decide: mayDecide, needs_somebody_else: takesTwo } });
    let sent = false;
    const page = await openPage('/reorder', { ...options, answers: {
        '/analytics/metrics': { data: [], meta: {} }, '/kpis/definitions': { data: [], meta: {} },
        '/analytics/reorder': () => list(sent ? then : first),
        [DECIDE]: () => { sent = true; return typeof answer === 'function' ? answer() : answer; },
    } });

    try {
        await look(page);
    } finally {
        page.close();
    }
}
const readings = (page) => page.asked.filter(({ method, path }) => method === 'GET' && path === '/analytics/reorder').length;

test('what is decided is the quantity on the page, and it stands with who decided it', async () => {
    await withRow(suggestion(), suggestion({ decision: stands() }), { data: { waiting: null } }, async (page) => {
        await page.click('Decide to buy');
        assert.deepEqual(written(page), [[DECIDE, { company: 1, product: 42, status: 'approved', against_quantity: '46.774' }]]);
        assert.match(page.text(), /Approved to buy 46\.774\n?Amal, Dec 20, 2026\n?Reference: LOCAL-77\n?Call them/);
    });
});

test('what was approved is ordered at the quantity it was approved for, whatever is suggested since', async () => {
    const moved = suggestion({ suggested_quantity: '86.774', decision: stands(), decision_moved: { now: '86.774' } });

    await withRow(moved, moved, { data: { waiting: null } }, async (page) => {
        assert.match(page.text(), /The suggestion is now 86\.774\./);

        await page.click('Mark as ordered');
        await page.fill('Your reference', 'PO-10');
        await press(page, 'Mark as ordered');
        assert.deepEqual(written(page), [[DECIDE, { company: 1, product: 42, status: 'ordered', against_quantity: '46.774', reference: 'PO-10' }]]);
    });
});

test('where two have to agree it is asked for, and whoever asked takes it back', async () => {
    const mine = suggestion({ waiting: asks({ is_mine: true, may_decide: false, needs_somebody_else: true }) });

    await withRow(suggestion(), mine, { data: { waiting: mine.waiting } }, async (page) => {
        assert.match(page.text(), /It is decided once somebody else approves it\./);
        assert.deepEqual(offers(page, 'Ask to buy it', 'Mark as ordered'), ['Ask to buy it']);

        await page.click('Ask to buy it');
        assert.match(page.text(), /Waiting for approval to buy 46\.774/);
        assert.deepEqual(offers(page, 'Approve', 'Refuse', 'Withdraw'), ['Withdraw']);

        await page.click('Withdraw');
        assert.deepEqual(written(page)[1], [DECIDE, { company: 1, product: 42, status: 'cleared' }]);
    }, { takesTwo: true });
});

test('a request that moved is read again with the reason beside it, and the next answer is to what stands now', async () => {
    const then = suggestion({ suggested_quantity: '86.774', waiting: asks({ payload_digest: MOVED, asked: { unit: null, decision: 'approved', quantity: '86.774', reference: null } }) });

    await withRow(suggestion({ waiting: asks() }), then, refused, async (page) => {
        await page.click('Approve');
        assert.equal(readings(page), 2);
        assert.match(page.text(), /Waiting for approval to buy 86\.774/);
        assert.match(page.text(), /What you were shown has changed since\./);

        await page.click('Approve');
        assert.deepEqual(written(page).map(([, { seen_digest: seen }]) => seen), [READ, MOVED]);
    }, { takesTwo: true });
});

test('what is refused in the form is what was read when it was opened', async () => {
    const then = suggestion({ waiting: asks({ payload_digest: MOVED }) });

    await withRow(suggestion({ waiting: asks() }), then, refused, async (page) => {
        await page.click('Refuse');
        await page.fill('Why, for whoever asked', 'Too much');
        await press(page, 'Refuse');
        await press(page, 'Refuse');

        assert.equal(readings(page), 3, 'the page beneath is read again each time');
        assert.deepEqual(written(page), Array(2).fill([DECIDE, { company: 1, product: 42, status: 'rejected', note: 'Too much', seen_digest: READ }]));
    }, { takesTwo: true });
});

test('the form that refuses a request names the product and what was asked for it', async () => {
    await withRow(suggestion({ waiting: asks() }), null, null, async (page) => {
        await page.click('Refuse');
        assert.match(page.text(), /Refuse this request\s+Example Hand Gel 50ml\s+[^\n]*46\.774[^\n]*\s+Why, for whoever asked/);
    });
});

test('a reader who may not decide sees that something waits, what is missing, and nothing to press', async () => {
    const missing = 'It needs the permission “Decide on reorder recommendations”.';
    const theirs = suggestion({ waiting: asks({ asked: null, request_note: null, may_decide: false, may_withdraw: false, why_not_yours: { en: missing, ar: 'يحتاج إلى صلاحية.' } }) });

    await withRow(theirs, theirs, null, async (page) => {
        assert.ok(page.text().includes(missing));
        assert.doesNotMatch(page.text(), /For the autumn|approval to buy 46/);
        assert.deepEqual(offers(page, 'Approve', 'Refuse', 'Withdraw', 'Decide to buy', 'Ask to buy it'), []);
    }, { mayDecide: false, takesTwo: true });
});

test('in Arabic what waits reads in Arabic and its figures stand still', async () => {
    await withRow(suggestion({ waiting: asks() }), null, null, async (page) => {
        assert.match(page.text(), /بانتظار الموافقة على شراء 46\.774/);
        assert.doesNotMatch(page.text(), /reorder\.|legal\.approval/);
        assert.deepEqual(page.driftingFigures(), []);
    }, { locale: 'ar', takesTwo: true });
});
