/*
 * What a reader is shown follows what they may open, and moves with it while they are at work.
 *
 * The server names their pages with `/auth/me`, and marks every answer with the rights it was given
 * under (`X-Authority`). `PageAccessTest` holds the server's half.
 */
import test, { mock } from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from './testing/openPage.mjs';

const EMPTY = { data: [], meta: { total: 0, current_page: 1, last_page: 1, per_page: 25 } };
const under = (mark, body = EMPTY) => new Response(JSON.stringify(body), { status: 200, headers: { 'X-Authority': mark } });
const reader = (authority, permissions, over = {}) => ({
    user: {
        id: 1, name: 'Test reader', is_owner: false, permissions, authority,
        security: { must_change_password: false, two_factor_enabled: true }, preferences: { locale: 'en', reporting_currency: 'KWD' },
        companies: [{ id: 1, name: 'First Trading' }, { id: 2, name: 'Second Trading' }], selected_company_ids: [1], ...over,
    },
    demo_mode: false,
    server_time: '2026-12-22T09:00:00Z',
});

/** The page at `path`, for somebody whose rights are `rights.now` from one request to the next. */
async function at(path, rights, answers, look) {
    const page = await openPage(path, { answers: { '/auth/me': () => rights.now, ...answers }, otherwise: () => under(rights.now.user.authority) });
    page.times = (wanted) => page.asked.filter((one) => one.path === wanted).length;
    try {
        await look(page);
    } finally {
        page.close();
    }
}

const ORDER = (number) => ({ ...EMPTY, data: [{ id: 5, number, customer: null, status: 'confirmed', total: null, ordered_at: null }] });

test('an answer given under other rights is dropped, the reader is read again, and it is asked for once more', async () => {
    const rights = { now: reader('a', ['sales.view']) };
    // Somebody changes the role while the first answer is on its way.
    const orders = () => {
        const first = rights.now.user.authority === 'a';
        rights.now = reader('b', ['sales.view', 'products.view']);

        return under('b', ORDER(first ? 'EXAMPLE-OLD' : 'EXAMPLE-NEW'));
    };

    await at('/orders', rights, { '/orders': orders }, async (page) => {
        assert.equal(page.where().name, 'orders');
        assert.equal(page.times('/auth/me'), 2);
        assert.match(page.text(), /EXAMPLE-NEW/);
        assert.doesNotMatch(page.text(), /EXAMPLE-OLD/);

        // Every answer comes under the rights this tab holds now, so nothing is asked again.
        const settled = page.asked.length;
        await page.settle();
        assert.equal(page.asked.length, settled);
    });
});

test('another company chosen at the top reads the reader again, and a page that is still theirs stays', async () => {
    const rights = { now: reader('a', ['sales.view']) };

    await at('/orders', rights, {}, async (page) => {
        const before = page.times('/auth/me');
        await page.choose([2]);
        assert.equal(page.times('/auth/me'), before + 1);
        assert.equal(page.where().name, 'orders');
    });
});

test('a mark that never agrees is followed once and not for ever', async () => {
    const rights = { now: reader('a', ['sales.view']) };

    await at('/orders', rights, { '/orders': () => under('never the same') }, async (page) => {
        assert.equal(page.where().name, 'orders');
        assert.ok(page.times('/orders') <= 4, `asked ${page.times('/orders')} times`);
    });
});

test('a page that is taken away while it is open closes, and says what it needs and whom to ask', async () => {
    const rights = { now: reader('a', ['sales.view', 'products.view']) };

    await at('/orders', rights, {}, async (page) => {
        rights.now = reader('b', ['products.view']);
        await page.choose([2]);

        assert.equal(page.where().name, 'forbidden');
        assert.equal(page.where().query.next, '/orders');
        assert.match(page.text(), /This page needs a permission you do not have: Permission to sales view\.\s+If you need it, ask The owner\./);
    });
});

test('an address that leads to a closed page names what is missing, or that one of several would do', async () => {
    await at('/cash-flow', { now: reader('a', ['sales.view']) }, {}, async (page) => {
        assert.equal(page.where().name, 'forbidden');
        assert.match(page.text(), /needs permissions you do not have: Permission to finance view, Permission to dashboard view\./);
    });
    await at('/payments', { now: reader('a', ['finance.view']) }, {}, async (page) => {
        assert.match(page.text(), /opens with any one of these permissions, and you have none of them: Permission to finance view receivables, Permission to finance view payables\./);
    });
});

test('a server that does not say why is no reason to say nothing', async () => {
    const silent = { '/auth/pages/orders': () => new Response('{"message":"No."}', { status: 500 }) };

    await at('/orders', { now: reader('a', ['products.view']) }, silent, async (page) => {
        assert.match(page.text(), /You do not have the permission this page needs\. Ask the owner if you need it\./);
    });
});

test('who was given the page since it was refused is let through to it', async () => {
    const rights = { now: reader('a', ['products.view']) };
    const given = { '/auth/pages/orders': () => { rights.now = reader('b', ['products.view', 'sales.view']); return { data: { page: 'orders', state: 'open', one_is_enough: false, needs: [], ask: [] } }; } };

    await at('/orders?status=draft', rights, given, async (page) => {
        assert.equal(page.where().fullPath, '/orders?status=draft');
    });
});

test('a page of which a section is closed opens, names the section, and does not ask for it', async () => {
    const closed = [
        ['/sales', ['sales.view'], 'analysis', 'dashboard.view', ['/analytics/run', '/analytics/heatmap', '/analytics/dimensions']],
        ['/finance', ['finance.view'], 'latePayers', 'finance.view_receivables', ['/customers/payment-behaviour', '/analytics/late-payers']],
        ['/reports', ['reports.view'], 'schedules', 'reports.export', ['/reports/schedules']],
        ['/admin/thresholds', ['admin.view', 'inventory.manage_thresholds'], null, 'products.manage_brands', ['/admin/brands']],
    ];

    for (const [path, held, part, needs, unasked] of closed) {
        await at(path, { now: reader('a', held) }, { '/analytics/sales': under('a', { data: { trend: { points: [] } } }), '/analytics/finance': under('a', { data: {} }) }, async (page) => {
            assert.equal(page.where().path, path);
            if (part) assert.ok(page.text().includes(`Section ${part}\nThis part of the page needs a permission you do not have: Permission to ${needs.replace(/[._]/g, ' ')}.`), page.text());
            assert.deepEqual(page.asked.map((one) => one.path).filter((one) => unasked.includes(one)), [], path);
        });
        await at(path, { now: reader('a', [...held, needs]) }, { '/analytics/sales': under('a', { data: { trend: { points: [] } } }), '/analytics/finance': under('a', { data: {} }) }, async (page) => {
            assert.doesNotMatch(page.text(), /This part of the page/);
        });
    }
});

test('a tab that was left alone for a while asks who this is before its menus are believed', async () => {
    const { useAuthStore } = await import('./stores/auth.js');
    const rights = { now: reader('a', ['sales.view']) };

    await at('/orders', rights, {}, async (page) => {
        const auth = useAuthStore();
        const before = page.times('/auth/me');

        await auth.lookedAtAgain();
        assert.equal(page.times('/auth/me'), before);

        rights.now = reader('b', ['products.view']);
        mock.timers.setTime(Date.now() + 6 * 60_000);
        await auth.lookedAtAgain();
        await page.settle();
        assert.equal(page.times('/auth/me'), before + 1);
        assert.equal(page.where().name, 'forbidden');
    });
});
