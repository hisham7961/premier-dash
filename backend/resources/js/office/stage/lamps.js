/**
 * The map of a floor, seen from above: red, the warm light of its lamps; green, how open it lies (less along the walls);
 * blue, the daylight below its windows. The light of a room ends at its walls. Drawn once for a floor, read by every
 * material of it.
 */
import { CanvasTexture, LinearFilter, NoColorSpace } from 'three';

const PIXELS = 22; // for a metre
const RIM = 1; // metres around the floor
/** Where a piece brings light with it: how strong, how far. The middle of the light is a little before the piece, where people are. */
const LAMPS = {
    desk: [0.5, 1.7, -0.5], executive_desk: [0.7, 2.4, 0], reception_desk: [0.75, 2.4, 0], table_round_4: [0.6, 2, 0], table_8: [0.7, 2.7, 0], table_12: [0.75, 3.4, 0],
    sofa: [0.4, 1.8, 0.4], floor_lamp: [0.8, 1.9, 0], coffee_bar: [0.65, 1.9, 0.4], review_wall: [0.6, 1.9, 0.5], bookshelf: [0.45, 1.5, 0.4], display: [0.3, 1.5, 0.5], lift: [0.5, 2, 1.3], entrance: [0.45, 2.2, 0.8],
};

export function planOf(floor) {
    return { x: -RIM, z: -RIM, w: floor.width + 2 * RIM, d: floor.depth + 2 * RIM };
}

export function drawMap(floor, windows) {
    const plan = planOf(floor);
    const scale = Math.min(PIXELS, 2048 / plan.w, 2048 / plan.d);
    const canvas = document.createElement('canvas');
    canvas.width = Math.ceil(plan.w * scale);
    canvas.height = Math.ceil(plan.d * scale);
    const c = canvas.getContext('2d');
    c.scale(scale, scale);
    c.translate(-plan.x, -plan.z);
    c.fillStyle = 'rgb(8,255,0)';
    c.fillRect(plan.x, plan.z, plan.w, plan.d);
    c.fillStyle = 'rgb(42,255,0)';
    c.fillRect(0, 0, floor.width, floor.depth);
    c.globalCompositeOperation = 'lighter';
    const pool = (x, z, strong, far) => {
        const g = c.createRadialGradient(x, z, 0, x, z, far);
        for (const [at, part] of [[0, 1], [0.25, 0.8], [0.5, 0.42], [0.75, 0.13], [1, 0]]) g.addColorStop(at, `rgba(255,0,0,${(part * strong).toFixed(3)})`);
        c.fillStyle = g;
        c.fillRect(x - far, z - far, 2 * far, 2 * far);
    };
    const lampsOf = (pieces) => {
        for (const p of pieces) {
            const lamp = LAMPS[p.kind];
            if (!lamp) continue;
            const turn = (p.turn * Math.PI) / 180;
            pool(p.x + Math.sin(turn) * lamp[2], p.z + Math.cos(turn) * lamp[2], lamp[0], lamp[1]);
        }
    };
    const inside = (x, z, w, d, draw) => { c.save(); c.beginPath(); c.rect(x, z, w, d); c.clip(); draw(); c.restore(); };
    for (const r of floor.rooms) {
        inside(r.x, r.z, r.w, r.d, () => {
            c.fillStyle = 'rgb(24,0,0)';
            c.fillRect(r.x, r.z, r.w, r.d);
            lampsOf(floor.pieces.filter((p) => p.room === r.id));
        });
    }
    // the open floor: spots in even steps along its longer side
    lampsOf(floor.pieces.filter((p) => !p.room));
    const rows = [...new Set(floor.rooms.map((r) => r.z + r.d))].sort((a, b) => a - b).filter((z) => floor.rooms.some((r) => r.z > z + 1 && r.z < z + 5));
    for (const z of rows) {
        const wide = Math.min(...floor.rooms.filter((r) => r.z > z + 1).map((r) => r.z)) - z;
        inside(0, z, floor.width, wide, () => { for (let x = 1.4; x < floor.width; x += 2.4) pool(x, z + wide / 2, 0.36, 1.8); });
    }
    // daylight through the windows, longer to the middle of the room
    for (const w of windows) {
        const deep = 2.6 * w.inward;
        const g = w.axis === 'x' ? c.createLinearGradient(0, w.at, 0, w.at + deep) : c.createLinearGradient(w.at, 0, w.at + deep, 0);
        g.addColorStop(0, 'rgba(0,0,255,0.75)'); g.addColorStop(0.35, 'rgba(0,0,255,0.45)'); g.addColorStop(1, 'rgba(0,0,255,0)');
        c.fillStyle = g;
        c.beginPath();
        const line = w.axis === 'x' ? [[w.from, w.at], [w.to, w.at], [w.to + 0.5, w.at + deep], [w.from - 0.5, w.at + deep]] : [[w.at, w.from], [w.at, w.to], [w.at + deep, w.to + 0.5], [w.at + deep, w.from - 0.5]];
        line.forEach(([x, z], n) => (n ? c.lineTo(x, z) : c.moveTo(x, z)));
        c.fill();
    }
    // the shade along what stands
    c.globalCompositeOperation = 'multiply';
    for (const w of floor.walls) {
        if (w.kind === 'glass') continue;
        const far = w.kind === 'half' ? 0.45 : 0.75;
        for (const sign of [-1, 1]) {
            const [x, z] = [w.axis === 'x' ? w.x1 : w.x1 + (sign * w.thick) / 2, w.axis === 'x' ? w.z1 + (sign * w.thick) / 2 : w.z1];
            const g = w.axis === 'x' ? c.createLinearGradient(0, z, 0, z + sign * far) : c.createLinearGradient(x, 0, x + sign * far, 0);
            g.addColorStop(0, 'rgb(255,150,255)'); g.addColorStop(0.3, 'rgb(255,205,255)'); g.addColorStop(1, 'rgb(255,255,255)');
            c.fillStyle = g;
            if (w.axis === 'x') c.fillRect(w.x1, Math.min(z, z + sign * far), w.x2 - w.x1, far); else c.fillRect(Math.min(x, x + sign * far), w.z1, far, w.z2 - w.z1);
        }
    }
    const texture = new CanvasTexture(canvas);
    texture.colorSpace = NoColorSpace;
    texture.flipY = false;
    texture.generateMipmaps = false;
    texture.minFilter = texture.magFilter = LinearFilter;
    return { texture, plan };
}
