import assert from 'node:assert/strict';
import test from 'node:test';
import { answersTo, byReason, counted, lengthsUpTo, outcomesOf, proposalOf, recordPage, toneOf, wordsOf } from './guardrails.js';

const hold = (id, over = {}) => ({ id, operation: 'export.produce', reason_en: 'Policy A holds this.', reason_ar: 'أ', policy: { version_id: 1 }, ...over });

test('many operations stopped for one reason give it once, and the one that waited longest stays first', () => {
    const groups = byReason([hold(3), hold(5, { reason_en: 'Policy B holds this.', policy: { version_id: 2 } }), hold(8)]);

    assert.deepEqual(groups.map((group) => [group.en, group.holds.map(({ id }) => id)]), [
        ['Policy A holds this.', [3, 8]], ['Policy B holds this.', [5]],
    ]);
    // Two policies with the same title are two policies.
    assert.equal(byReason([hold(1), hold(2, { policy: { version_id: 9 } })]).length, 2);
    // A policy names its operation, which is said once for the group. One that somehow did not is two groups.
    assert.equal(groups[0].operation, 'export.produce');
    assert.equal(byReason([hold(1), hold(2, { operation: 'draft.finalise' })]).length, 2);
});

test('only what the server allows is offered, and an answer that needs a request needs one', () => {
    const none = { release: false, override: false, correct: false, emergency: false, own: true };
    const asked = { approval_id: 4, seen_digest: 'a' };

    assert.deepEqual(answersTo({ asked, may: none }), []);
    assert.deepEqual(answersTo({ asked, may: { ...none, release: true, override: true, correct: true } }), ['release', 'override', 'correction', 'refuse']);
    assert.deepEqual(answersTo({ asked: null, may: { ...none, release: true, emergency: true } }), ['emergency']);
});

test('no length is offered that the server would refuse', () => {
    assert.deepEqual(lengthsUpTo(24), [1, 4, 8, 24]);
    assert.equal(lengthsUpTo(168).at(-1), 168);
    assert.equal(lengthsUpTo(720).at(-1), 720);
});

test('what would happen is counted firmest first, and what would not happen is not mentioned', () => {
    const operations = [{ answers: [{ effect: 'proceeded' }, { effect: 'blocked' }] }, { answers: [{ effect: 'proceeded' }] }];

    assert.deepEqual(outcomesOf(operations), [{ code: 'blocked', count: 1 }, { code: 'proceeded', count: 2 }]);
    assert.deepEqual(counted({ proceeded: 0, released: 2, held: 5 }), [{ code: 'held', count: 5 }, { code: 'released', count: 2 }]);
});

test('a record is a link only where it has a page, and a word nobody knows has no colour', () => {
    const having = (...names) => ({ hasRoute: (name) => names.includes(name) });

    assert.deepEqual(recordPage({ source: 'risk', id: 7 }, 2, having('legal.risk')), { name: 'legal.risk', params: { risk: 7 }, query: { entity: 2 } });
    assert.equal(recordPage({ source: 'obligation', id: 7 }, 2, having('legal.risk')), null);
    assert.equal(recordPage({ source: 'elsewhere', id: 7 }, 2, having('legal.risk')), null);
    assert.equal(toneOf('held'), 'info');
    assert.equal(toneOf('something_new'), 'neutral');
});

test('a policy starts by watching, and nothing is stopped because something else is out of order', () => {
    const { posture, trigger, on_outage: outage, on_stale_rule: stale, on_missing_evidence: gap, on_integration_unavailable: accounts } = wordsOf();

    assert.deepEqual([posture, trigger, outage, stale, gap, accounts], ['observe', 'on_finding', 'proceed', 'proceed', 'proceed', 'proceed']);
    assert.equal(wordsOf({ posture: 'hold', escalate_after_hours: 8, on_outage: 'hold' }).escalate_after_hours, '8');
    assert.equal(wordsOf({ posture: 'hold', on_outage: 'hold' }).on_outage, 'hold');
});

test('what a form holds is sent as the server takes it', () => {
    const words = {
        ...wordsOf(), whose: 'legal_entity:3', operation: 'export.produce', posture: 'hold', severity: 'high', legal_rule_version_id: '12',
        escalate_after_hours: '8', title: 'Look first', title_ar: 'النظر أولًا', rationale: 'Because.',
    };

    assert.deepEqual(proposalOf(words), {
        scope_kind: 'legal_entity', legal_entity_id: 3, company_id: null, operation: 'export.produce', jurisdiction_id: null, activity_code: null,
        violation_type: null, severity: 'high', legal_rule_version_id: 12,
        mode: 'approval', advice: 'observe', trigger: 'on_finding', title: 'Look first', title_ar: 'النظر أولًا', rationale: 'Because.',
        on_missing_evidence: 'proceed', on_stale_rule: 'proceed', on_integration_unavailable: 'proceed', on_outage: 'proceed', escalate_after_hours: 8,
    });
    assert.deepEqual(['global', 'company:7'].map((whose) => proposalOf({ ...words, whose })).map((one) => [one.scope_kind, one.company_id, one.legal_entity_id]),
        [['global', null, null], ['company', 7, null]]);
});

test('what a later choice made meaningless is not sent', () => {
    const words = { ...wordsOf(), whose: 'global', severity: 'high', violation_type: 'late_filing', legal_rule_version_id: '12', trigger: 'every_time', posture: 'warn', escalate_after_hours: '8' };
    const { severity, violation_type: kind, legal_rule_version_id: rule, escalate_after_hours: hours } = proposalOf(words);

    assert.deepEqual([severity, kind, rule, hours], [null, null, null, null]);
    // What an existing policy is about is not the writer's to change, so it is not sent either.
    assert.equal('scope_kind' in proposalOf(words, { existing: true }), false);
    assert.equal('severity' in proposalOf(words, { existing: true }), false);
});
