/** The house, the way into it and the table of the group, as far as they can be reckoned without graphics. */
import assert from 'node:assert/strict';
import { readdirSync, readFileSync, statSync } from 'node:fs';
import test from 'node:test';
import { ShaderLib } from 'three';
import { problemsOfLayout, readPlan, STOREY } from '../../plan.js';
import { LAYOUTS } from '../../samples.js';
import { createRig } from '../camera.js';
import { ACCENTS, beyond, characterOf, floorAt, floorUnder, GROUND, houseOf, lanternOf, MOST, OUT, outline, SLAB, STONES, WOODS } from './house.js';
import { LEVEL, lay, levelsOf, stripsOf } from './life.js';
import { bodyOf, createStreet, facing, inPicture, passage, plateOf, poseAt, standpoint } from './path.js';
import { glassOf, solidOf, windowsOf } from './shapes.js';
import { linesOf, readsLeft } from './sign.js';
import { HOOKS, stacked, stackShader, stackUniforms } from './stack.js';
import { BOARD, BODY, firstLook, litBays, settle } from './table.js';
import { gardenOf } from './garden.js';
import { trialLayout, trialOffices } from './trial.js';

const SCREENS = [1600 / 900, 1024 / 768, 390 / 844];
const heights = Array.from({ length: MOST }, (_, n) => n + 1);
const worldOf = (floors) => readPlan(trialLayout(floors));
const own = Object.values(LAYOUTS).map((make) => readPlan(make()));

test('houses of one to twelve floors stand as high as their floors, whole in the picture on a wide screen, and near on a phone', () => {
    for (const n of heights) {
        assert.deepEqual(problemsOfLayout(trialLayout(n)), []);
        const house = houseOf(worldOf(n));
        assert.equal(house.floors, n);
        assert.equal(house.top, n * STOREY);
        assert.ok(house.core.top > house.top, 'the wall of stone stands above the roof');
        for (const aspect of SCREENS) {
            const pose = facing(house, aspect);
            const narrow = aspect < 0.9;
            const seen = bodyOf(house).map((p) => inPicture(p, pose, aspect));
            for (const at of seen) assert.ok((narrow || Math.abs(at.x) <= 1) && Math.abs(at.y) <= 1, `${n} floors, ${aspect.toFixed(2)}: ${at.x.toFixed(2)}, ${at.y.toFixed(2)}`);
            if (narrow) { // held upright one stands near: the name on the stone and the first rooms, not a strip in an empty street; the whole is a step back
                const { core, sign } = house;
                for (const x of [sign.x + (sign.flat ? 0 : -sign.w / 2), sign.x + (sign.flat ? sign.w : sign.w / 2)]) assert.ok(Math.abs(inPicture({ x, y: sign.y, z: core.z2 }, pose, aspect).x) < 1, `${n} floors: the name`);
                assert.ok(inPicture({ x: 4, y: 1, z: house.depth }, pose, aspect).x < 1, `${n} floors: the first room`);
                const scale = inPicture({ x: 0, y: STOREY, z: house.depth }, pose, aspect).y - inPicture({ x: 0, y: 0, z: house.depth }, pose, aspect).y;
                assert.ok(scale * n > 0.22 * Math.min(n, 3), `${n} floors: ${scale.toFixed(2)} a floor`);
                const street = createStreet(house, aspect);
                street.zoomBy(0.01);
                for (const p of bodyOf(house)) assert.ok(Math.abs(inPicture(p, street.want, aspect).x) <= 1, `${n} floors: the whole from further away`);
            }
            assert.ok(standpoint(pose).y > GROUND + 1, 'one stands on the street, not below it');
        }
    }
});

test('no leaf of a tree hangs before the name on the wall, from wherever the house is first seen', () => {
    for (const world of [...heights.map(worldOf), ...own]) {
        const house = houseOf(world);
        const { sign } = house;
        const leaves = gardenOf(house, solidOf(house));
        const from = sign.x + (sign.flat ? 0 : -sign.w / 2);
        for (const aspect of SCREENS) {
            const pose = facing(house, aspect);
            const corners = [from, from + sign.w].flatMap((x) => [0, sign.mark].map((y) => inPicture({ x, y: sign.y + y, z: sign.z }, pose, aspect)));
            const [xs, ys, deep] = [corners.map((c) => c.x), corners.map((c) => c.y), Math.min(...corners.map((c) => c.deep))];
            const before = leaves.filter((leaf) => { const at = inPicture(leaf, pose, aspect); return at.deep < deep && at.x > Math.min(...xs) && at.x < Math.max(...xs) && at.y > Math.min(...ys) && at.y < Math.max(...ys); });
            assert.equal(before.length, 0, `${world.id}, ${aspect.toFixed(2)}`);
        }
    }
});

