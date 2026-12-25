/** The body of the house as plain numbers for the graphics card: one shape for all that is solid, one for what is glass. No graphics here. */
import { STOREY } from '../../plan.js';
import { along, CEILING, crownOf, GROUND, OUT, outline, roundOf, SLAB } from './house.js';

/** What a face is made of; the same numbers stand in look.js. */
export const KIND = { stone: 0, band: 1, trim: 2, light: 3, wood: 4, step: 5, ceiling: 6, bark: 7, dark: 8, cloth: 9, water: 10, earth: 11, roof: 12, board: 13, table: 14 };
/** Which floor a face goes with on the way in: 0 to the number of floors (the roof); or one of these. */
export const PART = { blade: -1, garden: -2, ground: -3 };

export function createBody() {
    const lists = { position: [], normal: [], uv: [], _kind: [], _part: [], _goes: [] };
    const index = [];
    let points = 0;
    /** Four corners against the clock, as seen from where they look. `goes`: where a corner is when the floor stands open, from where it is now. */
    const quad = (corners, normals, { kind, part, uv = null, goes = null }) => {
        corners.forEach((c, n) => {
            lists.position.push(...c);
            lists.normal.push(...(normals.length === 4 ? normals[n] : normals[0]));
            lists.uv.push(...(uv ? uv[n] : [0, 0]));
            lists._kind.push(kind);
            lists._part.push(part);
            const go = typeof goes === 'function' ? goes(c, n) : goes;
            lists._goes.push(...(go ?? [0, 0, 0]));
        });
        index.push(points, points + 1, points + 2, points, points + 2, points + 3);
        points += 4;
    };
    /** A box in a measure of its own: `at(a, y, o)` gives the point of the house, a along, o outward. */
    const box = (from, to, how, at = (a, y, o) => [a, y, o]) => {
        const p = (n) => at(n & 1 ? to[0] : from[0], n & 2 ? to[1] : from[1], n & 4 ? to[2] : from[2]);
        const middle = at((from[0] + to[0]) / 2, (from[1] + to[1]) / 2, (from[2] + to[2]) / 2);
        const long = [to[0] - from[0], to[1] - from[1], to[2] - from[2]];
        for (const [name, [a, b, c, d], u, v] of [['front', [4, 5, 7, 6], 0, 1], ['back', [1, 0, 2, 3], 0, 1], ['right', [5, 1, 3, 7], 2, 1], ['left', [0, 4, 6, 2], 2, 1], ['top', [6, 7, 3, 2], 0, 2], ['foot', [0, 1, 5, 4], 0, 2]]) {
            if (how.bare?.includes(name)) continue;
            let corners = [a, b, c, d].map(p);
            const face = corners.reduce((s, q) => s.map((n, i) => n + q[i] / 4), [0, 0, 0]);
            const n = face.map((q, i) => q - middle[i]);
            const l = Math.hypot(...n) || 1;
            // a mirrored measure turns the corners round
            const [e, f] = [corners[1].map((q, i) => q - corners[0][i]), corners[3].map((q, i) => q - corners[0][i])];
            const cross = [e[1] * f[2] - e[2] * f[1], e[2] * f[0] - e[0] * f[2], e[0] * f[1] - e[1] * f[0]];
            let uv = [[0, 0], [long[u], 0], [long[u], long[v]], [0, long[v]]];
            if (cross.reduce((s, q, i) => s + q * n[i], 0) < 0) { corners = [corners[0], corners[3], corners[2], corners[1]]; uv = [uv[0], uv[3], uv[2], uv[1]]; }
            quad(corners, [n.map((q) => q / l)], { ...how, kind: how.faces?.[name] ?? how.kind, uv });
        }
    };
    /** A strip around the house between two outlines, `[out, y]` each; it looks to the left of the way from the first to the second. */
    const ring = (house, [o1, y1], [o2, y2], how, steps = 8) => {
        const [a, b] = [outline(house, o1, steps), outline(house, o2, steps)];
        const flat = Math.hypot(o2 - o1, y2 - y1) || 1;
        const [no, ny] = [(y2 - y1) / flat, -(o2 - o1) / flat];
        for (let i = 0; i < a.length; i++) {
            const j = (i + 1) % a.length;
            const n = (p) => [p.nx * no, ny, p.nz * no];
            const end = j ? [a[j].s, b[j].s] : [a.at(-1).s + Math.hypot(a[0].x - a.at(-1).x, a[0].z - a.at(-1).z), b.at(-1).s];
            quad([[a[i].x, y1, a[i].z], [a[j].x, y1, a[j].z], [b[j].x, y2, b[j].z], [b[i].x, y2, b[i].z]], [n(a[i]), n(a[j]), n(b[j]), n(b[i])], {
                ...how, uv: [[a[i].s, 0], [end[0], 0], [end[1], 1], [b[i].s, 1]],
                goes: how.inward ? (c, k) => { const p = [a[i], a[j], b[j], b[i]][k]; const o = k < 2 ? o1 : o2; return [-p.nx * (o - 0.1), how.sink ?? 0, -p.nz * (o - 0.1)]; } : null,
            });
        }
    };
    /** A sheet that fills an outline, looking up or down. */
    const sheet = (house, out, y, up, how) => {
        const line = outline(house, out);
        // strips from the left half of the line to the right one, so that no face is a needle
        const half = line.length / 2;
        for (let i = 0; i < half - 1; i++) {
            const [a, b, c, d] = [line[i], line[i + 1], line[line.length - 2 - i], line[line.length - 1 - i]];
            const corners = [[a.x, y, a.z], [b.x, y, b.z], [c.x, y, c.z], [d.x, y, d.z]];
            quad(up ? corners : corners.reverse(), [[0, up ? 1 : -1, 0]], { ...how, uv: corners.map((p) => [p[0], p[2]]) });
        }
    };
    return {
        quad, box, ring, sheet,
        done: () => ({ position: new Float32Array(lists.position), normal: new Float32Array(lists.normal), uv: new Float32Array(lists.uv), _kind: new Float32Array(lists._kind), _part: new Float32Array(lists._part), _goes: new Float32Array(lists._goes), index: points > 65535 ? new Uint32Array(index) : new Uint16Array(index), points }),
    };
}

