/**
 * Where one looks from. A lens of thirty degrees, a little turned, as one bends over an architect's model on a table. Plain numbers, no graphics:
 * bounded so that nobody loses the building, eased so that every move can be followed by eye.
 */
export const LENS = 22; // degrees, upright
export const TILT = { least: 22, usual: 36, most: 74 };
export const TURN = -13; // the usual side: before the entrance, a little to its left
export const ROOM = 37; // so steep one looks into a single room
export const NEAREST = 4;
const rad = (d) => (d * Math.PI) / 180;
const clamp = (n, a, b) => Math.min(b, Math.max(a, n));

/** From the point looked at towards the camera. */
export function towards(turn, tilt) {
    const [t, u] = [rad(turn), rad(tilt)];
    return { x: Math.cos(u) * Math.sin(t), y: Math.sin(u), z: Math.cos(u) * Math.cos(t) };
}

/** Where a point falls in the picture, from -1 to 1 both ways, for a look at `at` from `far` away. */
export function onPicture(p, at, far, turn, tilt, aspect) {
    const back = towards(turn, tilt);
    const right = { x: Math.cos(rad(turn)), z: -Math.sin(rad(turn)) };
    const up = { x: -Math.sin(rad(tilt)) * Math.sin(rad(turn)), y: Math.cos(rad(tilt)), z: -Math.sin(rad(tilt)) * Math.cos(rad(turn)) };
    const d = { x: p.x - at.x, y: p.y - at.y, z: p.z - at.z };
    const deep = far - (d.x * back.x + d.y * back.y + d.z * back.z);
    const half = Math.tan(rad(LENS / 2)) * deep;
    return { x: (d.x * right.x + d.z * right.z) / (half * aspect), y: (d.x * up.x + d.y * up.y + d.z * up.z) / half, deep };
}

/** The nearest look at a box that shows all of it. `rim`: the part of the picture left free: {x, top, bottom}. */
export function frame(box, turn, tilt, aspect, rim = { x: 0.05, top: 0.06, bottom: 0.08 }) {
    const corners = [];
    const [mx, mz] = [(box.x1 + box.x2) / 2, (box.z1 + box.z2) / 2];
    const eye = towards(turn, 0);
    for (const x of [box.x1, box.x2]) for (const z of [box.z1, box.z2]) for (const [px, pz] of box.cut ? [[x + Math.sign(mx - x) * box.cut, z], [x, z + Math.sign(mz - z) * box.cut]] : [[x, z]]) {
        const top = box.back && (px - mx) * eye.x + (pz - mz) * eye.z < 0 ? box.back : box.y2; // away from the one who looks the walls stand
        for (const y of [box.y1, top]) corners.push({ x: px, y, z: pz });
    }
    const at = { x: (box.x1 + box.x2) / 2, y: box.y1, z: (box.z1 + box.z2) / 2 };
    const right = { x: Math.cos(rad(turn)), z: -Math.sin(rad(turn)) };
    const ahead = { x: -Math.sin(rad(turn)), z: -Math.cos(rad(turn)) };
    let far = 40;
    for (let round = 0; round < 24; round++) {
        const seen = corners.map((c) => onPicture(c, at, far, turn, tilt, aspect));
        const [x1, x2] = [Math.min(...seen.map((s) => s.x)), Math.max(...seen.map((s) => s.x))];
        const [y1, y2] = [Math.min(...seen.map((s) => s.y)), Math.max(...seen.map((s) => s.y))];
        const half = Math.tan(rad(LENS / 2)) * far;
        const aside = ((x1 + x2) / 2) * half * aspect;
        const on = ((y1 + y2) / 2 - (rim.bottom - rim.top)) * half / Math.sin(rad(tilt));
        at.x += right.x * aside + ahead.x * on;
        at.z += right.z * aside + ahead.z * on;
        far *= Math.max((x2 - x1) / 2 / (1 - rim.x), (y2 - y1) / 2 / (1 - rim.top - rim.bottom));
    }
    return { ...at, far };
}

/** The look of the whole: from the usual side, or along the building where the picture is narrow. */
export function whole(floor, aspect, turn = null, tilt = null) {
    const box = { x1: -0.3, z1: -0.3, x2: floor.width + 0.3, z2: floor.depth + 0.3, y1: -0.4, y2: 1.2, cut: floor.cut ?? 0, back: 2.7 };
    const narrow = aspect < 0.9;
    const turns = turn !== null ? [turn] : narrow ? [TURN, -48, -64, -76] : [TURN];
    const from = tilt ?? (narrow ? 48 : TILT.usual);
    const looks = turns.map((t) => ({ turn: t, tilt: from, ...frame(box, t, from, aspect, narrow ? { x: 0.03, top: 0.05, bottom: 0.05 } : { x: 0.012, top: 0.03, bottom: 0.03 }) }));
    const best = looks.reduce((a, b) => (b.far < a.far * (narrow ? 0.99 : 0.88) ? b : a));
    return { ...best, y: 0 };
}

