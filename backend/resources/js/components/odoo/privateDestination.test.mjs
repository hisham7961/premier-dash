/*
 * The panel for an Odoo inside the company's own network, as it is read and pressed: closed as shipped,
 * without a switch of its own, four acts with a name to each, and an end that nothing delays.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../testing/openPage.mjs';

const { setReauthHandler } = await import('../../api/client.js');

const AT = '/admin/odoo/3/private-destination';
const account = {
    id: 3, name: 'Example account', base_url: 'https://erp.company.example', database_name: null, provider: 'json2', is_active: false, is_demo: false,
    companies: [], initial_sync_completed_at: null, host: { host: 'erp.company.example', port: null, approved: false, message: 'Not approved', message_ar: 'غير معتمد' },
    api_key: { installed: false, last_four: null, expires_at: null, days_remaining: null, expired: false },
};
const someone = { by: 'Example person', at: '2026-12-22T08:00:00Z' };
const nobody = { by: null, at: null };

const request = (state, over = {}) => ({
    id: 7, state, host: 'erp.company.example', port: 443, addresses: ['10.20.30.5'], certificate: 'authority', reason: 'Our own server', expires_at: null,
    requested: someone, approved: nobody, one_person_decided: false,
    tested: { ...nobody, passed: null, counts: false, said: null, said_ar: null, fix: null, fix_ar: null, certificate_sha256: null, certificate_until: null },
    opened: nobody, closed: nobody, ...over,
});

const answer = (one, may = {}, over = {}) => ({ data: {
    server: { allows: true, settings: ['ODOO_PRIVATE_NETWORK', 'ODOO_PRIVATE_RANGES'], ranges: ['10.20.30.0/28'], refused_ranges: [] },
    account: { host: 'erp.company.example', port: 443, leads_to: ['10.20.30.5'], is_inside: true },
    request: one, may: { ask: true, approve: false, test: false, open: false, close: one !== null, ...may }, waits_for_somebody_else: false, ...over,
} });

const open = async (first, answers, look, options = {}) => {
    const page = await openPage('/admin/odoo?connection=3', {
        permissions: ['admin.view', 'admin.manage_odoo', 'admin.approve_private_odoo'], ...options,
        answers: { '/admin/odoo': { data: [account] }, '/admin/odoo/3': { data: account }, [AT]: first, ...answers },
        otherwise: { data: [] },
    });
    try {
        await look(page);
    } finally {
        page.close();
    }
};

const buttons = (page) => page.all('button').map((one) => one.text());
const sent = (page) => page.asked.filter(({ method, path }) => method !== 'GET' && path.startsWith(AT));

test('as shipped it is closed, names the two settings of the server and offers nothing to press', async () => {
    const off = answer(null, { ask: false, close: false }, { server: { allows: false, settings: ['ODOO_PRIVATE_NETWORK', 'ODOO_PRIVATE_RANGES'], ranges: [], refused_ranges: [] } });

    await open(off, {}, (page) => {
        assert.match(page.text(), /This server allows no address inside a private network/);
        assert.match(page.text(), /ODOO_PRIVATE_NETWORK[\s\S]*ODOO_PRIVATE_RANGES/);
        assert.deepEqual(buttons(page).filter((one) => /Ask for this address|Approve the address|Open the address|Close now/.test(one)), []);
    });

    await open(off, {}, (page) => {
        assert.match(page.text(), /أودو داخل شبكتك الخاصة/);
        assert.match(page.text(), /ولا تستطيع ذلك أي صفحة/);
    }, { locale: 'ar' });
});

test('asking names the host, every address and the reason, after a password and a code', async () => {
    const confirmed = [];
    setReauthHandler(async (error) => { confirmed.push(error.payload.strong); return true; });

    await open(answer(null), { [`POST ${AT}`]: answer(request('requested')) }, async (page) => {
        assert.match(page.text(), /leads into a private network, so this account cannot be read until/);
        await page.click('Ask for this address');
        await page.fill('Reason', 'Our own server');
        assert.ok(buttons(page).includes('Ask for approval'));
        await page.fire(page.all('form').find((form) => form.text().includes('Ask for approval')), 'submit');

        assert.deepEqual(sent(page).map(({ body }) => body), [{ host: 'erp.company.example', addresses: ['10.20.30.5'], certificate: null, reason: 'Our own server', expires_at: null }]);
        assert.deepEqual(confirmed, [true]);
        assert.match(page.text(), /Asked for/);
        assert.match(page.text(), /Example person/);
    });
    setReauthHandler(null);
});

test('what the server refuses is read on the panel and nothing looks done', async () => {
    setReauthHandler(async () => true);
    const refused = () => new Response(JSON.stringify({ message: 'No', message_ar: 'لا', problems: ['not_tested'], details: [{ en: 'Test the connection first.', ar: 'اختبر الاتصال أولاً.' }] }), { status: 422 });

    await open(answer(request('tested', { approved: someone, tested: { ...request('x').tested, ...someone, passed: true, counts: true } }), { open: true, test: true }), { [`POST ${AT}/activation`]: refused }, async (page) => {
        await page.click('Open the address');
        assert.deepEqual(sent(page).map(({ body }) => body), [{ request: 7 }]);
        assert.match(page.text(), /Nothing was changed/);
        assert.match(page.text(), /Test the connection first\./);
        assert.ok(buttons(page).includes('Open the address'));
    });
    setReauthHandler(null);
});

test('closing asks once whether it is meant, and for no password', async () => {
    let asked = 0;
    setReauthHandler(async () => { asked += 1; return true; });
    const done = request('open', { approved: someone, opened: someone, tested: { ...request('x').tested, ...someone, passed: true } });

    for (const [means, requests] of [[false, 0], [true, 1]]) {
        await open(answer(done), { [`DELETE ${AT}`]: answer({ ...done, state: 'closed', closed: someone }, { close: false }) }, async (page) => {
            assert.match(page.text(), /that page may still arrive/);
            await page.click('Close now');
            assert.equal(sent(page).length, 0, 'nothing is sent before it is meant');
            await page.click(means ? 'Close now' : 'Cancel');
            assert.equal(sent(page).length, requests);
            assert.equal(/Closed by .*Example person/.test(page.text()), means);
        });
    }
    assert.equal(asked, 0);
    setReauthHandler(null);
});

test('a way that stands open on record is shown closed while the server allows nothing', async () => {
    const done = request('open', { approved: someone, opened: someone });

    await open(answer(done, { ask: false }, { server: { allows: false, settings: ['ODOO_PRIVATE_NETWORK'], ranges: [], refused_ranges: [] } }), {}, (page) => {
        assert.match(page.text(), /This server allows no address inside a private network/);
        assert.ok(!page.all('span').some((one) => one.text() === 'Open'), 'the chip says that it is open');
        assert.ok(buttons(page).includes('Withdraw the request'), 'and it can still be ended');
    });
});
