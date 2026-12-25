/** Boxes and sheets gathered into one shape a material, so that a whole floor is drawn in a handful of strokes. */
import { BufferAttribute, BufferGeometry } from 'three';

const root = (c) => Math.sqrt(c <= 0.04045 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4);
const known = new Map();
/** '#rrggbb' as the files carry it: the square root of its linear light. */
export function toneOf(code) {
    if (!known.has(code)) known.set(code, [1, 3, 5].map((i) => root(parseInt(code.slice(i, i + 2), 16) / 255)));
    return known.get(code);
}

const FACES = [
    ['x', 1, (a, b) => [[b.x, a.y, b.z], [b.x, a.y, a.z], [b.x, b.y, a.z], [b.x, b.y, b.z]]],
    ['x', -1, (a, b) => [[a.x, a.y, a.z], [a.x, a.y, b.z], [a.x, b.y, b.z], [a.x, b.y, a.z]]],
    ['y', 1, (a, b) => [[a.x, b.y, b.z], [b.x, b.y, b.z], [b.x, b.y, a.z], [a.x, b.y, a.z]]],
    ['y', -1, (a, b) => [[a.x, a.y, a.z], [b.x, a.y, a.z], [b.x, a.y, b.z], [a.x, a.y, b.z]]],
    ['z', 1, (a, b) => [[a.x, a.y, b.z], [b.x, a.y, b.z], [b.x, b.y, b.z], [a.x, b.y, b.z]]],
    ['z', -1, (a, b) => [[b.x, a.y, a.z], [a.x, a.y, a.z], [a.x, b.y, a.z], [b.x, b.y, a.z]]],
];

/**
 * @typedef {{a: {x: number, y: number, z: number}, b: {x: number, y: number, z: number}, mat: string, tone?: string,
 *   tones?: Partial<Record<'x+'|'x-'|'y+'|'y-'|'z+'|'z-', string>>, rough?: number, metal?: number, glow?: number, shade?: number,
 *   low?: number, bare?: string[], grain?: 'x'|'y'|'z', unit?: number, wall?: number[], rides?: number, place?: {x: number, z: number, turn: number}}} Box
 *   `low`: the shade at its foot; `bare`: faces nobody sees; `unit`: metres at 1 of the picture's coordinates; `wall`: how it sinks (walls.js);
 *   `rides`: it lies on top of a wall so high and goes down with it; `place`: it is told in a measure of its own, turned (radians) and moved there
 * @typedef {{outline: {x: number, z: number}[], y1: number, y2: number, sides?: boolean, mat: string}} Plate   a sheet or slab of any convex outline, else told as a box
 */

/** How a wall sinks, as the shader reads it: which way it looks, how low it goes (below zero: there is floor on both sides), and its foot, or below zero the height of the wall it lies on. */
export function sinkOf(wall, foot, rides) {
    const [nx, behind, before, nz = 1 - nx, low = 0.86] = wall;
    const sign = behind ? 1 : before ? -1 : 0;
    return [nx * sign, nz * sign, behind && before ? -low : low, rides ? -rides : foot];
}

/** An outline moved outwards on all sides (or inwards, below zero). */
export function moved(outline, by) {
    const lines = outline.map((p, n) => {
        const q = outline[(n + 1) % outline.length];
        const long = Math.hypot(q.x - p.x, q.z - p.z) || 1;
        const [dx, dz] = [(q.x - p.x) / long, (q.z - p.z) / long];
        return { x: p.x + dz * by, z: p.z - dx * by, dx, dz };
    });
    return lines.map((b, n) => {
        const a = lines[(n + lines.length - 1) % lines.length];
        const cross = a.dx * b.dz - a.dz * b.dx;
        if (Math.abs(cross) < 1e-6) return { x: b.x, z: b.z };
        const t = ((b.x - a.x) * b.dz - (b.z - a.z) * b.dx) / cross;
        return { x: a.x + a.dx * t, z: a.z + a.dz * t };
    });
}

/** The faces of a plate: its top as strips, its sides as quads; every face four corners, as a box has. */
function facesOf(plate) {
    const { outline: o, y1, y2 } = plate;
    const out = [];
    for (let n = 1; n + 1 < o.length; n += 2) {
        const c = o[Math.min(n + 2, o.length - 1)];
        out.push({ normal: [0, 1, 0], corners: [[o[0].x, y2, o[0].z], [c.x, y2, c.z], [o[n + 1].x, y2, o[n + 1].z], [o[n].x, y2, o[n].z]] });
    }
    if (plate.sides !== false) o.forEach((p, n) => {
        const q = o[(n + 1) % o.length];
        const long = Math.hypot(q.x - p.x, q.z - p.z);
        if (long > 1e-4) out.push({ normal: [(q.z - p.z) / long, 0, -(q.x - p.x) / long], corners: [[q.x, y1, q.z], [p.x, y1, p.z], [p.x, y2, p.z], [q.x, y2, q.z]] });
    });
    return out;
}