export function createRig() {
    const want = { x: 0, y: 0, z: 0, far: 60, turn: TURN, tilt: TILT.usual };
    const now = { ...want };
    let floor = { width: 10, depth: 10 };
    let aspect = 1.6;
    let home = whole(floor, aspect);
    let atHome = true;
    let pace = 1;
    let lean = null; // the usual side and slope for as long as somebody arranges
    const usual = () => whole(floor, aspect, lean ? (aspect < 0.9 && floor.width > floor.depth * 1.1 ? lean.turn - 90 : lean.turn) : null, lean?.tilt ?? null); // on a phone a wide house lies along the picture

    const bound = () => {
        want.far = clamp(want.far, NEAREST, home.far * 1.25);
        want.tilt = clamp(want.tilt, TILT.least, TILT.most);
        // the nearer, the freer; far away the middle of the picture stays by the middle of the building
        const free = clamp(1.15 - want.far / home.far, 0.08, 1);
        const [mx, mz] = [floor.width / 2, floor.depth / 2];
        const reach = (n, middle, half, at) => { const room = Math.max(Math.abs(at - middle), half * free); return clamp(n, middle - room, middle + room); };
        want.x = reach(want.x, mx, mx, home.x);
        want.z = reach(want.z, mz, mz, home.z);
    };
    const move = (next, own = true) => { Object.assign(want, next); if (own) atHome = false; bound(); };

    return {
        now, want,
        whole: () => atHome, // tower: from the whole one goes out of the house
        /** Another floor or another picture: the whole stays the whole, a nearer look stays where it is. */
        over(next, nextAspect) {
            floor = next ?? floor;
            aspect = nextAspect ?? aspect;
            home = usual();
            if (atHome) Object.assign(want, home); else bound();
        },
        /** Another usual look: `{turn, tilt}`; null: as ever. Whoever looks at the whole goes on looking at it; from near only side and slope change. */
        lean(to) {
            lean = to;
            home = usual();
            const round = Math.round((want.turn - home.turn) / 360) * 360;
            if (atHome) Object.assign(want, home, { turn: home.turn + round }); else { Object.assign(want, { turn: home.turn + round, tilt: home.tilt }); bound(); }
        },
        home() { atHome = true; const round = Math.round((now.turn - home.turn) / 360) * 360; Object.assign(want, home, { turn: home.turn + round }); },
        fit() { atHome = false; Object.assign(want, whole(floor, aspect, want.turn), { tilt: want.tilt, turn: want.turn }); bound(); },
        zoomBy(n, point = null) {
            const before = want.far;
            move({ far: want.far / n });
            if (!point) return;
            const part = 1 - want.far / before; // what lies under the pointer stays there
            move({ x: want.x + (point.x - want.x) * part, z: want.z + (point.z - want.z) * part });
        },
        turnBy(turn, tilt = 0) { move({ turn: want.turn + turn, tilt: want.tilt + tilt }); },
        /** As it is seen: x to the right, z towards the one who looks, in metres. */
        moveBy(x, z) { const t = rad(want.turn); move({ x: want.x + x * Math.cos(t) + z * Math.sin(t), z: want.z - x * Math.sin(t) + z * Math.cos(t) }); },
        goTo(box, tilt = null) {
            const seen = frame(box, want.turn, tilt ?? want.tilt, aspect, { x: 0.03, top: 0.05, bottom: 0.05 });
            move({ x: seen.x, z: seen.z, far: seen.far, y: 0, tilt: tilt ?? want.tilt });
        },
        near(point, far) { move({ x: point.x, y: 0.7, z: point.z, ...(far ? { far } : {}) }); },
        jump() { Object.assign(now, want); },
        pace(n) { pace = n; },
        /** One step of time nearer to what is wanted. Gives back whether anything still moves. */
        step(dt) {
            let still = true;
            const part = pace === 0 ? 1 : 1 - Math.exp(-dt * 7.5 * pace);
            for (const key of ['x', 'y', 'z', 'far', 'turn', 'tilt']) {
                const left = want[key] - now[key];
                const least = key === 'turn' || key === 'tilt' ? 0.02 : 0.002;
                if (Math.abs(left) < least) now[key] = want[key]; else { now[key] += left * part; still = false; }
            }
            return !still;
        },
        /** Pixels a metre has at the middle of a picture so high. */
        measure: (high, far = now.far) => high / (2 * far * Math.tan(rad(LENS / 2))),
    };
}
