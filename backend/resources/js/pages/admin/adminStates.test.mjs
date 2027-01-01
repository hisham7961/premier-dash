/* What the pages of the settings say of a thing that is not as it usually is: half set up, off, never read, closed twice. */
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { NOT_YET, openPage } from '../../testing/openPage.mjs';

const read = async (path, answers, over = {}) => {
    const page = await openPage(path, { answers, otherwise: { data: [], meta: {} }, ...over });
    const text = page.text();
    page.close();

    return text;
};

test('somebody who was locked out and whose account is closed as well is told to be both', async () => {
    const person = (over) => ({ id: 7, name: 'Example colleague', username: 'colleague', sign_in_identifier: 'colleague', is_owner: false, is_active: true, is_deactivated: false, role: { id: 2, name: 'Manager', name_ar: 'مدير' }, companies: [{ id: 1, name: 'First Trading' }], two_factor_enabled: false, locked_until: '2999-01-01T00:00:00Z', ...over });
    const page = (over) => read('/admin/users?open=7', { '/admin/users': { data: [person(over)], meta: { roles: [], companies: [] } } });

    assert.match(await page({ is_active: false }), /Kept out for now, Deactivated/);
    assert.doesNotMatch(await page({}), /Kept out for now, Deactivated/);
});

test('a decision that agrees with the role says what the role says, and one from the role alone does not', async () => {
    const person = { id: 7, name: 'Example colleague', sign_in_identifier: 'colleague', is_owner: false, from_outside: false, is_active: true, is_deactivated: false, role: { id: 2, name: 'Manager', name_ar: 'مدير' }, companies: [] };
    const sheet = (override) => ({
        '/admin/users': { data: [person], meta: {} },
        '/admin/users/7/permissions': {
            data: { user: person, permissions: [{ key: 'sales.view', group: 'sales', label: 'View sales', label_ar: 'عرض المبيعات', sensitive: false, from_role: true, override, effective: true, refines: [], by_an_owner_only: false, companies: [] }], reach: { companies: [], connections: [] } },
            meta: { groups: ['sales'], grantable: ['sales.view'] },
        },
        '/admin/users/7/company-permissions': { data: { user: person, grants: [] }, meta: { can_give: [] } },
        '/admin/users/who-decides': { data: [], meta: { owners: [] } },
    });

    assert.match(await read('/admin/permissions', sheet('granted')), /Role: Grants it/);
    assert.doesNotMatch(await read('/admin/permissions', sheet(null)), /Role: Grants it/);
});

test('a company that was never read says so, beside the day the others were', async () => {
    const company = (id, over) => ({ id, name: `Company ${id}`, display_name: `Company ${id}`, currency_code: 'JOD', is_active: true, is_selected: true, synced_at: '2026-12-22T09:00:00Z', connection: { id: 4, name: 'Example account' }, ...over });
    const page = (over) => read('/admin/companies', { '/admin/companies': { data: [company(1), company(2, over)], meta: {} } });

    assert.match(await page({ synced_at: null }), /Company 2[\s\S]*Not read yet/);
    assert.doesNotMatch(await page({}), /Not read yet/);
});

test('the last reading of the companies says its hour, and a company read at another hour says its own', async () => {
    const company = (id, at) => ({ id, name: `Company ${id}`, display_name: `Company ${id}`, currency_code: 'JOD', is_active: true, is_selected: true, synced_at: at, connection: { id: 4, name: 'Example account', is_active: true } });
    const text = (await read('/admin/companies', { '/admin/companies': { data: [company(1, '2026-12-22T09:05:00Z'), company(2, '2026-12-22T06:40:00Z')], meta: {} } })).replace(/[\u2066-\u2069]/g, '');

    assert.match(text, /Dec 22, 2026, 12:05/);
    assert.match(text, /Company 2[\s\S]*Read on Dec 22, 2026, 09:40/);
});

test('that every product has its brand is said, and not left to be concluded', async () => {
    const brand = { id: 1, name: 'Ornament', slug: 'ornament', color: '#335577', product_count: 4, mappings: [] };

    assert.match(await read('/admin/brands', { '/admin/brands': { data: [brand], meta: { unassigned_products: 0 } } }), /0 products not matched to any brand/);
});

const service = (over) => ({ '/admin/integrations': { data: [{
    provider: 'sentry', label: 'Monitoring', label_ar: 'المراقبة', what_it_does: 'Collects faults.', what_it_does_ar: 'تجمع الأعطال.',
    public_fields: { dsn: { label: 'Address', label_ar: 'العنوان', required: true } }, secret_field: { label: 'Token', label_ar: 'الرمز', required: false },
    privacy_fields: ['send_sql'], privacy_policy: {}, is_configured: true, is_enabled: true, verified_at: null, public_config: { dsn: 'https://reports.example.com/1' },
    secret_last_four: 'k9f2', secret_set_at: '2026-12-01T08:00:00+00:00', last_error_code: null, last_error_detail: null, last_checked_at: null, ...over,
}], meta: {} } });

test('a service can be tried before it is turned on, and says what the test sends', async () => {
    const asked = [];
    const page = await openPage('/admin/integrations', { answers: { ...service({ is_enabled: false }), 'POST /admin/integrations/sentry/verify': () => { asked.push('verify'); return { data: { ok: true, detail: 'It arrived.', detail_ar: 'وصل.' } }; } } });
    try {
        const label = page.all('button').map((one) => one.text()).find((said) => /test|verify|check/i.test(said));
        assert.ok(label, 'nothing tries the address');
        await page.click(label);
        assert.deepEqual(asked, ['verify']);
        assert.match(page.text(), /It arrived\./);
    } finally {
        page.close();
    }
});

test('a service that is half set up says which key is stored, and one that is wrong still says what it is for', async () => {
    assert.match(await read('/admin/integrations', service({ is_configured: false, is_enabled: false, public_config: {} })), /k9f2/);
    assert.match(await read('/admin/integrations', service({ last_error_code: 'refused', last_error_detail: 'The key was refused.' })), /The key was refused\.\nCollects faults\./);
});

const fixture = (name) => JSON.parse(readFileSync(new URL(`../../../../../tools/screens/fixtures/${name}.json`, import.meta.url)));
const odoo = (over, more = {}) => read('/admin/odoo', {
    '/admin/odoo': { data: [{ ...fixture('admin-odoo-accounts').data[0], ...over }] },
    '/admin/odoo/1/capabilities': fixture('admin-odoo-capabilities'), '/admin/odoo/hosts': fixture('admin-odoo-hosts'), ...more,
}, { permissions: ['admin.view', 'admin.manage_odoo'], otherwise: NOT_YET });

test('an account of Odoo that is off and was never asked is not counted among those that were', async () => {
    assert.match(await odoo({ is_active: false, health: null }), /None of them has been asked yet/);
    assert.match(await odoo({ is_active: false, health: { state: 'healthy' } }), /Counted from the last time each was asked/);
});

test('a next step without an act says what it waits for, once', async () => {
    const guide = (state) => ({ '/admin/odoo/1/setup': {
        data: { connection_id: 1, complete: false, done: 3, total: 5, next: 'verified', steps: [{ key: 'verified', state: 'waiting' }] },
        meta: { steps: [{ key: 'verified', title: 'The reading was proven' }], check: { state, says: 'The companies are being read.' } },
    } });
    const text = await odoo({}, guide('reading'));

    assert.match(text, /The reading was proven\nThe companies are being read\./);
    assert.equal(text.split('The companies are being read.').length, 2);
});
