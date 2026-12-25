/** The people of the office without graphics: their files, their movements, their hands and feet. */
import assert from 'node:assert/strict';
import { existsSync, readdirSync, readFileSync, statSync } from 'node:fs';
import { test } from 'node:test';
import { castOf } from './cast.js';
import { createLibrary } from './library.js';
import { ACCENTS, CLOTHS } from './dress.js';
import { Face, LOOKS } from './face.js';
import { ACTIONS, bearing, BONES, Doings } from './movements.js';
import { LEVELS, levelFor, Puppet } from './puppet.js';
import { Bones, HOLDS, RECORDED } from './skeleton.js';
import { paintOf, THINGS } from './things.js';
import { chance } from './turns.js';

const office = new URL('../../../office/', import.meta.url);
const CAST = JSON.parse(readFileSync(new URL('cast.json', office), 'utf8'));
const KEYS = Object.keys(CAST.cast);
const path = (name) => new URL(name, office);
const size = (name) => statSync(path(name)).size;
const at = (bone) => BONES.indexOf(bone);

/** The library with files from the disk; pictures are not read, there is nothing here to draw them. */
const library = createLibrary({
    find: (name) => (/\.webp$/.test(name) ? null : name),
    read: async (name) => { const b = readFileSync(path(name)); return b.buffer.slice(b.byteOffset, b.byteOffset + b.byteLength); },
});
const jsonOf = (name) => { const b = readFileSync(path(name)); return JSON.parse(b.subarray(20, 20 + b.readUInt32LE(12)).toString()); };
const clips = {};
for (const kind of ['women', 'men']) clips[kind] = new Map([...await library.clips(kind, false), ...await library.clips(kind, true)].map((c) => [c.name, c]));
const { skeletonOf } = await import('./library.js');
const { GLTFLoader } = await import('three/addons/loaders/GLTFLoader.js');
const bodies = {};
for (const key of ['w01', 'm01']) {
    const b = readFileSync(path(`people/${key}.glb`));
    bodies[key[0] === 'w' ? 'women' : 'men'] = skeletonOf(await new GLTFLoader().parseAsync(b.buffer.slice(b.byteOffset, b.byteOffset + b.byteLength), ''));
}

/** A body of one kind that does something, moved to a moment, and where its bones are then. */
function moved(kind, action, { seat, table = null, hold = null, seed = 'a' } = {}) {
    const body = new Bones(bodies[kind].places, kind), doings = new Doings(clips[kind], chance(seed), kind);
    body.sitting(seat, table);
    if (hold) { body.hold = HOLDS[hold]; body.held = 1; }
    doings.start(action, { fade: 0.001, table: Boolean(table) });
    return { body, doings, to(dt) { doings.move(dt); body.reckon(doings.reckon()); return (bone) => [...body.place.subarray(at(bone) * 3, at(bone) * 3 + 3)]; } };
}
const apart = (a, b) => Math.hypot(a[0] - b[0], a[1] - b[1], a[2] - b[2]);

test('everybody of the list has all files, a portrait, and nobody else has any', () => {
    for (const key of KEYS) {
        for (const end of ['glb', 'near.glb', 'webp', 'small.webp', 'normal.webp', 'mask.webp']) assert.ok(existsSync(path(`people/${key}.${end}`)), `${key}.${end}`);
        assert.ok(size(`faces/${key}.webp`) <= 25 * 1024, `the portrait of ${key} is light`);
    }
    const known = new Set([...KEYS, 'moves']);
    for (const name of readdirSync(path('people/'))) assert.ok(known.has(name.split('.')[0]), `${name} belongs to somebody`);
    for (const kind of ['women', 'men']) for (const more of ['', '.more']) assert.ok(existsSync(path(`people/moves.${kind}${more}.glb`)));
});

test('all people and movements stay within 8 MB, and what the first picture needs within 3 MB', () => {
    const names = readdirSync(path('people/'));
    const sum = (list) => list.reduce((all, name) => all + size(`people/${name}`), 0);
    assert.ok(sum(names) <= 8e6, `${sum(names)}`);
    const first = names.filter((n) => /^moves\.(women|men)\.glb$|^\w\d\d\.(glb|small\.webp|mask\.webp)$/.test(n));
    assert.equal(first.length, KEYS.length * 3 + 2);
    assert.ok(sum(first) <= 3e6, `${sum(first)}`);
});

