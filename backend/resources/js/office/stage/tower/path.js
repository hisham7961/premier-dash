/**
 * Where one stands before the house, and the one move that leads from there onto a floor and back. Plain numbers: the
 * way in is a sum of how far along it one is, so it can be turned round at any moment and played in either direction.
 */
import { STOREY } from '../../plan.js';
import { crownOf, GROUND, OUT } from './house.js';

export const GLASS = 27; // degrees, upright: wider than over the floors, so that the house has a near and a far side
export const PASSAGE = 1.9; // seconds from the street onto a floor
const TURNS = { least: -52, most: 62 };
const rad = (d) => (d * Math.PI) / 180;
const clamp = (n, a, b) => Math.min(b, Math.max(a, n));
const ease = (n) => { const t = clamp(n, 0, 1); return t * t * t * (t * (6 * t - 15) + 10); };
const between = (n, a, b) => clamp((n - a) / (b - a), 0, 1);

/** The camera of a pose: `x, y, z` what is looked at, `far` from where, `turn` around, `tilt` above it. */
export function standpoint({ x, y, z, far, turn, tilt }) {
    const flat = Math.cos(rad(tilt)) * far;
    return { x: x + Math.sin(rad(turn)) * flat, y: y + Math.sin(rad(tilt)) * far, z: z + Math.cos(rad(turn)) * flat };
}

/** Where a point falls in the picture of a pose, -1 to 1 both ways, and how deep it lies. */
export function inPicture(p, pose, aspect) {
    const [t, u] = [rad(pose.turn), rad(pose.tilt)];
    const eye = standpoint(pose);
    const d = { x: p.x - eye.x, y: p.y - eye.y, z: p.z - eye.z };
    const deep = -(d.x * Math.sin(t) * Math.cos(u) + d.y * Math.sin(u) + d.z * Math.cos(t) * Math.cos(u));
    const half = Math.tan(rad(pose.lens / 2)) * deep;
    return {
        x: (d.x * Math.cos(t) - d.z * Math.sin(t)) / (half * aspect),
        y: (-d.x * Math.sin(u) * Math.sin(t) + d.y * Math.cos(u) - d.z * Math.sin(u) * Math.cos(t)) / half, deep,
    };
}

/** What has to be in the picture: the roof, the blade of stone, the steps. */
export function bodyOf(house) {
    const { width: w, depth: d, core, top, lantern } = house;
    const r = OUT.roof;
    const points = [];
    if (lantern) for (const x of [-1, 1]) for (const z of [-1, 1]) points.push({ x: lantern.x + (x * lantern.w) / 2, y: top + crownOf(house), z: lantern.z + (z * lantern.d) / 2 });
    for (const [x, z] of [[-r, d + r], [w + r, d + r], [w + r, 0], [-r, 0]]) points.push({ x, y: top + 0.2, z });
    for (const x of [core.x1, core.x2]) points.push({ x, y: core.top, z: core.z2 }, { x, y: GROUND, z: core.z2 });
    for (const x of [0, w + OUT.plinth]) points.push({ x, y: GROUND, z: d + OUT.plinth + 1.4 });
    return points;
}

/** The first look at a house: from the street, a little beside the middle, the eye below the roof. */
export function facing(house, aspect, turn = null) {
    const narrow = aspect < 0.9;
    const high = house.top - GROUND;
    const pose = { x: house.width / 2, y: high * 0.45 + GROUND, z: house.depth, far: 60, turn: turn ?? (narrow ? 14 : house.floors > 2 ? 27 : 24), tilt: 0, lens: GLASS };
    const eye = clamp(high * 0.36, 2.2, 9);
    // on a phone held upright a house is wider than the picture: one looks a little from above, so that its garden fills the foreground
    const above = narrow ? clamp(0.42 - house.floors * 0.035, 0.12, 0.3) : 0;
    const rim = narrow ? { x: 0.05, top: 0.1, bottom: 0.12 } : house.floors > 2 ? { x: 0.06, top: 0.07, bottom: 0.09 } : { x: 0.02, top: 0.32, bottom: 0.06 } // a low house lies in the lower half, the evening above it;
    const points = bodyOf(house);
    for (let round = 0; round < 40; round++) {
        pose.tilt = clamp((Math.asin(clamp(Math.max(above, (eye - pose.y) / pose.far), -0.5, 0.5)) * 180) / Math.PI, -14, 18);
        const seen = points.map((p) => inPicture(p, pose, aspect));
        const [x1, x2] = [Math.min(...seen.map((s) => s.x)), Math.max(...seen.map((s) => s.x))];
        const [y1, y2] = [Math.min(...seen.map((s) => s.y)), Math.max(...seen.map((s) => s.y))];
        const half = Math.tan(rad(GLASS / 2)) * pose.far;
        const aside = ((x1 + x2) / 2) * half * aspect;
        pose.x += Math.cos(rad(pose.turn)) * aside * 0.8;
        pose.z -= Math.sin(rad(pose.turn)) * aside * 0.8;
        pose.y += ((y1 + y2) / 2 - (rim.bottom - rim.top) / 2) * half * 0.8;
        pose.far *= 1 + (Math.max((x2 - x1) / 2 / (1 - rim.x), (y2 - y1) / 2 / (1 - (rim.top + rim.bottom) / 2)) - 1) * 0.8;
    }
    return pose;
}

