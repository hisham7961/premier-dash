/*
 * Somebody's own account, as the page shows it: the second factor is switched on with the password and a
 * code from the new authenticator, what replaces it asks for both, and what else opens the account is
 * named and can be taken off.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../testing/openPage.mjs';

const at = '/settings';
const CODES = ['AAAAA-11111', 'BBBBB-22222', 'CCCCC-33333'];
const QR = '<svg xmlns="http://www.w3.org/2000/svg"></svg>';

/** An account whose second factor is as the server last left it. */
function account(security, over = {}) {
    const held = { must_change_password: false, two_factor_enabled: false, recovery_codes_left: null, ...security };

    return {
        held,
        answers: {
            '/auth/me': () => ({
                user: {
                    id: 1, name: 'Example person', email: 'person@example.test', is_owner: true, permissions: [],
                    security: { ...held }, preferences: { locale: over.locale ?? 'en', reporting_currency: 'KWD' },
                    companies: [{ id: 1, name: 'First Trading' }], selected_company_ids: [1],
                },
                demo_mode: false, server_time: '2026-12-22T09:00:00Z',
            }),
            '/auth/sessions': { data: [{ id: 4, name: 'This browser', current: true, created_at: '2026-12-22T08:00:00Z', last_used_at: null }] },
            '/auth/federated': { data: over.linked ?? [] },
            ...over.answers,
        },
    };
}

const refused = (status, body) => () => new Response(JSON.stringify(body), { status });
const buttons = (page) => page.all('button').map((one) => one.text()).filter(Boolean);
/** Presses the button of a form that stands on the page itself. */
async function send(page, label) {
    const form = page.all('form').find((one) => one.all('button').some((button) => button.text() === label));
    assert.ok(form, `no form is sent by "${label}"`);
    await page.fire(form, 'submit');
}
const last = (page, path) => page.asked.findLast((request) => request.path === path && request.method !== 'GET')?.body;

async function look(held, locale, visit) {
    const page = await openPage(at, { locale, answers: held.answers });
    try {
        await visit(page);
    } finally {
        page.close();
    }
}

test('a second factor is switched on with the password first and then a code', async () => {
    let right = false;
    const mine = account({}, {
        answers: {
            'POST /auth/two-factor/begin': ({ body }) => (body.current_password === 'my password'
                ? { secret: 'ABCDEFGH23456789', otpauth_uri: 'otpauth://totp/Example:person?secret=ABCDEFGH23456789', qr_svg: QR }
                : new Response(JSON.stringify({ message: 'That password is not correct.', errors: { current_password: ['That password is not correct.'] } }), { status: 422 })),
            'POST /auth/two-factor/confirm': ({ body }) => {
                if (!right) return new Response(JSON.stringify({ message: 'No.', errors: { code: ['That code is not correct. Check your authenticator and try again.'] } }), { status: 422 });
                assert.deepEqual(body, { code: '012345' });
                Object.assign(mine.held, { two_factor_enabled: true, recovery_codes_left: 8 });

                return { recovery_codes: CODES };
            },
        },
    });

    await look(mine, 'en', async (page) => {
        await page.click('Enable two-factor authentication');
        await page.click('Continue');
        assert.equal(last(page, '/auth/two-factor/begin'), undefined, 'the server is asked before anybody typed a password');

        await page.fill('Current password', 'not it');
        await page.click('Continue');
        assert.match(page.text(), /That password is not correct\./, 'what the server refuses stands under the box');

        await page.fill('Current password', 'my password');
        await page.click('Continue');
        assert.match(page.text(), /ABCD EFGH 2345 6789/);
        assert.ok(page.all('a').some((link) => link.props.href?.startsWith('otpauth://totp/')), 'nothing hands the key to an app on this device');
        assert.match(page.text(), /Not enabled/, 'it counts before a code was right');

        await page.fill('The code the app shows', '999999');
        await send(page, 'Switch it on');
        assert.match(page.text(), /That code is not correct\. Check your authenticator and try again\./);

        right = true;
        await page.fill('The code the app shows', '012 345');
        await send(page, 'Switch it on');
        for (const code of CODES) assert.ok(page.text().includes(code));

        await page.click('I have kept them');
        assert.ok(!page.text().includes(CODES[0]), 'they are shown once');
        assert.match(page.text(), /You have 8 recovery codes left\./);
    });
});