test('four levels of every figure, each within what it may weigh, with what an AI and what a human wears apart', () => {
    for (const key of KEYS) {
        const meshes = [...jsonOf(`people/${key}.near.glb`).meshes, ...jsonOf(`people/${key}.glb`).meshes];
        const most = { near: 9000, middle: 3500, far: 1000, away: 350 };
        assert.deepEqual(meshes.map((m) => m.name), Object.keys(most));
        for (const { name, extras: { ai, all, human } } of meshes) {
            for (const own of [ai, human]) assert.ok((all + own) / 3 <= most[name] + 10, `${key} ${name}`);
            if (name !== 'away') assert.ok(ai > 0 && human > 0, `${key} ${name}: a sign for each`);
        }
        const { extras } = jsonOf(`people/${key}.glb`).asset;
        assert.deepEqual(extras.wears, CAST.cast[key].usual, `${key}: the list says what the figure wears`);
        assert.deepEqual(extras.looks, [...LOOKS]);
        assert.ok(extras.wears[0] in CLOTHS && extras.wears[1] in ACCENTS && extras.tall > 0.9 && extras.tall < 1.1);
    }
});

test('the colours that can be chosen are the colours that are there', () => {
    assert.deepEqual(Object.keys(CLOTHS), CAST.cloths);
    assert.deepEqual(Object.keys(ACCENTS), CAST.accents);
});

test('every action has its movement for women and for men, and what lasts comes round without a jump', () => {
    for (const kind of ['women', 'men']) for (const [action, what] of Object.entries(ACTIONS)) {
        for (const name of [what.clip, what.table, what.over].filter(Boolean)) assert.ok(clips[kind].has(name), `${kind} ${action}: ${name}`);
        const clip = clips[kind].get(what.clip);
        assert.equal(Boolean(what.once), !clip.loop, action);
        if (what.once) continue;
        const it = moved(kind, action, what.table ? { seat: 0.46, table: { far: 0.32, high: 0.74 } } : {});
        const { length } = it.doings.now.clip;
        it.doings.now.time = length - 0.005; it.doings.part = 1;
        const end = it.to(0), before = ['Head', 'L_Hand', 'R_Hand', 'L_Foot', 'R_Foot'].map(end);
        const start = it.to(0.01);
        ['Head', 'L_Hand', 'R_Hand', 'L_Foot', 'R_Foot'].forEach((b, i) => assert.ok(apart(before[i], start(b)) < 0.035, `${kind} ${action} ${b}: ${apart(before[i], start(b))}`));
    }
});

test('going over from anything into anything, even interrupted, no hand and no head leaps', () => {
    for (const kind of ['women', 'men']) {
        const names = Object.keys(ACTIONS);
        const it = moved(kind, 'stand', { seat: 0.46, table: { far: 0.32, high: 0.74 } });
        let last = ['Head', 'L_Hand', 'R_Hand'].map(it.to(1 / 30));
        const next = chance('go');
        for (let n = 0; n < 400; n++) {
            if (n % 9 === 0) it.doings.start(names[Math.floor(next() * names.length)], { table: true });
            const now = ['Head', 'L_Hand', 'R_Hand'].map(it.to(1 / 60));
            now.forEach((p, i) => assert.ok(apart(p, last[i]) < 0.14, `${kind} ${it.doings.now.action}: ${apart(p, last[i])}`));
            last = now;
        }
    }
});