test('on a phone a low house goes away into the height of the picture: no empty street below it, no empty sky for half of it', () => {
    const aspect = 390 / 844;
    for (const world of [worldOf(1), worldOf(2), ...own.filter((w) => w.floors.length <= 2)]) {
        const house = houseOf(world);
        const pose = facing(house, aspect);
        const top = inPicture({ x: house.core.x1, y: house.core.top, z: house.core.z2 }, pose, aspect).y;
        const water = inPicture({ x: house.pool.x1, y: GROUND, z: house.pool.z2 }, pose, aspect).y;
        assert.ok(top > 0.2 && top < 0.75, `${world.id}: the stone ends at ${top.toFixed(2)}`);
        assert.ok(water < -0.3 && water > -1, `${world.id}: the water at ${water.toFixed(2)}`);
        assert.ok(inPicture({ x: 10, y: 1, z: house.depth }, pose, aspect).x < 1, `${world.id}: ten metres of its front`);
    }
});

test('the plate of every floor begins at its own slab, one below the other, inside the picture', () => {
    for (const world of [...own, ...heights.map(worldOf)]) {
        const house = houseOf(world);
        const line = outline(house, OUT.slab);
        for (const aspect of SCREENS) {
            const pose = facing(house, aspect);
            const plates = world.floors.map((_, k) => plateOf(line, k, pose, aspect).at);
            plates.forEach((at, k) => {
                assert.ok(Math.abs(at.x) <= 1.02 && Math.abs(at.y) <= 1);
                if (k) assert.ok(at.y > plates[k - 1].y);
            });
        }
    }
});

test('a look from the street finds the floor it meets, and nothing beside the house', () => {
    const house = houseOf(worldOf(5));
    const from = { x: 40, y: 6, z: 60 };
    const to = (x, y, z) => ({ x: x - from.x, y: y - from.y, z: z - from.z });
    for (let k = 0; k < 5; k++) assert.equal(floorUnder(house, from, to(14, k * STOREY + 1.2, house.depth + OUT.slab)), k);
    assert.equal(floorUnder(house, from, to(-30, 4, house.depth)), null);
    assert.equal(floorUnder(house, from, to(14, 40, house.depth)), null);
    assert.equal(floorUnder(house, { x: 14, y: 60, z: 9 }, { x: 0, y: -1, z: 0 }), 4, 'from above: the uppermost');
    assert.equal(floorAt(house, GROUND), null);
    assert.equal(floorAt(house, -SLAB + 0.01), 0);
});

test('the way in is one move: no jump, the same back, never under the ground, and what is above is gone before the eye comes', () => {
    for (const n of [1, 5, 12]) {
        const world = worldOf(n);
        const house = houseOf(world);
        for (const aspect of SCREENS) for (const floor of [world.floors[0], world.floors.at(-1)]) {
            const rig = createRig();
            rig.over(floor, aspect);
            rig.jump();
            const street = createStreet(house, aspect);
            const there = { ...rig.now, y: rig.now.y + floor.level, lens: 24 };
            let before = null;
            const steps = 240;
            for (let k = 0; k <= steps; k++) {
                const p = k / steps;
                const now = passage(p);
                const pose = poseAt(street.now, there, now.eye);
                const eye = standpoint(pose);
                assert.ok(eye.y > GROUND + 0.5, `below the ground at ${p}`);
                if (before) {
                    const step = Math.hypot(eye.x - before.eye.x, eye.y - before.eye.y, eye.z - before.eye.z);
                    assert.ok(step < Math.max(3, before.pose.far * 0.09), `a jump of ${step.toFixed(1)} m at ${p}`);
                    for (const key of ['eye', 'front', 'rise', 'roofless', 'paper']) assert.ok(now[key] >= before.now[key] - 1e-9, `${key} goes back at ${p}`);
                }
                const slab = (floor.index + 1) * STOREY - SLAB; // what is above must not hang between the eye and the floor
                if (floor.index + 1 < n && eye.y > slab && beyond(house, eye.x, eye.z) < 1) assert.ok(slab + now.rise > eye.y + 1, `through a floor at ${p}`);
                before = { eye, now, pose };
            }
            assert.deepEqual(poseAt(street.now, there, passage(0).eye), { ...street.now });
            assert.deepEqual(poseAt(street.now, there, passage(1).eye), there);
        }
    }
});