/** From a side of the house to its measure: a along the side, o beyond the outline of the floors. */
export function sideOf(house, side) {
    return { s: (a, y, o) => [a, y, house.depth + o], n: (a, y, o) => [a, y, -o], e: (a, y, o) => [house.width + o, y, a], w: (a, y, o) => [-o, y, a] }[side];
}

const STEPS = [[OUT.plinth, -0.44], [OUT.plinth + 0.36, -0.585], [OUT.plinth + 0.72, -0.73], [OUT.plinth + 1.08, -0.875]];

/** Posts of one floor: where the glass is divided, but for the way in and where the blade of stone stands. */
export function postsOf(house, k, rhythm) {
    const { core, door } = house;
    const line = outline(house, OUT.glass);
    const at = along(line, rhythm);
    return at.filter((p) => {
        if (p.x < core.x2 + 0.75 && p.z > core.z1 && p.z < core.z2) return false;
        if (k > 0) return true;
        const [a, off] = door.side === 's' || door.side === 'n' ? [p.x, door.side === 's' ? house.depth - p.z : p.z] : [p.z, door.side === 'e' ? house.width - p.x : p.x];
        return !(off < 0.8 && Math.abs(a - door.at) < door.width / 2 + 0.5);
    });
}

const hashed = (n) => { const s = Math.sin(n * 127.1 + 11.7) * 43758.5453; return s - Math.floor(s); };
export const RHYTHM = { brass: 2.3, teal: 3.1, navy: 2.7 };

