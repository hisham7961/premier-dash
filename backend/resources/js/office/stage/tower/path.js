/**
 * Where one stands before the house, and the one move that leads from there onto a floor and back. Plain numbers: the
 * way in is a sum of how far along it one is, so it can be turned round at any moment and played in either direction.
 */
import { STOREY } from '../../plan.js';
import { crownOf, GROUND, OUT } from './house.js';

export const GLASS = 27; // degrees, upright: wider than over the floors, so that the house has a near and a far side
const PLATE = 0.94; // of half a picture: no plate begins nearer to its edge, where the house goes on beyond it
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

/** On a phone held upright one stands before a part of the house: so many metres of it across the picture, or all where it is low and narrow. */
const PART_SEEN = 13;
const ASIDE = 50; // degrees: before a low house one stands further to its side

/**
 * The first look at a house: from the street, a little beside the middle, the eye below the roof. Where the picture is
 * narrower than high the whole house would be a strip in an empty street: there one stands nearer, before the stone with
 * the name and the rooms beside it, and the house goes on beyond the picture. `whole` is from where all of it is seen.
 */
export function facing(house, aspect, turn = null) {
    const narrow = aspect < 0.9;
    const high = house.top - GROUND;
    const pose = { x: house.width / 2, y: high * 0.45 + GROUND, z: house.depth, far: 60, turn: turn ?? (narrow ? (house.floors > 2 ? 14 : ASIDE) : house.floors > 2 ? 27 : 24), tilt: 0, lens: GLASS };
    const eye = clamp(high * 0.36, 2.2, 9);
    // on a phone held upright a house is wider than the picture: one looks a little from above, so that its garden fills the foreground
    const above = narrow ? clamp(0.42 - house.floors * 0.035, 0.12, 0.3) : 0;
    const rim = narrow ? { x: 0.05, top: 0.1, bottom: 0.12 } : house.floors > 2 ? { x: 0.03, top: 0.06, bottom: 0.08 } : { x: 0.02, top: 0.32, bottom: 0.06 } // a low house lies in the lower half, the evening above it;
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
    pose.whole = { x: pose.x, y: pose.y, far: pose.far };
    if (narrow && house.floors <= 2) return lowly(house, aspect, pose);
    if (narrow) {
        const across = 2 * Math.tan(rad(GLASS / 2)) * aspect;
        const tall = (house.top - GROUND + (house.floors > 2 ? crownOf(house) + 1 : 2)) / 0.7; // the house takes at most so much of the height
        const near = Math.min(pose.far, Math.max(tall * aspect, PART_SEEN) / across);
        const part = near / pose.far;
        pose.x += (house.core.x1 + near * across * 0.5 - 0.4 - pose.x) * clamp((1 - part) * 4, 0, 1);
        pose.z = house.depth;
        pose.far = near;
        pose.turn = turn ?? 24;
        // the eye of one who stands, a little higher; the house in the lower part of the picture, the pavement and the water before it
        const up = clamp(high * 0.3, 2.6, 7);
        const half = Math.tan(rad(GLASS / 2)) * near;
        pose.y = GROUND + high * 0.5 + half * (house.floors > 2 ? 0.02 : 0.2);
        pose.tilt = clamp((Math.asin(clamp((up - pose.y) / near, -0.5, 0.5)) * 180) / Math.PI, -14, 18);
    }
    return pose;
}

/**
 * A low house held upright: from its side and a little from above, so that it goes away into the height of the picture
 * instead of lying across it as a strip. From the stone with the name to the room in the middle where people meet, the
 * steps and the water before them.
 */
function lowly(house, aspect, pose) {
    pose.whole.x += Math.tan(rad(pose.turn)) * (house.depth - pose.z); // the same look, told where it meets the front
    Object.assign(pose, { tilt: 13, y: house.top * 0.5 - 0.6, z: house.depth });
    const { core, lantern, depth } = house;
    const ends = [{ x: core.x1, y: 0, z: core.z2 }, { x: Math.min(lantern ? lantern.x + lantern.w * 0.3 : house.door.at + 3, core.x1 + 18), y: 1, z: depth }];
    const [above, below] = [{ x: core.x1, y: core.top + 1.6, z: core.z2 }, { x: ends[1].x - 2, y: GROUND, z: depth + OUT.plinth + 6 }]; // the tree over the stone, the water before the steps
    for (let round = 0; round < 30; round++) {
        const [a, b] = ends.map((p) => inPicture(p, pose, aspect).x);
        const aside = ((a + b) / 2) * Math.tan(rad(GLASS / 2)) * pose.far * aspect;
        pose.x += Math.cos(rad(pose.turn)) * aside * 0.8;
        pose.z -= Math.sin(rad(pose.turn)) * aside * 0.8;
        const steps = inPicture({ x: house.width + OUT.plinth, y: GROUND, z: depth + OUT.plinth + 1.4 }, pose, aspect).y; // their far end stays above the lower edge, where one walks along the house
        pose.y += Math.min((inPicture(above, pose, aspect).y + inPicture(below, pose, aspect).y) / 2 - 0.06, steps + 0.96) * Math.tan(rad(GLASS / 2)) * pose.far * 0.8;
        pose.far *= 1 + (Math.abs(b - a) / 2 / 0.95 - 1) * 0.8;
    }
    return pose;
}

/** One who stands in the street: turns, comes nearer, looks up; never below the ground and never behind the house. */
export function createStreet(house, aspect) {
    let home = facing(house, aspect);
    let atHome = true;
    const want = { ...home };
    const now = { ...home };
    const farthest = () => Math.max(home.far, home.whole.far) * 1.3;
    const bound = () => {
        want.turn = clamp(want.turn, TURNS.least, TURNS.most);
        want.far = clamp(want.far, home.far * 0.32, farthest());
        const free = 1 - want.far / home.far;
        // further away than at first, one looks at the middle of the whole
        const back = home.whole.far > home.far ? clamp((want.far - home.far) / (home.whole.far - home.far), 0, 1) : 0;
        const middle = { x: home.x + (home.whole.x - home.x) * back, y: home.y + (home.whole.y - home.y) * back };
        want.y = clamp(want.y, Math.min(middle.y, 1.2), Math.max(middle.y, house.top - 1));
        want.y = middle.y + clamp(want.y - middle.y, -house.top * Math.max(0.02, free), house.top * Math.max(0.02, free));
        const reach = house.width * Math.max(0, 1 - want.far / Math.max(home.far, home.whole.far)) * 0.75;
        want.x = clamp(want.x, middle.x - reach, middle.x + reach);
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
            const far = clamp(want.far / n, home.far * 0.32, farthest());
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
    // the straight ends of the outline are long: points along them too, for where the house goes on beyond the picture
    const line = points.flatMap((a, n) => {
        const b = points[(n + 1) % points.length];
        const parts = Math.max(1, Math.round(Math.hypot(b.x - a.x, b.z - a.z)));
        return Array.from({ length: parts }, (_, i) => ({ x: a.x + ((b.x - a.x) * i) / parts, z: a.z + ((b.z - a.z) * i) / parts }));
    });
    // looked for at the ground floor and kept for all, so that the plates stand one over the other
    const aside = (p) => inPicture({ x: p.x, y: 1.25, z: p.z }, pose, aspect).x * side;
    const held = line.filter((p) => aside(p) <= PLATE);
    const { x, z } = (held.length ? held : line).reduce((a, b) => (aside(b) > aside(a) ? b : a));
    const y = k * STOREY + 1.25;
    return { at: inPicture({ x, y, z }, pose, aspect), x, y, z };
}
