/** The floors of the building: ground, walls, doors, lift, entrance, and the edge of the whole as if it had been cut. */
import { Group, InstancedBufferAttribute, InstancedMesh, Matrix4, Mesh, PlaneGeometry, Quaternion, ShaderMaterial, Color, Vector2, Vector3 } from 'three';
import { drawMap } from './lamps.js';
import { geometryOf, joined } from './solid.js';
import { HIGH, PAINT, wallBoxes } from './walls.js';

const CARPET = { carpet_navy: '#4b5a74', carpet_sand: '#cfc2aa', carpet_grey: '#9a9c9d' };
const FLOORS = { oak: ['floor_oak', 1.7, 0.42], walnut: ['floor_walnut', 1.7, 0.38], stone: ['floor_stone', 1.5, 0.32] };
const THICK = 0.42;
const UP = new Vector3(0, 1, 0);

/** The ground of a room, or of what lies between the rooms. */
function ground(finish, x1, z1, x2, z2, y) {
    const [mat, unit, rough] = FLOORS[finish] ?? (CARPET[finish] ? ['carpet', 0.9, 0.97] : FLOORS.stone);
    return { mat, unit, rough, tone: CARPET[finish] ?? '#ffffff', a: { x: x1, y: y - 0.02, z: z1 }, b: { x: x2, y, z: z2 }, bare: ['y-', 'x+', 'x-', 'z+', 'z-'], grain: 'x' };
}

/** The floor as a cut model shows it: the finish, the screed, the slab, and a shadow line it rests on. */
function edge(floor) {
    const layer = (out, y1, y2, tone, how = {}) => ({ mat: 'plain', tone, rough: 0.8, a: { x: -out, y: y1, z: -out }, b: { x: floor.width + out, y: y2, z: floor.depth + out }, bare: ['y-'], ...how });
    return [
        layer(0.16, -0.05, -0.006, '#cfc6b7', { rough: 0.5 }),
        layer(0.15, -0.11, -0.05, '#8d8375', { bare: ['y-', 'y+'] }),
        layer(0.16, -THICK + 0.07, -0.11, '#dedad2'),
        layer(0.05, -THICK, -THICK + 0.07, '#3b3a3b', { bare: ['y-', 'y+'] }),
    ];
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
        return { mat: 'wall', rough: 0.6, tone: '#dcd6cb', grain: 'y', a: { x: piece.x + Math.min(p[0], q[0]), y: y1, z: piece.z + Math.min(p[1], q[1]) }, b: { x: piece.x + Math.max(p[0], q[0]), y: y2, z: piece.z + Math.max(p[1], q[1]) }, tones: { 'y+': PAINT.cut }, wall: [nx ? 1 : 0, nx + nz > 0 ? 1 : 0, nx + nz < 0 ? 1 : 0], ...how };
    };
    const steel = { tone: '#a7abb0', metal: 0.85, rough: 0.35 };
    const wood = { mat: 'wall_walnut', tone: '#ffffff', unit: 1.8, rough: 0.45 };
    return [
        box(-w, w, 0, HIGH, -d, -d + 0.1, 2, {}), box(-w, -w + 0.1, 0, HIGH, -d + 0.1, d, 3, {}), box(w - 0.1, w, 0, HIGH, -d + 0.1, d, 1, {}),
        box(-w + 0.1, w - 0.1, 0, 2.3, -d + 0.1, -d + 0.13, 2, wood), box(-w + 0.1, -w + 0.13, 0, 2.3, -d + 0.13, d - 0.12, 3, wood), box(w - 0.13, w - 0.1, 0, 2.3, -d + 0.13, d - 0.12, 1, wood),
        box(-w + 0.13, w - 0.13, 0.9, 0.94, -d + 0.16, -d + 0.19, 2, { ...steel, tones: {} }),
        box(-w + 0.1, -0.56, 0, HIGH, d - 0.12, d, 0, { tone: '#3d4d63' }), box(0.56, w - 0.1, 0, HIGH, d - 0.12, d, 0, { tone: '#3d4d63' }),
        box(-0.56, 0.56, 2.12, HIGH, d - 0.12, d, 0, { tone: '#3d4d63' }),
        box(-0.56, -0.52, 0, 2.12, d - 0.14, d + 0.02, 0, steel), box(0.52, 0.56, 0, 2.12, d - 0.14, d + 0.02, 0, steel), box(-0.56, 0.56, 2.08, 2.12, d - 0.14, d + 0.02, 0, steel),
        { mat: 'plain', tone: '#6b625a', rough: 0.5, a: { x: piece.x - (turn % 2 ? d : w) + 0.1, y: 0, z: piece.z - (turn % 2 ? w : d) + 0.1 }, b: { x: piece.x + (turn % 2 ? d : w) - 0.1, y: 0.012, z: piece.z + (turn % 2 ? w : d) - 0.1 }, bare: ['y-'] },
    ];
}

