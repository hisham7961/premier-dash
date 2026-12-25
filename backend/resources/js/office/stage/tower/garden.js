/** Trees and hedges: trunks as part of the body of the house, leaves one by one, each at its place from the seed of its tree. No graphics here. */
import { GROUND } from './house.js';
import { KIND, PART } from './shapes.js';

/** Even numbers from 0 to 1, the same for the same seed. */
export function dice(seed) {
    let a = seed >>> 0;
    return () => { a = (a + 0x6d2b79f5) >>> 0; let t = Math.imul(a ^ (a >>> 15), 1 | a); t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t; return ((t ^ (t >>> 14)) >>> 0) / 4294967296; };
}

/** A tree of several stems that open like a fan. Gives its leaves: `{x, y, z, size, root, up}`. */
function tree(b, { x, z, high, seed }, leaves, each) {
    const roll = dice(seed);
    const limb = (from, to, r1, r2) => {
        const way = to.map((n, i) => n - from[i]);
        const long = Math.hypot(...way);
        const [ux, uy, uz] = way.map((n) => n / long);
        const side = Math.abs(uy) > 0.9 ? [1, 0, 0] : [0, 1, 0];
        const p = [side[1] * uz - side[2] * uy, side[2] * ux - side[0] * uz, side[0] * uy - side[1] * ux];
        const pl = Math.hypot(...p);
        p.forEach((n, i) => { p[i] = n / pl; });
        const q = [uy * p[2] - uz * p[1], uz * p[0] - ux * p[2], ux * p[1] - uy * p[0]];
        const at = (o, r, a) => o.map((n, i) => n + (p[i] * Math.cos(a) + q[i] * Math.sin(a)) * r);
        for (let k = 0; k < 6; k++) {
            const [a, e] = [(k * Math.PI) / 3, ((k + 1) * Math.PI) / 3];
            const n = (t) => p.map((c, i) => c * Math.cos(t) + q[i] * Math.sin(t));
            b.quad([at(from, r1, a), at(from, r1, e), at(to, r2, e), at(to, r2, a)], [n(a), n(e), n(e), n(a)], { kind: KIND.bark, part: PART.garden, goes: (c) => [x - c[0], GROUND - 0.2 - c[1], z - c[2]] });
        }
    };
    const stems = 3 + Math.floor(roll() * 2);
    const puffs = [];
    for (let s = 0; s < stems; s++) {
        const a = ((s + roll() * 0.6) / stems) * Math.PI * 2;
        const lean = high * (0.1 + roll() * 0.08);
        let at = [x + Math.cos(a) * 0.12, GROUND, z + Math.sin(a) * 0.12];
        const knee = [x + Math.cos(a) * lean, GROUND + high * (0.36 + roll() * 0.1), z + Math.sin(a) * lean];
        limb(at, knee, 0.1, 0.066);
        for (let t = 0; t < 3; t++) {
            const e = a + (t - 1) * 0.9 + (roll() - 0.5) * 0.5;
            const reach = high * (0.12 + roll() * 0.17);
            const end = [knee[0] + Math.cos(e) * reach, GROUND + high * (0.62 + roll() * 0.3), knee[2] + Math.sin(e) * reach];
            limb(knee, end, 0.055, 0.02);
            puffs.push([...end, high * (0.13 + roll() * 0.06)]);
            const mid = knee.map((n, i) => n + (end[i] - n) * 0.62);
            puffs.push([mid[0] + (roll() - 0.5) * 0.7, mid[1] + 0.25, mid[2] + (roll() - 0.5) * 0.7, high * (0.09 + roll() * 0.04)]);
        }
        at = knee;
    }
    puffs.push([x, GROUND + high * 0.86, z, high * 0.17]);
    const weight = puffs.reduce((s, p) => s + p[3] ** 2, 0);
    for (const [px, py, pz, r] of puffs) {
        const n = Math.round((each * r * r) / weight);
        for (let k = 0; k < n; k++) {
            const [u, v] = [roll() * 2 - 1, roll() * Math.PI * 2];
            const far = r * (0.55 + 0.5 * Math.sqrt(roll()));
            const s = Math.sqrt(1 - u * u);
            leaves.push({ x: px + Math.cos(v) * s * far, y: py + u * far * 0.72, z: pz + Math.sin(v) * s * far, nx: Math.cos(v) * s, ny: u, nz: Math.sin(v) * s, size: 0.15 + roll() * 0.13, root: [x, GROUND, z], up: (py + u * far * 0.72 - GROUND) / high, turn: roll() * 6.28, lean: (roll() - 0.5) * 1.4 });
        }
    }
}

function hedge({ x1, x2, z1, z2 }, leaves, seed, dense) {
    const roll = dice(seed);
    const [w, d, h] = [x2 - x1, z2 - z1, 0.52];
    const faces = [[w * d, () => [x1 + roll() * w, h + (roll() - 0.5) * 0.08, z1 + roll() * d, 0, 1, 0]], [w * h, () => [x1 + roll() * w, roll() * h, z2 + roll() * 0.05, 0, 0.2, 1]], [d * h, () => [x2 + roll() * 0.05, roll() * h, z1 + roll() * d, 1, 0.2, 0]], [d * h, () => [x1 - roll() * 0.05, roll() * h, z1 + roll() * d, -1, 0.2, 0]]];
    for (const [area, spot] of faces) for (let k = 0; k < area * dense; k++) {
        const [x, y, z, nx, ny, nz] = spot();
        leaves.push({ x, y: GROUND + y, z, nx, ny, nz, size: 0.07 + roll() * 0.05, root: [x, GROUND - 0.2, z], up: (y / h) * 0.55, turn: roll() * 6.28, lean: (roll() - 0.5) * 1.4 });
    }
}

/** Everything that grows around a house. `rich`: 1 for the full number of leaves. */
export function gardenOf(house, b, rich = 1) {
    const leaves = [];
    for (const t of house.trees) tree(b, t, leaves, Math.round(2600 * rich * (t.high / 6) ** 1.5));
    house.hedges.forEach((h, n) => hedge(h, leaves, house.trees[0].seed + n, 170 * rich));
    return leaves;
}
