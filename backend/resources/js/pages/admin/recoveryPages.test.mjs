/*
 * Letting somebody back in and handing out accounts, as the pages show it: who cannot be the second
 * person and why, whether the person was told, and whose password somebody still signs in with.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../testing/openPage.mjs';
import { inOrder } from '../../testing/visit.mjs';

const { setReauthHandler } = await import('../../api/client.js');

const KEYS = ['admin.view', 'admin.manage_users', 'admin.recover_accounts'];

const open = async (path, answers, options, look) => {
    const page = await openPage(path, { permissions: KEYS, ...options, answers });
    try {
        await look(page);
    } finally {
        page.close();
    }
};

const said = (code, en, ar) => ({ code, en, ar });

const recovery = (over = {}) => ({
    id: 5,
    account: { id: 9, name: 'Example colleague', signs_in_as: 'colleague', is_owner: false },
    state: said('waiting', 'Waits for a second person', 'بانتظار شخص ثانٍ'),
    is_open: true, opened_by: 'Example administrator', opened_at: '2026-12-22T09:00:00Z',
    usable_from: '2026-12-22T11:00:00Z', stands_until: '2026-12-23T09:00:00Z', ended_at: null, ended_by: null,
    identity: { method: said('recognised', 'Recognised', 'عُرف'), channel: said('video_call', 'On a call', 'في مكالمة'), checked: 'Seen on a call' },
    reason: 'The telephone was lost', password_mode: said('confirm', 'Keeps the password', 'تبقى كلمة المرور'),
    second_person_because: [said('administers', 'They administer the platform.', 'يدير المنصة.')],
    link: { made: 0, at_most: 5, expires_at: null },
    may: { make_link: false, withdraw: true, answer: true, agree: true },
    no_agreement_because: null, no_link_because: null, digest: 'a'.repeat(64), steps: [],
    ...over,
});

const at = '/admin/recoveries/5';
const buttons = (page) => page.all('button').map((one) => one.text()).filter(Boolean);

test('somebody whose account the opener made reads why they cannot agree, and can still say no', async () => {
    const theirs = recovery({
        may: { make_link: false, withdraw: true, answer: true, agree: false },
        no_agreement_because: said('they_made_your_account', 'Your account was made by somebody who asked for this.', 'أنشأ حسابك شخص طلب هذا.'),
    });

    await open(at, { [at]: { data: theirs } }, {}, async (page) => {
        assert.match(page.text(), /Your account was made by somebody who asked for this\./);
        assert.doesNotMatch(page.text(), /You can answer this\. Agree only if/);
        assert.ok(!buttons(page).includes('Agree'), 'the page offers what the server refuses');
        assert.ok(buttons(page).includes('Do not agree'));
    });

    await open(at, { [at]: { data: recovery() } }, {}, async (page) => {
        assert.match(page.text(), /You can answer this\. Agree only if/);
        assert.ok(buttons(page).includes('Agree') && buttons(page).includes('Do not agree'));
    });

    await open(at, { [at]: { data: theirs } }, { locale: 'ar' }, async (page) => {
        assert.match(page.text(), /أنشأ حسابك شخص طلب هذا\./);
        assert.deepEqual(page.driftingFigures(), []);
    });
});

test('once somebody else would have to agree, the page says so and not when the link works', async () => {
    const gone = said('takes_two_people_now', 'Since the recovery was opened, this account has come to need a second person.', 'أصبح هذا الحساب يحتاج إلى موافقة شخص ثانٍ.');
    const issued = (over = {}) => recovery({
        state: said('issued', 'Link given out', 'أُعطي الرابط'), digest: null,
        link: { made: 1, at_most: 5, expires_at: '2099-01-01T10:00:00Z' }, usable_from: '2026-12-22T08:00:00Z',
        may: { make_link: true, withdraw: true, answer: false, agree: false },
        no_longer_good_because: null, ...over,
    });

    await open(at, { [at]: { data: issued() } }, {}, async (page) => {
        assert.match(page.text(), /The link works now and until/);
        assert.match(page.text(), /Has to be finished by/);
    });

    await open(at, { [at]: { data: issued({ no_longer_good_because: gone, no_link_because: gone, may: { make_link: false, withdraw: true, answer: false, agree: false } }) } }, {}, async (page) => {
        assert.match(page.text(), /this account has come to need a second person\./);
        assert.doesNotMatch(page.text(), /The link works/);
        assert.ok(buttons(page).includes('Withdraw the recovery') && !buttons(page).includes('Make another link'));
    });

    // Before anybody answered, what runs out is their time to do it.
    await open(at, { [at]: { data: recovery() } }, {}, async (page) => {
        assert.match(page.text(), /Has to be agreed to by/);
        assert.doesNotMatch(page.text(), /Has to be finished by/);
    });
});

test('a link that takes a new password is shown with the digits that go to the person by voice', async () => {
    const ready = recovery({
        state: said('ready', 'Ready for a link', 'جاهزة لإنشاء رابط'), digest: null,
        may: { make_link: true, withdraw: true, answer: false, agree: false },
    });
    const made = (meta) => ({
        [at]: { data: ready },
        [`POST ${at}/link`]: {
            data: { ...ready, link: { made: 1, at_most: 5, expires_at: '2026-12-22T12:00:00Z' } },
            meta: { link: 'https://dash.example/recover#a-word', note: 'Give it to them yourself.', note_ar: 'سلّمه بنفسك.', ...meta },
        },
    });
    const numbered = { spoken_number: '482 715', spoken_note: 'Tell them these on a call you start.', spoken_note_ar: 'قلها له في مكالمة تبدأها أنت.' };

    setReauthHandler(async () => true);

    await open(at, made(numbered), {}, async (page) => {
        await page.click('Make the link');
        inOrder(page.text(), 'The link for Example colleague', 'Give it to them yourself.', 'Six digits to tell them by voice', '482 715', 'Tell them these on a call you start.');

        // Neither is on the page once it is put away. The first attempt says that the link was not copied.
        await page.click('Close');
        await page.click('Close without it');
        assert.doesNotMatch(page.text(), /482 715/);
    });

    await open(at, made(numbered), { locale: 'ar' }, async (page) => {
        await page.click('إنشاء الرابط');
        inOrder(page.text(), 'ستة أرقام تقولها له شفهياً', '482 715', 'قلها له في مكالمة تبدأها أنت.');
        assert.deepEqual(page.driftingFigures(), []);
    });

    await open(at, made({}), {}, async (page) => {
        await page.click('Make the link');
        assert.match(page.text(), /Give it to them yourself\./);
        assert.doesNotMatch(page.text(), /Six digits/);
    });
});

test('whoever reads a recovery sees whether the person was told, and is asked to call them where they were not', async () => {
    const ask = said('call_them', 'Call them on the number already on record.', 'اتصل به على الرقم المسجّل لدينا من قبل.');
    const untold = { ...said('no_way', 'None. No service that is connected here reaches them.', 'لا يوجد. لا تصل إليه أي خدمة موصولة هنا.'), at: null, ask };
    const sent = { ...said('sent', 'Sent by e-mail', 'أُرسل بالبريد الإلكتروني'), at: '2026-12-22T09:01:00Z', ask: null };
    const ready = (told) => recovery({
        state: said('ready', 'Ready for a link', 'جاهزة لإنشاء رابط'), digest: null, person_told: told,
        may: { make_link: true, withdraw: true, answer: false, agree: false },
    });

    await open(at, { [at]: { data: recovery({ person_told: untold }) } }, {}, async (page) => {
        inOrder(page.text(), 'Nothing goes on until a second person has agreed.', 'Tell them yourself', 'Call them on the number already on record.', 'Notice outside the platform', 'None. No service that is connected here reaches them.');
    });

    await open(at, { [at]: { data: ready(sent) } }, { locale: 'ar' }, async (page) => {
        assert.match(page.text(), /إشعار خارج المنصة\s*أُرسل بالبريد الإلكتروني، /);
        assert.doesNotMatch(page.text(), /أخبره بنفسك/);
        assert.deepEqual(page.driftingFigures(), []);
    });

    // The link is given to whoever made it, so what they are asked stands beside it as well.
    setReauthHandler(async () => true);
    const made = { data: { ...ready(untold), link: { made: 1, at_most: 5, expires_at: '2026-12-22T12:00:00Z' } }, meta: { link: 'https://dash.example/recover#a-word', note: 'Give it to them yourself.', note_ar: 'سلّمه بنفسك.' } };
    await open(at, { [at]: { data: ready(sent) }, [`POST ${at}/link`]: made }, {}, async (page) => {
        await page.click('Make the link');
        inOrder(page.text(), 'Give it to them yourself.', 'Tell them yourself', 'Call them on the number already on record.');
    });
});

const account = (over) => ({
    id: 9, name: 'Example colleague', username: 'colleague', email: null, sign_in_identifier: 'colleague', is_owner: false,
    is_active: true, is_deactivated: false, must_change_password: false, two_factor_enabled: false, implicit_companies: false,
    role: { id: 2, name: 'Manager', name_ar: 'مدير' }, companies: [], made_by: null, password_given_by: null, ...over,
});

test('the list says whose password somebody still signs in with, and the forms what that means', async () => {
    const answers = {
        '/admin/users': {
            data: [account({ made_by: 'Example owner', password_given_by: 'Example owner' }), account({ id: 10, name: 'Another colleague', username: 'another', sign_in_identifier: 'another' })],
            meta: { roles: [{ id: 2, name: 'Manager', name_ar: 'مدير' }], companies: [], password_policy: { min_length: 4 } },
        },
    };

    await open('/admin/users', answers, {}, async (page) => {
        assert.equal(page.text().match(/Signs in with a password from Example owner/g)?.length, 1);

        await page.click('Set a password');
        assert.match(page.text(), /they cannot be the second one beside you until they have chosen a password of their own/);

        await page.click('Cancel');
        await page.click('Edit');
        assert.match(page.text(), /Account made by Example owner\./);
    });
});

test('an account that is brought back comes with a password, which whoever did it is shown once', async () => {
    const closed = account({ is_active: false, is_deactivated: true });
    const answers = (restore) => ({
        '/admin/users': { data: [closed], meta: { roles: [], companies: [], password_policy: { min_length: 4 } } },
        'POST /admin/users/9/restore': restore,
    });

    await open('/admin/users', answers({ data: account(), meta: { temporary_password: 'Kd4-uQ!z82mm-Ex' } }), {}, async (page) => {
        assert.ok(!buttons(page).includes('Edit'), 'a closed account is offered for changing');
        await page.click('Restore');
        assert.match(page.text(), /The account of Example colleague is open again/);
        assert.match(page.text(), /Kd4-uQ!z82mm-Ex/);
        assert.match(page.text(), /It is shown once and cannot be retrieved again\./);

        await page.click('Close');
        assert.doesNotMatch(page.text(), /Kd4-uQ!z82mm-Ex/);
    });

    const refused = () => new Response(JSON.stringify({
        error: 'outside_account', message: 'Only an owner can bring it back.', message_ar: 'لا يعيده إلا المالك.',
    }), { status: 403, headers: { 'Content-Type': 'application/json' } });
    await open('/admin/users', answers(refused), { locale: 'ar' }, async (page) => {
        await page.click('استعادة');
        assert.deepEqual(page.toasts(), ['لا يعيده إلا المالك.']);
        assert.deepEqual(page.driftingFigures(), []);
    });
});
