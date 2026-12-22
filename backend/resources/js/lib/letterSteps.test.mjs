import test from 'node:test';
import assert from 'node:assert/strict';
import { eventsOf, mayChange, nextStep, replyTo } from './letterSteps.js';

const theirs = (over = {}) => ({ id: 1, direction: 'incoming', state: 'received', answered: false, masked: false, letters: [], available_transitions: ['rejected', 'accepted', 'closed'], ...over });
const words = { gaps: 0, paragraphs: [{}] };
const ours = (over = {}) => ({ id: 2, direction: 'outgoing', state: 'internal_draft', masked: false, draft: words, approval: null, legal_document_id: null, letters: [], available_transitions: ['approved', 'withdrawn'], ...over });
const given = (over = {}) => ({ status: 'approved', covers_this_letter: true, has_lapsed: false, consumed_at: null, ...over });
const clerk = { mayFile: true };

test('a letter from an authority is answered once, and the answer that was withdrawn does not count', () => {
    const reply = { id: 2, replies_to_id: 1, direction: 'outgoing', state: 'internal_draft' };

    assert.equal(nextStep(theirs(), clerk), 'prepare');
    assert.equal(nextStep(theirs({ letters: [reply] }), clerk), 'open');
    assert.equal(nextStep(theirs({ letters: [reply] }), { mayFile: false }), 'open', 'anybody who reads the letter may read its answer');
    assert.equal(nextStep(theirs({ letters: [{ ...reply, state: 'withdrawn' }] }), clerk), 'prepare');
    assert.equal(replyTo(theirs({ letters: [{ ...reply, state: 'withdrawn' }, { ...reply, id: 3 }] })).id, 3);

    for (const over of [{ answered: true }, { state: 'closed' }, { masked: true }]) assert.equal(nextStep(theirs(over), clerk), null);
    assert.equal(nextStep(theirs(), { mayFile: false }), null);
});

test('a draft is written, then asked about, then decided by somebody who may', () => {
    assert.equal(nextStep(ours({ draft: null }), clerk), 'write');
    assert.equal(nextStep(ours({ draft: { ...words, gaps: 1 } }), clerk), 'write');
    assert.equal(nextStep(ours({ draft: null, legal_document_id: 9 }), clerk), 'ask', 'a letter written elsewhere is approved as the paper it is');
    assert.equal(nextStep(ours(), clerk), 'ask');

    const pending = given({ status: 'pending' });
    assert.equal(nextStep(ours({ approval: { ...pending, may_decide: true } }), { mayFile: false }), 'decide');
    assert.equal(nextStep(ours({ approval: { ...pending, may_decide: false } }), clerk), null, 'it waits for somebody else');
    assert.equal(nextStep(ours({ approval: { ...pending, covers_this_letter: false, may_decide: true } }), clerk), 'ask', 'the words changed after it was asked');
    assert.equal(nextStep(ours({ approval: given({ status: 'rejected' }) }), clerk), 'ask');
});

test('a letter is recorded as sent only while the approval of these very words stands', () => {
    const approved = (over) => nextStep(ours({ state: 'approved', approval: given(over) }), clerk);

    assert.equal(approved(), 'send');
    assert.equal(approved({ has_lapsed: true }), 'ask');
    assert.equal(approved({ covers_this_letter: false }), 'revise');
    assert.equal(approved({ covers_this_letter: false, has_lapsed: true }), 'revise');
    assert.equal(approved({ consumed_at: '2026-12-22' }), 'revise');
    assert.equal(nextStep(ours({ state: 'approved', approval: given() }), { mayFile: false }), null);
    assert.equal(nextStep(ours({ state: 'sent', approval: given() }), clerk), null);
});

test('what may be recorded leaves out what has a step of its own, and what cannot happen to a letter we received', () => {
    assert.deepEqual(eventsOf(theirs()), ['closed']);
    assert.deepEqual(eventsOf(ours()), ['withdrawn']);
    assert.deepEqual(eventsOf(ours({ state: 'approved', available_transitions: ['sent', 'withdrawn'] })), ['withdrawn']);
    assert.deepEqual(eventsOf(ours({ state: 'sent', available_transitions: ['received', 'rejected', 'accepted', 'closed'] })), ['received', 'rejected', 'accepted', 'closed']);

    assert.equal(mayChange(ours({ state: 'approved' })), false);
    assert.equal(mayChange(theirs()), true);
    assert.equal(mayChange(theirs({ state: 'closed' })), false);
});
