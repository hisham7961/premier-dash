/* A floor laid down: everything of the plan stands on it once, from the back to the front, and what is lifted goes up. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { ASIDE, CUT, LAID, LEFT, UPRIGHT, around, lifted, standingOn } from './standing.js';
import { readPlan } from './plan.js';
import { LAYOUTS } from './samples.js';

const matrix = (text) => text.match(/-?[\d.]+/g).map(Number);
const go = ([a, b, c, d], [x, y]) => [a * x + c * y, b * x + d * y];

test('what is laid down is put up again by the other matrix, and what is lifted goes straight up', () => {
    const [down, up] = [matrix(LAID), matrix(UPRIGHT)];
    const back = go(down, go(up, [3, 2]));
    assert.ok(Math.abs(back[0] - 3) < 0.01 && Math.abs(back[1] - 2) < 0.01);
    const [foot, head] = [go(down, [5, 4]), go(down, lifted([5, 4], 1))];
    assert.ok(Math.abs(foot[0] - head[0]) < 1e-9 && head[1] < foot[1]);
    assert.deepEqual([ASIDE, LEFT], [-down[2], down[3]]);
});

test('an outline holds every point it was given, and none within it', () => {
    assert.equal(around([[0, 0], [2, 0], [2, 2], [0, 2], [1, 1], [1, 0]]).length, 4);
});

test('all walls, chairs and pieces that stand are there once, and the nearer covers the farther', () => {
    for (const layout of Object.values(LAYOUTS).map((make) => make())) {
    const plan = readPlan(layout);
    for (const floor of plan.floors) {
        const seats = [...plan.seats.values()].filter((one) => one.floor === floor.id);
        const all = standingOn(floor, seats);
        assert.equal(new Set(all.map(({ key }) => key)).size, all.length);
        for (const wall of floor.walls) assert.ok(all.some(({ key }) => key.startsWith(`${wall.id}/`)), wall.id);
        for (const seat of seats) assert.ok(all.some(({ key }) => key === seat.id), seat.id);
        for (const piece of floor.pieces.filter(({ kind }) => kind === 'desk')) assert.ok(all.some(({ key, look }) => key === piece.id && look === 'desk'), piece.id);
        assert.deepEqual(all.map(({ at }) => at), all.map(({ at }) => at).sort((a, b) => a - b));
    }
    }
    assert.ok(CUT < 1.2, 'one looks over the walls into every room');
});
