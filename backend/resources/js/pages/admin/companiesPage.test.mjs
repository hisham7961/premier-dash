/*
 * Whether a company appears here at all is the owner's own answer, and this page is the only one that asks for it: the
 * setup guide of an Odoo account sends people here to give it. Taking one out says what follows from it beside its button.
 */
import assert from 'node:assert/strict';
import test from 'node:test';
import { openPage } from '../../testing/openPage.mjs';

const company = (over = {}) => ({
    id: 1, odoo_id: 11, name: 'First Trading', legal_name: null, display_name: 'First Trading', display_name_override: null, accent_color: '#335577',
    currency_code: 'JOD', country_code: 'JO', vat: null, is_active: true, is_selected: true, sequence: 10, warehouse_count: 0,
    synced_at: '2026-12-22T09:00:00Z', connection: { id: 4, name: 'Example account', provider: 'odoo' }, ...over,
});
const out = company({ id: 2, name: 'Second Trading', display_name: 'Second Trading', is_selected: false });
const says = {
    en: /Take First Trading out of Premier\? It leaves every page, report and notice at once, for everybody\. Nothing is deleted/,
    ar: /هل تريد إخراج First Trading من بريمير؟/,
};

const open = async (answers, options, look) => {
    const page = await openPage('/admin/companies', { permissions: ['admin.view', 'admin.manage_companies'], ...options, answers: { '/admin/companies': { data: [company(), out], meta: {} }, ...answers } });
    try { await look(page); } finally { page.close(); }
};
const shown = (page) => page.all('input').find((one) => one.props.type === 'checkbox');

test('each company can be taken out and brought back, and what was chosen is sent', async () => {
    const sent = [];
    const patch = (id) => ({ [`PATCH /admin/companies/${id}`]: (request) => { sent.push([id, request]); return { data: {} }; } });

    await open({ ...patch(1), ...patch(2) }, {}, async (page) => {
        assert.match(page.text(), /1 company is taken out/, 'one that is out says so');
        assert.match(page.text(), /First Trading(?:(?!Hidden in Premier)[\s\S])*Second Trading[\s\S]*Hidden in Premier/, 'and which one it is');
        assert.equal(page.text().split('Hidden in Premier').length - 1, 1, 'one that is shown does not say it');
        const marked = page.all('li').map((one) => [/(?:First|Second) Trading/.exec(one.text())?.[0], one.all('span').map(({ props }) => /outlets__mark--(\w+)/.exec([props.class].flat().join(' '))?.[1]).find(Boolean)]).filter(([name, state]) => name && state);
        assert.deepEqual(marked, [['First Trading', 'on'], ['Second Trading', 'off']], 'and its stream is held before it');

        await page.click('Edit: First Trading');
        assert.doesNotMatch(page.text(), says.en, 'the question stands only where one that is shown is taken out');
        await page.fire(shown(page), 'change', { target: { checked: false } });
        assert.match(page.text(), says.en);
        assert.equal(page.asked.filter(({ method }) => method === 'PATCH').length, 0, 'nothing is sent before it is pressed');
        await page.click('Take it out');
        const request = page.asked.find(({ method }) => method === 'PATCH');
        assert.equal(request?.body?.is_selected, false);
    });

    await open({ ...patch(2) }, {}, async (page) => {
        await page.click('Edit: Second Trading');
        await page.fire(shown(page), 'change', { target: { checked: true } });
        assert.doesNotMatch(page.text(), /out of Premier\?/, 'bringing one back asks nothing');
        await page.click('Save');
        assert.equal(page.asked.find(({ method }) => method === 'PATCH')?.body?.is_selected, true);
    });
});

test('a refusal puts the switch back to what the server holds, and says why where it was asked', async () => {
    const refused = { error: 'last_company', message: 'The last company stays.', message_ar: 'تبقى آخر شركة.' };
    const answers = { 'PATCH /admin/companies/1': () => new Response(JSON.stringify(refused), { status: 422, headers: { 'Content-Type': 'application/json' } }) };

    await open(answers, { locale: 'ar' }, async (page) => {
        await page.click('تعديل: First Trading');
        await page.fire(shown(page), 'change', { target: { checked: false } });
        assert.match(page.text(), says.ar);
        await page.click('إخراجها');
        assert.match(page.text(), /تبقى آخر شركة\./);
        assert.doesNotMatch(page.text(), says.ar);
        assert.deepEqual(page.driftingFigures(), []);
    });
});
