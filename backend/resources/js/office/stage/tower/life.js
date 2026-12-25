/**
 * How brightly each room is lit, out of what goes on in it and nothing else: full where somebody works or a meeting is
 * held, low where people only are, a night lamp where nobody is. And the maps of all floors on one sheet, for `stack.js`.
 */
import { CanvasTexture, DataTexture, LinearFilter, NoColorSpace } from 'three';

export const LEVEL = { empty: 0.24, there: 0.55, works: 1 };

/** @returns {{rooms: Map<string, number>, floors: Map<string, number>}} from 0 to 1; a floor: the light of what lies between its rooms */
export function levelsOf(world, { people = [], working = new Set(), meetings = new Set() }) {
    const rooms = new Map();
    const floors = new Map();
    const there = new Set(people.map((p) => p.room).filter(Boolean));
    const works = new Set([...working].map((id) => world.seats.get(id)?.room).filter(Boolean));
    for (const f of world.floors) {
        let most = LEVEL.empty;
        for (const r of f.rooms) {
            const level = works.has(r.id) || meetings.has(r.id) ? LEVEL.works : there.has(r.id) ? LEVEL.there : LEVEL.empty;
            rooms.set(r.id, level);
            most = Math.max(most, level);
        }
        const open = people.some((p) => p.floor === f.id && !p.room);
        // whoever works on a floor finds the way there lit as well, a little lower
        floors.set(f.id, Math.max(open ? LEVEL.there : LEVEL.empty, most * 0.82));
    }
    return { rooms, floors };
}

const sheetOf = () => {
    const canvas = document.createElement('canvas');
    const texture = new CanvasTexture(canvas);
    Object.assign(texture, { colorSpace: NoColorSpace, flipY: false, generateMipmaps: false, minFilter: LinearFilter, magFilter: LinearFilter });
    return { canvas, texture };
};

/** Every floor has a strip of one sheet; `plans[k]` finds it: (point - xy) · zw. */
export function stripsOf(plans) {
    const n = plans.length;
    return plans.map((p, k) => [p.x, p.z - k * p.d, 1 / p.w, 1 / (p.d * n)]);
}

/** The numbers of a picture, whether it was drawn or reckoned. */
function numbersOf(image) {
    if (image.data) return image;
    return image.getContext('2d').getImageData(0, 0, image.width, image.height);
}

/** One picture brought to another size into its strip of a sheet: four numbers a point, between its neighbours. */
export function lay(sheet, wide, high, k, { data, width, height }) {
    for (let y = 0; y < high; y++) for (let x = 0; x < wide; x++) {
        const [u, v] = [Math.max(0, ((x + 0.5) * width) / wide - 0.5), Math.max(0, ((y + 0.5) * height) / high - 0.5)];
        const [x0, y0] = [Math.floor(u), Math.floor(v)];
        const [x1, y1] = [Math.min(width - 1, x0 + 1), Math.min(height - 1, y0 + 1)];
        const [s, t] = [u - x0, v - y0];
        for (let c = 0; c < 4; c++) {
            const at = (px, py) => data[(py * width + px) * 4 + c];
            sheet[((k * high + y) * wide + x) * 4 + c] = (at(x0, y0) * (1 - s) + at(x1, y0) * s) * (1 - t) + (at(x0, y1) * (1 - s) + at(x1, y1) * s) * t;
        }
    }
}

export function createLife() {
    let maps = null;
    const rooms = sheetOf();
    const [WIDE, HIGH] = [288, 192]; // of a floor on the sheet of maps
    return {
        maps: () => maps, rooms: rooms.texture,
        /** The pictures of the floors from the ground up, on one sheet; `null` for one that is as it was. */
        gather(pictures) {
            if (maps?.image.height !== HIGH * pictures.length) {
                maps?.dispose();
                maps = new DataTexture(new Uint8Array(WIDE * HIGH * pictures.length * 4), WIDE, HIGH * pictures.length);
                Object.assign(maps, { colorSpace: NoColorSpace, minFilter: LinearFilter, magFilter: LinearFilter });
            }
            pictures.forEach((picture, k) => { if (picture) lay(maps.image.data, WIDE, HIGH, k, numbersOf(picture)); });
            maps.needsUpdate = true;
            return maps;
        },
        light(world, plans, levels) {
            const [w, h] = [160, 104];
            if (rooms.canvas.width !== w || rooms.canvas.height !== h * plans.length) { rooms.texture.dispose(); rooms.canvas.width = w; rooms.canvas.height = h * plans.length; }
            const c = rooms.canvas.getContext('2d');
            const grey = (n) => { const v = Math.round(n * 255); return `rgb(${v},${v},${v})`; };
            world.floors.forEach((f, k) => {
                const p = plans[k];
                c.save();
                c.beginPath(); c.rect(0, k * h, w, h); c.clip();
                c.fillStyle = grey(levels.floors.get(f.id)); c.fillRect(0, k * h, w, h);
                c.setTransform(w / p.w, 0, 0, h / p.d, (-p.x * w) / p.w, k * h - (p.z * h) / p.d);
                for (const r of f.rooms) {
                    c.fillStyle = grey(levels.rooms.get(r.id));
                    // a room at the edge of the floor gives its light to the glass before it
                    const [x1, z1] = [r.x < 0.1 ? p.x : r.x, r.z < 0.1 ? p.z : r.z];
                    const [x2, z2] = [r.x + r.w > f.width - 0.1 ? p.x + p.w : r.x + r.w, r.z + r.d > f.depth - 0.1 ? p.z + p.d : r.z + r.d];
                    c.fillRect(x1, z1, x2 - x1, z2 - z1);
                }
                c.restore();
            });
            rooms.texture.needsUpdate = true;
        },
        close() { maps?.dispose(); rooms.texture.dispose(); },
    };
}
