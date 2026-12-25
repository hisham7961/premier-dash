/**
 * Where one can walk on a floor: a fine grid made once from the reading of `plan.js`. Every cell knows how far the next
 * wall or piece of furniture is, so a way keeps off them and goes through the middle of a door. Chairs can be passed and
 * are avoided; whoever stands about is put on the grid while he stands there.
 */
import { BODY } from '../plan.js';

export const CELL = 0.15;
const REACH = 1; // further than this from a wall nothing changes any more
const CHAIR = 0.5;
const SMALL = 70; // cells, a metre and a half square
const CHAIRS = new Set(['work', 'meet', 'visit']);

export class Ground {
    constructor(floor, seats) {
        this.floor = floor;
        this.cols = Math.max(2, Math.ceil(floor.width / CELL) + 1);
        this.rows = Math.max(2, Math.ceil(floor.depth / CELL) + 1);
        this.cells = this.cols * this.rows;
        this.clear = new Float32Array(this.cells);
        this.chairs = new Float32Array(this.cells);
        this.crowd = new Uint8Array(this.cells);
        this.cost = new Float32Array(this.cells);
        for (let r = 0, n = 0; r < this.rows; r++) for (let c = 0; c < this.cols; c++, n++) {
            const [x, z] = [c * CELL, r * CELL];
            this.clear[n] = Math.min(REACH, x, z, floor.width - x, floor.depth - z);
        }
        for (const b of floor.blocks) this.#stampBox(b.x1, b.z1, b.x2, b.z2);
        for (const w of floor.walls) {
            const [a, b] = w.axis === 'x' ? [0, w.thick / 2] : [w.thick / 2, 0];
            this.#stampBox(Math.min(w.x1, w.x2) - a, Math.min(w.z1, w.z2) - b, Math.max(w.x1, w.x2) + a, Math.max(w.z1, w.z2) + b);
        }
        for (const s of seats) {
            if (s.floor !== floor.id || !CHAIRS.has(s.kind)) continue;
            this.#around(s.x, s.z, CHAIR, (n, far) => { this.chairs[n] = Math.max(this.chairs[n], 7 * (1 - far / (CHAIR + 0.1))); });
        }
        for (let n = 0; n < this.cells; n++) {
            const near = Math.max(0, 0.6 - this.clear[n]) / (0.6 - BODY);
            this.cost[n] = this.clear[n] < BODY ? Infinity : 1 + 2.2 * near * near + this.chairs[n];
        }
        this.#corners();
    }