test('new recovery codes and switching it off take the password and the second factor', async () => {
    const mine = account({ two_factor_enabled: true, recovery_codes_left: 0 }, {
        answers: {
            'POST /auth/two-factor/recovery-codes': ({ body }) => (body.recovery_code
                ? new Response(JSON.stringify({ message: 'No.', errors: { recovery_code: ['That recovery code is not correct.'] } }), { status: 422 })
                : { recovery_codes: CODES }),
            'DELETE /auth/two-factor': refused(423, { message: 'Too many login attempts. Please try again in 900 seconds.', message_ar: 'محاولات دخول كثيرة. حاول مرة أخرى بعد 900 ثانية.', error: 'account_locked' }),
        },
    });

    await look(mine, 'en', async (page) => {
        assert.match(page.text(), /You have no recovery code left\. Make new ones/);

        await page.click('Make new recovery codes');
        await page.fill('Current password', ' my password ');
        await page.click('Use a recovery code instead');
        await page.fill('Recovery code', 'XXXXX-YYYYY');
        await page.click('Make new codes');
        assert.deepEqual(last(page, '/auth/two-factor/recovery-codes'), { current_password: ' my password ', recovery_code: 'XXXXX-YYYYY' });
        assert.match(page.text(), /That recovery code is not correct\./);

        await page.click('Use the authenticator code instead');
        await page.fill('Authentication code', '123456');
        await page.click('Make new codes');
        assert.deepEqual(last(page, '/auth/two-factor/recovery-codes'), { current_password: ' my password ', code: '123456' });
        assert.ok(page.text().includes(CODES[2]));
        await page.click('I have kept them');

        await page.click('Switch it off');
        await page.fill('Current password', 'my password');
        await page.fill('Authentication code', '123456');
        await page.click('Switch it off');
        assert.deepEqual(last(page, '/auth/two-factor'), { current_password: 'my password', code: '123456' });
        assert.match(page.text(), /Too many login attempts\. Please try again in 900 seconds\./);
    });
});

test('a linked account of Google or Apple is named and can be taken off', async () => {
    const linked = [{ provider: 'google_sign_in', email_at_link: 'person@example.test', linked_at: '2026-12-01T08:00:00Z', last_used_at: null }];
    const mine = account({}, { linked, answers: { 'DELETE /auth/federated/google_sign_in': () => { linked.length = 0; return { data: { linked: false } }; } } });

    await look(mine, 'en', async (page) => {
        assert.match(page.text(), /Google/);
        assert.match(page.text(), /person@example\.test/);
        assert.doesNotMatch(page.text(), /No accounts are linked\./);

        await page.click('Remove the link to Google');
        await page.click('Remove');
        assert.ok(page.asked.some(({ method, path }) => method === 'DELETE' && path === '/auth/federated/google_sign_in'));
        assert.match(page.text(), /No accounts are linked\./);
    });
});

test('a device is asked about before it is signed out', async () => {
    const devices = [
        { id: 4, name: 'This browser', current: true, created_at: '2026-12-22T08:00:00Z', last_used_at: null },
        { id: 7, name: 'Old telephone', current: false, created_at: '2026-10-01T08:00:00Z', last_used_at: null },
    ];
    const mine = account({}, {
        answers: {
            '/auth/sessions': () => ({ data: devices }),
            'DELETE /auth/sessions/7': () => { devices.pop(); return { message: 'Signed out.' }; },
        },
    });
    const ended = (page) => page.asked.filter(({ method, path }) => method === 'DELETE' && path.startsWith('/auth/sessions'));

    await look(mine, 'en', async (page) => {
        await page.click('Sign out This browser');
        assert.match(page.text(), /You are signed out here, and sign in again with your password\./);
        await page.click('Cancel');
        await page.click('Sign out Old telephone');
        assert.match(page.text(), /Whoever uses it has to sign in there again\./);
        assert.equal(ended(page).length, 0);

        await page.click('Sign out');
        assert.deepEqual(ended(page).map(({ path }) => path), ['/auth/sessions/7']);
        assert.doesNotMatch(page.text(), /Old telephone/);
        assert.match(page.text(), /This browser/);
    });
});

test('a password is changed from here, and why it was not is said beside it', async () => {
    const mine = account({}, {
        answers: {
            'PUT /auth/password': ({ body }) => (body.current_password === 'my password'
                ? { message: 'Your password was changed.' }
                : new Response(JSON.stringify({ message: 'Too many login attempts.', message_ar: 'محاولات دخول كثيرة.', error: 'account_locked' }), { status: 423 })),
        },
    });

    await look(mine, 'en', async (page) => {
        await page.click('Change password');
        const type = async (current) => {
            await page.fill('Current password', current);
            await page.fill('New password', 'a new one');
            await page.fill('Confirm new password', 'a new one');
            await page.fire(page.all('button').findLast((one) => one.text() === 'Change password'), 'click');
        };

        await type('not it');
        assert.match(page.text(), /Too many login attempts\./);
        await type('my password');
        assert.deepEqual(last(page, '/auth/password'), { current_password: 'my password', password: 'a new one', password_confirmation: 'a new one' });
        assert.deepEqual(page.toasts(), ['Your password was changed.']);
    });
});

test('the page says the same in Arabic', async () => {
    const mine = account({ two_factor_enabled: true, recovery_codes_left: 3 }, { locale: 'ar' });

    await look(mine, 'ar', async (page) => {
        assert.match(page.text(), /بقيت لديك 3 رموز استرداد\./);
        assert.ok(buttons(page).includes('إنشاء رموز استرداد جديدة'));
        assert.deepEqual(page.driftingFigures(), []);
    });
});
