/* One Odoo account: what stands beside its health. */
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { NOT_YET, openPage } from '../../testing/openPage.mjs';

const fixture = (name) => JSON.parse(readFileSync(new URL(`../../../../../tools/screens/fixtures/${name}.json`, import.meta.url)));
const [account] = fixture('admin-odoo-accounts').data;
const open = (over) => openPage('/admin/odoo', {
    permissions: ['admin.view', 'admin.manage_odoo'],
    answers: {
        '/admin/odoo': { data: [{ ...account, ...over }] }, '/admin/odoo/1': { data: { ...fixture('admin-odoo').data, ...over } },
        '/admin/odoo/1/capabilities': fixture('admin-odoo-capabilities'), '/admin/odoo/hosts': fixture('admin-odoo-hosts'),
    },
    // What else the page asks of the account is not what is read here.
    otherwise: NOT_YET,
});

test('an account that was proven to be read only says so beside its health, and one that was not does not', async () => {
    const proven = await open({ read_only_verified_at: '2026-12-20T09:00:00+00:00' });
    assert.match(proven.text(), /Read-only verified/);
    proven.close();

    const other = await open({ read_only_verified_at: null });
    assert.doesNotMatch(other.text(), /Read-only verified/);
    other.close();
});