test('whoever listens at a table changes his posture within half a minute, softly, and his hands stay on the table or go to his chin', () => {
    for (const kind of ['women', 'men']) for (const action of ['listen', 'sit']) {
        const it = moved(kind, action, { seat: 0.46, table: { far: 0.32, high: 0.74 } });
        const hands = ['L_Hand', 'R_Hand'];
        const first = hands.map(it.to(1 / 30));
        let last = first, farthest = 0, quickest = 0;
        for (let n = 0; n < 30 * 60; n++) {
            const now = hands.map(it.to(1 / 60));
            now.forEach((p, i) => { farthest = Math.max(farthest, apart(p, first[i])); quickest = Math.max(quickest, apart(p, last[i]) * 60); assert.ok(p[1] > 0.7 && p[1] < 1.35, `${kind} ${action}: a hand at ${p[1]}`); });
            last = now;
        }
        if (action === 'listen') assert.ok(farthest > 0.12, `${kind} ${action}: ${farthest}`);
        assert.ok(quickest < 1.6, `${kind} ${action}: ${quickest} m/s`);
    }
});

test('a foot that stands does not slide when one goes as fast as the steps say', () => {
    for (const kind of ['women', 'men']) {
        const it = moved(kind, 'walk'), pace = clips[kind].get('walk').pace;
        it.to(0.4);
        let slid = 0, count = 0, last = null;
        for (let n = 0; n < 120; n++) {
            const p = it.to(1 / 60);
            const feet = ['L_Toe0', 'R_Toe0'].map(p).map(([x, y, z]) => [x, y, z + (pace * n) / 60]);
            const low = feet[0][1] < feet[1][1] ? 0 : 1;
            if (last && last.low === low) { slid += Math.abs(feet[low][2] - last.feet[low][2]); count += 1; }
            last = { feet, low };
        }
        assert.ok((slid / count) * 60 < 0.2, `${kind}: ${((slid / count) * 60).toFixed(3)} m a second`);
    }
});

test('seated at any desk the hands lie on it and never in it, and the feet stay on the floor', () => {
    for (const kind of ['women', 'men']) for (const action of ['type', 'write', 'sit', 'read', 'wait', 'listen']) for (const far of [0.28, 0.32, 0.4]) for (const height of [0.72, 0.76]) {
        const it = moved(kind, action, { seat: 0.47, table: { far, high: height } });
        for (let n = 0; n < 14; n++) {
            const p = it.to(0.7);
            for (const side of ['L', 'R']) {
                const [, y, z] = p(`${side}_Hand`);
                if (z > far) assert.ok(y > height + 0.012, `${kind} ${action} ${side}: the hand ${y.toFixed(3)} over ${height}`);
                if (action === 'type') assert.ok(z > far - 0.03 && // a wrist rests at the edge, the fingers are over it
                     y < height + 0.12, `${kind}: at the keys ${z.toFixed(2)} ${y.toFixed(2)}`);
                const foot = p(`${side}_Foot`)[1];
                assert.ok(foot > 0.02 && foot < 0.2, `${kind} ${action}: the foot ${foot.toFixed(3)}`);
            }
        }
    }
});

test('the seat is where the hips are, whatever its height', () => {
    for (const kind of ['women', 'men']) for (const seat of [0.42, 0.47]) {
        const p = moved(kind, 'sit', { seat }).to(1);
        assert.ok(Math.abs(p('Pelvis')[1] - RECORDED[kind].hips - (seat - RECORDED[kind].seat)) < 0.03);
    }
});

test('a thing is carried where it belongs while walking, and the other arm goes on swinging', () => {
    assert.deepEqual(Object.keys(HOLDS), THINGS);
    for (const kind of ['women', 'men']) for (const what of THINGS) {
        const it = moved(kind, 'walk', { hold: what }), hold = HOLDS[what];
        const own = [], other = [];
        for (let n = 0; n < 24; n++) {
            const p = it.to(0.1), hips = p('Pelvis');
            own.push(apart(p(hold.side ? 'R_Hand' : 'L_Hand').map((v, k) => v - hips[k]), hold.at));
            other.push(p(hold.side ? 'L_Hand' : 'R_Hand')[2]);
        }
        assert.ok(Math.max(...own) < 0.12, `${kind} ${what} ${Math.max(...own)}`);
        assert.ok(Math.max(...other) - Math.min(...other) > 0.12, `${kind} ${what}`);
    }
});

