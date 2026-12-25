/** Looking for a free place for something that is added or copied without a word where. A guess only: each is shown to the law of plan.js (`right`), and the first that passes is taken. */
import { FURNITURE, footprint, turned } from '../plan.js';
import { cling, BACKED, INWARD, wallsFor } from './cling.js';
import { fits } from './change.js';

const TRIES = 48; // so many are shown to the law, a few milliseconds each
const meets = (a, b, by = 0) => Math.min(a.x2, b.x2) - Math.max(a.x1, b.x1) > by && Math.min(a.z2, b.z2) - Math.max(a.z1, b.z1) > by;

/**
 * @param {object} floor  of `readPlan`
 * @param {string} name  the kind
 * @param {{x: number, z: number}} at  as near as possible to this
 * @param {(piece: {kind: string, x: number, z: number, turn: number}) => boolean} right  the law
 * @param {{room?: object|null, turn?: number|null}} how  `room`: in this one if it has a place at all
 * @returns {{x: number, z: number, turn: number}|null}
 */
export function freePlace(floor, name, at, right, { room = null, turn = null } = {}) {
    const kind = FURNITURE[name];
    const boxes = floor.pieces.filter((p) => (kind.wall ? FURNITURE[p.kind].wall : FURNITURE[p.kind].solid && kind.solid)).map((p) => footprint(p, FURNITURE[p.kind]));
    const seats = floor.pieces.length ? [...floor.pieces.flatMap((p) => FURNITURE[p.kind].seats.map((s) => { const a = turned(s.x, s.z, p.turn); return { x1: p.x + a.x - 0.24, x2: p.x + a.x + 0.24, z1: p.z + a.z - 0.24, z2: p.z + a.z + 0.24 }; }))] : [];
    const doors = floor.doors.map((d) => ({ x1: d.x - 0.7, x2: d.x + 0.7, z1: d.z - 0.7, z2: d.z + 0.7 }));
    const rooms = room ? [room] : [...floor.rooms].sort((a, b) => Math.hypot(a.centre.x - at.x, a.centre.z - at.z) - Math.hypot(b.centre.x - at.x, b.centre.z - at.z));
    let left = TRIES;
    for (const r of rooms) {
        const found = [];
        const say = (x, z, t, extra = 0) => found.push({ x, z, turn: t, far: Math.hypot(x - at.x, z - at.z) + extra });
        const walls = wallsFor(r);
        for (const w of walls) if (kind.wall || BACKED.has(name)) for (let p = w.from + kind.w / 2 + 0.1; p < w.to - kind.w / 2; p += 0.2) { // along its walls
            const inward = w.side === 'n' || w.side === 'w' ? 1 : -1;
            const across = w.line + inward * (kind.d / 2 + 0.03);
            const spot = cling(floor, { id: null, kind: name, x: w.axis === 'x' ? p : across, z: w.axis === 'x' ? across : p, turn: INWARD[w.side] }, { mayTurn: false });
            if (spot.turn === INWARD[w.side]) say(spot.x, spot.z, spot.turn);
        }
        if (!kind.wall) for (let z = r.z + 0.3; z < r.z + r.d; z += 0.2) for (let x = r.x + 0.3; x < r.x + r.w; x += 0.2) for (const t of turn === null ? [0, 90, 180, 270] : [turn]) {
            say(Math.round(x * 10) / 10, Math.round(z * 10) / 10, t, (t ? 0.4 : 0) + (BACKED.has(name) ? 30 : 0));
        }
        found.sort((a, b) => a.far - b.far);
        let last = null;
        for (const p of found) {
            const own = footprint(p, kind);
            if (last && Math.hypot(p.x - last.x, p.z - last.z) < 0.25) continue; // beside one that was refused just now
            if (!fits(floor, r, own) || boxes.some((b) => meets(own, b))) continue;
            if (kind.solid && (seats.some((s) => meets(own, s)) || doors.some((d) => meets(own, d)))) continue;
            if (kind.seats.length && kind.seats.some((s) => { const a = turned(s.x, s.z, p.turn); const box = { x1: p.x + a.x - 0.3, x2: p.x + a.x + 0.3, z1: p.z + a.z - 0.3, z2: p.z + a.z + 0.3 }; return !fits(floor, r, box) || floor.blocks.some((b) => meets(box, b)); })) continue;
            if (right(p)) return { x: p.x, z: p.z, turn: p.turn };
            last = p;
            left -= 1;
            if (left <= 0) return null;
        }
    }
    return null;
}
