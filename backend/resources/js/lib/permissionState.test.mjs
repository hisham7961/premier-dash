import { strict as assert } from 'node:assert';
import test from 'node:test';
import { DENY, GRANT, INHERIT, conflicts, stateOf, summarise, wouldHold } from './permissionState.js';

const row = (over = {}) => ({
    key: 'finance.view_profit',
    sensitive: true,
    from_role: false,
    override: null,
    effective: false,
    source: 'none',
    ...over,
});

test('a permission nobody has decided about follows the role', () => {
    assert.equal(wouldHold(row({ from_role: true, effective: true, source: 'role' })), true);
    assert.equal(wouldHold(row()), false);
});

test('a revoke takes away what the role grants', () => {
    const r = row({ from_role: true, override: 'revoked', effective: false, source: 'override' });

    assert.equal(stateOf(r), DENY);
    assert.equal(wouldHold(r), false);
    assert.equal(conflicts(r), true);
});

test('a grant hands over what the role is silent about', () => {
    const r = row({ override: 'granted', effective: true, source: 'override' });

    assert.equal(stateOf(r), GRANT);
    assert.equal(wouldHold(r), true);
    assert.equal(conflicts(r), true);
});

test('an override that agrees with the role is not a conflict', () => {
    assert.equal(conflicts(row({ from_role: true, override: 'granted', source: 'override' })), false);
});

/*
 * The owner has no role. Reading `from_role` for them reported nought permissions out of
 * thirty-eight on a screen headed "the owner holds everything", which is how this was found.
 */
test('the owner holds everything, from the account rather than from a role', () => {
    const r = row({ from_role: false, override: null, effective: true, source: 'owner' });

    assert.equal(wouldHold(r), true);
    assert.equal(conflicts(r), false);
    assert.equal(summarise([r]).held, 1);
});

test('what an engagement opens for an adviser is held, though no role grants it', () => {
    const opened = row({ key: 'legal.view', source: 'engagement', effective: true });
    const not = row({ key: 'tax.view_exposure', source: 'none' });

    assert.equal(wouldHold(opened), true);
    assert.equal(wouldHold(not), false);
    assert.equal(summarise([opened, not]).held, 1);
    assert.equal(conflicts(opened, DENY), false, 'there is no role to differ from');
});

test('an unsaved edit is counted, not the state it is replacing', () => {
    const rows = [
        row({ key: 'sales.view', sensitive: false, from_role: true, effective: true, source: 'role' }),
        row({ key: 'finance.view_profit', from_role: false, effective: false, source: 'none' }),
    ];

    const pending = { 'sales.view': DENY, 'finance.view_profit': GRANT };
    const counts = summarise(rows, (r) => pending[r.key] ?? stateOf(r));

    assert.deepEqual(counts, { total: 2, held: 1, sensitive: 1, overridden: 2, conflicts: 2 });
});

test('clearing an override back to inherit returns the row to the role', () => {
    const r = row({ from_role: true, override: 'revoked', effective: false, source: 'override' });

    assert.equal(wouldHold(r, INHERIT), true);
    assert.equal(conflicts(r, INHERIT), false);
});