    /** Corners one could stand in and not get out of, behind a chair or between a table and a wall, are no ground. */
    #corners() {
        const seen = new Uint8Array(this.cells);
        for (let n = 0; n < this.cells; n++) {
            if (seen[n] || this.cost[n] === Infinity) continue;
            const part = [n];
            seen[n] = 1;
            for (let i = 0; i < part.length; i++) for (const d of [1, -1, this.cols, -this.cols]) {
                const next = part[i] + d;
                if (!seen[next] && this.cost[next] < Infinity) { seen[next] = 1; part.push(next); }
            }
            if (part.length < SMALL) for (const cell of part) this.cost[cell] = Infinity;
        }
    }

    #stampBox(x1, z1, x2, z2) {
        const c2 = Math.min(this.cols - 1, Math.floor((x2 + REACH) / CELL));
        const r2 = Math.min(this.rows - 1, Math.floor((z2 + REACH) / CELL));
        for (let r = Math.max(0, Math.ceil((z1 - REACH) / CELL)); r <= r2; r++) {
            const dz = Math.max(z1 - r * CELL, r * CELL - z2);
            for (let c = Math.max(0, Math.ceil((x1 - REACH) / CELL)); c <= c2; c++) {
                const dx = Math.max(x1 - c * CELL, c * CELL - x2);
                const far = dx <= 0 && dz <= 0 ? Math.max(dx, dz) : Math.hypot(Math.max(dx, 0), Math.max(dz, 0));
                const n = r * this.cols + c;
                if (far < this.clear[n]) this.clear[n] = far;
            }
        }
    }

    #around(x, z, radius, fn) {
        const c2 = Math.min(this.cols - 1, Math.floor((x + radius) / CELL));
        const r2 = Math.min(this.rows - 1, Math.floor((z + radius) / CELL));
        for (let r = Math.max(0, Math.ceil((z - radius) / CELL)); r <= r2; r++) for (let c = Math.max(0, Math.ceil((x - radius) / CELL)); c <= c2; c++) {
            const far = Math.hypot(c * CELL - x, r * CELL - z);
            if (far <= radius) fn(r * this.cols + c, far);
        }
    }

    /** Somebody stands here now (`by` 1) or no longer (`by` -1). */
    stand(x, z, by, radius = 0.55) {
        this.#around(x, z, radius, (n) => { this.crowd[n] += by; });
    }

    /** What a step onto this cell costs; Infinity where nobody fits. */
    price(n) { return this.cost[n] + 9 * this.crowd[n]; }

    /** How far the next wall or piece of furniture is from this point; below zero inside one. */
    clearance(x, z) {
        const c = Math.min(this.cols - 1.001, Math.max(0, x / CELL));
        const r = Math.min(this.rows - 1.001, Math.max(0, z / CELL));
        const [c0, r0] = [Math.floor(c), Math.floor(r)];
        const [u, v, n] = [c - c0, r - r0, r0 * this.cols + c0];
        const k = this.clear;
        return (k[n] * (1 - u) + k[n + 1] * u) * (1 - v) + (k[n + this.cols] * (1 - u) + k[n + this.cols + 1] * u) * v;
    }

    /** The middle of a chair is near: 0 for free floor, up to 7. */
    chair(x, z) { return this.chairs[this.cell(x, z)]; }

    cell(x, z) {
        const c = Math.min(this.cols - 1, Math.max(0, Math.round(x / CELL)));
        const r = Math.min(this.rows - 1, Math.max(0, Math.round(z / CELL)));
        return r * this.cols + c;
    }

    x(n) { return (n % this.cols) * CELL; }

    z(n) { return Math.floor(n / this.cols) * CELL; }

    /** The nearest cell one can stand on, or -1. */
    nearest(x, z, within = 1.2) {
        const at = this.cell(x, z);
        if (this.cost[at] < Infinity) return at;
        let best = -1;
        let least = Infinity;
        this.#around(x, z, within, (n, far) => { if (this.cost[n] < Infinity && far < least) { least = far; best = n; } });
        return best;
    }

    /** Can one go straight from here to there? */
    straight(x1, z1, x2, z2, room = BODY - 0.02) {
        const steps = Math.ceil(Math.hypot(x2 - x1, z2 - z1) / (CELL * 0.7));
        for (let i = 1; i <= steps; i++) if (this.clearance(x1 + ((x2 - x1) * i) / steps, z1 + ((z2 - z1) * i) / steps) < room) return false;
        return true;
    }

    /** What the straight line costs, so that a shortcut is only taken where it is no worse. */
    lineCost(x1, z1, x2, z2) {
        const long = Math.hypot(x2 - x1, z2 - z1);
        const steps = Math.max(1, Math.ceil(long / (CELL * 0.7)));
        let sum = 0;
        for (let i = 1; i <= steps; i++) {
            const [x, z] = [x1 + ((x2 - x1) * i) / steps, z1 + ((z2 - z1) * i) / steps];
            if (this.clearance(x, z) < BODY - 0.015) return Infinity;
            const price = this.price(this.cell(x, z));
            sum += price < Infinity ? price : 4;
        }
        return (sum / steps) * long;
    }

    /**
     * Spots to wait at beside a line one walks along: near `front`, seen from it, off the line, apart from each other.
     * @returns {{x: number, z: number}[]} the nearest first
     */
    waits(front, dir, { from = 0.8, to = 2.8, aside = 0.8, behind = -0.35, avoid = [] } = {}) {
        const found = [];
        this.#around(front.x, front.z, to, (n, far) => {
            if (far < from || this.clear[n] < BODY + 0.04 || this.chairs[n] > 0) return;
            const [x, z] = [this.x(n), this.z(n)];
            const along = (x - front.x) * dir.x + (z - front.z) * dir.z;
            const off = Math.abs((x - front.x) * dir.z - (z - front.z) * dir.x);
            if (along < behind || off < aside) return;
            if (avoid.some((a) => Math.hypot(a.x - x, a.z - z) < (a.r ?? 0.8))) return;
            if (!this.straight(front.x, front.z, x, z, BODY + 0.04)) return;
            found.push({ x, z, far: far + Math.max(0, 0.45 - this.clear[n]) });
        });
        found.sort((a, b) => a.far - b.far || a.x - b.x || a.z - b.z);
        const kept = [];
        for (const f of found) if (kept.length < 14 && !kept.some((k) => Math.hypot(k.x - f.x, k.z - f.z) < 0.68)) kept.push({ x: f.x, z: f.z });
        return kept;
    }
}
