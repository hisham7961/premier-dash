/**
 * Invented offices, for whoever works on the engine and for its tests. No company, employee or figure in them is real,
 * and no page of the product shows one: there the server says who is where.
 */
import { FURNITURE, readPlan, tableOf } from './plan.js';
import cast from '../../office/cast.json' with { type: 'json' };
import roomsets from '../../office/roomsets.json' with { type: 'json' };

const { house, trades, sets } = roomsets;
const cm = (n) => Math.round(n * 100) / 100;
const set = (name) => (sets[name].like ? { ...sets[sets[name].like], ...sets[name] } : sets[name]);

/** One room by its set: `mirrored` where it stands on the right, so that its door is towards the middle; `at` as it lies on the floor. */
/** What hangs on the back wall takes the nearest free stretch of it: not behind a shelf, not over another thing. A lamp that finds none is left out. */
function hung(pieces, at, floor) {
    const taken = pieces.filter((p) => { const f = FURNITURE[p.kind]; return !f.wall && !f.crown && f.h > 1.2 && p.z - at.z - f.d / 2 < 0.35; }).map((p) => [p.x - FURNITURE[p.kind].w / 2, p.x + FURNITURE[p.kind].w / 2]);
    const cut = at.z < 0.1 ? floor.cut : 0;
    const from = Math.max(at.x + 0.12, cut + 0.1);
    const to = Math.min(at.x + at.w - 0.12, floor.width - cut - 0.1);
    const out = new Map();
    for (const p of pieces.filter((q) => FURNITURE[q.kind].wall).sort((a, b) => FURNITURE[b.kind].w - FURNITURE[a.kind].w)) {
        const half = FURNITURE[p.kind].w / 2;
        const free = (x) => x - half >= from && x + half <= to && taken.every(([a, b]) => x + half + 0.12 <= a || x - half - 0.12 >= b);
        if (p.kind === 'wall_lamp' && [...out.values()].some((o) => o.kind === 'wall_lamp') && at.w < 5) continue; // one is enough on a short wall
        const apart = (x) => [...out.values()].every((o) => o.kind !== 'wall_lamp' || p.kind !== 'wall_lamp' || Math.abs(o.x - x) > 1.6);
        const spots = Array.from({ length: 160 }, (_, n) => (n % 2 ? 1 : -1) * Math.ceil(n / 2) * 0.05).filter((n) => free(p.x + n) && apart(p.x + n));
        if (!spots.length) continue;
        // in the outer wall of the house a window wants the longest stretch: things hang close together there
        const left = (x) => { const all = [...taken, [x - half, x + half]].sort((a, b) => a[0] - b[0]); let [end, most] = [from, 0]; for (const [a, b] of [...all, [to, to]]) { most = Math.max(most, a - end); end = Math.max(end, b); } return Math.min(most, 2.9); };
        const step = at.z < 0.1 ? spots.reduce((a, b) => (left(p.x + b) - Math.abs(b) * 0.05 > left(p.x + a) - Math.abs(a) * 0.05 ? b : a)) : spots[0];
        const x = cm(p.x + step);
        taken.push([x - half, x + half]);
        out.set(p.id, { ...p, x });
    }
    return pieces.filter((p) => !FURNITURE[p.kind].wall || out.has(p.id)).map((p) => out.get(p.id) ?? p);
}

function roomOf({ id, label, set: name, trade }, at, { mirrored = false, door = null, floor }) {
    const own = set(name);
    const habits = trades[trade ?? 'direction'];
    const [west, east] = mirrored ? ['e', 'w'] : ['w', 'e'];
    const list = [...own.pieces, ...(own.kind === 'open' && at.d >= own.d + 0.9 ? house.deep : [])];
    const pieces = hung(list.map((p) => {
        const kind = p.kind.startsWith('@') ? habits[p.kind.slice(1)] : p.kind;
        const side = mirrored ? -1 : 1;
        const x = p.c !== undefined ? at.w / 2 + p.c * side : p[west] !== undefined ? p[west] : at.w - p[east];
        const turn = (((p.turn ?? 0) * side) % 360 + 360) % 360;
        const piece = { id: `${id}.${p.key}`, kind, x: at.x + x, z: at.z + (FURNITURE[kind].wall ? 0.06 + FURNITURE[kind].d / 2 : p.n ?? at.d - p.s) };
        // what hangs or stands at the back goes along the wall until it is clear of the cut corner of the house
        const { w, d } = FURNITURE[kind];
        const [half, deep] = turn % 180 === 90 ? [d / 2, w / 2] : [w / 2, d / 2];
        for (const end of [-1, 1]) for (const back of [-1, 1]) {
            const [ex, ez] = [end < 0 ? piece.x - half : floor.width - piece.x - half, back < 0 ? piece.z - deep : floor.depth - piece.z - deep];
            const over = floor.cut + 0.05 - ex - ez;
            if (over > 0) piece.x -= end * over;
        }
        return { ...piece, x: cm(piece.x), z: cm(piece.z), ...(turn ? { turn } : {}) };
    }), at, floor);
    return {
        id, label, kind: own.kind, ...at, ...(own.cut ? { cut: own.cut } : {}), ...(trade ? { trade } : {}), walls: mirrored ? { ...own.walls, w: own.walls.e, e: own.walls.w } : own.walls,
        doors: door ? [door] : [], pieces, finish: own.finish ?? 'oak', tint: own.tint ?? habits.tint,
    };
}

