/* A layout as it is sent, and where the name of a room is written. */
import test from 'node:test';
import assert from 'node:assert/strict';

globalThis.window ??= globalThis;
const { asSent, nameAt } = await import('./arrange.js');

test('what is sent says of every name and of the character what holds, also that there is none', () => {
    const room = (id, more) => ({ id, label: 'Finance', label_ar: 'المالية', ...more });
    const { character, floors: [floor] } = asSent({ floors: [{ id: 'f0', label: 'Lobby', label_ar: 'البهو', named: true, rooms: [room('a', { named: false }), room('b', { named: true }), room('c', { named: true, names: { en: '', ar: '' } }), room('d', { names: { en: 'Books', ar: '' } }), room('e')] }] });
    assert.deepEqual(character, {});
    assert.deepEqual(floor.names, { en: 'Lobby', ar: 'البهو' });
    assert.deepEqual(floor.rooms.map(({ names }) => names), [null, { en: 'Finance', ar: 'المالية' }, null, { en: 'Books', ar: '' }, null]);
});

test('the name of a room is written within its own room, under its back wall on the plan and over its front edge in the model', () => {
    const size = { width: 80, height: 24 };
    assert.deepEqual(nameAt({ x: 300, y: 200 }, size, 900, true), { x: 260, y: 206 });
    const { x, y } = nameAt({ x: 300, y: 200 }, size, 900, false);
    assert.deepEqual([x, y + size.height < 200], [260, true]);
    assert.deepEqual([nameAt({ x: 0, y: 5 }, size, 900, false), nameAt({ x: 899, y: 200 }, size, 900, true).x], [{ x: 4, y: 4 }, 816]);
});
