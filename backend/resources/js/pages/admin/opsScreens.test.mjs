import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import assert from 'node:assert/strict';
import test from 'node:test';

import en from '../../i18n/en.js';
import ar from '../../i18n/ar.js';

/*
 * The two V4-OPS screens, held to the properties their server halves already enforce.
 *
 * Read from the real files rather than from a mounted component, which is how `helperImports` and
 * `odooLadderBinding` check the same class of thing: there is no component harness here, and the
 * properties that matter are properties of the source. A key the screen renders, a privacy switch
 * the screen defaults to on, a state shown as a tone alone — each is visible in the file.
 */
const errors = readFileSync(fileURLToPath(new URL('./ErrorsPage.vue', import.meta.url)), 'utf8');
const integrations = readFileSync(fileURLToPath(new URL('./IntegrationsPage.vue', import.meta.url)), 'utf8');

const templateOf = (source) => source.slice(source.indexOf('<template>'));

test('the fault explorer asks for a reason before it silences a fault', () => {
    /*
     * The server refuses `ignored` without a written reason, because it is the one move that stops
     * a live problem appearing on the screen meant to show live problems. The screen asks first:
     * learning that rule from a 422, on the one destructive action in a screen, is a worse way to
     * meet it than being asked.
     */
    assert.match(
        errors,
        /nextState === 'ignored' && !note\.value\.trim\(\)/,
        'the explorer sends an ignore with no reason and lets the server refuse it',
    );

    assert.match(
        errors,
        /problem\.value = 'ignoring_needs_a_reason'/,
        'the screen refuses without naming the same problem the server would',
    );
});

test('every fault state reaches the reader as a word, not only as a colour', () => {
    // Somebody colour-blind, or reading a printed export, has to get the same answer.
    const template = templateOf(errors);

    assert.match(
        template,
        /:tone="stateTone\(row\)" :label="stateLabel\(row\)"/,
        'a state chip carries a tone without a label',
    );

    /*
     * And a label exists for every state the server can send, including the derived one. The page
     * resolves them by interpolation — `t(`admin.errors.states.${row.state}`)` — so a missing entry
     * would reach the reader as the key itself rather than as a word, which `t()` returns by design.
     */
    assert.match(errors, /t\(`admin\.errors\.states\.\$\{row\.state\}`\)/);
    assert.match(errors, /t\('admin\.errors\.states\.regressed'\)/);

    for (const state of ['open', 'acknowledged', 'resolved', 'ignored', 'regressed', 'open_ish', 'any']) {
        assert.ok(en.admin.errors.states[state], `no label for the ${state} state`);
        assert.ok(ar.admin.errors.states[state], `no Arabic label for the ${state} state`);
    }

    // Every move offered is a state the server accepts, named in both languages.
    for (const state of ['open', 'acknowledged', 'resolved', 'ignored']) {
        assert.ok(en.admin.errors.moves[state], `no button label for moving to ${state}`);
        assert.ok(ar.admin.errors.moves[state], `no Arabic button label for moving to ${state}`);
    }
});

test('a fault declared fixed that came back outranks the state it sits on', () => {
    /*
     * A group that reads "resolved" while still breaking somebody's screen is the one thing this
     * list exists to stop, so `is_regressed` is tested BEFORE the stored state — not after it,
     * where a resolved-and-regressed group would draw a green tick.
     */
    const tone = errors.slice(errors.indexOf('function stateTone'), errors.indexOf('function stateLabel'));

    assert.match(tone, /if \(row\.is_regressed\) return 'danger';/);
    assert.ok(
        tone.indexOf('is_regressed') < tone.indexOf('resolved'),
        'the stored state is read before the regression, so a returning fault can read as resolved',
    );
});

test('the explorer shows both counts, because forty by one is not forty by forty', () => {
    const template = templateOf(errors);

    assert.match(template, /count\(row\.occurrences\)/);
    assert.match(template, /count\(row\.affected_users\)/);
    assert.match(template, /occurrences--widespread/, 'nothing marks a fault that is hitting many people');
});

test('the services screen never renders a stored key, only its last four', () => {
    /*
     * The server encrypts a key and never reads it back. A screen that expected to render one would
     * render four characters and a gap — and a screen that seeded its input from the payload would
     * teach whoever reads it that the key is retrievable.
     */
    const template = templateOf(integrations);

    assert.ok(
        !/provider\.secret\b|\.secret_value|public_config\.secret/.test(template),
        'the template reaches for a key the server does not return',
    );

    assert.match(template, /provider\.secret_last_four/, 'nothing says which key is stored');
    assert.match(integrations, /secret: '',/, 'the draft seeds its key box from somewhere');
});

test('an untouched key box leaves the stored key alone', () => {
    /*
     * Sending an empty string would clear it, and a reader who pressed Save after changing an
     * unrelated field would have disconnected their own monitoring without being told.
     */
    assert.match(
        integrations,
        /if \(draft\.secret\.trim\(\)\) payload\.secret = draft\.secret\.trim\(\);/,
        'Save sends the key box whatever is in it',
    );
});

test('saving, enabling and privacy are three requests, not one', () => {
    /*
     * Three separate decisions: saving a key is not turning a provider on, and turning it on is not
     * deciding what may leave this platform with a fault. Collapsing them is how a saved DSN starts
     * sending customer names the moment somebody presses Save.
     */
    for (const call of ['updateIntegration', 'setIntegrationEnabled', 'setIntegrationPrivacy']) {
        assert.match(integrations, new RegExp(`admin\\.${call}\\(`), `${call} is not called separately`);
    }

    // And enabling is not reachable until a key is stored, which is the server's own rule.
    assert.match(integrations, /:disabled="!provider\.is_configured \|\| busy/);
});

test('the screen reads the privacy policy off the payload and defaults nothing on', () => {
    /*
     * Every switch is off until the owner says otherwise, and the screen must not invent an `?? true`
     * for a field a provider has not got — which would draw a widening switch as already on.
     */
    assert.match(integrations, /Boolean\(provider\.privacy_policy\?\.\[field\]\)/);
    assert.ok(
        !/privacy_policy\?\.\[field\] \?\? true|privacy_policy\[field\] \|\| true/.test(integrations),
        'a privacy switch falls back to on',
    );
});

test('a switch that widens what leaves the platform says what it would send', () => {
    // "Request body" is a name. "Customer names, quantities and prices on a saved order" is the
    // decision — and the owner is the person who has to make it.
    for (const field of ['send_request_body', 'send_user_identity', 'send_cookies', 'send_sql']) {
        assert.match(
            integrations,
            new RegExp(`'${field}'`),
            `${field} is not marked as one that widens`,
        );
    }

    assert.match(templateOf(integrations), /privacyWhat\.\$\{?field\}?|privacyWhat\.\$\{field\}/);
});

test('the three readiness states are reported separately', () => {
    /*
     * Collapsing them is how a key with a trailing space gets a green tick: "configured" says a key
     * is stored, "on" says reports are being sent, and only "checked" is evidence that the key works.
     */
    const readiness = integrations.slice(integrations.indexOf('function readiness'));

    assert.match(readiness, /!provider\.is_configured/);
    assert.match(readiness, /!provider\.is_enabled/);
    assert.match(readiness, /!provider\.verified_at/);
});

test('both screens read a bilingual note off the payload rather than hardcoding one', () => {
    for (const [name, source] of [['errors', errors], ['integrations', integrations]]) {
        assert.match(
            templateOf(source),
            /locale === 'ar' \? meta\?\.note_ar : meta\?\.note/,
            `${name} does not carry the server's own note`,
        );
    }
});
