/**
 * Invented offices, for whoever works on the engine and for its tests. No company, employee or figure in them is real,
 * and no page of the product shows one: there the server says who is where.
 */
import { readPlan } from './plan.js';
import cast from '../../office/cast.json' with { type: 'json' };

const LANE = 2.4; // the corridor between the two rows of rooms

/** A department: desks in pairs that face each other across a low divider, seen from the side. */
function department(id, label, desks, tint) {
    const columns = Math.max(1, Math.ceil(desks / 4));
    const w = Math.max(5.2, columns * 4.6 + 0.8);
    const pieces = [];
    for (let n = 0; n < desks; n++) {
        const column = Math.floor(n / 4);
        const left = n % 2 === 0;
        pieces.push({ id: `${id}.d${n + 1}`, kind: 'desk', x: 0.4 + column * 4.6 + (left ? 1.85 : 2.75), z: 1.75 + Math.floor((n % 4) / 2) * 2.1, turn: left ? 90 : 270 });
    }
    pieces.push({ id: `${id}.p1`, kind: 'plant_tall', x: w - 0.5, z: 0.5 }, { id: `${id}.k1`, kind: 'cabinet', x: w - 1.6, z: 5.7, turn: 180 });
    return { id, label, kind: 'open', w, pieces, finish: 'oak', tint };
}

function executive(id, label) {
    return {
        id, label, kind: 'executive', w: 4.8, finish: 'walnut', tint: 'navy',
        pieces: [{ id: `${id}.d1`, kind: 'executive_desk', x: 2.4, z: 2.1 }, { id: `${id}.b1`, kind: 'bookshelf', x: 1.4, z: 0.3 }, { id: `${id}.p1`, kind: 'plant_tall', x: 4.3, z: 0.6 }, { id: `${id}.g1`, kind: 'rug', x: 2.4, z: 3.1, tint: 'sand' }, { id: `${id}.l1`, kind: 'floor_lamp', x: 0.4, z: 0.5 }],
    };
}

/** The review wall stands across from the door: `back` where the door is on the far side. */
function meeting(id, label, big, back = false) {
    const w = big ? 8.4 : 6;
    return {
        id, label, kind: big ? 'board' : 'meeting', w, finish: 'carpet_navy', tint: 'teal',
        pieces: [{ id: `${id}.t1`, kind: big ? 'table_12' : 'table_8', x: w / 2, z: back ? 2.9 : 3.1 }, back ? { id: `${id}.r1`, kind: 'review_wall', x: w / 2, z: 5.8, turn: 180 } : { id: `${id}.r1`, kind: 'review_wall', x: w / 2, z: 0.2 }],
    };
}

function reception(id, label) {
    return {
        id, label, kind: 'reception', w: 7, finish: 'stone', tint: 'sand',
        pieces: [
            { id: `${id}.d1`, kind: 'reception_desk', x: 3.5, z: 1.7 }, { id: `${id}.s1`, kind: 'sofa', x: 0.7, z: 3.6, turn: 90 },
            { id: `${id}.c1`, kind: 'coffee_table', x: 2.1, z: 3.6, turn: 90 }, { id: `${id}.a1`, kind: 'armchair', x: 3.5, z: 3.6, turn: 270 }, { id: `${id}.p1`, kind: 'plant_tall', x: 6.4, z: 0.6 },
            { id: `${id}.g1`, kind: 'rug', x: 2.1, z: 3.6, tint: 'navy' }, { id: `${id}.l1`, kind: 'floor_lamp', x: 0.45, z: 5.2 },
        ],
    };
}

function lounge(id, label) {
    return {
        id, label, kind: 'lounge', w: 6, finish: 'oak', tint: 'green',
        pieces: [
            { id: `${id}.c1`, kind: 'coffee_bar', x: 1.6, z: 0.4 }, { id: `${id}.s1`, kind: 'sofa', x: 3.2, z: 4.9, turn: 180 }, { id: `${id}.t1`, kind: 'coffee_table', x: 3.2, z: 3.4 },
            { id: `${id}.a1`, kind: 'armchair', x: 0.8, z: 3.4, turn: 90 }, { id: `${id}.p1`, kind: 'plant_tall', x: 5.5, z: 0.5 },
            { id: `${id}.g1`, kind: 'rug', x: 2.8, z: 3.7, tint: 'green' }, { id: `${id}.l1`, kind: 'floor_lamp', x: 5.4, z: 5.4 }, { id: `${id}.p2`, kind: 'planter', x: 5.75, z: 2.4, turn: 270 },
        ],
    };
}