test('whoever walks around the house stays before it and above the ground, and Home brings back the whole', () => {
    const house = houseOf(worldOf(5));
    const street = createStreet(house, SCREENS[0]);
    const home = { ...street.want };
    for (let k = 0; k < 60; k++) {
        street.moveBy(k % 2 ? 30 : -50, k % 3 ? -20 : 40);
        street.turnBy(35, -30);
        street.zoomBy(k % 4 ? 1.6 : 0.2, { x: 80, y: -40 });
        const eye = standpoint(street.want);
        assert.ok(eye.y > GROUND && beyond(house, eye.x, eye.z) > 1, `${eye.x}, ${eye.y}, ${eye.z}`);
    }
    street.home();
    assert.deepEqual(street.want, home);
    street.over(houseOf(worldOf(9)), SCREENS[2]); // an office that grows, on a screen that is turned
    assert.deepEqual(street.want, facing(houseOf(worldOf(9)), SCREENS[2]));
    let steps = 0;
    while (street.step(1 / 30)) assert.ok((steps += 1) < 400, 'it comes to rest');
});

test('a building keeps its face: said, or from its name, and offices differ', () => {
    assert.deepEqual(characterOf('a', { stone: 'grey', wood: 'oak', accent: 'teal' }), { stone: 'grey', wood: 'oak', accent: 'teal' });
    const some = Array.from({ length: 60 }, (_, n) => characterOf(`office${n}`));
    for (const [key, list] of [['stone', STONES], ['wood', WOODS], ['accent', ACCENTS]]) assert.deepEqual(new Set(some.map((c) => c[key])), new Set(list));
    assert.deepEqual(characterOf('office7'), some[7]);
    assert.ok(STONES.includes(characterOf('a', { stone: 'gold' }).stone), 'what is unknown is no stone');
});

test('the lantern goes up through the rooms where people meet, and a house without one in its middle has none', () => {
    const world = worldOf(5);
    const lantern = lanternOf(world);
    assert.deepEqual(lantern.rooms.map((r) => r.floor), [0, 1, 2, 3, 4]);
    for (const { room } of lantern.rooms) assert.equal(world.rooms.get(room).kind, 'meeting');
    const far = trialLayout(3);
    for (const f of far.floors) f.rooms = f.rooms.filter((r) => r.kind !== 'meeting');
    assert.equal(lanternOf(readPlan(far)), null);
});

test('light tells the truth: a quiet floor is quiet, work and a meeting light their own room, and leaving ends it', () => {
    const world = worldOf(5);
    const quiet = levelsOf(world, {});
    for (const level of [...quiet.rooms.values(), ...quiet.floors.values()]) assert.equal(level, LEVEL.empty);
    const seat = [...world.seats.values()].find((s) => s.kind === 'work' && s.floor === 'f2');
    const table = world.floors[3].rooms.find((r) => r.kind === 'meeting').id;
    const now = levelsOf(world, { people: [{ floor: 'f5', room: 'f5.a' }], working: new Set([seat.id]), meetings: new Set([table]) });
    for (const [room, level] of now.rooms) assert.equal(level, room === seat.room || room === table ? LEVEL.works : room === 'f5.a' ? LEVEL.there : LEVEL.empty, room);
    for (const f of ['f1', 'f3']) assert.equal(now.floors.get(f), LEVEL.empty);
    for (const f of ['f2', 'f4']) assert.ok(now.floors.get(f) > now.floors.get('f5'));
    assert.deepEqual(levelsOf(world, { working: new Set(['nobody:1']), meetings: new Set() }), quiet, 'a place that is not there lights nothing');
});

