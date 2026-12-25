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
 *   low?: number, bare?: string[], grain?: 'x'|'y'|'z', unit?: number, wall?: [number, number, number]}} Box
 *   `low`: the shade at its foot; `bare`: faces nobody sees; `unit`: metres at 1 of the picture's coordinates
 */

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
    const faces = boxes.reduce((n, box) => n + 6 - (box.bare?.length ?? 0), 0);
    const position = new Float32Array(faces * 12);
    const normal = new Int8Array(faces * 16);
    const uv = new Float32Array(faces * 8);
    const tone = new Uint8Array(faces * 16);
    const surf = new Uint8Array(faces * 16);
    const wall = new Float32Array(faces * 16);
    const index = faces * 4 > 65535 ? new Uint32Array(faces * 6) : new Uint16Array(faces * 6);
    let n = 0;
    for (const box of boxes) {
        const unit = box.unit ?? 1;
        for (const [axis, sign, corners] of FACES) {
            const key = axis + (sign > 0 ? '+' : '-');
            if (box.bare?.includes(key)) continue;
            const colour = toneOf(box.tones?.[key] ?? box.tone ?? '#ffffff');
            corners(box.a, box.b).forEach(([x, y, z], k) => {
                const v = n * 4 + k;
                position.set([x, y, z], v * 3);
                normal['xyz'.indexOf(axis) + v * 4] = sign * 127;
                const along = { x, y, z };
                const rest = ['x', 'y', 'z'].filter((l) => l !== axis);
                const u = rest.includes(box.grain ?? 'x') ? (box.grain ?? 'x') : rest[0];
                uv.set([along[u] / unit, along[rest.find((l) => l !== u)] / unit], v * 2);
                const shade = (box.shade ?? 1) * (y === box.a.y && box.low !== undefined ? box.low : 1);
                tone.set([colour[0] * 255, colour[1] * 255, colour[2] * 255, shade * 255].map(Math.round), v * 4);
                surf.set([box.rough ?? 0.7, box.metal ?? 0, box.glow ?? 0, 0].map((s) => Math.round(s * 255)), v * 4);
                if (box.wall) wall.set([...box.wall, box.a.y], v * 4);
            });
            index.set([0, 1, 2, 0, 2, 3].map((i) => i + n * 4), n * 6);
            n++;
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