/** Two rows of rooms on both sides of a corridor, the lift at its far end. */
function storey(id, label, far, near, ground) {
    const depth = 6;
    const lay = (rooms, z, side) => {
        let x = 0;
        return rooms.map((r) => {
            const room = { ...r, x, z, d: depth, doors: r.kind === 'reception' || r.kind === 'lounge' ? [] : [{ side, at: r.w / 2, width: 1 }], walls: r.kind === 'reception' || r.kind === 'lounge' ? { [side]: 'open' } : { [side]: 'glass' } };
            room.pieces = r.pieces.map((p) => ({ ...p, x: p.x + x, z: p.z + z }));
            x += r.w;
            return room;
        });
    };
    const rooms = [...lay(far, 0, 's'), ...lay(near, depth + LANE, 'n')];
    const width = Math.max(...rooms.map((r) => r.x + r.w)) + 2.4;
    const pieces = [{ id: `${id}.lift`, kind: 'lift', x: width - 1.1, z: depth + LANE / 2, turn: 270 }];
    if (ground) pieces.push({ id: `${id}.in`, kind: 'entrance', x: 0.2, z: depth + LANE / 2, turn: 90 });
    return { id, label, width, depth: 2 * depth + LANE, rooms, pieces };
}

export const LAYOUTS = {
    small: () => ({ id: 'small', version: 1, floors: [storey('f1', 'Ground floor', [department('r1', 'Finance', 3, 'navy'), executive('r2', 'Chief of Staff'), meeting('r3', 'Meeting room')], [reception('r4', 'Reception'), department('r5', 'Commerce', 4, 'teal'), lounge('r6', 'Lounge')], true)] }),
    company: () => ({
        id: 'company', version: 1,
        floors: [storey('f1', 'Ground floor', [department('r1', 'Finance', 6, 'navy'), executive('r2', 'Finance director'), department('r3', 'Law', 4, 'walnut'), meeting('r4', 'Board room', true), department('r5', 'Audit', 2, 'stone')],
            [reception('r6', 'Reception'), department('r7', 'Commerce', 5, 'teal'), department('r8', 'Operations', 4, 'sand'), meeting('r9', 'Meeting room', false, true), lounge('r10', 'Lounge')], true)],
    }),
    group: () => ({
        id: 'group', version: 1,
        floors: [
            storey('f1', 'Ground floor', [department('r1', 'Commerce', 8, 'teal'), department('r2', 'Marketing', 6, 'sand'), meeting('r3', 'Meeting room 1')], [reception('r4', 'Reception'), department('r5', 'Operations', 8, 'stone'), lounge('r6', 'Lounge')], true),
            storey('f2', 'First floor', [department('r7', 'Finance', 8, 'navy'), department('r8', 'Law', 6, 'walnut'), meeting('r9', 'Meeting room 2')], [department('r10', 'Products', 6, 'green'), department('r11', 'Data', 6, 'teal'), department('r12', 'Audit', 3, 'stone')], false),
            storey('f3', 'Second floor', [executive('r13', 'Chief of Staff'), executive('r14', 'Finance'), executive('r15', 'Strategy'), executive('r16', 'Law')], [meeting('r17', 'Board room', true, true), department('r18', 'Shared specialists', 4, 'navy'), lounge('r19', 'Lounge')], false),
        ],
    }),
};

const EVERYBODY = Object.keys(cast.cast);

/** `count` people at the places of a layout: most at their desks, one table in a meeting, a few standing. The same every time. */
export function sampleFigures(layout, count) {
    const seats = [...readPlan(layout).seats.values()];
    const work = seats.filter((s) => s.kind === 'work' && s.room);
    const table = seats.filter((s) => s.kind === 'meet').slice(0, 5);
    const stand = seats.filter((s) => s.kind === 'stand').slice(0, 3);
    const doing = [['works_at_desk', 'busy'], ['works_at_desk', 'busy'], ['reads_at_desk', 'review'], ['waits_at_desk', 'waits'], ['sits_at_desk', 'none'], ['works_at_desk', 'busy'], ['sits_at_desk', 'stopped']];
    const inMeeting = count >= 8 ? table : [];
    const figures = [];
    const put = (seat, posture, mark) => {
        const n = figures.length;
        const being = n % 6 === 5 ? 'human' : 'ai';
        figures.push({ id: being === 'human' ? `u${n + 1}` : `d${n + 1}`, being, look: { cast: EVERYBODY[n % EVERYBODY.length], cloth: cast.cloths[(n * 3) % cast.cloths.length], accent: cast.accents[n % cast.accents.length] }, room: seat.room, seat: seat.id, posture, mark });
    };
    inMeeting.forEach((seat, n) => put(seat, n === 0 ? 'speaks_in_meeting' : 'sits_in_meeting', 'busy'));
    if (count >= 12) stand.slice(0, 2).forEach((seat) => put(seat, 'reviews_standing', 'review'));
    for (let n = 0; figures.length < count && n < work.length; n++) put(work[n], ...doing[n % doing.length]);
    const gatherings = inMeeting.length ? [{ id: 'g1', room: inMeeting[0].room, figures: figures.slice(0, inMeeting.length).map((f) => f.id), speaking: figures[0].id }] : [];
    return { figures, gatherings };
}
