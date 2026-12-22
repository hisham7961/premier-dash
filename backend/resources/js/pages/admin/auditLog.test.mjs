/*
 * The audit log says what the last reading of it found, and names acts as a person would.
 */
import assert from 'node:assert/strict';
import test from 'node:test';
import { openPage } from '../../testing/openPage.mjs';

const entry = (over = {}) => ({
    id: 1, action: 'legal.guardrail.policy_proposed', actor: { type: 'user', label: null, user_id: 1, name: 'Test reader' },
    subject: { type: 'LegalGuardrailPolicy', id: 3 }, company_id: null, legal_entity_id: 1, ip: '192.0.2.10', user_agent: null,
    changes: null, context: null, created_at: '2026-12-22T08:00:00+00:00', ...over,
});

const log = (lastCheck, actions = ['auth.login', 'budget_created', 'legal.approval.granted']) => ({
    '/admin/audit-log': {
        data: [entry()],
        meta: { total: 1, per_page: 50, current_page: 1, last_page: 1, actions, last_check: lastCheck },
    },
});

const found = (over) => ({
    at: '2026-12-22T00:47:00+00:00', verdict: 'whole', entries: 12431, altered: 0, missing: 0, foreign: 0, broken_seals: 0, unreadable: 0, cut_short: false, ...over,
});

test('a log that was read and found whole says so, with the day and how much was read', async () => {
    const page = await openPage('/admin/audit', { answers: log(found({})) });

    assert.match(page.text(), /Read through on Dec 22, 2026.*12,431 entries, none of them changed or removed\./);
    assert.doesNotMatch(page.text(), /was changed behind the platform/);
    page.close();
});

test('a log nobody has read through is not presented as a sound one', async () => {
    const page = await openPage('/admin/audit', { answers: log(null) });

    assert.match(page.text(), /has not been read through yet/);
    assert.doesNotMatch(page.text(), /none of them changed/);
    page.close();
});

test('what was changed is counted by kind, and nothing that was not found is mentioned', async () => {
    const page = await openPage('/admin/audit', { answers: log(found({ verdict: 'changed', altered: 1, missing: 4, cut_short: true })) });

    assert.match(page.text(), /changed behind the platform\. Found on Dec 22, 2026/);
    assert.match(page.text(), /1 entry no longer says what it said, 4 entries are gone, the newest part of the log is missing/);
    assert.doesNotMatch(page.text(), /not written by the platform|does not add up/);
    page.close();

    const arabic = await openPage('/admin/audit', { answers: log(found({ verdict: 'cannot_say', unreadable: 3 })), locale: 'ar' });
    assert.match(arabic.text(), /لم يعد ممكناً فحص جزء من هذا السجل/);
    assert.match(arabic.text(), /3 قيود عليها علامة بمفتاح/);
    assert.deepEqual(arabic.driftingFigures(), []);
    arabic.close();
});

test('the filter offers acts by the name a person knows them by', async () => {
    const page = await openPage('/admin/audit', { answers: log(null) });
    const offered = page.all('option').map((option) => option.text());

    assert.ok(offered.includes('Approval given') && offered.includes('Budget set'), offered.join(' | '));
    assert.ok(offered.includes('Legal and compliance: everything'));
    assert.deepEqual(offered.filter((name) => /^[a-z]+[._]|·/.test(name)), [], 'the name the code uses');
    // An act with no family of its own is offered once, under its name.
    assert.equal(offered.filter((name) => /[Bb]udget/.test(name)).length, 1);
    page.close();
});
