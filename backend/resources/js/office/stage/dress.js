/** Which shape stands where: what a layout calls a desk becomes one of several desks with its things and its chair. The same tomorrow: all choice comes from the names of rooms and pieces. */
import { FURNITURE, turned } from '../plan.js';

export function seedOf(text) {
    let h = 2166136261;
    for (let i = 0; i < text.length; i++) h = Math.imul(h ^ text.charCodeAt(i), 16777619);
    h ^= h >>> 15; h = Math.imul(h, 2246822507); h ^= h >>> 13;
    return h >>> 0;
}

/** Cloth in the colour of a room. */
export const CLOTH = { navy: '#56657d', teal: '#6b8682', sand: '#cdbba2', stone: '#b3a899', walnut: '#a08468', green: '#838f73' };
const CREAM = '#dccbb3';
const SETS = ['set_one', 'set_two', 'set_three', 'set_four'];
const MANY = {
    desk: ['desk_walnut', 'desk_panel', 'desk_slim'], plant_tall: ['plant_tall', 'plant_tall_two', 'plant_tall', 'plant_tall_three'],
    picture: ['picture_one', 'picture_two', 'picture_three'],
};
const CHAIR = {
    desk: { work: 'chair_task' }, reception_desk: { work: 'chair_task' }, executive_desk: { work: 'chair_exec', visit: 'chair_guest' }, table_round_4: { meet: 'chair_guest' },
    table_8: { meet: 'chair_meet' }, table_12: { meet: 'chair_meet' }, table_round_6: { meet: 'chair_meet' }, table_oval_10: { meet: 'chair_meet' }, table_oval_14: { meet: 'chair_meet' },
};
export const BUILT = new Set(['lift', 'entrance']); // these belong to the walls
/** Where what waits is laid: folders in the tray of a desk, cards on a board; in the measure of the piece. */
const COUNTED = { desk: ['folders', -0.6, 0.752, 0.14], executive_desk: ['folders', 0.72, 0.772, 0.16], reception_desk: ['folders', 0.55, 0.752, -0.1], review_wall: ['cards', 0, 0, 0] };
export const FULL = 9; // more than nine are drawn as nine
/** What burns only while somebody works at its first place, or while a meeting is held in its room. */
const WORKS = new Set(['executive_desk']);
const MEETS = new Set(['wall_screen']);

/**
 * @param {Map<string, object[]>} windows for each floor the windows of `wallBoxes`: linen hangs beside those of the back wall
 * @returns {{is: string, piece?: string, shape: string, floor: string, x: number, z: number, y?: number, turn: number, dye: string, seat?: string, when?: string, key?: string, many?: string, of?: string, hangs?: {x: number, z: number}}[]}   `is`: a name that stays when the layout changes; `piece`: what it goes with when that is moved
 */
export function dressed(world, windows = new Map()) {
    const seats = new Map(world.floors.map((f) => [f.id, []]));
    for (const seat of world.seats.values()) seats.get(seat.floor).push(seat);
    return world.floors.flatMap((floor) => dressedFloor(world, floor, windows.get(floor.id) ?? [], seats.get(floor.id)));
}

/** The things of one floor. */
export function dressedFloor(world, floor, windows, seats) {
    const things = [];
    for (const p of floor.pieces) {
        if (BUILT.has(p.kind)) continue;
        const room = world.rooms.get(p.room);
        const dye = CLOTH[p.tint ?? room?.tint] ?? CLOTH.sand;
        const at = { floor: floor.id, x: p.x, z: p.z, turn: p.turn, piece: p.id };
        const seed = seedOf(p.id);
        const shape = MANY[p.kind] ? MANY[p.kind][(p.kind === 'desk' ? seedOf(p.room ?? floor.id) : seed) % MANY[p.kind].length] : p.kind;
        const thing = { is: p.id, ...at, shape, dye: !p.tint && (p.kind === 'sofa' || p.kind === 'armchair') ? CREAM : dye };
        if (WORKS.has(p.kind)) Object.assign(thing, { when: 'work', key: `${p.id}:1` });
        if (MEETS.has(p.kind) || (p.kind === 'wall_lamp' && room?.kind === 'meeting')) Object.assign(thing, { when: 'meeting', key: p.room });
        if (FURNITURE[p.kind].wall) thing.hangs = { x: Math.sin((p.turn * Math.PI) / 180), z: Math.cos((p.turn * Math.PI) / 180) };
        things.push(thing);
        if (p.kind === 'desk') things.push({ is: `${p.id}/set`, ...at, shape: SETS[seed % SETS.length], dye, when: 'work', key: `${p.id}:1` });
        if (p.kind === 'reception_desk') things.push({ is: `${p.id}/set`, ...at, shape: 'reception_set', dye, when: 'work', key: `${p.id}:1` });
        if (COUNTED[p.kind]) {
            const [many, x, y, z] = COUNTED[p.kind];
            const place = turned(x, z, p.turn);
            things.push({ is: `${p.id}/${many}`, ...at, x: p.x + place.x, y, z: p.z + place.z, shape: `${many}_1`, many, of: p.id, dye });
        }
    }
    for (const w of windows) {
        if (!w.framed || w.axis !== 'x' || w.at > 0.1) continue;
        const taken = (x) => floor.pieces.some((p) => p.z < 0.7 && Math.abs(p.x - x) < FURNITURE[p.kind].w / 2 + 0.2 && FURNITURE[p.kind].h > 1 && !FURNITURE[p.kind].crown);
        for (const x of [w.from - 0.14, w.to + 0.14]) if (!taken(x)) things.push({ is: `${floor.id}/linen${Math.round(x * 100)}`, shape: 'curtain', floor: floor.id, x, z: w.at + 0.17, turn: 0, dye: CREAM, hangs: { x: 0, z: 1 } });
    }
    for (const seat of seats) {
        const shape = CHAIR[world.pieces.get(seat.piece).kind]?.[seat.kind];
        if (shape) things.push({ is: seat.id, piece: seat.piece, shape, floor: seat.floor, x: seat.x, z: seat.z, turn: seat.turn, dye: CREAM, seat: seat.id });
    }
    return things;
}

export const KNOWN = Object.keys(FURNITURE);
