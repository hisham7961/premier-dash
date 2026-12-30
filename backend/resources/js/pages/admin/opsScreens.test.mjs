import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import assert from 'node:assert/strict';
import test from 'node:test';

import en from '../../i18n/en.js';
import ar from '../../i18n/ar.js';
import { openPage } from '../../testing/openPage.mjs';

/*
 * The faults and the outside services, held to the properties their server halves already enforce. What is a property of the
 * source is read there: a key the screen renders, a privacy switch it defaults to on, a state shown as a tone alone. What
 * happens when somebody opens a page or presses something is tried on the page itself, further down.
 */
const errors = readFileSync(fileURLToPath(new URL('./ErrorsPage.vue', import.meta.url)), 'utf8');
const integrations = readFileSync(fileURLToPath(new URL('./IntegrationsPage.vue', import.meta.url)), 'utf8');

/* What is held for one service, and its next step, are parts of that page and are held to the same. */
const part = (name) => readFileSync(fileURLToPath(new URL(`../../components/access/${name}.vue`, import.meta.url)), 'utf8');
const serviceHeld = part('ServiceHeld');
const serviceNext = part('ServiceNext');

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
        /:data-tone="stateTone\(row\)">\{\{ stateLabel\(row\) \}\}</,
        'a state carries a tone without a word',
    );
    // In the list the usual state, open, is not said; every other one is.
    assert.match(template, /row\.is_regressed \|\| row\.state !== 'open' \? \[\{ word: stateLabel\(row\), hue: /);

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
    assert.match(errors, /count\(row\.affected_users\)/);
    assert.equal(template.match(/peopleOf\(row\)/g).length, 2, 'the people are said in the list and in the reading');
    assert.match(template, /occurrences--widespread/, 'nothing marks a fault that is hitting many people');
});

test('the services screen never renders a stored key, only its last four', () => {
    /*
     * The server encrypts a key and never reads it back. A screen that expected to render one would
     * render four characters and a gap — and a screen that seeded its input from the payload would
     * teach whoever reads it that the key is retrievable.
     */
    const template = [integrations, serviceHeld, serviceNext].map(templateOf).join('\n');

    assert.ok(
        !/provider\.secret\b|\.secret_value|public_config\.secret/.test(template),
        'the template reaches for a key the server does not return',
    );

    assert.match(serviceHeld, /provider\.secret_last_four/, 'nothing says which key is stored');
    assert.match(integrations, /secret: ''/, 'the draft seeds its key box from somewhere');
});

