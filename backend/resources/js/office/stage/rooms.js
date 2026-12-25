/** The floors of the building: ground, walls, doors, lift, entrance, and the edge of the whole as if it had been cut. */
import { Group, InstancedBufferAttribute, InstancedMesh, Matrix4, Mesh, PlaneGeometry, Quaternion, ShaderMaterial, Color, Vector2, Vector3, Vector4 } from 'three';
import { mapOf } from './lamps.js';
import { geometryOf, joined, moved, sinkOf } from './solid.js';
import { HIGH, PAINT, wallBoxes } from './walls.js';

const CARPET = { carpet_navy: '#46536a', carpet_sand: '#a08f7f', carpet_grey: '#9b948b' };
const FLOORS = { oak: ['floor_oak', 1.7, 0.3], walnut: ['floor_walnut', 1.7, 0.28], stone: ['floor_stone', 1.5, 0.2] };
const THICK = 0.42;
const UP = new Vector3(0, 1, 0);

/** The ground of a room, or of what lies between the rooms. */
function ground(finish, outline, y, how = {}) {
    const [mat, unit, rough] = FLOORS[finish] ?? (CARPET[finish] ? ['carpet', 0.9, 0.97] : FLOORS.oak);
    return { mat, unit, rough, tone: CARPET[finish] ?? '#ffffff', outline, y1: y - 0.02, y2: y, sides: false, grain: 'x', ...how };
}
const strip = (x1, z1, x2, z2) => [{ x: x1, z: z1 }, { x: x2, z: z1 }, { x: x2, z: z2 }, { x: x1, z: z2 }];
const line = (outline, y) => ({ mat: 'plain', tone: PAINT.brass, metal: 0.9, rough: 0.32, outline, y1: y - 0.01, y2: y, sides: false });

/** The floor as a cut model shows it: the finish, a line of brass, the slab of stone, and a shadow line it rests on. */
function edge(floor) {
    const layer = (out, y1, y2, tone, how = {}) => ({ mat: 'plain', tone, rough: 0.55, outline: moved(floor.outline, out), y1, y2, ...how });
    return [
        layer(0.3, -0.07, -0.008, '#cbbba8'),
        layer(0.29, -0.095, -0.07, PAINT.brass, { metal: 0.85, rough: 0.35 }),
        layer(0.3, -THICK + 0.08, -0.095, '#6f6258'),
        layer(0.16, -THICK, -THICK + 0.08, '#2b2724'),
    ];
}

/** What lies on the way in: a path of stone between two lines of brass, from the entrance to the lantern. */
function path(floor, entrance) {
    if (!entrance || Math.round((entrance.turn ?? 0) / 90) % 2) return [];
    const from = entrance.z > floor.depth / 2 ? Math.max(0, ...floor.rooms.filter((r) => r.cut && Math.abs(r.centre.x - entrance.x) < 1).map((r) => r.z + r.d)) : null;
    if (!from || entrance.z - from < 1) return [];
    const [x, w] = [entrance.x, entrance.w / 2 + 0.1];
    const to = entrance.z + 0.25;
    return [ground('stone', strip(x - w, from, x + w, to), 0.004), line(strip(x - w - 0.03, from, x - w, to), 0.005), line(strip(x + w, from, x + w + 0.03, to), 0.005)];
}