/** Leaves: glass with a long handle, walnut with a plain one, steel for the lift. Hinged at 0, along x, one metre wide. */
const LEAVES = {
    glass: (high) => [
        { mat: 'pane', tone: PAINT.pane, rough: 0.06, shade: 0.2, a: { x: 0.01, y: 0.01, z: 0 }, b: { x: 0.99, y: high, z: 0 }, bare: ['y+', 'y-', 'x+', 'x-', 'z-'], wall: [0, 0, 0] },
        { mat: 'pane', tone: PAINT.frost, rough: 0.6, shade: 0.3, a: { x: 0.01, y: 0.92, z: 0.002 }, b: { x: 0.99, y: 1.16, z: 0.002 }, bare: ['y+', 'y-', 'x+', 'x-', 'z-'], wall: [0, 0, 0] },
        ...[0, high - 0.06].map((y) => ({ mat: 'wall', tone: PAINT.post, metal: 0.45, rough: 0.45, a: { x: 0.01, y: y + 0.005, z: -0.014 }, b: { x: 0.99, y: y + 0.06, z: 0.014 }, wall: [0, 0, 0] })),
        ...[-0.045, 0.03].map((z) => ({ mat: 'wall', tone: '#b8935a', metal: 0.9, rough: 0.35, a: { x: 0.9, y: 0.7, z }, b: { x: 0.915, y: 1.5, z: z + 0.015 }, wall: [0, 0, 0] })),
    ],
    solid: (high) => [
        { mat: 'wall_walnut', tone: '#ffffff', unit: 1.8, rough: 0.45, grain: 'y', a: { x: 0.036, y: 0.008, z: -0.02 }, b: { x: 0.964, y: high, z: 0.02 }, tones: { 'y+': PAINT.cut }, wall: [0, 0, 0] },
        ...[-0.055, 0.04].map((z) => ({ mat: 'wall', tone: '#b8935a', metal: 0.9, rough: 0.35, a: { x: 0.8, y: 0.98, z }, b: { x: 0.92, y: 0.998, z: z + 0.015 }, wall: [0, 0, 0] })),
    ],
};