/** @param {Box[]} boxes @returns {Map<string, BufferGeometry>} */
export function joined(boxes) {
    const by = new Map();
    for (const box of boxes) {
        if (!by.has(box.mat)) by.set(box.mat, []);
        by.get(box.mat).push(box);
    }
    return new Map([...by].map(([mat, list]) => [mat, geometryOf(list)]));
}

export function geometryOf(boxes) {
    const plates = new Map(boxes.filter((b) => b.outline).map((b) => [b, facesOf(b)]));
    const faces = boxes.reduce((n, box) => n + (plates.get(box)?.length ?? 6 - (box.bare?.length ?? 0)), 0);
    const position = new Float32Array(faces * 12);
    const normal = new Int8Array(faces * 16);
    const uv = new Float32Array(faces * 8);
    const tone = new Uint8Array(faces * 16);
    const surf = new Uint8Array(faces * 16);
    const wall = new Float32Array(faces * 16);
    const index = faces * 4 > 65535 ? new Uint32Array(faces * 6) : new Uint16Array(faces * 6);
    let n = 0;
    const put = (box, corners, toward, axis, colour, foot) => {
        const unit = box.unit ?? 1;
        const { place } = box;
        const [c, s] = place ? [Math.cos(place.turn), Math.sin(place.turn)] : [1, 0];
        const sink = box.wall ? sinkOf(box.wall, foot, box.rides) : null;
        const rest = ['x', 'y', 'z'].filter((l) => l !== axis);
        const u = rest.includes(box.grain ?? 'x') ? (box.grain ?? 'x') : rest[0];
        const over = rest.find((l) => l !== u);
        corners.forEach(([x, y, z], k) => {
            const v = n * 4 + k;
            position.set(place ? [place.x + x * c + z * s, y, place.z + z * c - x * s] : [x, y, z], v * 3);
            normal.set((place ? [toward[0] * c + toward[2] * s, toward[1], toward[2] * c - toward[0] * s] : toward).map((d) => Math.round(d * 127)), v * 4);
            const along = { x, y, z };
            uv.set([along[u] / unit, along[over] / unit], v * 2);
            const shade = (box.shade ?? 1) * (y === foot && box.low !== undefined ? box.low : 1);
            tone.set([colour[0] * 255, colour[1] * 255, colour[2] * 255, shade * 255].map(Math.round), v * 4);
            surf.set([box.rough ?? 0.7, box.metal ?? 0, box.glow ?? 0, 0].map((m) => Math.round(m * 255)), v * 4);
            if (sink) wall.set(sink, v * 4);
        });
        index.set([0, 1, 2, 0, 2, 3].map((i) => i + n * 4), n * 6);
        n++;
    };
    for (const box of boxes) {
        if (plates.has(box)) {
            for (const f of plates.get(box)) {
                const up = f.normal[1] > 0.5;
                put(box, f.corners, f.normal, up ? 'y' : Math.abs(f.normal[0]) > 0.7 ? 'x' : 'z', toneOf((up ? box.tones?.['y+'] : null) ?? box.tone ?? '#ffffff'), box.y1);
            }
            continue;
        }
        for (const [axis, sign, corners] of FACES) {
            const key = axis + (sign > 0 ? '+' : '-');
            if (box.bare?.includes(key)) continue;
            put(box, corners(box.a, box.b), ['x', 'y', 'z'].map((l) => (l === axis ? sign : 0)), axis, toneOf(box.tones?.[key] ?? box.tone ?? '#ffffff'), box.a.y);
        }
    }
    const geometry = new BufferGeometry();
    geometry.setAttribute('position', new BufferAttribute(position, 3));
    geometry.setAttribute('normal', new BufferAttribute(normal, 4, true)); // the fourth is only there to fill
    geometry.setAttribute('uv', new BufferAttribute(uv, 2));
    geometry.setAttribute('_tone', new BufferAttribute(tone, 4, true));
    geometry.setAttribute('_surf', new BufferAttribute(surf, 4, true));
    if (boxes.some((b) => b.wall)) geometry.setAttribute('_wall', new BufferAttribute(wall, 4));
    geometry.setIndex(new BufferAttribute(index, 1));
    return geometry;
}
