/** Which shape stands where: what a layout calls a desk becomes one of several desks with its things and its chair. The same tomorrow: all choice comes from the names of rooms and pieces. */
import { FURNITURE } from '../plan.js';

export function seedOf(text) {
    let h = 2166136261;
    for (let i = 0; i < text.length; i++) h = Math.imul(h ^ text.charCodeAt(i), 16777619);
    h ^= h >>> 15; h = Math.imul(h, 2246822507); h ^= h >>> 13;
    return h >>> 0;
}

/** Cloth in the colour of a room. */
export const CLOTH = { navy: '#5a6a84', teal: '#648f8a', sand: '#cfbd9f', stone: '#aaa7a0', walnut: '#92745f', green: '#879a80' };
const CREAM = '#d9d0c0';
const DESKS = ['desk_oak', 'desk_white', 'desk_walnut'];
const SETS = ['set_one', 'set_two', 'set_three', 'set_four'];
const PLANTS = ['plant_tall', 'plant_tall_two', 'plant_tall_three'];
const MANY = { bookshelf: ['bookshelf', 'bookshelf_oak'], plant_tall: PLANTS };
const CHAIR = { desk: { work: 'chair_task' }, reception_desk: { work: 'chair_task' }, executive_desk: { work: 'chair_exec', visit: 'chair_guest' }, table_round_4: { meet: 'chair_shell' }, table_8: { meet: 'chair_meet' }, table_12: { meet: 'chair_meet' } };
export const BUILT = new Set(['lift', 'entrance']); // these belong to the walls

const dark = (finish) => ['carpet_navy', 'walnut'].includes(finish);

/** @returns {{shape: string, floor: string, x: number, z: number, turn: number, dye: string, seat?: string}[]} */
export function dressed(world) {
    const things = [];
    for (const floor of world.floors) {
        for (const p of floor.pieces) {
            if (BUILT.has(p.kind)) continue;
            const room = world.rooms.get(p.room);
            const tint = p.tint ?? room?.tint;
            const dye = CLOTH[tint] ?? CLOTH.stone;
            const at = { floor: floor.id, x: p.x, z: p.z, turn: p.turn };
            const seed = seedOf(p.id);
            if (p.kind === 'desk') {
                things.push({ ...at, shape: tint === 'walnut' ? 'desk_walnut' : DESKS[seedOf(p.room ?? floor.id) % DESKS.length], dye }, { ...at, shape: SETS[seed % SETS.length], dye });
            } else {
                const soft = p.kind === 'sofa' ? CREAM : dye; // a large sofa stays quiet, the chair beside it carries the colour
                things.push({ ...at, shape: MANY[p.kind] ? MANY[p.kind][seed % MANY[p.kind].length] : p.kind, dye: p.tint ? dye : soft });
            }
        }
    }
    for (const seat of world.seats.values()) {
        const piece = world.pieces.get(seat.piece);
        const shape = CHAIR[piece.kind]?.[seat.kind];
        if (!shape) continue;
        const room = world.rooms.get(seat.room);
        const dye = shape === 'chair_task' ? (CLOTH[room?.tint] ?? CLOTH.stone) : dark(room?.finish) ? CREAM : (CLOTH[room?.tint] ?? CREAM);
        things.push({ shape, floor: seat.floor, x: seat.x, z: seat.z, turn: seat.turn, dye, seat: seat.id });
    }
    return things;
}

export const KNOWN = Object.keys(FURNITURE);
