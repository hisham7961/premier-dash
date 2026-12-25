/** For the tests of this folder: the real bodies and movements of the cast, from the disk and without graphics, and what their feet do. */
import { readFileSync } from 'node:fs';
import { castOf } from '../cast/cast.js';
import { createLibrary } from '../cast/library.js';
import { BONES } from '../cast/movements.js';

const office = new URL('../../../office/', import.meta.url);
const CAST = JSON.parse(readFileSync(new URL('cast.json', office), 'utf8')).cast;
globalThis.Image ??= class { async decode() {} }; // pictures are asked for and never read: there is nothing here to draw them

export const peopleOf = () => castOf(CAST, {
    quality: 'middle', invalidate() {},
    library: createLibrary({
        find: (name) => name,
        read: async (name) => { const b = readFileSync(new URL(name, office)); return b.buffer.slice(b.byteOffset, b.byteOffset + b.byteLength); },
    }),
});

const TOES = ['L_Toe0', 'R_Toe0'].map((b) => BONES.indexOf(b));
const FEET = ['L_Foot', 'R_Foot'].map((b) => BONES.indexOf(b));

/** Where a bone of somebody is on the floor, and how high. */
export function boneOf(person, bone) {
    const { puppet: { body, scale } } = person;
    const [x, y, z] = [0, 1, 2].map((k) => body.place[bone * 3 + k] * scale);
    const [s, c] = [Math.sin((person.turn * Math.PI) / 180), Math.cos((person.turn * Math.PI) / 180)];
    return { x: person.x + x * c + z * s, y, z: person.z + z * c - x * s };
}

/**
 * Watches the feet. Whoever walks, turns or sits down has one foot at every moment that rests on the floor and does not move:
 * how fast does the slower of the two go? 9 stands for nobody's foot being on the floor.
 * @returns {{each: () => void, by: Map<string, number[]>}} metres a second at each picture, by what somebody is doing
 */
export function feet(crowd, dt, says = (p) => p.phase) {
    const last = new Map();
    const by = new Map();
    return {
        by,
        each() {
            for (const p of crowd.people) {
                if (!p.puppet?.body || !p.shown) { last.delete(p.id); continue; }
                const now = TOES.map((t, side) => { const [toe, heel] = [boneOf(p, t), boneOf(p, FEET[side])]; return { toe, heel, low: Math.min(toe.y, heel.y - 0.075) }; });
                const was = last.get(p.id);
                last.set(p.id, now);
                if (!was) continue;
                // heel first, then the toes: the part of a foot that rests on the floor; one foot at least stands still
                const under = Math.min(...now.map((f, n) => {
                    const part = f.toe.y < f.heel.y - 0.075 + 0.012 ? 'toe' : 'heel';
                    return f.low > 0.03 ? Infinity : Math.hypot(f[part].x - was[n][part].x, f[part].z - was[n][part].z) / dt;
                }));
                const key = says(p);
                if (!by.has(key)) by.set(key, []);
                by.get(key).push(under === Infinity ? 9 : under);
            }
        },
    };
}