test('the last step ends with the feet beside each other', () => {
    for (const kind of ['women', 'men']) {
        const it = moved(kind, 'walk');
        it.to(1.1);
        it.doings.start('stand');
        for (let n = 0; n < 18; n++) it.doings.move(1 / 60);
        const was = it.doings.was, { pass, length } = was.clip;
        assert.ok(Math.min(...pass.map((p) => Math.abs((((was.time - p) % length) + length * 1.5) % length - length / 2))) < 0.05);
    }
});

test('people differ, and each is the same tomorrow', () => {
    const own = (seed) => JSON.stringify(bearing(chance(seed)));
    assert.equal(own('e12'), own('e12'));
    assert.equal(new Set(Array.from({ length: 30 }, (_, i) => own(`e${i}`))).size, 30);
    for (let i = 0; i < 60; i++) { const b = bearing(chance(`e${i}`)); assert.ok(b.speed > 0.9 && b.speed < 1.1 && Math.abs(b.lean) < 0.06); }
});

test('lips follow the sound, close without it, and the eyes blink now and then', () => {
    const face = new Face(chance('a'));
    let loud = 1, blinks = 0, was = 0;
    const voice = { level: () => loud };
    for (let n = 0; n < 30; n++) face.move(1 / 30, { action: 'talk_sitting', voice });
    assert.ok(face.now.open > 0.35 && face.now.open <= 0.6);
    loud = 0;
    for (let n = 0; n < 30; n++) face.move(1 / 30, { action: 'talk_sitting', voice });
    assert.ok(face.now.open < 0.03);
    for (let n = 0; n < 30 * 60; n++) { face.move(1 / 30, { action: 'sit', voice: null }); if (face.now.blink > 0.5 && was <= 0.5) blinks += 1; was = face.now.blink; }
    assert.ok(blinks > 6 && blinks < 40, `${blinks} in a minute`);
    const still = new Face(chance('a'));
    for (let n = 0; n < 600; n++) { still.move(1 / 30, { action: 'sit', voice: null, calm: true }); assert.ok(still.now.blink < 0.2); }
});

test('who is far away is drawn with less, moved less often, and does not flicker between two levels', () => {
    for (const quality of Object.keys(LEVELS)) {
        assert.equal(levelFor(500, quality), 'near');
        assert.equal(levelFor(3, quality), 'away');
        for (const [name, below] of [['near', 'middle'], ['middle', 'far'], ['far', 'away']]) {
            const px = LEVELS[quality][name];
            assert.equal(levelFor(px * 0.97, quality, name), name);
            assert.equal(levelFor(px * 1.02, quality, below), below);
        }
        const waits = LEVELS[quality].wait.map(([, w]) => w);
        assert.deepEqual(waits, [...waits].sort((a, b) => a - b));
    }
});

const { BufferAttribute, BufferGeometry, Texture } = await import('three');
const shape = () => { const g = new BufferGeometry(); g.setAttribute('position', new BufferAttribute(new Float32Array(9), 3)); g.setIndex([0, 1, 2]); return { geometry: g, ranges: { ai: [0, 3], human: [0, 3], none: [0, 3] } }; };
const puppet = (kind = 'women') => {
    const base = { ...bodies[kind], middle: shape(), far: shape(), away: shape(), map: new Texture(), mask: new Texture(), tall: 1, wears: ['navy', 'white'], face: new Float32Array(LOOKS.length * 28 * 6) };
    return new Puppet({ base, clips: clips[kind], paint: paintOf(), being: 'ai', look: null, seed: 'a', kind, quality: 'middle', invalidate() {}, wantNear: async () => ({ near: shape(), map: new Texture(), normal: new Texture() }) });
};

