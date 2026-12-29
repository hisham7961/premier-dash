/*
 * Where the bodies of an orbit stand: each on the ring of its state and in the part of its question, and none on another. They give way
 * along their ring; where all of them have no room so, all become a little smaller together, so that their sizes still compare.
 */
const TURN = 2 * Math.PI;

/**
 * @param {Array<{far: number, turn: number, least: number, most: number, size: number}>} bodies `far` the radius, `turn` 0 to 1 round the
 *        middle, `least` and `most` the ends of its part, `size` across
 * @param {{free?: number, least?: number}} options `free` is kept between two of them
 * @returns {Array<{far: number, turn: number, size: number}>} in the same order
 */
export function settled(bodies, { free = 5, least = 14 } = {}) {
    let best = null;
    for (let scale = 1; scale >= 0.35; scale -= 0.07) {
        const all = bodies.map((one) => ({ ...one, size: Math.max(Math.min(least, one.size), one.size * scale) }));
        const keep = (one) => { const edge = Math.min((one.most - one.least) / 2, (one.size / 2 + free / 2) / (one.far * TURN)); one.turn = Math.min(one.most - edge, Math.max(one.least + edge, one.turn)); };
        all.forEach(keep);
        for (let round = 0; round < 160; round += 1) {
            let moved = false;
            for (let a = 0; a < all.length; a += 1) for (let b = a + 1; b < all.length; b += 1) {
                const lack = lacks(all[a], all[b], free);
                if (lack <= 0.2) continue;
                moved = true;
                const way = all[a].turn <= all[b].turn ? 1 : -1;
                all[a].turn -= (way * lack * 0.55) / (all[a].far * TURN);
                all[b].turn += (way * lack * 0.55) / (all[b].far * TURN);
                keep(all[a]); keep(all[b]);
            }
            if (!moved) return all;
        }
        best = all;
    }

    return best ?? [];
}

const spot = ({ far, turn }) => [far * Math.cos(turn * TURN), far * Math.sin(turn * TURN)];
/** By how much two of them stand too near. */
export const lacks = (a, b, free = 0) => { const [[ax, ay], [bx, by]] = [spot(a), spot(b)]; return (a.size + b.size) / 2 + free - Math.hypot(ax - bx, ay - by); };
