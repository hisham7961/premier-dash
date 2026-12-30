/*
 * What a person was told, and what they are to be told of.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../testing/openPage.mjs';
import { legalEntities } from '../testing/legal.mjs';
import { lookAt, looks, subjectRow, subjects } from '../testing/legalMonitoring.mjs';

const refused = (status, body = {}) => () => new Response(JSON.stringify({ message: 'Refused', ...body }), { status });

const notice = (over = {}) => ({
    id: 7, type: 'legal_deadline_approaching', severity: 'warning',
    title: 'موعد يقترب', title_en: 'A date comes closer', title_ar: 'موعد يقترب',
    body: 'المتبقي 7 أيام.', body_en: '7 days are left.', body_ar: 'المتبقي 7 أيام.',
    data: {}, deep_link: '/legal/status/3?entity=1', company_id: null, legal_entity_id: 1, level: 1,
    needs_answer: false, acknowledged_at: null, acknowledged_by: null, read_at: null, created_at: '2026-12-22T08:15:00+00:00', ...over,
});
const feed = (rows, over = {}) => ({ data: rows, meta: { total: rows.length, unread: rows.filter((row) => !row.read_at).length, per_page: 50, current_page: 1, last_page: 1, ...over } });

const alert = (over = {}) => ({
    type: 'large_order', name: 'Large order confirmed', name_ar: 'طلب كبير مؤكد', description: 'A sales order above the amount you set.', description_ar: 'طلب بيع يتجاوز المبلغ الذي تحدده.',
    configurable: true, thresholds: ['threshold_amount', 'threshold_currency'], rule: null, enabled: true, ...over,
});
const WAYS = [
    { key: 'in_app', name: 'In the app', name_ar: 'داخل التطبيق', available: true, reason: null, reason_ar: null },
    { key: 'email', name: 'E-mail', name_ar: 'البريد الإلكتروني', available: false, reason: 'No mail service is connected.', reason_ar: 'لا توجد خدمة بريد موصولة.' },
];
const alerts = (rows, channels = WAYS) => ({ data: rows, meta: { default_quiet_hours: { start: '22:00', end: '07:00' }, push_available: false, channels } });

async function read(answers, { look = () => {}, ...options } = {}) {
    const page = await openPage('/notifications', { answers: { 'POST /notifications/read': { data: { marked_read: 1 } }, ...answers }, ...options });
    try {
        await look(page);

        return page.text();
    } finally {
        page.close();
    }
}

const told = (rows, options, over) => read({ '/notifications': feed(rows, over) }, options);
const sent = (page) => page.asked.filter(({ method }) => method !== 'GET');
const rulesOf = async (page) => page.click('Alert rules');
const submit = (page) => page.fire(page.all('form')[0], 'submit');

test('a notice opens the page it is about, and opening it is reading it', async () => {
    const about = lookAt({ subject: 'sales' });

    await read({
        '/notifications': feed([notice({ title_en: 'Sales', deep_link: '/legal/monitoring?entity=1&subject=sales' })]),
        '/legal/entities': legalEntities(), '/legal/monitoring/subjects': subjects([subjectRow('sales', { last: about })]), '/legal/monitoring/runs': looks([about]),
    }, {
        look: async (page) => {
            await page.click('Sales');
            assert.deepEqual(sent(page).map(({ path, body }) => [path, body]), [['/notifications/read', { ids: [7] }]]);
            assert.equal(page.where().fullPath, '/legal/monitoring?entity=1&subject=sales');
            assert.match(page.text(), /Last look, Dec 22, 2026/);
        },
    });
});

test('a notice about a company that is not selected brings that company into view', async () => {
    const about = lookAt({ subject: 'sales' });
    const companies = [{ id: 1, name: 'First Trading' }, { id: 2, name: 'Second Trading' }];
    const follow = (over, event) => read({
        '/auth/me': { user: { id: 1, name: 'Test reader', is_owner: true, permissions: [], security: { must_change_password: false, two_factor_enabled: true }, preferences: { locale: 'en' }, companies, selected_company_ids: [1] } },
        '/notifications': feed([notice({ title_en: 'Sales', deep_link: '/legal/monitoring?entity=1&subject=sales', ...over })]),
        '/legal/entities': legalEntities(), '/legal/monitoring/subjects': subjects([subjectRow('sales', { last: about })]), '/legal/monitoring/runs': looks([about]),
    }, {
        look: async (page) => {
            const { useFilterStore } = await import('../stores/filters.js');
            const { useUiStore } = await import('../stores/ui.js');
            await page.fire(page.all('a').find((link) => link.text().includes('Sales')), 'click', event);
            found.push({
                selected: useFilterStore().companies, said: useUiStore().toasts.map(({ message }) => message),
                asked: page.asked.findLast(({ path }) => path === '/legal/monitoring/runs')?.query.getAll('companies[]').join(),
                stored: page.asked.some(({ path }) => path === '/companies/selection'),
            });
        },
    });
    const found = [];
    await follow({ companies: [2] });
    await follow({ companies: [1, 2] });
    await follow({ companies: [] });
    // In another tab: what this one shows stays as it is.
    await follow({ companies: [2] }, { ctrlKey: true });

    const [elsewhere, among, nobodys, inAnotherTab] = found;
    assert.deepEqual(elsewhere, { selected: [2], said: ['Now showing Second Trading'], asked: '2', stored: false });
    for (const kept of [among, nobodys]) assert.deepEqual(kept, { selected: [1], said: [], asked: '1', stored: false });
    assert.deepEqual([inAnotherTab.selected, inAnotherTab.asked], [[1], undefined]);
});

test('a notice about something this client has no page for is not drawn as a link', async () => {
    const text = await told([notice({ deep_link: '/somewhere/else' }), notice({ id: 8, deep_link: null, title_en: 'Without a page' })], {
        look: (page) => assert.deepEqual(page.all('a').filter((a) => /comes closer|Without/.test(a.text())), []),
    });

    assert.match(text, /A date comes closer\s*Unread\n7 days are left\./);
});

test('a matter that waits for somebody is taken on for everybody, and then says by whom', async () => {
    let taken = false;
    await read({
        '/notifications': () => feed([notice(taken
            ? { acknowledged_by: 'Example manager', acknowledged_at: '2026-12-22T09:00:00+00:00' }
            : { needs_answer: true, level: 2 })]),
        'POST /notifications/7/acknowledge': () => { taken = true; return { data: { id: 7 } }; },
    }, {
        look: async (page) => {
            assert.match(page.text(), /It was raised to you because nobody had answered\./);
            await page.click('Take it on: A date comes closer');
            assert.match(page.text(), /Example manager took it on, Dec 22, 2026/);
            assert.doesNotMatch(page.text(), /Take it on/);
        },
    });
});

test('what could not be taken on says why under that notice', async () => {
    await read({
        '/notifications': feed([notice({ needs_answer: true })]),
        'POST /notifications/7/acknowledge': refused(422, { message: 'Nobody has to answer this notice.', message_ar: 'لا يلزم أحداً الرد على هذا التنبيه.' }),
    }, {
        look: async (page) => {
            await page.click('Take it on: A date comes closer');
            assert.match(page.text(), /Nobody has to answer this notice\./);
        },
    });
});

test('notices stand under the day they came, and those not read yet can be asked for alone', async () => {
    const rows = [notice({ created_at: '2026-12-22T08:15:00+00:00' }), notice({ id: 8, title_en: 'Of the day before', created_at: '2026-12-21T07:00:00+00:00', read_at: '2026-12-21T08:00:00+00:00' })];
    await read({ '/notifications': ({ query }) => feed(query.get('unread_only') === '1' ? rows.slice(0, 1) : rows) }, {
        look: async (page) => {
            assert.deepEqual(page.all('h2').map((one) => one.text()), ['Unread', 'When they came', 'The gravest unread', 'Notifications']);
            assert.deepEqual(page.all('h3').map((one) => one.text()), ['Today', 'Yesterday'], 'the days stand under the list they part');
            await page.click('Unread');
            assert.equal(page.asked.at(-1).query.get('unread_only'), '1');
            assert.equal(page.asked.at(-1).query.get('page'), '1');
            assert.doesNotMatch(page.text(), /Of the day before/);
        },
    });
});

test('all of them are marked as read, and the count is of all of them and not of this page', async () => {
    const text = await told([notice()], {
        look: async (page) => {
            await page.click('Mark all as read');
            assert.deepEqual(sent(page).map(({ body }) => body), [{ all: true }]);
        },
    }, { total: 120, unread: 62, last_page: 3 });

    assert.match(text, /Unread\s*62/);
    assert.match(text, /Page 1 of 3/);
});

test('each kind of alert says what it is and what its limit is a number of', async () => {
    const text = await read({ '/notifications': feed([]), '/notifications/rules': alerts([
        alert(), alert({ type: 'legal_renewal_due', name: 'Licence renewal', description: 'A licence lapses.', thresholds: ['threshold_days'] }),
        alert({ type: 'sync_failing', name: 'Synchronisation failing', description: 'Data has stopped arriving.', thresholds: [], configurable: false }),
    ]) }, { look: rulesOf });

    assert.match(text, /Large order confirmed\nA sales order above the amount you set\.\nAmount in KWD/);
    assert.match(text, /Licence renewal\nA licence lapses\.\nDays/);
    assert.match(text, /Always on\nThese cannot be switched off, because they are about the platform itself\.\nSynchronisation failing\nData has stopped arriving\./);
});

test('saving an alert keeps what was chosen elsewhere, and names no channel that nobody chose', async () => {
    const chosen = { enabled: true, channels: ['in_app', 'email'], channels_chosen: true, threshold_amount: '500.000', threshold_currency: 'AED', max_per_day: 5 };
    const saved = async (entry, act) => {
        let body;
        await read({ '/notifications': feed([]), '/notifications/rules': alerts([entry]), 'PUT /notifications/rules': { data: {} } }, {
            look: async (page) => { await rulesOf(page); await act(page); body = sent(page)[0]?.body; },
        });

        return body;
    };

    assert.deepEqual(await saved(alert(), async (page) => { await page.fill('Amount in KWD', '250'); await submit(page); }), {
        type: 'large_order', enabled: true, threshold_amount: '250', threshold_currency: 'KWD',
    });
    // The channel that is no longer there would have every change refused, even switching it off.
    assert.deepEqual(await saved(alert({ rule: chosen }), async (page) => {
        const box = page.all('label').find((label) => label.text() === 'Large order confirmed').all('input')[0];
        box.checked = false;
        await page.fire(box, 'change');
    }), { type: 'large_order', enabled: false, channels: ['in_app'], max_per_day: 5, threshold_amount: '500.000', threshold_currency: 'AED' });
    // An amount taken away takes its currency with it.
    assert.deepEqual(await saved(alert({ rule: chosen }), async (page) => { await page.fill('Amount in AED', ''); await submit(page); }), {
        type: 'large_order', enabled: true, channels: ['in_app'], max_per_day: 5, threshold_amount: null,
    });
});

test('a way that is not connected says so, and nobody is told that an e-mail will come', async () => {
    const text = await read({ '/notifications': feed([]), '/notifications/rules': alerts([alert()]) }, { look: rulesOf });

    assert.match(text, /In the app\nAlerts reach you this way\.\nE-mail\nNo mail service is connected\./);
    assert.match(text, /How alerts reach you/);
    assert.match(text, /Nothing is pushed to a phone between 22:00 and 07:00/);
});

test('nothing to report, a refusal and a failure are three different pages', async () => {
    assert.match(await told([]), /Every notification for you arrives here\./);
    assert.match(await read({ '/notifications': refused(403) }), /You do not have the permission this page needs/);
    assert.match(await read({ '/notifications': refused(500) }), /Try again/);
});

test('in Arabic the notices and the alerts are Arabic, with Western digits', async () => {
    const answers = { '/notifications': feed([notice({ needs_answer: true, level: 2 }), notice({ id: 8, acknowledged_by: 'Example manager', acknowledged_at: '2026-12-22T09:00:00+00:00' })]), '/notifications/rules': alerts([alert({ configurable: false })]) };
    const list = await read(answers, { locale: 'ar', look: (page) => assert.deepEqual(page.driftingFigures(), []) });
    const rules = await read(answers, { locale: 'ar', look: async (page) => { await page.click('قواعد التنبيه'); assert.deepEqual(page.driftingFigures(), []); } });

    assert.match(list, /موعد يقترب\s*غير مقروء\nالمتبقي 7 أيام\.\nرُفع إليك لأن أحداً لم يُجب\.\nتولَّ الأمر/);
    assert.match(rules, /مفعّلة دائماً\nلا يمكن إيقاف هذه التنبيهات لأنها تخص المنصة نفسها\.\nطلب كبير مؤكد\nطلب بيع يتجاوز المبلغ الذي تحدده\./);
    assert.match(rules, /البريد الإلكتروني\nلا توجد خدمة بريد موصولة\./);
    for (const text of [list, rules]) {
        assert.doesNotMatch(text, /[٠-٩]/);
        assert.doesNotMatch(text.replace(/Example manager|KWD/g, ''), /[A-Za-z]{4,}/);
    }
});