export function createRooms({ scene, surfaces }) {
    const floors = new Map(); // id → {group, map, plan, doors, lift, entrance, trash}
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
            const own = new Float32Array(list.length * 4);
            list.forEach((d, n) => own.set([...d.sinks, 0], n * 4));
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

    function build(floor) {
        const group = new Group();
        group.position.y = floor.level;
        const { boxes, windows, doors } = wallBoxes(floor);
        const all = [...boxes, ...edge(floor), ground('stone', 0, 0, floor.width, floor.depth, -0.003)];
        for (const r of floor.rooms) all.push(ground(r.finish ?? 'oak', r.x, r.z, r.x + r.w, r.z + r.d, 0));
        const lift = floor.pieces.find((p) => p.kind === 'lift');
        const entrance = floor.pieces.find((p) => p.kind === 'entrance');
        if (lift) all.push(...liftBoxes(lift));
        const own = { group, doors: new Map(), lift: null, entrance: null };
        for (const [mat, geometry] of joined(all)) group.add(mesh(geometry, mat, mat === 'plain' || mat.startsWith('wall')));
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
            const steel = [{ mat: 'wall', tone: '#b9bdc2', metal: 0.85, rough: 0.32, a: { x: 0.004, y: 0.01, z: -0.015 }, b: { x: 0.996, y: 2.08, z: 0.015 }, tones: { 'y+': PAINT.cut }, wall: [0, 0, 0] }];
            const front = Math.round(lift.turn / 90) & 3;
            own.lift = sliding(lift, lift.d / 2 - 0.06, 0.52, steel, [[0, 1, 0], [1, 1, 0], [0, 0, 1], [1, 0, 1]][front]);
        }
        if (entrance) {
            own.entrance = sliding(entrance, 0, entrance.w / 2 - 0.02, LEAVES.glass(2.2).filter((b) => b.tone !== '#b8935a'), [0, 0, 0]);
            const frame = [];
            const h = entrance.w / 2;
            const [ax, az] = Math.round(entrance.turn / 90) % 2 ? [0, 1] : [1, 0];
            const bar = (from, to, y1, y2) => frame.push({ mat: 'wall', tone: PAINT.post, metal: 0.45, rough: 0.45, wall: [0, 0, 0], a: { x: entrance.x + ax * from - 0.06 * az, y: y1, z: entrance.z + az * from - 0.06 * ax }, b: { x: entrance.x + ax * to + 0.06 * az, y: y2, z: entrance.z + az * to + 0.06 * ax } });
            bar(-h, -h + 0.05, 0, 2.4); bar(h - 0.05, h, 0, 2.4); bar(-h, h, 2.24, 2.4);
            group.add(mesh(geometryOf(frame), 'wall'));
        }
        Object.assign(own, drawMap(floor, windows));
        return own;
    }

    const free = (own) => {
        for (const guest of [...(own.guests ?? [])]) own.group.remove(guest); // people are given back by whoever brought them
        own.group.removeFromParent();
        own.group.traverse((o) => { if (o.isMesh) o.geometry.dispose(); if (o.isInstancedMesh) o.dispose(); });
        own.texture.dispose();
    };

    return {
        floors,
        /** Builds a world. People who stand on a floor that stays go over to the new one. */
        setWorld(world) {
            const guests = new Map();
            for (const [id, own] of floors) {
                guests.set(id, [...own.guests]);
                free(own);
            }
            floors.clear();
            for (const floor of world.floors) {
                const own = build(floor);
                own.guests = new Set();
                own.group.addEventListener('childadded', ({ child }) => { own.guests.add(child); });
                own.group.addEventListener('childremoved', ({ child }) => { own.guests.delete(child); });
                for (const g of guests.get(floor.id) ?? []) own.group.add(g);
                floors.set(floor.id, own);
                scene.add(own.group);
            }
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
        uniforms: { tone: { value: new Color() }, half_: { value: new Vector2(1, 1) }, middle: { value: new Vector2() }, away: { value: new Vector2(0.55, -0.45) }, strong: { value: 0.3 } },
        vertexShader: 'varying vec2 vAt; void main() { vec4 at = modelMatrix * vec4(position, 1.0); vAt = at.xz; gl_Position = projectionMatrix * viewMatrix * at; }',
        fragmentShader: `uniform vec3 tone; uniform vec2 half_; uniform vec2 middle; uniform vec2 away; uniform float strong; varying vec2 vAt;
float shade(vec2 off, float soft) { vec2 d = abs(vAt - middle - off) - half_ + soft * 0.35; float out_ = length(max(d, 0.0)) + min(max(d.x, d.y), 0.0); float t = clamp(1.0 - out_ / soft, 0.0, 1.0); return t * t * (3.0 - 2.0 * t); }
void main() {
    float a = shade(vec2(0.0), 1.1) * 0.55 + shade(away, 4.5) * 0.45;
    gl_FragColor = vec4(tone * (1.0 - strong * a), 1.0);
    #include <colorspace_fragment>
}`,
    });
    const sheet = new Mesh(new PlaneGeometry(600, 600), look);
    sheet.rotation.x = -Math.PI / 2;
    sheet.renderOrder = -10;
    sheet.frustumCulled = false;
    scene.add(sheet);
    return {
        under(floor) {
            sheet.position.set(floor.width / 2, floor.level - THICK, floor.depth / 2);
            look.uniforms.half_.value.set(floor.width / 2, floor.depth / 2);
            look.uniforms.middle.value.set(floor.width / 2, floor.depth / 2);
        },
        tone(code, strong) { look.uniforms.tone.value.set(code); look.uniforms.strong.value = strong; },
        close() { sheet.geometry.dispose(); look.dispose(); },
    };
}