/** A lift in its shaft. Sides, back and front in its own measure, then turned to where it stands. */
function liftBoxes(piece) {
    const turn = ((Math.round(piece.turn / 90) % 4) + 4) % 4;
    const [w, d] = [piece.w / 2, piece.d / 2];
    const face = [[0, 1], [1, 0], [0, -1], [-1, 0]]; // where the front looks for each quarter turn
    const spin = (x, z) => [[x, z], [z, -x], [-x, -z], [-z, x]][turn];
    const box = (x1, x2, y1, y2, z1, z2, look, how) => {
        const [p, q] = [spin(x1, z1), spin(x2, z2)];
        const [nx, nz] = face[(turn + look) % 4]; // which way this side looks out
        return { mat: 'wall_stone', unit: 4, rough: 0.42, tone: PAINT.stone, grain: 'y', a: { x: piece.x + Math.min(p[0], q[0]), y: y1, z: piece.z + Math.min(p[1], q[1]) }, b: { x: piece.x + Math.max(p[0], q[0]), y: y2, z: piece.z + Math.max(p[1], q[1]) }, tones: { 'y+': PAINT.cut }, wall: [nx ? 1 : 0, nx + nz > 0 ? 1 : 0, nx + nz < 0 ? 1 : 0, nx ? 0 : 1, 0.86], ...(look === 0 ? { wall: [0, 0, 0] } : {}), ...how };
    };
    const steel = { mat: 'wall', tone: PAINT.brass, metal: 0.9, rough: 0.32 };
    const wood = { mat: 'wall_walnut', tone: '#ffffff', unit: 4, rough: 0.45 };
    return [
        box(-w, w, 0, HIGH, -d, -d + 0.1, 2, {}), box(-w, -w + 0.1, 0, HIGH, -d + 0.1, d, 3, {}), box(w - 0.1, w, 0, HIGH, -d + 0.1, d, 1, {}),
        box(-w + 0.1, w - 0.1, 0, 2.3, -d + 0.1, -d + 0.13, 2, wood), box(-w + 0.1, -w + 0.13, 0, 2.3, -d + 0.13, d - 0.12, 3, wood), box(w - 0.13, w - 0.1, 0, 2.3, -d + 0.13, d - 0.12, 1, wood),
        box(-w + 0.13, w - 0.13, 0.9, 0.94, -d + 0.16, -d + 0.19, 2, { ...steel, tones: {} }),
        box(-w + 0.1, -0.56, 0, HIGH, d - 0.12, d, 0, {}), box(0.56, w - 0.1, 0, HIGH, d - 0.12, d, 0, {}),
        box(-0.56, 0.56, 2.12, HIGH, d - 0.12, d, 0, {}),
        box(-0.56, -0.52, 0, 2.12, d - 0.14, d + 0.02, 0, steel), box(0.52, 0.56, 0, 2.12, d - 0.14, d + 0.02, 0, steel), box(-0.56, 0.56, 2.08, 2.12, d - 0.14, d + 0.02, 0, steel),
        box(-w - 0.04, w + 0.04, HIGH, HIGH + 0.075, -d - 0.04, d + 0.04, 2, { tone: PAINT.cap, rides: HIGH }),
        box(0.66, 0.7, 1.0, 1.16, d, d + 0.012, 0, { ...steel }),
        { mat: 'plain', tone: '#6b625a', rough: 0.5, a: { x: piece.x - (turn % 2 ? d : w) + 0.1, y: 0, z: piece.z - (turn % 2 ? w : d) + 0.1 }, b: { x: piece.x + (turn % 2 ? d : w) - 0.1, y: 0.012, z: piece.z + (turn % 2 ? w : d) - 0.1 }, bare: ['y-'] },
    ];
}

/** Leaves: glass with a long handle, walnut with a plain one, steel for the lift. Hinged at 0, along x, one metre wide. */
const LEAVES = {
    glass: (high) => [
        { mat: 'pane', tone: PAINT.pane, rough: 0.06, shade: 0.2, a: { x: 0.01, y: 0.01, z: 0 }, b: { x: 0.99, y: high, z: 0 }, bare: ['y+', 'y-', 'x+', 'x-', 'z-'], wall: [0, 0, 0] },
        ...[0, high - 0.06].map((y) => ({ mat: 'wall', tone: PAINT.post, metal: 0.55, rough: 0.38, a: { x: 0.01, y: y + 0.005, z: -0.016 }, b: { x: 0.99, y: y + 0.06, z: 0.016 }, wall: [0, 0, 0], ...(y ? { rides: high } : {}) })),
        ...[0.01, 0.96].map((x) => ({ mat: 'wall', tone: PAINT.post, metal: 0.55, rough: 0.38, a: { x, y: 0.06, z: -0.016 }, b: { x: x + 0.03, y: high - 0.05, z: 0.016 }, wall: [0, 0, 0] })),
        ...[-0.045, 0.03].map((z) => ({ mat: 'wall', tone: '#b8935a', metal: 0.9, rough: 0.35, a: { x: 0.9, y: 0.7, z }, b: { x: 0.915, y: 1.5, z: z + 0.015 }, wall: [0, 0, 0] })),
    ],
    solid: (high) => [
        { mat: 'wall_walnut', tone: '#ffffff', unit: 4, rough: 0.45, grain: 'y', a: { x: 0.036, y: 0.008, z: -0.02 }, b: { x: 0.964, y: high, z: 0.02 }, tones: { 'y+': PAINT.cut }, wall: [0, 0, 0] },
        ...[-0.055, 0.04].map((z) => ({ mat: 'wall', tone: '#b8935a', metal: 0.9, rough: 0.35, a: { x: 0.8, y: 0.98, z }, b: { x: 0.92, y: 0.998, z: z + 0.015 }, wall: [0, 0, 0] })),
    ],
};