/** One who stands in the street: turns, comes nearer, looks up; never below the ground and never behind the house. */
export function createStreet(house, aspect) {
    let home = facing(house, aspect);
    let atHome = true;
    const want = { ...home };
    const now = { ...home };
    const bound = () => {
        want.turn = clamp(want.turn, TURNS.least, TURNS.most);
        want.far = clamp(want.far, home.far * 0.32, home.far * 1.3);
        const free = 1 - want.far / home.far;
        want.y = clamp(want.y, Math.min(home.y, 1.2), Math.max(home.y, house.top - 1));
        want.y = home.y + clamp(want.y - home.y, -house.top * Math.max(0.02, free), house.top * Math.max(0.02, free));
        const reach = house.width * Math.max(0, free) * 0.75;
        want.x = clamp(want.x, home.x - reach, home.x + reach);
        const low = (Math.asin(clamp((GROUND + 1.5 - want.y) / want.far, -1, 1)) * 180) / Math.PI;
        want.tilt = clamp(want.tilt, low, 32);
    };
    const move = (next) => { Object.assign(want, next); atHome = false; bound(); };
    return {
        now, want,
        over(nextHouse, nextAspect) { house = nextHouse ?? house; aspect = nextAspect ?? aspect; home = facing(house, aspect); if (atHome) Object.assign(want, home); else bound(); },
        home() { atHome = true; Object.assign(want, home); },
        fit() { const turn = want.turn; Object.assign(want, facing(house, aspect, turn)); atHome = false; },
        nearest: () => want.far <= home.far * 0.33,
        /** `point`: the height and the place along the front that one looks at more closely. */
        zoomBy(n, point = null) {
            const far = clamp(want.far / n, home.far * 0.32, home.far * 1.3);
            const part = 1 - far / want.far;
            move({ far, ...(point && part > 0 ? { x: want.x + (point.x - want.x) * part, y: want.y + (point.y - want.y) * part } : {}), ...(part < 0 ? { x: want.x + (home.x - want.x) * Math.min(1, -part * 2), y: want.y + (home.y - want.y) * Math.min(1, -part * 2) } : {}) });
        },
        turnBy(turn, tilt = 0) { move({ turn: want.turn + turn, tilt: want.tilt + tilt }); },
        /** Aside is around the house; up and down is along it when one is near, and the height of the eye when one is not. */
        moveBy(x, z) { move({ turn: want.turn + x * 1.5, ...(want.far < home.far * 0.8 ? { y: want.y - z } : { tilt: want.tilt + z * 0.8 }) }); },
        jump() { Object.assign(now, want); },
        step(dt) {
            let rests = true;
            const part = 1 - Math.exp(-dt * 6);
            for (const key of ['x', 'y', 'z', 'far', 'turn', 'tilt']) {
                const left = want[key] - now[key];
                if (Math.abs(left) < (key === 'turn' || key === 'tilt' ? 0.02 : 0.003)) now[key] = want[key]; else { now[key] += left * part; rests = false; }
            }
            return !rests;
        },
    };
}

/**
 * What happens on the way in, `p` from 0 in the street to 1 on the floor: the front of the floor goes down, what is above
 * goes up and out of the picture, the eye comes over the floor, and the paper of the page closes over what lies below.
 */
export function passage(p) {
    return {
        eye: ease(between(p, 0.1, 0.96)),
        front: ease(between(p, 0, 0.42)),
        rise: 95 * between(p, 0.05, 0.66) ** 2.4,
        roofless: ease(between(p, 0.16, 0.5)),
        paper: ease(between(p, 0.6, 0.97)),
    };
}

/** The pose between the street and a floor; both as `{x, y, z, far, turn, tilt, lens}`, `y` in the measure of the house. */
export function poseAt(street, floor, part) {
    if (part <= 0) return { ...street };
    if (part >= 1) return { ...floor };
    const mix = (key) => street[key] + (floor[key] - street[key]) * part;
    const tall = (pose) => Math.log(pose.far * Math.tan(rad(pose.lens / 2)));
    const lens = mix('lens');
    const high = Math.exp(tall(street) + (tall(floor) - tall(street)) * part);
    let turn = floor.turn - street.turn;
    turn -= Math.round(turn / 360) * 360;
    return { x: mix('x'), y: mix('y'), z: mix('z'), far: high / Math.tan(rad(lens / 2)), turn: street.turn + turn * part, tilt: mix('tilt'), lens };
}

/** Where the line to the plate of a floor begins: the edge of its slab that is furthest to the side. `points` from `outline`. */
export function plateOf(points, k, pose, aspect, side = 1) {
    let best = null;
    for (const p of points) {
        const at = inPicture({ x: p.x, y: k * STOREY + 1.25, z: p.z }, pose, aspect);
        if (!best || at.x * side > best.at.x * side) best = { at, x: p.x, y: k * STOREY + 1.25, z: p.z };
    }
    return best;
}