/**
 * A house by the rule of the readme. A floor: `{id, label, back: [rooms from the left], west, east, left, right}`, a room
 * `{id, label, set, trade}`; `left` and `right` stand in front. Every floor has the same outline and the same lantern.
 */
export function layHouse({ id, lantern, floors }) {
    const heart = set(lantern);
    const wide = (r) => set(r.set).w;
    const wing = Math.max(...floors.flatMap((f) => [f.west, f.east, f.left, f.right].filter(Boolean).map(wide)));
    // a room at a back corner reaches past the wing before it: there its door is
    const past = 1.3;
    const backs = (f, side) => f.back.map((r, n) => Math.max(wide(r), n === 0 || n === f.back.length - 1 ? side + past : 0));
    const long = (f, side) => backs(f, side).reduce((a, b) => a + b, house.bay);
    const width = cm(Math.max(heart.w + 2 * (house.way + wing), ...floors.map((f) => long(f, wing))));
    // what is left over makes the wings wider, as far as the back leaves room for it, and then the ways
    let side = (width - heart.w) / 2 - house.way;
    while (side > wing && floors.some((f) => long(f, side) > width + 0.001)) side = Math.max(wing, side - 0.05);
    side = cm(side);
    const depth = cm(Math.max(house.back + house.way + heart.d + house.front, house.back + house.wing + house.fore));
    const front = depth - house.back - house.wing;
    const outline = { width, depth, cut: house.cut };
    return {
        id, version: 1,
        floors: floors.map((f, level) => {
            const how = { floor: outline };
            const spare = (width - long(f, side)) / f.back.length;
            let x = 0;
            let bay = 0;
            const rooms = f.back.map((r, n) => {
                const w = cm(backs(f, side)[n] + spare);
                if (n === f.back.length - 1) { bay = x + house.bay / 2; x = cm(width - w); }
                const mirrored = x + w / 2 > width / 2;
                // the door where the way is, not where the wing touches
                const from = Math.max(x, side) - x;
                const to = Math.min(x + w, width - side) - x;
                const room = roomOf(r, { x, z: 0, w, d: house.back }, { ...how, mirrored, door: { side: 's', at: cm(mirrored && n ? from + 0.75 : to - 0.75), width: 1 } });
                x = cm(x + w);
                return room;
            });
            const wingRoom = (r, right, z, d) => r && rooms.push(roomOf(r, { x: right ? cm(width - side) : 0, z, w: cm(side), d: cm(d) }, { ...how, mirrored: right && set(r.set).walls.w !== 'open', door: set(r.set).door ? { side: right ? 'w' : 'e', at: cm(d - 0.85), width: 1 } : null }));
            wingRoom(f.west, false, house.back, house.wing);
            wingRoom(f.east, true, house.back, house.wing);
            wingRoom(f.left, false, house.back + house.wing, front);
            wingRoom(f.right, true, house.back + house.wing, front);
            const at = { x: cm((width - heart.w) / 2), z: cm(house.back + house.way), w: heart.w, d: heart.d };
            rooms.push(roomOf({ id: `${f.id}.m`, label: f.meeting ?? 'Meeting room', set: lantern }, at, { floor: outline, door: { side: 's', at: heart.w / 2, width: 1.2 } }));
            const nook = 0.42; // beside each cut corner of the lantern a plant
            const green = [-1, 1].flatMap((i) => [-1, 1].map((k) => ({ id: `${f.id}.g${i + 2}${k + 2}`, kind: 'plant_tall', x: cm(at.x + at.w / 2 + i * (at.w / 2 - nook)), z: cm(at.z + at.d / 2 + k * (at.d / 2 - nook)) })));
            const pieces = [...green, { id: `${f.id}.lift`, kind: 'lift', x: cm(bay), z: 0.95 }];
            const middle = cm(width / 2);
            if (level === 0) pieces.push({ id: `${f.id}.in`, kind: 'entrance', x: middle, z: cm(depth - 0.1), turn: 180 }, ...[-1, 1].map((k) => ({ id: `${f.id}.p${k + 2}`, kind: 'plant_tall', x: cm(middle + k * 2.55), z: cm(depth - 0.6) })), ...(middle - side < 5.5 ? [] : [-1, 1]).map((k) => ({ id: `${f.id}.a${k + 2}`, kind: 'armchair', x: cm(middle + k * 3.55), z: cm(depth - 0.75), turn: 180 })));
            else pieces.push({ id: `${f.id}.s1`, kind: 'sofa', x: middle, z: cm(depth - 0.65), turn: 180 }, ...[-1, 1].flatMap((k) => [{ id: `${f.id}.t${k + 2}`, kind: 'side_table', x: cm(middle + k * 1.35), z: cm(depth - 0.55) }, { id: `${f.id}.p${k + 2}`, kind: 'plant_tall', x: cm(middle + k * 2.6), z: cm(depth - 0.6) }]));
            return { id: f.id, label: f.label, ...outline, rooms, pieces };
        }),
    };
}