export function solidOf(house, { model = false } = {}) {
    const b = createBody();
    const { width: w, depth: d, core, door, floors, top } = house;
    const twin = house.character.accent === 'teal';
    for (let k = 0; k < floors; k++) {
        const y = k * STOREY;
        const how = { part: k, inward: true };
        // the slab: a dark band, a line of light under it, wood from there to the glass
        b.ring(house, [OUT.slab, y - 0.34], [OUT.slab, y - 0.05], { ...how, kind: KIND.band });
        b.ring(house, [OUT.slab, y - 0.05], [OUT.slab - 0.05, y - 0.03], { ...how, kind: KIND.trim });
        b.ring(house, [OUT.slab - 0.05, y - 0.03], [0.1, y - 0.03], { ...how, kind: KIND.step });
        b.ring(house, [OUT.slab - 0.04, y - 0.385], [OUT.slab - 0.04, y - 0.34], { ...how, kind: KIND.light });
        if (k) b.ring(house, [0.1, y - SLAB], [OUT.slab - 0.04, y - 0.385], { ...how, kind: KIND.wood });
        // foot and head of the glass
        const down = (c) => [0, y - 0.2 - c[1], 0];
        b.ring(house, [OUT.glass + 0.03, y - 0.03], [OUT.glass + 0.03, y + 0.1], { part: k, kind: KIND.band });
        b.ring(house, [OUT.glass + 0.03, y + 2.66], [OUT.glass + 0.03, y + STOREY - SLAB], { part: k + 1, kind: KIND.band });
        for (const p of postsOf(house, k, RHYTHM[house.character.accent])) {
            const post = (off, half, o1, o2, kind) => b.box([off - half, y + 0.1, o1], [off + half, y + 2.7, o2], { part: k, kind, bare: ['top', 'foot', 'back'], goes: down }, (a, yy, o) => [p.x + p.nz * a + p.nx * o, yy, p.z - p.nx * a + p.nz * o]);
            if (twin) { post(-0.085, 0.018, 0, 0.2, KIND.trim); post(0.085, 0.018, 0, 0.2, KIND.trim); } else post(0, 0.024, 0, 0.2, KIND.trim);
        }
        // sheer curtains, drawn aside, at some of the posts
        if (!model) postsOf(house, k, 3.4).forEach((p, n) => {
            // towards the street only at the corners: nothing hangs before those who work at the front
            if (hashed(n * 7 + k * 31 + floors) > 0.5 || p.nz < -0.5 || (p.nz > 0.5 && p.x > 1.6 && p.x < w - 1.6)) return;
            const wide = 0.45 + hashed(n + k * 13) * 0.55;
            const at = (a, yy) => [p.x + p.nz * a - p.nx * 0.17, yy, p.z - p.nx * a - p.nz * 0.17];
            const [lx, lz] = [p.nx, p.nz];
            b.quad([at(0, y + 0.06), at(wide, y + 0.06), at(wide, y + 2.66), at(0, y + 2.66)], [[lx, 0, lz]], { part: k, kind: KIND.cloth, uv: [[0, 0], [wide, 0], [wide, 1], [0, 1]], goes: down });
        });
        // at the back of the house and beside the stone they are closed: what is seen through a room is a warm wall, not the night
        const r = roundOf(house.cut);
        for (const [from, to] of model ? [] : [[[r - 0.2, -0.2], [w - r + 0.2, -0.2]], [[-0.2, d - r], [-0.2, r - 0.2]]]) {
            const long = Math.hypot(to[0] - from[0], to[1] - from[1]);
            const n = from[1] === to[1] ? [0, 0, 1] : [1, 0, 0];
            b.quad([[from[0], y + 0.02, from[1]], [to[0], y + 0.02, to[1]], [to[0], y + 2.68, to[1]], [from[0], y + 2.68, from[1]]], [n], { part: k, kind: KIND.cloth, uv: [[0, 0], [long, 0], [long, 1], [0, 1]], goes: down });
        }
        if (!model) b.sheet(house, OUT.glass, y + CEILING, false, { part: k + 1, kind: KIND.ceiling });
    }
    // the roof stands out, thin at its edge, wood below
    const up = { part: floors };
    b.ring(house, [OUT.roof, top - 0.17], [OUT.roof, top + 0.03], { ...up, kind: KIND.band });
    b.ring(house, [OUT.roof, top + 0.03], [OUT.roof - 0.12, top + 0.06], { ...up, kind: KIND.trim });
    b.ring(house, [OUT.roof - 0.12, top + 0.06], [OUT.roof - 0.4, top - 0.02], { ...up, kind: KIND.band });
    b.ring(house, [OUT.roof - 0.05, top - 0.225], [OUT.roof - 0.05, top - 0.17], { ...up, kind: KIND.light });
    b.ring(house, [OUT.glass, top - SLAB], [OUT.roof - 0.05, top - 0.225], { ...up, kind: KIND.wood });
    b.sheet(house, OUT.roof - 0.4, top - 0.02, true, { ...up, kind: KIND.roof });
    // the blade of stone
    b.box([core.x1, GROUND, core.z1], [core.x2, core.top, core.z2], { part: PART.blade, kind: KIND.stone, bare: ['foot'], faces: { top: KIND.roof } });
    b.box([core.x1 - 0.02, core.top, core.z1 - 0.02], [core.x2 + 0.02, core.top + 0.07, core.z2 + 0.02], { part: PART.blade, kind: KIND.trim, bare: ['foot'], faces: { top: KIND.roof } });
    // three steps all around, each with light under its edge
    STEPS.forEach(([out, y], n) => {
        const next = STEPS[n + 1]?.[1] ?? GROUND;
        const how = { part: PART.ground };
        b.ring(house, [out, y - 0.035], [out, y], { ...how, kind: KIND.step });
        b.ring(house, [out - 0.05, y - 0.055], [out - 0.05, y - 0.035], { ...how, kind: KIND.light });
        b.ring(house, [out - 0.06, next], [out - 0.06, y - 0.055], { ...how, kind: KIND.step });
        b.ring(house, [out, y], [n ? STEPS[n - 1][0] - 0.1 : 0.1, y], { ...how, kind: KIND.step });
    });
    portal(b, house, sideOf(house, door.side));
    if (house.pool) {
        const p = house.pool;
        const how = { part: PART.ground };
        b.box([p.x1 - 0.3, GROUND, p.z1 - 0.3], [p.x2 + 0.3, GROUND + 0.16, p.z1], { ...how, kind: KIND.step });
        b.box([p.x1 - 0.3, GROUND, p.z2], [p.x2 + 0.3, GROUND + 0.16, p.z2 + 0.3], { ...how, kind: KIND.step });
        for (const x of [p.x1 - 0.3, p.x2]) b.box([x, GROUND, p.z1], [x + 0.3, GROUND + 0.16, p.z2], { ...how, kind: KIND.step });
        b.quad([[p.x1, GROUND + 0.1, p.z2], [p.x2, GROUND + 0.1, p.z2], [p.x2, GROUND + 0.1, p.z1], [p.x1, GROUND + 0.1, p.z1]], [[0, 1, 0]], { ...how, kind: KIND.water });
    }
    for (const h of house.hedges) b.box([h.x1, GROUND, h.z1], [h.x2, GROUND + 0.42, h.z2], { part: PART.garden, kind: KIND.dark, bare: ['foot'], goes: (c) => [0, GROUND - 0.1 - c[1], 0] });
    crown(b, house);
    return b;
}

