/*
 * Saying which accounts are the owners', the lenders' and next year's: the sheet the audit sends
 * its reader to when a check cannot be made without it.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../testing/openPage.mjs';

const role = (id, label, label_ar, groups) => ({ id, label, label_ar, description: `${label}, described.`, description_ar: `${label_ar}، موصوف.`, groups });
const sheet = (given = null) => ({
    data: {
        company_id: 7, company_name: 'Second Trading',
        accounts: [
            { account_id: 1, code: '2310', name: 'Bank facility', group: 'liability', role: given, note: null },
            { account_id: 2, code: '3010', name: 'Capital', group: 'equity', role: 'owner_capital', note: null },
        ],
    },
    meta: {
        roles: [
            role('owner_capital', 'Owners\' capital', 'رأس مال الملّاك', ['equity']),
            role('loan_received', 'Loan received', 'قرض مستلَم', ['liability']),
        ],
        named: given === null ? 1 : 2, note: 'Never written to Odoo.', note_ar: 'لا يُكتَب في أودو.',
    },
});

const open = async (path, answers, options, look) => {
    const page = await openPage(path, { permissions: ['admin.view', 'admin.manage_settings'], ...options, answers });
    try {
        await look(page);
    } finally {
        page.close();
    }
};

test('the sheet opens on the company the reader came from, and each account is offered only what fits it', async () => {
    let given = null;

    await open('/admin/accounts?side=roles&company=7', {
        '/admin/account-roles': () => sheet(given),
        'PATCH /admin/account-roles/1': ({ body }) => { given = body.role; return { data: { account_id: 1, code: '2310', role: given } }; },
    }, {}, async (page) => {
        assert.equal(page.asked.find((request) => request.path === '/admin/account-roles').query.get('company_id'), '7');
        assert.match(page.text(), /Second Trading\n1\s*Accounts with a role: 1 of 2\./);

        const [loan, capital] = page.all('select');
        assert.deepEqual(loan.all('option').map((one) => one.text()), ['No role', 'Loan received']);
        assert.deepEqual(capital.all('option').map((one) => one.text()), ['No role', 'Owners\' capital']);

        await page.fire(loan, 'change', { target: { value: 'loan_received' } });
        assert.deepEqual(page.asked.find((request) => request.method === 'PATCH').body, { role: 'loan_received' });
        assert.match(page.text(), /Accounts with a role: 2 of 2\./);

        await page.fire(page.all('select')[0], 'change', { target: { value: '' } });
        assert.deepEqual(page.asked.filter((request) => request.method === 'PATCH').at(-1).body, { role: null }, 'taking it back is not an empty word');
    });
});

test('a role that does not fit is refused in words and nothing is changed', async () => {
    const refused = { error: 'role_does_not_fit', message: 'This role cannot sit there.', message_ar: 'لا يصلح هذا الدور هنا.' };

    await open('/admin/accounts?side=roles', {
        '/admin/account-roles': sheet(),
        'PATCH /admin/account-roles/1': () => new Response(JSON.stringify(refused), { status: 422 }),
    }, { locale: 'ar' }, async (page) => {
        assert.equal(page.asked.find((request) => request.path === '/admin/account-roles').query.get('company_id'), null);
        await page.fire(page.all('select')[0], 'change', { target: { value: 'loan_received' } });

        assert.match(page.text(), /لا يصلح هذا الدور هنا\./);
        assert.match(page.text(), /الحسابات التي لها دور: 1 من 2\./);
        assert.deepEqual(page.driftingFigures(), []);
    });
});

test('the accounts of books kept here are marked on the same page, and a role says which right opens it', async () => {
    const answer = sheet();
    answer.meta.roles[1].opens_with = { kind: 'Owners and loans', permission: 'x', name: 'See owners and loans', name_ar: 'رؤية الملّاك والقروض' };
    answer.data.books_kept_here = [{
        entity_id: 4, entity_name: 'Kept By Hand', closed_accounts: [{ id: 1, code: null, name: 'Salaries', marked_by: 'Mona', marked_at: '2026-02-01T08:00:00Z' }],
        accounts: [{ code: null, name: 'Rent', type: 'expense' }],
    }];

    await open('/admin/accounts?side=roles', { '/admin/account-roles': answer, 'POST /legal/entities/4/books/closed-accounts': { data: {} } }, {}, async (page) => {
        await page.fire(page.all('button').find((one) => one.text().includes('Loan received')), 'click');
        assert.match(page.text(), /Their entries take “See owners and loans”\./);
        assert.match(page.text(), /Kept By Hand/);
        assert.match(page.text(), /Salaries/);

        await page.fire(page.all('button').find((one) => one.text().includes('Remove the mark')), 'click');
        await page.fire(page.all('button').filter((one) => one.text().includes('Remove the mark')).at(-1), 'click');
        assert.deepEqual(page.asked.find(({ method }) => method === 'POST')?.body, { code: null, name: 'Salaries', sensitive: false });
    });
});

/* The server's note opens with what the page says of itself in the same words, so both stand behind the mark and nothing is said twice. */
test('what the page is for and what the server adds to it are both said, and one sentence stands once', async () => {
    const categories = [{ id: 'operating', label: 'Operating expenses', label_ar: 'مصروفات تشغيلية', description: 'Day-to-day.', description_ar: 'يومية.', permission: null, readable_by_you: true, discoverable: false }];
    const answer = {
        data: { company_id: 7, company_name: 'Second Trading', accounts: [{ account_id: 1, code: '5010', name: 'Rent', category: 'operating', source: 'manual', in_use: true }] },
        meta: { categories, note: 'Kept in Premier alone.', note_ar: 'التصنيف محلي في بريمير ولا يُكتب إلى أودو إطلاقاً. والحسابات التي لم يصنّفها أحد تظهر ضمن «مصروفات أخرى».' },
    };

    await open('/admin/accounts?company=7', { '/admin/expense-categories': answer }, { locale: 'ar' }, async (page) => {
        const said = page.text();

        assert.match(said, /أي حسابات هذه الشركة تعني ماذا\./);
        assert.match(said, /تظهر ضمن «مصروفات أخرى»\./);
        assert.equal(said.split('التصنيف محلي في بريمير').length - 1, 1);
    });

    // A company nothing was copied from yet: what each category means is there to be read before the first account is.
    await open('/admin/accounts?company=7', { '/admin/expense-categories': { ...answer, data: { ...answer.data, accounts: [] } } }, { locale: 'ar' }, async (page) => {
        assert.match(page.text(), /ماذا يعني كل تصنيف/);
        assert.match(page.text(), /مصروفات تشغيلية\s*يومية\./);
    });
});