const r = (id, label, name, trade) => ({ id, label, set: name, ...(trade ? { trade } : {}) });
export const LAYOUTS = {
    small: () => layHouse({
        id: 'small', lantern: 'lantern_6',
        floors: [{ id: 'f1', label: 'Ground floor', back: [r('r1', 'Finance', 'dept_3', 'finance'), r('r2', 'Commerce', 'dept_3', 'commerce')], west: r('r3', 'Law', 'dept_2', 'law'), east: r('r4', 'Operations', 'dept_2', 'operations'), left: r('r5', 'Chief of Staff', 'executive', 'direction'), right: r('r6', 'Reception', 'reception') }],
    }),
    company: () => layHouse({
        id: 'company', lantern: 'lantern_10',
        floors: [
            { id: 'f1', label: 'Ground floor', back: [r('r1', 'Strategy', 'dept_3', 'strategy'), r('r2', 'Finance', 'dept_3', 'finance'), r('r3', 'Law', 'dept_4', 'law')], west: r('r4', 'Marketing', 'dept_4', 'marketing'), east: r('r5', 'Operations', 'dept_4', 'operations'), left: r('r6', 'Chief of Staff', 'executive', 'direction'), right: r('r7', 'Reception', 'reception') },
            { id: 'f2', label: 'First floor', back: [r('r8', 'Commerce', 'dept_6', 'commerce'), r('r9', 'Products', 'dept_2', 'products'), r('r13', 'Audit', 'audit_2', 'audit')], west: r('r11', 'People', 'dept_3', 'people'), east: r('r14', 'Head of Commerce', 'executive_small', 'direction'), left: r('r10', 'Data', 'dept_4', 'data'), right: r('r12', 'Specialists', 'shared_4', 'direction') },
        ],
    }),
    group: () => layHouse({
        id: 'group', lantern: 'lantern_14',
        floors: [
            { id: 'f1', label: 'Growth', back: [r('r1', 'Marketing', 'dept_6', 'marketing'), r('r2', 'People', 'dept_2', 'people'), r('r3', 'Commerce', 'dept_8', 'commerce')], west: r('r4', 'Partnerships', 'dept_3', 'commerce'), east: r('r5', 'Products', 'dept_4', 'products'), left: r('r6', 'Head of Growth', 'executive', 'direction'), right: r('r7', 'Reception', 'reception') },
            { id: 'f2', label: 'Operations', back: [r('r8', 'Operations', 'dept_8', 'operations'), r('r9', 'Service', 'dept_2', 'people'), r('r10', 'Purchasing', 'dept_6', 'products')], west: r('r14', 'Contracts', 'dept_2', 'law'), east: r('r13', 'Head of Operations', 'executive_small', 'direction'), left: r('r11', 'Logistics', 'dept_4', 'operations'), right: r('r12', 'Quality', 'dept_3', 'audit') },
            { id: 'f3', label: 'Finance and law', back: [r('r15', 'Finance', 'dept_6', 'finance'), r('r16', 'Treasury', 'dept_2', 'finance'), r('r17', 'Law', 'dept_6', 'law')], west: r('r20', 'Finance director', 'executive_small', 'finance'), east: r('r21', 'Archive', 'dept_2', 'audit'), left: r('r19', 'Research', 'dept_3', 'law'), right: r('r18', 'Accounts', 'dept_4', 'finance') },
            { id: 'f4', label: 'Technology', back: [r('r22', 'Data', 'dept_8', 'data'), r('r23', 'Studio', 'dept_2', 'products'), r('r24', 'Systems', 'dept_6', 'data')], west: r('r26', 'Audit', 'audit_2', 'audit'), east: r('r27', 'Head of Technology', 'executive_small', 'data'), left: r('r25', 'Specialists', 'shared_4', 'direction'), right: r('r28', 'Quality of data', 'dept_4', 'data') },
            { id: 'f5', label: 'Executive floor', back: [r('r29', 'Chief of Staff', 'executive_small', 'direction'), r('r30', 'Strategy', 'dept_3', 'strategy'), r('r31', 'Secretary of the board', 'executive_small', 'direction')], west: r('r35', 'Cabinet', 'dept_2', 'strategy'), east: r('r33', 'Finance partner', 'executive_small', 'finance'), left: r('r34', 'Board room', 'board'), right: r('r32', 'Planning', 'dept_4', 'strategy') },
        ],
    }),
};

