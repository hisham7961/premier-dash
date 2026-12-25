/** Invented offices to try the building with, until those of `samples.js` have their glass room in the middle. Never part of the product. */
const THINGS = {
    open: (id, w, d) => {
        const pieces = [];
        const columns = Math.max(1, Math.floor((w - 1) / 3.2));
        for (let n = 0; n < columns; n++) pieces.push({ id: `${id}.d${n + 1}`, kind: 'desk', x: ((n + 0.5) * w) / columns, z: d - 2.1, turn: 0 });
        pieces.push({ id: `${id}.b1`, kind: 'bookshelf', x: 1.2, z: 0.3 }, { id: `${id}.p1`, kind: 'plant_tall', x: w - 0.6, z: 0.6 }, { id: `${id}.l1`, kind: 'floor_lamp', x: 2.5, z: 0.5 });
        return pieces;
    },
    executive: (id, w, d) => [{ id: `${id}.d1`, kind: 'executive_desk', x: w / 2, z: d / 2 - 0.3 }, { id: `${id}.b1`, kind: 'bookshelf', x: w / 2, z: 0.3 }, { id: `${id}.p1`, kind: 'plant_tall', x: w - 0.6, z: 0.6 }],
    meeting: (id, w, d) => [{ id: `${id}.t1`, kind: 'table_8', x: w / 2, z: d / 2 }],
    lounge: (id, w, d) => [{ id: `${id}.s1`, kind: 'sofa', x: w / 2, z: d - 2.6 }, { id: `${id}.c1`, kind: 'coffee_table', x: w / 2, z: d - 1.2 }, { id: `${id}.p1`, kind: 'plant_tall', x: 0.7, z: 0.7 }, { id: `${id}.k1`, kind: 'coffee_bar', x: w / 2, z: 0.5 }, { id: `${id}.l1`, kind: 'floor_lamp', x: w - 0.7, z: 0.8 }],
};
const TINTS = ['navy', 'sand', 'teal', 'walnut', 'green', 'stone'];

function storey(n) {
    const f = `f${n}`;
    const make = (key, kind, x, z, w, d, side, finish = 'oak') => {
        const id = `${f}.${key}`;
        return { id, label: id, kind, x, z, w, d, finish, tint: TINTS[(n * 2 + key.charCodeAt(0)) % TINTS.length], ...(kind === 'meeting' ? { cut: 1.7, walls: { n: 'glass', e: 'glass', s: 'glass', w: 'glass' } } : { walls: { [side]: 'glass' } }), doors: [{ side, at: side === 's' || side === 'n' ? w / 2 : d / 2, width: 1 }], pieces: THINGS[kind](id, w, d).map((p) => ({ ...p, x: p.x + x, z: p.z + z })) };
    };
    const rooms = [
        make('a', 'open', 0, 0, 9, 5.4, 's'), make('b', n % 2 ? 'executive' : 'open', 9, 0, 5.4, 5.4, 's', 'walnut'), make('c', 'open', 14.4, 0, 6.2, 5.4, 's'), make('d', n % 2 ? 'open' : 'executive', 20.6, 0, 7.4, 5.4, 's', 'walnut'),
        make('m', 'meeting', 10.6, 7, 6.8, 5.6, 's', 'carpet_navy'),
        make('e', 'open', 0, 12, 8.6, 6, 'n'), make('g', n % 3 ? 'open' : 'lounge', 19.4, 12, 8.6, 6, 'n', n % 2 ? 'walnut' : 'oak'),
    ];
    const pieces = [
        { id: `${f}.lift`, kind: 'lift', x: 1.1, z: 8.7, turn: 90 }, { id: `${f}.s1`, kind: 'sofa', x: 10.4, z: 15.4, turn: 90 }, { id: `${f}.s2`, kind: 'sofa', x: 17.6, z: 15.4, turn: 270 },
        { id: `${f}.q1`, kind: 'plant_tall', x: 9.4, z: 13 }, { id: `${f}.q2`, kind: 'plant_tall', x: 18.7, z: 13 }, { id: `${f}.q3`, kind: 'floor_lamp', x: 9.4, z: 17 },
    ];
    if (n === 1) pieces.push({ id: 'in', kind: 'entrance', x: 14, z: 17.85 });
    return { id: f, label: f, width: 28, depth: 18, cut: 0, rooms, pieces };
}

/** A house of so many floors. */
export const trialLayout = (floors, id = `trial${floors}`, character = undefined) => ({ id, version: 1, character, floors: Array.from({ length: floors }, (_, n) => storey(n + 1)) });

/** Offices for the table of the group. */
export const trialOffices = (count) => Array.from({ length: count }, (_, n) => {
    const floors = [5, 3, 1, 7, 2, 4, 12, 6, 1, 3, 9, 2][n % 12];
    return { id: `office${n + 1}`, floors, lit: Array.from({ length: floors }, (__, k) => [0.6, 0.25, 0, 1, 0.4, 0.1][(n * 2 + k) % 6]) };
});