/** Piers of light stone, a thin roof of brass with light below it, and two broad steps. */
function portal(b, house, at) {
    const { door } = house;
    const [a1, a2] = [door.at - door.width / 2, door.at + door.width / 2];
    const down = (c) => [0, Math.min(0, -0.7 - c[1]), 0];
    const how = { part: 0, goes: down };
    for (const a of [a1 - 0.55, a2]) {
        b.box([a, -0.44, 0.1], [a + 0.55, 2.86, 1.5], { ...how, kind: KIND.stone }, at);
        b.box([a + 0.2, 0.5, 1.5], [a + 0.35, 2.3, 1.56], { ...how, kind: KIND.light, faces: { left: KIND.trim, right: KIND.trim, top: KIND.trim, foot: KIND.trim } }, at);
    }
    b.box([a1 - 1.1, 2.86, 0.1], [a2 + 1.1, 2.98, 3.4], { ...how, kind: KIND.trim, faces: { foot: KIND.wood } }, at);
    b.box([a1 - 0.98, 2.83, 3.2], [a2 + 0.98, 2.86, 3.28], { ...how, kind: KIND.light }, at);
    b.box([a1, 2.4, 0.2], [a2, 2.86, 0.3], { ...how, kind: KIND.trim }, at);
    b.box([a1 - 0.9, -0.44, 0.9], [a2 + 0.9, -0.3, 2.9], { ...how, kind: KIND.step }, at);
    b.box([a1 - 0.6, -0.3, 0.9], [a2 + 0.6, -0.16, 2.4], { ...how, kind: KIND.step }, at);
    b.box([a1 - 0.6, -0.16, 0.1], [a2 + 0.6, -0.02, 1.9], { ...how, kind: KIND.step }, at);
}