const EVERYBODY = Object.keys(cast.cast);
/** What suits somebody best, and now and then another cloth, as in any office. */
function dress(who, n) {
    const [cloth, accent] = cast.cast[who].usual;
    return { cast: who, cloth: n % 5 === 3 && cast.cast[who].dress !== 'gulf' ? ['slate', 'sand', 'olive', 'burgundy'][(n >> 2) % 4] : cloth, accent: n % 3 === 1 ? cast.accents[n % cast.accents.length] : accent };
}

/** `count` people at the places of a layout: most at their desks, one table in a meeting, a few standing. The same every time. `spread`: on all floors, and a second meeting at the top. */
export function sampleFigures(layout, count, { spread = false } = {}) {
    const world = readPlan(layout);
    const seats = [...world.seats.values()];
    const work = seats.filter((s) => s.kind === 'work' && s.room);
    if (spread) { // the first place of every floor, then the second of each; the front rooms first, one beside the other
        const front = (s) => { const f = world.floors.find((o) => o.id === s.floor); const r = world.rooms.get(s.room); return r.z + r.d > f.depth - 0.1 ? 0 : r.z < 0.1 ? 2 : 1; };
        const inRoom = new Map();
        const place = new Map(work.map((s) => { const n = inRoom.get(s.room) ?? 0; inRoom.set(s.room, n + 1); return [s, n]; }));
        work.sort((a, b) => front(a) - front(b) || place.get(a) - place.get(b));
        const nth = new Map();
        const of = new Map(work.map((s) => { const n = nth.get(s.floor) ?? 0; nth.set(s.floor, n + 1); return [s, n]; }));
        work.sort((a, b) => of.get(a) - of.get(b));
    }
    const heart = layout.floors[0].rooms.find((r) => r.kind === 'meeting')?.id;
    const table = tableOf(world, heart).slice(0, 6);
    const stand = seats.filter((s) => s.kind === 'stand').slice(0, 3);
    const doing = [['works_at_desk', 'busy'], ['works_at_desk', 'busy'], ['reads_at_desk', 'review'], ['waits_at_desk', 'waits'], ['sits_at_desk', 'off'], ['works_at_desk', 'busy'], ['sits_at_desk', 'stopped']];
    const inMeeting = count >= 8 ? table : [];
    const figures = [];
    const put = (seat, posture, mark) => {
        const n = figures.length;
        const being = n % 6 === 5 ? 'human' : 'ai';
        figures.push({ id: being === 'human' ? `u${n + 1}` : `d${n + 1}`, being, look: dress(EVERYBODY[(n * 4) % EVERYBODY.length], n), room: seat.room, seat: seat.id, posture, mark });
    };
    inMeeting.forEach((seat, n) => put(seat, n === 0 ? 'speaks_in_meeting' : 'sits_in_meeting', 'busy'));
    const top = spread && layout.floors.length > 1 ? layout.floors.at(-1).rooms.find((r) => r.kind === 'meeting')?.id : null;
    const above = top && count >= 20 ? tableOf(world, top).slice(0, 4) : [];
    above.forEach((seat, n) => put(seat, n === 0 ? 'speaks_in_meeting' : 'sits_in_meeting', 'busy'));
    if (count >= 12) stand.slice(0, 2).forEach((seat) => put(seat, 'reviews_standing', 'review'));
    for (let n = 0; figures.length < count && n < work.length; n++) put(work[n], ...doing[n % doing.length]);
    const gatherings = inMeeting.length ? [{ id: 'g1', room: inMeeting[0].room, figures: figures.slice(0, inMeeting.length).map((f) => f.id), speaking: figures[0].id }] : [];
    if (above.length) { const own = figures.slice(inMeeting.length, inMeeting.length + above.length).map((f) => f.id); gatherings.push({ id: 'g2', room: top, figures: own, speaking: own[0] }); }
    return { figures, gatherings };
}
