/* Coming back into an account with a link: what is asked for beside it, and what is said when that is wrong. */
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { openPage } from '../testing/openPage.mjs';

const { default: RecoverPage } = await import('./RecoverPage.vue');

const behind = (over = {}) => ({
    data: {
        name: 'Example colleague',
        signs_in_as: 'colleague',
        locale: 'en',
        password_mode: 'set',
        password_policy: { min_length: 8 },
        works_now: true,
        usable_from: '2026-12-22T09:00:00Z',
        expires_at: '2026-12-22T10:00:00Z',
        ...over,
    },
});

const started = {
    data: {
        session: 'what-goes-on', name: 'Example colleague', secret: 'JBSWY3DPEHPK3PXP',
        otpauth_uri: 'otpauth://totp/x', qr_svg: '<svg></svg>', expires_at: '2026-12-22T09:20:00Z',
    },
};

const refusal = {
    error: 'refused',
    message: 'Nothing was changed.',
    message_ar: 'لم يتغير شيء.',
    problems: ['spoken_number_wrong'],
    details: [{ code: 'spoken_number_wrong', en: 'These six digits do not go with this link.', ar: 'هذه الأرقام الستة لا تخص هذا الرابط.' }],
};
const refused = () => new Response(JSON.stringify(refusal), { status: 422, headers: { 'Content-Type': 'application/json' } });

async function open(answers, options, look) {
    const page = await openPage('/recover#the-word-in-the-link', { outside: RecoverPage, answers, ...options });

    try {
        await look(page);
    } finally {
        page.close();
    }
}

const go = (page) => page.all('button').find((button) => button.props.type === 'submit');
const send = (page) => page.fire(page.all('form')[0], 'submit');
const sent = (page) => page.asked.filter(({ path }) => path === '/auth/recovery/begin').map(({ body }) => body);

test('whoever chooses a new password gives the six digits they were told with it', async () => {
    let answers = 0;
    const begin = () => (answers++ === 0 ? refused() : started);

    await open({ 'POST /auth/recovery/look': behind(), 'POST /auth/recovery/begin': begin }, {}, async (page) => {
        assert.match(page.text(), /The six digits you were told/);
        assert.match(page.text(), /They do not come with the link\./);

        await page.fill('New password', 'Quite-Another-Horse-7!');
        await page.fill('The same password again', 'Quite-Another-Horse-7!');
        assert.ok(go(page).props.disabled !== undefined, 'the form goes on without the digits');
        await page.fill('The six digits you were told', '000 000');
        assert.equal(go(page).props.disabled, undefined);

        await send(page);
        assert.match(page.text(), /These six digits do not go with this link\./);
        assert.equal(page.text().split('These six digits do not go with this link.').length, 2, 'it is said twice');

        // What was typed is still there, and only the digits are typed again.
        await page.fill('The six digits you were told', '482 715');
        await send(page);
        assert.match(page.text(), /Add this account to the authenticator app/);
    });
});

test('the digits go with the new password and with nothing else', async () => {
    await open({ 'POST /auth/recovery/look': behind(), 'POST /auth/recovery/begin': started }, {}, async (page) => {
        await page.fill('New password', 'Quite-Another-Horse-7!');
        await page.fill('The same password again', 'Quite-Another-Horse-7!');
        await page.fill('The six digits you were told', '482 715');
        await send(page);
        assert.deepEqual(sent(page), [{
            token: 'the-word-in-the-link',
            password: 'Quite-Another-Horse-7!',
            password_confirmation: 'Quite-Another-Horse-7!',
            spoken_number: '482 715',
        }]);
    });

    await open({ 'POST /auth/recovery/look': behind({ password_mode: 'confirm' }), 'POST /auth/recovery/begin': started }, {}, async (page) => {
        assert.doesNotMatch(page.text(), /six digits you were told/);
        await page.fill('Your password', 'the one they have');
        await send(page);
        assert.deepEqual(sent(page), [{ token: 'the-word-in-the-link', password: 'the one they have' }]);
    });
});

test('in Arabic the digits are asked for and refused in Arabic', async () => {
    await open({ 'POST /auth/recovery/look': behind({ locale: 'ar' }), 'POST /auth/recovery/begin': refused }, { locale: 'ar' }, async (page) => {
        await page.fill('الأرقام الستة التي قيلت لك', '٤٨٢ ٧١٥');
        const [first, second] = page.all('input').filter(({ props }) => props.autocomplete === 'new-password');
        for (const field of [first, second]) {
            field.value = 'Quite-Another-Horse-7!';
            await page.fire(field, 'input');
        }
        await send(page);
        assert.match(page.text(), /هذه الأرقام الستة لا تخص هذا الرابط\./);
        assert.deepEqual(page.driftingFigures(), []);
    });
});