test('an untouched key box leaves the stored key alone', () => {
    /*
     * Sending an empty string would clear it, and a reader who pressed Save after changing an
     * unrelated field would have disconnected their own monitoring without being told.
     */
    assert.match(
        integrations,
        /if \(draft\.value\.secret\.trim\(\)\) payload\.secret = draft\.value\.secret\.trim\(\);/,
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
    assert.match(templateOf(serviceNext), /<UiButton v-if="!service\.isSetUp"[\s\S]*?<template v-else>[\s\S]*?<UiSwitch :model-value="service\.isOn"/);
});

test('the screen reads the privacy policy off the payload and defaults nothing on', () => {
    /*
     * Every switch is off until the owner says otherwise, and the screen must not invent an `?? true`
     * for a field a provider has not got — which would draw a widening switch as already on.
     */
    assert.match(serviceHeld, /Boolean\(provider\.privacy_policy\?\.\[field\]\)/);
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

    assert.match(templateOf(serviceHeld), /privacyWhat\.\$\{?field\}?|privacyWhat\.\$\{field\}/);
});

test('the three readiness states are reported separately', () => {
    /*
     * Collapsing them is how a key with a trailing space gets a green tick: "configured" says a key
     * is stored, "on" says reports are being sent, and only "checked" is evidence that the key works.
     */
    const readiness = integrations.slice(integrations.indexOf('function standing('));

    assert.match(readiness, /!provider\.is_configured/);
    assert.match(readiness, /!provider\.is_enabled/);
    assert.match(readiness, /!provider\.verified_at/);
});

test('both screens read a bilingual note off the payload rather than hardcoding one', () => {
    for (const [name, source] of [['errors', errors], ['integrations', integrations]]) {
        assert.match(
            source,
            /locale(?:\.value)? === 'ar' \? (?:data\.value\?\.)?meta\?\.note_ar : (?:data\.value\?\.)?meta\?\.note/,
            `${name} does not carry the server's own note`,
        );
    }
});

/* ── What both screens do when they are opened ─────────────────────────────────────────────────── */

const service = (over = {}) => ({
    provider: 'sentry', label: 'Monitoring', label_ar: 'المراقبة', what_it_does: 'Collects faults.', what_it_does_ar: 'تجمع الأعطال.',
    public_fields: { dsn: { label: 'Address', label_ar: 'العنوان', required: true } }, secret_field: { label: 'Token', label_ar: 'الرمز', required: false },
    privacy_fields: ['send_sql', 'scrub_money'], privacy_policy: { send_sql: false, scrub_money: true },
    is_configured: true, is_enabled: true, verified_at: null, public_config: { dsn: 'https://reports.example.com/1' },
    secret_last_four: 'k9f2', secret_set_at: '2026-12-01T08:00:00+00:00', last_error_code: null, last_error_detail: null, last_checked_at: null, ...over,
});
const services = (over) => ({ data: [service(over)], meta: { note: 'A key is never shown again.', note_ar: 'لا يُعرض المفتاح مرة أخرى.' } });
const at = '/admin/integrations';
const writes = (page) => page.asked.filter(({ method }) => method !== 'GET');

test('the services are asked for as soon as the page is opened, and one never proven is on the signal', async () => {
    const page = await openPage(at, { answers: { [at]: services() } });

    assert.match(page.text(), /In use\n1of 1/);
    assert.match(page.text(), /Nobody has proven that the key works/);
    assert.match(page.text(), /Key ending k9f2|k9f2/);
    page.close();
});

test('sending more with a fault asks once and says what has left cannot be fetched back; sending less asks nothing', async () => {
    const page = await openPage(at, { answers: { [at]: services(), [`PUT ${at}/sentry/privacy`]: services({ privacy_policy: { send_sql: true, scrub_money: true } }) } });
    const press = (nth, on) => page.fire(page.all('input').filter((one) => one.props.type === 'checkbox')[nth], 'change', { target: { checked: on } });

    await press(1, true);
    assert.match(page.text(), /what has left cannot be fetched back/);
    assert.equal(writes(page).length, 0, 'nothing is sent before it is meant');
    await page.click('Send it with every fault');
    assert.deepEqual(writes(page)[0].body, { privacy_policy: { send_sql: true, scrub_money: true } });

    await press(2, false);
    assert.equal(writes(page).length, 2);
    page.close();
});

test('a field the server misses says so beside itself, and what was typed stays', async () => {
    const page = await openPage(at, { answers: { [at]: services({ is_configured: false, is_enabled: false, public_config: {} }), [`PUT ${at}/sentry`]: () => new Response(JSON.stringify({ error: 'unprocessable', problems: ['missing:dsn'] }), { status: 422 }) } });

    await page.click('Set up: Monitoring');
    await page.click('Save');
    assert.match(page.text(), /A required field is empty/);
    assert.match(page.text(), /Required/);
    page.close();
});

test('the faults are asked for as soon as the page is opened, those that came back first', async () => {
    const fault = (id, over) => ({ id, title: `Fault ${id}`, surface: 'web', state: 'open', has_regressed: false, occurrences: 40, affected_users: 1, is_widespread: false, top_frame: null, last_seen_at: '2026-12-22T08:00:00+00:00', state_changed_by: null, ...over });
    const page = await openPage('/admin/errors', {
        answers: {
            '/admin/errors': { data: [fault(1), fault(2, { state: 'resolved', has_regressed: true })], meta: { open_total: 1, regressed_total: 1, states: ['open', 'resolved'], surfaces: ['web'], note: 'Kept here.', note_ar: 'محفوظ هنا.' } },
            '/admin/legal-work': { data: [], gave_up: [], meta: { days: 1 } },
            '/admin/errors/2': { data: { id: 2, title: 'Fault 2', kind: 'TypeError', events: [], occurrences_shown: 0 } },
        },
    });

    assert.ok(page.text().indexOf('Fault 2') < page.text().indexOf('Fault 1'), page.text());
    assert.match(page.text(), /Came back/);
    page.close();
});

test('a fault that came back is told by name beside the open ones, though the server files it as resolved, and is read from there', async () => {
    const fault = (id, over) => ({ id, title: `Fault ${id}`, surface: 'web', state: 'open', has_regressed: false, occurrences: 40, affected_users: 1, is_widespread: false, top_frame: null, first_seen_at: '2026-12-02T08:00:00+00:00', last_seen_at: '2026-12-22T08:00:00+00:00', state_changed_by: null, ...over });
    const meta = { open_total: 1, regressed_total: 1, states: ['open', 'resolved'], surfaces: ['web', 'worker'], note: 'Kept here.', note_ar: 'محفوظ هنا.' };
    const page = await openPage('/admin/errors', {
        answers: {
            '/admin/errors': (request) => ({ data: request.query.get('state') === 'resolved' ? [fault(2, { state: 'resolved', has_regressed: true, state_changed_at: '2026-12-10T08:00:00+00:00' }), fault(3, { state: 'resolved' })] : [fault(1)], meta }),
            '/admin/legal-work': { data: [], gave_up: [], meta: { days: 1 } },
            '/admin/errors/1': { data: { id: 1, title: 'Fault 1', kind: 'TypeError', events: [], occurrences_shown: 0 } },
            '/admin/errors/2': { data: { id: 2, title: 'Fault 2', kind: 'RangeError', events: [], occurrences_shown: 0 } },
        },
    });

    assert.match(page.text(), /Declared fixed on [^,]*10[^]*back on/);
    assert.doesNotMatch(page.text(), /Fault 3/, 'one that stayed fixed is told as one that came back');
    assert.match(page.text(), /RangeError/);
    page.close();
});

test('what is counted of the legal work says how often it is counted, what each count is and who is told from which number', async () => {
    const both = (en, ar) => ({ en, ar });
    const counted = (over) => ({ key: 'late', name: both('Reminders sent late', 'تذكيرات متأخرة'), counts: both('Reminders that went out after their day', 'تذكيرات خرجت بعد يومها'), told_to: both('Whoever may see the health of the system', 'من يطّلع على سلامة النظام'), count: 2, told_from: 10, over: false, none_because: null, of_your_entities: false, ...over });
    const page = await openPage('/admin/errors', {
        answers: {
            '/admin/errors': { data: [], meta: { open_total: 0, regressed_total: 0, states: ['open', 'resolved'], surfaces: ['web'], note: 'Kept here.', note_ar: 'محفوظ هنا.' } },
            '/admin/legal-work': { data: [counted(), counted({ key: 'waiting', name: both('Texts not yet read', 'نصوص لم تُقرأ بعد'), count: 40, over: true })], gave_up: [], meta: { days: 7 } },
        },
    });

    assert.match(page.text(), /Counted every hour\. Somebody is told as soon as a count reaches its limit\./);
    assert.match(page.text(), /Reminders that went out after their day\./);
    assert.match(page.text(), /1 of 2/);
    page.close();
});