test('the maps of the floors lie one above the other on one sheet and are not mixed', () => {
    const sheet = new Uint8Array(8 * 4 * 2 * 4);
    const one = (v) => ({ width: 3, height: 5, data: new Uint8Array(3 * 5 * 4).fill(v) });
    lay(sheet, 8, 4, 0, one(40));
    lay(sheet, 8, 4, 1, one(200));
    assert.ok(sheet.subarray(0, 8 * 4 * 4).every((v) => v === 40) && sheet.subarray(8 * 4 * 4).every((v) => v === 200));
    const plan = { x: -1, z: -1, w: 30, d: 20 };
    stripsOf([plan, plan, plan]).forEach(([x, z, w, d], k) => {
        for (const at of [plan.z + 0.2, plan.z + plan.d - 0.2]) { const v = (at - z) * d; assert.ok(v > k / 3 && v < (k + 1) / 3, `floor ${k}: ${v}`); }
        assert.ok(Math.abs((plan.x - x) * w) < 1e-6);
    });
});

test('the name on the wall is whole and within it, in Arabic and in English, however long', () => {
    const wide = (words) => words.length * 0.55; // a letter is about half as wide as it is high
    const room = { width: 4, height: 6, most: 1.1 };
    for (const name of ['P', 'Premier', 'شركة بريمير القابضة للاستثمار والتطوير العقاري والخدمات المالية', 'International Trading, Contracting and Industrial Development Holding', 'a b c d e f g h i j k l m n o p q r s t', 'Donaudampfschifffahrtsgesellschaft']) {
        const { lines, size } = linesOf(name, wide, room);
        assert.equal(lines.join(' '), name);
        assert.ok(lines.every((line) => wide(line) * size <= room.width + 1e-9) && lines.length * size <= room.height, name);
        assert.ok(size > 0 && size <= room.most);
    }
    assert.deepEqual(linesOf('  ', wide, room).lines, []);
    assert.ok(readsLeft('شركة') && !readsLeft('Premier'));
});

test('on the table windows are lit as the share says: none for none, all for all, at least one for a little', () => {
    const lit = (part) => litBays(20, part, 7).filter(Boolean).length;
    assert.deepEqual([0, 0.001, 0.5, 1, 3, undefined, -1].map(lit), [0, 1, 10, 20, 20, 0, 0]);
    assert.deepEqual(litBays(20, 0.4, 7), litBays(20, 0.4, 7), 'the same windows');
    const [few, more] = [litBays(20, 0.2, 7), litBays(20, 0.6, 7)];
    assert.ok(few.every((on, n) => !on || more[n]), 'who comes puts a light on; nobody else puts one out');
});

test('one to twelve offices stand on the table without touching', () => {
    assert.deepEqual(settle(0, 1.6), [], 'who may open none sees the empty table');
    for (const aspect of SCREENS) for (let count = 1; count <= 12; count++) {
        const places = settle(count, aspect);
        assert.equal(places.length, count);
        places.forEach((a, n) => places.slice(n + 1).forEach((b) => assert.ok(Math.abs(a.x - b.x) >= BOARD.x2 - BOARD.x1 || Math.abs(a.z - b.z) >= BOARD.z2 - BOARD.z1)));
    }
    assert.equal(trialOffices(12).length, 12);
});

test('from the first look at the table at most a quarter of the front of any house is behind another, the higher ones stand behind', () => {
    const seenOf = (tops, aspect) => {
        const models = settle(tops.length, aspect, tops).map((at, n) => ({ x: at.x - (BOARD.x1 + BOARD.x2) / 2, z: at.z - (BOARD.z1 + BOARD.z2) / 2, top: tops[n] }));
        const eye = standpoint(firstLook(models, aspect));
        const meets = (p, m) => { // does the look at a point go through this house, stone and all?
            let [from, to] = [0, 0.999];
            for (const [key, low, high] of [['x', m.x - 7, m.x + BODY.width], ['y', 0, m.top], ['z', m.z, m.z + BODY.depth]]) {
                const [a, b] = [(low - eye[key]) / (p[key] - eye[key]), (high - eye[key]) / (p[key] - eye[key])];
                from = Math.max(from, Math.min(a, b)); to = Math.min(to, Math.max(a, b));
            }
            return from < to;
        };
        return models.map((m) => {
            const front = Array.from({ length: 13 * 7 }, (_, n) => ({ x: m.x - 7 + ((n % 13) / 12) * (BODY.width + 7), y: (m.top * Math.floor(n / 13)) / 6, z: m.z + BODY.depth + 0.5 }));
            return front.filter((p) => models.some((o) => o !== m && meets(p, o))).length / front.length;
        });
    };
    const high = (floors) => floors * STOREY + 1.5;
    for (const aspect of SCREENS) for (let count = 2; count <= 12; count++) {
        for (const tops of [...[1, 3, 5, 8].map((n) => Array(count).fill(high(n))), trialOffices(count).map((o) => high(o.floors)), trialOffices(count).map((o) => high(o.floors)).reverse()]) {
            const worst = Math.max(...seenOf(tops, aspect));
            assert.ok(worst <= 0.25, `${count} offices, ${aspect.toFixed(2)}: ${worst.toFixed(2)}`);
        }
    }
});