/** The corners of the glass room, `more` metres further out. */
export function eightOf({ x, z, w, d, cut }, more = 0) {
    const [a, b] = [w / 2 + more, d / 2 + more];
    const c = cut + more * 0.586;
    return [[a - c, b], [a, b - c], [a, -b + c], [a - c, -b], [-a + c, -b], [-a, -b + c], [-a, b - c], [-a + c, b]].map(([p, q]) => ({ x: x + p, z: z + q }));
}

/** Where the shaft of glass comes out of the roof: posts and a lid; its panes are in `glassOf`. */
function crown(b, house) {
    if (!house.lantern) return;
    const { top, floors } = house;
    const [low, high] = [top - 0.02, top + crownOf(house)];
    const how = { part: floors };
    const c = eightOf(house.lantern, -0.5);
    c.forEach((p, n) => {
        const q = c[(n + 1) % 8];
        const long = Math.hypot(q.x - p.x, q.z - p.z);
        const [ax, az] = [(q.x - p.x) / long, (q.z - p.z) / long];
        const at = (a, y, o) => [p.x + ax * a - az * o, y, p.z + az * a + ax * o];
        b.box([-0.05, low, -0.05], [0.05, high, 0.05], { ...how, kind: KIND.trim, bare: ['top', 'foot'] }, at);
        b.box([0, high - 0.1, -0.06], [long, high + 0.06, 0.06], { ...how, kind: KIND.trim }, at);
        b.box([0, low, -0.1], [long, low + 0.18, 0.1], { ...how, kind: KIND.band }, at);
    });
    for (const [i, j, k, l] of [[0, 1, 2, 3], [0, 3, 4, 7], [4, 5, 6, 7]]) b.quad([c[i], c[j], c[k], c[l]].map((p) => [p.x, high + 0.02, p.z]), [[0, 1, 0]], { ...how, kind: KIND.roof });
}