export function createRooms({ scene, surfaces }) {
    const floors = new Map(); // id → {group, shell (what is built), guests (who is on it), floor, map, windows, doors, lift, entrance}
    const matrix = new Matrix4();
    const spin = new Quaternion();
    const spot = new Vector3();
    const size = new Vector3(1, 1, 1);

    const mesh = (geometry, mat, casts = true) => {
        const m = new Mesh(geometry, surfaces.materials[mat]);
        const sinks = mat.startsWith('wall');
        m.castShadow = casts && mat !== 'pane';
        m.receiveShadow = mat !== 'pane';
        if (sinks) m.customDepthMaterial = surfaces.sunkenShadow;
        if (mat === 'pane') m.renderOrder = 4;
        m.frustumCulled = false;
        return m;
    };

    /** Doors of one kind of leaf, each with the way its wall sinks. */
    function leaves(list, boxes) {
        return [...joined(boxes)].map(([mat, geometry]) => {
            // the way it sinks is told by each door, the height of a part by the shape
            const own = new Float32Array(list.length * 4);
            list.forEach((d, n) => own.set(sinkOf(d.sinks, 0), n * 4));
            geometry.setAttribute('_part', geometry.getAttribute('_wall'));
            geometry.setAttribute('_wall', new InstancedBufferAttribute(own, 4));
            const m = new InstancedMesh(geometry, surfaces.materials[mat], list.length);
            const plain = mesh(geometry, mat);
            Object.assign(m, { castShadow: plain.castShadow, receiveShadow: plain.receiveShadow, renderOrder: plain.renderOrder, frustumCulled: false });
            if (plain.customDepthMaterial) m.customDepthMaterial = plain.customDepthMaterial;
            return m;
        });
    }

    function hang(d, part) {
        const half = d.width / 2;
        const turn = (d.axis === 'x' ? 0 : -90) + part * 88 * (d.inward ?? 1);
        const [x, z] = d.axis === 'x' ? [d.x - half, d.z] : [d.x, d.z - half];
        matrix.compose(spot.set(x, 0, z), spin.setFromAxisAngle(UP, (turn * Math.PI) / 180), size.set(d.width, 1, 1));
        for (const m of d.meshes) { m.setMatrixAt(d.at, matrix); m.instanceMatrix.needsUpdate = true; }
    }
    /** Two leaves that slide apart: of the lift and of the entrance. */
    function slide(pair, part) {
        const { piece, z, wide, meshes } = pair;
        const a = (piece.turn * Math.PI) / 180;
        [-1, 1].forEach((side, n) => {
            const x = side < 0 ? -wide - part * wide * 0.92 : part * wide * 0.92;
            spot.set(piece.x + x * Math.cos(a) + z * Math.sin(a), 0, piece.z + z * Math.cos(a) - x * Math.sin(a));
            matrix.compose(spot, spin.setFromAxisAngle(UP, a), size.set(wide, 1, 1));
            for (const m of meshes) { m.setMatrixAt(n, matrix); m.instanceMatrix.needsUpdate = true; }
        });
        pair.part = part;
    }

    /** A floor as it now is. What is built of it stays where it would be the same: moving a chair moves no wall. */
    function build(floor, own) {
        const { boxes, windows, doors } = wallBoxes(floor);
        const lift = floor.pieces.find((p) => p.kind === 'lift');
        const entrance = floor.pieces.find((p) => p.kind === 'entrance');
        const all = [...boxes, ...edge(floor), ground('oak', floor.outline, -0.004), ...path(floor, entrance)];
        for (const r of floor.rooms) {
            const finish = r.finish ?? 'oak';
            if (r.cut) all.push(line(r.outline, 0.001), ground(finish, moved(r.outline, -0.05), 0.003));
            else if (finish !== 'oak') all.push(ground(finish, r.outline, 0));
        }
        if (lift) all.push(...liftBoxes(lift));
        const now = JSON.stringify([all, doors, lift, entrance]);
        Object.assign(own, { floor, windows, was: own.lit ?? own.was, lit: null });
        own.group.position.y = floor.level;
        own.map = () => { // reckoned when the floor is first shown, from what it was where that is the same
            if (own.lit) return own.lit;
            own.lit = mapOf(floor, windows, undefined, own.was);
            own.was?.texture.dispose();
            own.was = null;
            return own.lit;
        };
        if (own.now === now) return own;
        own.now = now;
        clear(own);
        const group = own.shell;
        Object.assign(own, { doors: new Map(), lift: null, entrance: null });
        own.flat = []; // what lies flat and is polished: not seen in its own shine
        for (const [mat, geometry] of joined(all)) {
            const m = mesh(geometry, mat, mat === 'plain' || mat.startsWith('wall'));
            if (mat.startsWith('floor')) own.flat.push(m);
            group.add(m);
        }
        for (const kind of ['glass', 'solid']) {
            const list = doors.filter((d) => d.leaf && d.kind === kind);
            if (!list.length) continue;
            const meshes = leaves(list, LEAVES[kind](list[0].high));
            list.forEach((d, at) => {
                const r = floor.rooms.find((o) => o.id === d.rooms[0]);
                // it opens into its room, not into the way
                const into = r ? Math.sign(d.axis === 'x' ? r.z + r.d / 2 - d.z : r.x + r.w / 2 - d.x) : 1;
                own.doors.set(d.id, { ...d, at, meshes, inward: d.axis === 'x' ? -into : into, part: 0 });
            });
            for (const d of own.doors.values()) if (d.meshes === meshes) hang(d, 0);
            group.add(...meshes);
        }
        const sliding = (piece, z, wide, boxes_, sinks) => {
            const meshes = leaves([{ sinks }, { sinks }], boxes_);
            const pair = { piece, z, wide, meshes, part: 0 };
            slide(pair, 0);
            group.add(...meshes);
            return pair;
        };
        if (lift) {
            const steel = [{ mat: 'wall', tone: '#b79a72', metal: 0.88, rough: 0.34, a: { x: 0.004, y: 0.01, z: -0.015 }, b: { x: 0.996, y: 2.08, z: 0.015 }, tones: { 'y+': PAINT.cut }, wall: [0, 0, 0] }];
            own.lift = sliding(lift, lift.d / 2 - 0.06, 0.52, steel, [0, 0, 0]);
        }
        if (entrance) {
            const front = Math.round(entrance.turn / 90) & 3; // it looks into the house
            own.entrance = sliding(entrance, 0, entrance.w / 2 - 0.02, LEAVES.glass(2.2).map((b) => (b.tone === PAINT.post ? { ...b, tone: PAINT.brass, metal: 0.9, rough: 0.3 } : b)), [[0, 0, 1, 1, 1.46], [1, 0, 1, 0, 1.46], [0, 1, 0, 1, 1.46], [1, 1, 0, 0, 1.46]][front]);
        }
        return own;
    }

    /** What is built of a floor goes; the people on it stay. */
    const clear = (own) => {
        own.shell.traverse((o) => { if (o.isMesh) o.geometry.dispose(); if (o.isInstancedMesh) o.dispose(); });
        own.shell.clear();
    };
    const fresh = () => {
        const own = { group: new Group(), shell: new Group(), guests: new Set() };
        own.group.add(own.shell);
        own.group.addEventListener('childadded', ({ child }) => { own.guests.add(child); });
        own.group.addEventListener('childremoved', ({ child }) => { own.guests.delete(child); });
        scene.add(own.group);
        return own;
    };
    const free = (own) => {
        for (const guest of [...own.guests]) own.group.remove(guest); // people are given back by whoever brought them
        own.group.removeFromParent();
        clear(own);
        for (const map of [own.lit, own.was]) map?.texture.dispose();
    };

    return {
        floors,
        /** Builds a world, and of the one before keeps every floor that is the same. People stay on theirs. `onNew(own)`: a floor that was not there. */
        setWorld(world, onNew = () => {}) {
            const before = new Map(floors);
            floors.clear();
            for (const floor of world.floors) {
                const was = before.get(floor.id);
                before.delete(floor.id);
                const own = was ?? fresh();
                if (own.floor !== floor) build(floor, own);
                floors.set(floor.id, own);
                if (!was) onNew(own);
            }
            for (const own of before.values()) free(own);
        },
        door(id, part) {
            for (const own of floors.values()) {
                const d = own.doors.get(id);
                if (!d || d.part === part) continue;
                d.part = part;
                hang(d, part);
                return true;
            }
            return false;
        },
        lift(floorId, part) {
            const pair = floors.get(floorId)?.lift;
            if (!pair || pair.part === part) return false;
            slide(pair, part);
            return true;
        },
        /** The entrance opens by itself before whoever comes near. */
        entrance(own, people, dt) {
            if (!own?.entrance) return false;
            const { piece, part } = own.entrance;
            const near = people.some((p) => Math.hypot(p.x - piece.x, p.z - piece.z) < 1.5);
            const next = Math.min(1, Math.max(0, part + (near ? dt : -dt) * 1.8));
            if (next === part) return false;
            slide(own.entrance, next);
            return true;
        },
        close() { for (const own of floors.values()) free(own); floors.clear(); },
    };
}