test('a house of any height stays within its measure of triangles, and every number in it is one', () => {
    for (const n of heights) {
        const house = houseOf(worldOf(n));
        let all = 0;
        for (const body of [solidOf(house), glassOf(house), solidOf(house, { model: true }), windowsOf(house).b]) {
            const parts = body.done();
            for (const [key, list] of Object.entries(parts)) if (key !== 'points') assert.ok(list.every(Number.isFinite), `${n} floors: ${key}`);
            assert.ok(parts.position.length > 0 && parts.index.every((i) => i * 3 < parts.position.length));
            all = Math.max(all, parts.index.length / 3);
        }
        assert.ok(all < 60000, `${n} floors: ${all}`);
    }
});

test('the materials of the rooms still have the places in their shader where the house takes hold', () => {
    const rooms = readFileSync(new URL('../surfaces.js', import.meta.url), 'utf8');
    const { vertexShader, fragmentShader } = ShaderLib.standard;
    for (const hook of HOOKS) assert.ok(rooms.includes(hook) || fragmentShader.includes(hook), `surfaces.js has no "${hook}" any more`);
    assert.ok(rooms.includes('varying vec3 vAt;'));
    const shared = { uPlan: {}, uLevel: {}, uLamp: {} };
    const lit = { uniforms: {}, vertexShader, fragmentShader: `${HOOKS.slice(0, 3).join('\n')}\n${fragmentShader}` };
    stackShader(lit, stackUniforms(), shared);
    for (const text of ['vec4 planHere()', '#define uLevel', '#define uLamp', 'float sun_ =']) assert.ok(lit.fragmentShader.includes(text), text);
    assert.ok(lit.vertexShader.includes('uRise > 0.0') && lit.uniforms.uStack && lit.uniforms.uPlanOne === shared.uPlan);
    const other = { uniforms: {}, vertexShader, fragmentShader };
    stackShader(other, stackUniforms(), shared);
    assert.equal(other.fragmentShader, fragmentShader, 'what takes no part in the light of the rooms stays as it is');
    // every material is taken in once, also one that comes later, and does first what it did before
    const did = [];
    const surfaces = stacked({ shared, materials: { wall: { onBeforeCompile: () => did.push('wall') } }, lit: (m) => m });
    const late = { onBeforeCompile: () => did.push('late') };
    assert.equal(surfaces.lit(surfaces.lit(late)), late);
    for (const m of [surfaces.materials.wall, late]) m.onBeforeCompile({ uniforms: {}, vertexShader, fragmentShader }, null);
    assert.deepEqual(did, ['wall', 'late']);
});

test('nothing of the house is loaded before somebody goes there, and what is loaded then is small', () => {
    const here = new URL('./', import.meta.url);
    const text = (file) => readFileSync(new URL(file, here), 'utf8');
    const takes = (file, seen = new Set()) => {
        if (seen.has(file)) return seen;
        seen.add(file);
        for (const [, from] of text(file).matchAll(/^import\s[^;]*?from\s+'(\.\/[^']+)'/gm)) takes(from.slice(2), seen);
        return seen;
    };
    const stage = readFileSync(new URL('../index.js', here), 'utf8');
    const first = [...stage.matchAll(/^import\s[^;]*?from\s+'\.\/tower\/([^']+)'/gm)].map((m) => m[1]);
    assert.deepEqual(first, ['stack.js']);
    assert.deepEqual([...takes('stack.js')].sort(), ['house.js', 'stack.js']);
    assert.match(stage, /import\('\.\/tower\/index\.js'\)/);
    const files = readdirSync(here).filter((f) => f.endsWith('.js'));
    assert.ok(files.reduce((n, f) => n + statSync(new URL(f, here)).size, 0) < 200 * 1024);
    assert.ok(readdirSync(here).every((f) => /\.m?js$/.test(f)), 'the house is reckoned: no picture and no model');
});
