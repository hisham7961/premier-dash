/*
 * Handing out what the platform lets people do: a permission that decides says that only an owner
 * gives it, who holds one stands on the page, and what the server refuses is read where it was asked.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../testing/openPage.mjs';

const KEYS = ['admin.view', 'admin.manage_users', 'admin.manage_roles', 'legal.approve_actions', 'sales.view'];

const open = async (path, answers, options, look) => {
    const page = await openPage(path, { permissions: KEYS, ...options, answers });
    try {
        await look(page);
    } finally {
        page.close();
    }
};

const permission = (key, label, over = {}) => ({
    key, group: key.split('.')[0], label, label_ar: `${label} (بالعربية)`, description: null, description_ar: null,
    sensitive: false, from_role: false, override: null, effective: false, inert: null, refines: [],
    by_company: false, by_an_owner_only: false, companies: [], source: 'none', conflict: false, ...over,
});

const person = { id: 7, name: 'Example colleague', username: 'colleague', sign_in_identifier: 'colleague', is_owner: false, from_outside: false, is_active: true, is_deactivated: false, role: { id: 2, name: 'Manager', name_ar: 'مدير' }, companies: [{ id: 1, name: 'First Trading' }], two_factor_enabled: false };

const decides = {
    data: [
        { key: 'legal.approve_actions', label: 'Approve legal actions', label_ar: 'الموافقة على الإجراءات القانونية', people: [
            { id: 3, name: 'Example reviewer', source: 'role', companies: [] },
            { id: 4, name: 'Example accountant', source: 'companies', companies: [{ id: 2, name: 'Second Trading' }] },
        ] },
        { key: 'legal.approve_rules', label: 'Approve legal rules', label_ar: 'اعتماد القواعد القانونية', people: [] },
    ],
    meta: { as_of: '2026-12-22T09:00:00Z', owners: [{ id: 1, name: 'Example owner' }] },
};

const answersFor = (grantable) => ({
    '/admin/users': { data: [person], meta: { roles: [], companies: [], password_policy: { min_length: 4 } } },
    '/admin/users/7/permissions': {
        data: {
            user: person,
            permissions: [permission('sales.view', 'View sales'), permission('legal.approve_actions', 'Approve legal actions', { by_an_owner_only: true })],
            reach: { companies: [], connections: [], implicit: false },
        },
        meta: { counts: {}, groups: ['sales', 'legal'], grantable, note: null, note_ar: null },
    },
    '/admin/users/7/company-permissions': { data: { user: person, grants: [] }, meta: { can_give: [], by_company: [] } },
    '/admin/users/who-decides': decides,
});

const choicesOf = (page, key) => page.all('select').find((one) => one.props.id === `perm-${key}`).all('option').filter((one) => !one.props.disabled).map((one) => one.text());

test('a permission that decides is not offered to whoever only holds it, and the page says who gives it', async () => {
    await open('/admin/permissions', answersFor(['sales.view']), {}, async (page) => {
        assert.deepEqual(choicesOf(page, 'sales.view'), ['From the role', 'Always allow', 'Always deny']);
        assert.deepEqual(choicesOf(page, 'legal.approve_actions'), ['From the role', 'Always deny']);
        assert.match(page.text(), /Approve legal actions\nOnly an owner gives this permission\./);

        assert.match(page.text(), /Every owner holds them all: Example owner\./);
        assert.match(page.text(), /With their role: Example reviewer.\nExample accountant, only for Second Trading/);
        assert.match(page.text(), /Approve legal rules\nNobody but an owner\./);
    });

    await open('/admin/permissions', answersFor(['sales.view', 'legal.approve_actions']), { permissions: undefined, locale: 'ar' }, async (page) => {
        assert.equal(choicesOf(page, 'legal.approve_actions').length, 3);
        assert.doesNotMatch(page.text(), /لا يمنح هذه الصلاحية إلا مالك\./);
        assert.match(page.text(), /من يقرّر اليوم/);
        assert.deepEqual(page.driftingFigures(), []);
    });
});

test('a role is written with what the reader may give, and keeps what it holds', async () => {
    const refused = { error: 'only_an_owner_gives_this', message: 'Only an owner gives the permission “Approve legal actions”.', message_ar: 'لا يمنح صلاحية «الموافقة على الإجراءات القانونية» إلا مالك.', permission: 'legal.approve_actions' };
    const catalogue = [
        { group: 'sales', permissions: [{ key: 'sales.view', name: 'View sales', name_ar: 'عرض المبيعات', sensitive: false, by_an_owner_only: false }] },
        { group: 'legal', permissions: [{ key: 'legal.approve_actions', name: 'Approve legal actions', name_ar: 'الموافقة', sensitive: true, by_an_owner_only: true }] },
    ];
    const roles = (permissions) => ({ data: [{ id: 5, key: 'readers', name: 'Readers', name_ar: 'قرّاء', description: null, is_system: false, is_owner_role: false, user_count: 1, permissions }], meta: { catalogue, grantable: ['sales.view'] } });
    const closed = (page) => page.all('input').filter((one) => one.props.type === 'checkbox' && one.props.disabled).length;

    await open('/admin/roles', { '/admin/roles': roles(['sales.view']), 'PATCH /admin/roles/5': () => new Response(JSON.stringify(refused), { status: 422 }) }, {}, async (page) => {
        await page.click('Edit');
        assert.equal(closed(page), 1);
        assert.match(page.text(), /Only an owner gives this permission\./);

        // Said by the server about the whole role, with no field to stand under.
        await page.click('Save');
        assert.match(page.text(), /Only an owner gives the permission “Approve legal actions”\./);
    });

    await open('/admin/roles', { '/admin/roles': roles(['sales.view', 'legal.approve_actions']) }, {}, async (page) => {
        await page.click('Edit');
        assert.equal(closed(page), 0, 'what the role holds can be taken away by anybody who may edit it');
    });
});
