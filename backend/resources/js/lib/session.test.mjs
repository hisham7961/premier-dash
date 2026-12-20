/*
 * When a session's end is announced.
 *
 * The expiry the server returns at sign-in was stored and never read, so the dashboard
 * dropped the reader on the sign-in screen mid-task with no warning (SEC-09).
 */
import test from 'node:test';
import assert from 'node:assert/strict';

const { remainingMs, isEnding, minutesLeft, SESSION_WARNING_MS } = await import('./session.js');

const NOW = Date.parse('2026-12-14T09:00:00Z');
const inMinutes = (n) => new Date(NOW + n * 60000).toISOString();

test('a session with no stated end is never warned about', () => {
    assert.equal(remainingMs(null, NOW), null);
    assert.equal(remainingMs('', NOW), null);
    assert.equal(isEnding(remainingMs(null, NOW)), false);
});

test('an unreadable expiry is treated as no expiry rather than as an expired one', () => {
    assert.equal(remainingMs('not a date', NOW), null);
    assert.equal(isEnding(remainingMs('not a date', NOW)), false);
});

test('a session with hours left says nothing', () => {
    assert.equal(isEnding(remainingMs(inMinutes(180), NOW)), false);
});

test('the warning starts a quarter of an hour out, and not a minute before', () => {
    assert.equal(SESSION_WARNING_MS, 15 * 60 * 1000);
    assert.equal(isEnding(remainingMs(inMinutes(16), NOW)), false);
    assert.equal(isEnding(remainingMs(inMinutes(15), NOW)), true);
    assert.equal(isEnding(remainingMs(inMinutes(1), NOW)), true);
});

test('a session that has already ended is not an ending one', () => {
    // Past the end there is nothing to warn about: the next request answers 401 and the
    // reader is told they were signed out, which is a different message.
    assert.equal(isEnding(remainingMs(inMinutes(-1), NOW)), false);
    assert.equal(isEnding(remainingMs(inMinutes(0), NOW)), false);
});

test('the number in the warning is whole minutes, rounded up, never zero', () => {
    assert.equal(minutesLeft(14 * 60000 + 30000), 15);
    assert.equal(minutesLeft(60000), 1);
    assert.equal(minutesLeft(40000), 1);
    assert.equal(minutesLeft(0), 1);
    assert.equal(minutesLeft(null), 1);
});