test('a figure keeps to its contract: lengths, paces, a thing in the hand that lies down when it sits, nothing left behind', () => {
    const it = puppet();
    for (const action of Object.keys(ACTIONS)) { const { length } = it.act(action); assert.ok(ACTIONS[action].once ? length > 0.8 && length < 5 : length === Infinity, action); }
    assert.ok(it.pace > 1 && it.pace < 1.7 && it.turnPace > 60 && it.sitsBack > 0.3);
    const go = (s) => { for (let n = 0; n < s * 30; n++) it.update(1 / 30, { px: 80 }); };
    it.act('walk');
    it.hold('folder');
    go(1);
    const { mesh } = it.carried;
    assert.ok(mesh.position.y > 0.7 && mesh.position.x > 0.1);
    it.sitting(0.47, { far: 0.32, height: 0.74 });
    it.act('sit');
    go(3);
    assert.ok(Math.abs(mesh.position.y - 0.752) < 0.01, 'on the table');
    it.act('write');
    go(2);
    assert.equal(it.props.length, 2);
    it.act('sit');
    it.hold(null);
    go(1);
    assert.equal(it.props.length, 0);
    assert.equal(mesh.parent, null);
    it.free();
});

test('nothing is worked out for somebody who is not seen, nor for one who rests while movement is not wanted', () => {
    const it = puppet('men');
    it.act('stand', { fade: 0.01 });
    it.update(0.1, { px: 80 });
    assert.equal(it.update(1, { px: 80, seen: false }), false);
    it.update(0.1, { px: 80, calm: true });
    assert.equal(it.update(1, { px: 80, calm: true }), false);
    assert.equal(it.update(1, { px: 80 }), true);
});

test('head and eyes go to a point as far as a neck goes, and not to what is behind', () => {
    const it = puppet('men');
    const look = (at) => { it.look(at); for (let n = 0; n < 90; n++) it.update(1 / 30, { px: 80 }); return it.facing[0] + it.body.head.yaw; }; // what the movement does by itself, and what is added
    assert.ok(look({ x: 2, y: 1.6, z: 2 }) > 0.3);
    assert.ok(look({ x: -2, y: 1.6, z: 2 }) < -0.3);
    assert.ok(Math.abs(look({ x: 8, y: 1.6, z: 0.5 })) <= 1.15);
    assert.ok(Math.abs(look({ x: 0.1, y: 1.6, z: -4 })) < 0.2);
});

test('before the first picture stands nobody asks for what is only seen from near or comes after standing and sitting', async () => {
    const read = [];
    let stands;
    const mine = createLibrary({
        first: new Promise((done) => { stands = done; }),
        find: (name) => (/\.webp$/.test(name) ? null : name),
        read: async (name) => { read.push(name.slice(7)); const b = readFileSync(path(name)); return b.buffer.slice(b.byteOffset, b.byteOffset + b.byteLength); },
    });
    const cast = castOf(CAST.cast, { invalidate() {}, library: mine });
    await cast.ready();
    const near = mine.near('w01').catch(() => {}); // no pictures here
    await new Promise((done) => { setTimeout(done, 20); });
    assert.deepEqual(read.sort(), ['moves.men.glb', 'moves.women.glb']);
    stands();
    await near;
    assert.deepEqual(read.slice(2).sort(), ['moves.men.more.glb', 'moves.women.more.glb', 'w01.near.glb']);
    cast.close();
});

test('where a file is missing a plain figure stands in, with every door of a real one, and it is said once', async (t) => {
    const said = [];
    t.mock.method(console, 'warn', (...words) => said.push(words.join(' ')));
    const cast = castOf(CAST.cast, { invalidate() {}, library: createLibrary({ find: (name) => name, read: async () => { throw new Error('404'); } }) });
    await cast.ready();
    const [plain] = await Promise.all([cast.puppet({ cast: 'w01', cloth: 'navy' }, 'ai'), cast.puppet({ cast: 'w01' }, 'human'), cast.puppet({ cast: 'nobody' }, 'ai')]);
    const real = puppet();
    assert.ok(plain.plain);
    assert.equal(cast.stats().drawn, 3);
    assert.equal(new Set(said).size, said.length, 'nothing twice');
    assert.ok(said.length > 0 && said.length <= 3, `${said.length}`);
    for (const name of ['object', 'pace', 'turnPace', 'sitsBack', 'act', 'sitting', 'look', 'hold', 'fade', 'voice', 'wear', 'update', 'free']) assert.equal(typeof plain[name], typeof real[name], name);
    assert.ok(plain.act('sit_down').length > 0);
    assert.equal(plain.act('sit').length, Infinity);
    cast.close();
    assert.equal(cast.stats().drawn, 0);
});