/** The panes: the front of every floor, and the shaft in the middle. `_part` is the floor, `_kind` 0 for the front, 1 for the shaft on a floor, 2 for the crown. */
export function glassOf(house) {
    const b = createBody();
    const { door, core } = house;
    const line = outline(house, OUT.glass);
    for (let k = 0; k < house.floors; k++) {
        const y = k * STOREY;
        const down = (c) => [0, y - 0.1 - c[1], 0];
        for (let i = 0; i < line.length; i++) {
            const [p, q] = [line[i], line[(i + 1) % line.length]];
            const long = Math.hypot(q.x - p.x, q.z - p.z);
            if (long < 1e-6) continue;
            // cut where the door is, and behind the stone
            let parts = [[0, 1]];
            const cut = (from, to) => { parts = parts.flatMap(([a, e]) => [[a, Math.min(e, from)], [Math.max(a, to), e]].filter(([m, n]) => n - m > 1e-3)); };
            const t = (key, value) => (value - p[key]) / (q[key] - p[key] || 1e-9);
            if (!k && long > 3) {
                const key = door.side === 's' || door.side === 'n' ? 'x' : 'z';
                const face = { s: p.nz > 0.99, n: p.nz < -0.99, e: p.nx > 0.99, w: p.nx < -0.99 }[door.side];
                if (face) { const [a, e] = [t(key, door.at - door.width / 2), t(key, door.at + door.width / 2)]; cut(Math.min(a, e), Math.max(a, e)); }
            }
            if (p.nx < -0.99 && long > 3) { const [a, e] = [t('z', core.z1), t('z', Math.min(core.z2, house.depth))]; cut(Math.min(a, e), Math.max(a, e)); }
            for (const [a, e] of parts) {
                const m = (n) => [p.x + (q.x - p.x) * n, p.z + (q.z - p.z) * n];
                const [[ax, az], [bx, bz]] = [m(a), m(e)];
                b.quad([[ax, y + 0.1, az], [bx, y + 0.1, bz], [bx, y + 2.68, bz], [ax, y + 2.68, az]], [[p.nx, 0, p.nz], [q.nx, 0, q.nz], [q.nx, 0, q.nz], [p.nx, 0, p.nz]], { kind: 0, part: k, uv: [[p.s + long * a, 0], [p.s + long * e, 0], [p.s + long * e, 1], [p.s + long * a, 1]], goes: down });
            }
        }
    }
    if (house.lantern) {
        const shaft = (room, more, y1, y2, how) => {
            const c = eightOf(room, more);
            c.forEach((p, n) => {
                const q = c[(n + 1) % 8];
                const long = Math.hypot(q.x - p.x, q.z - p.z);
                const [nx, nz] = [-(q.z - p.z) / long, (q.x - p.x) / long];
                b.quad([[q.x, y1, q.z], [p.x, y1, p.z], [p.x, y2, p.z], [q.x, y2, q.z]], [[-nx, 0, -nz]], { ...how, uv: [[0, 0], [1, 0], [1, 1], [0, 1]] });
            });
        };
        for (const { floor } of house.lantern.rooms) shaft(house.lantern, 0.05, floor * STOREY + 0.05, floor * STOREY + 2.6, { kind: 1, part: floor });
        shaft(house.lantern, -0.5, house.top + 0.1, house.top + crownOf(house) - 0.05, { kind: 2, part: house.floors });
    }
    return b;
}

/** The windows of a model: each as wide as a small room, one after the other around every floor. `[{k, n}]` beside the shape tells which is which. */
export function windowsOf(house, each = 3.1) {
    const b = createBody();
    const bays = [];
    const line = outline(house, OUT.glass, 5);
    for (let k = 0; k < house.floors; k++) {
        const y = k * STOREY;
        line.forEach((p, i) => {
            const q = line[(i + 1) % line.length];
            const long = Math.hypot(q.x - p.x, q.z - p.z);
            const n = Math.max(1, Math.round(long / each));
            for (let j = 0; j < n; j++) {
                const m = (t) => [p.x + (q.x - p.x) * t, p.z + (q.z - p.z) * t];
                const [[ax, az], [bx, bz]] = [m(j / n), m((j + 1) / n)];
                const wide = Math.max(1.2, long / n);
                b.quad([[ax, y, az], [bx, y, bz], [bx, y + 2.7, bz], [ax, y + 2.7, az]], [[p.nx, 0, p.nz], [q.nx, 0, q.nz], [q.nx, 0, q.nz], [p.nx, 0, p.nz]], { kind: 3, part: k, uv: [[0, 0], [wide, 0], [wide, 2.7], [0, 2.7]], goes: [wide, 0, bays.length] });
                bays.push({ k, wide: long / n });
            }
        });
    }
    return { b, bays };
}