/** What the building stands on: the calm ground of the page, with the soft shadow of the whole. */
export function createGround(scene) {
    const look = new ShaderMaterial({
        toneMapped: false, depthWrite: false,
        uniforms: { tone: { value: new Color() }, half_: { value: new Vector2(1, 1) }, middle: { value: new Vector2() }, away: { value: new Vector2(0.55, -0.45) }, strong: { value: 0.3 }, cut: { value: 0 }, door: { value: new Vector4(0, 9999, 0, 1) }, warm: { value: new Color(0, 0, 0) } },
        vertexShader: 'varying vec2 vAt; void main() { vec4 at = modelMatrix * vec4(position, 1.0); vAt = at.xz; gl_Position = projectionMatrix * viewMatrix * at; }',
        fragmentShader: `uniform vec3 tone; uniform vec2 half_; uniform vec2 middle; uniform vec2 away; uniform float strong; varying vec2 vAt;
uniform float cut; uniform vec4 door; uniform vec3 warm;
float shade(vec2 off, float soft) { vec2 at = abs(vAt - middle - off); vec2 d = at - half_ + soft * 0.35; float out_ = length(max(d, 0.0)) + min(max(d.x, d.y), 0.0); out_ = max(out_, (at.x + at.y - half_.x - half_.y + cut) * 0.7071 + soft * 0.35); float t = clamp(1.0 - out_ / soft, 0.0, 1.0); return t * t * (3.0 - 2.0 * t); }
void main() {
    float a = shade(vec2(0.0), 1.1) * 0.55 + shade(away, 4.5) * 0.45;
    vec2 lit = vAt - door.xy;
    float along = dot(lit, door.zw);
    float side = abs(dot(lit, vec2(-door.w, door.z)));
    float pool = smoothstep(-0.2, 0.3, along) * exp(-along * 0.62) * smoothstep(1.3 + along * 0.55, 0.5 + along * 0.1, side);
    gl_FragColor = vec4(tone * (1.0 - strong * a) + warm * pool, 1.0);
    #include <colorspace_fragment>
}`,
    });
    const sheet = new Mesh(new PlaneGeometry(600, 600), look);
    sheet.rotation.x = -Math.PI / 2;
    sheet.renderOrder = -10;
    sheet.frustumCulled = false;
    scene.add(sheet);
    return {
        sheet,
        under(floor) {
            sheet.position.set(floor.width / 2, floor.level - THICK, floor.depth / 2);
            look.uniforms.half_.value.set(floor.width / 2, floor.depth / 2);
            look.uniforms.middle.value.set(floor.width / 2, floor.depth / 2);
            look.uniforms.cut.value = floor.cut;
            // warm light falls out of the entrance
            const door = floor.pieces.find((p) => p.kind === 'entrance');
            const turn = ((door?.turn ?? 0) * Math.PI) / 180;
            look.uniforms.door.value.set(door?.x ?? 0, door?.z ?? 9999, -Math.sin(turn), -Math.cos(turn));
        },
        tone(code, strong, warm = '#000000') { look.uniforms.tone.value.set(code); look.uniforms.strong.value = strong; look.uniforms.warm.value.set(warm); },
        close() { sheet.geometry.dispose(); look.dispose(); },
    };
}
