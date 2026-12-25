/**
 * Shortest ways over a floor, worked out a little at each picture. A search that is not finished goes on at the next one,
 * so that many who get up at once cost time and not a stutter. A found way is pulled straight where nothing is in between,
 * rounded at its corners, and kept in numbers that are used again.
 */
import { BODY } from '../plan.js';
import { CELL } from './ground.js';

const MOST = 640; // points of one way
const LEAN = 1.5; // how much the search trusts the straight line: a little off the shortest, a third of the work
const DC = [1, -1, 0, 0, 1, 1, -1, -1];
const DR = [0, 0, 1, -1, 1, -1, 1, -1];

/** A way: points about a hand apart, `s` metres from its beginning, and the narrow doors it goes through. */
export class Way {
    constructor() {
        this.x = new Float32Array(MOST);
        this.z = new Float32Array(MOST);
        this.s = new Float32Array(MOST);
        this.gates = [];
        this.n = 0;
    }

    get length() { return this.n ? this.s[this.n - 1] : 0; }

    empty() { this.n = 0; this.gates.length = 0; return this; }

    /** Straight on to this point, in steps of a hand. */
    to(x, z, step = CELL) {
        if (!this.n) { this.x[0] = x; this.z[0] = z; this.s[0] = 0; this.n = 1; return this; }
        const [x0, z0, s0] = [this.x[this.n - 1], this.z[this.n - 1], this.s[this.n - 1]];
        const long = Math.hypot(x - x0, z - z0);
        if (long < 1e-4) return this;
        const parts = Math.max(1, Math.min(MOST - this.n, Math.round(long / step)));
        for (let i = 1; i <= parts && this.n < MOST; i++) {
            this.x[this.n] = x0 + ((x - x0) * i) / parts;
            this.z[this.n] = z0 + ((z - z0) * i) / parts;
            this.s[this.n] = s0 + (long * i) / parts;
            this.n += 1;
        }
        return this;
    }

    measure() {
        this.s[0] = 0;
        for (let i = 1; i < this.n; i++) this.s[i] = this.s[i - 1] + Math.hypot(this.x[i] - this.x[i - 1], this.z[i] - this.z[i - 1]);
    }

    /** The point `s` metres along, into `out`; `from` is an index not behind it. */
    at(s, out, from = 0) {
        let i = from;
        while (i < this.n - 2 && this.s[i + 1] < s) i++;
        const long = this.s[i + 1] - this.s[i];
        const u = this.n < 2 || !(long > 0) ? 0 : Math.min(1, Math.max(0, (s - this.s[i]) / long));
        const j = Math.min(i + 1, this.n - 1);
        out.x = this.x[i] + (this.x[j] - this.x[i]) * u;
        out.z = this.z[i] + (this.z[j] - this.z[i]) * u;
        return out;
    }
}

/** Off the corners: every inner point goes towards the middle of its neighbours as long as it keeps its distance from the walls. */
function round(way, ground, from, to) {
    for (let turn = 0; turn < 5; turn++) for (let i = from + 1; i < to; i++) {
        const x = way.x[i] * 0.4 + (way.x[i - 1] + way.x[i + 1]) * 0.3;
        const z = way.z[i] * 0.4 + (way.z[i - 1] + way.z[i + 1]) * 0.3;
        if (ground.clearance(x, z) >= Math.min(BODY + 0.08, ground.clearance(way.x[i], way.z[i]) - 0.001)) { way.x[i] = x; way.z[i] = z; }
    }
}

export class Ways {
    #open; #key; #g; #from; #seen; #done; #mark = 0; #size = 0; #cells = null; #now = null; #waiting = []; #kept = [];

    constructor() { this.worked = 0; this.searched = 0; }

    /** Room for the largest floor there is. */
    prepare(grounds) {
        const cells = Math.max(...grounds.map((g) => g.cells), 1);
        this.#open = new Int32Array(cells * 5);
        this.#key = new Float32Array(cells * 5);
        this.#g = new Float32Array(cells);
        this.#from = new Int32Array(cells);
        this.#seen = new Uint32Array(cells);
        this.#done = new Uint32Array(cells);
        this.#cells = new Int32Array(cells);
        this.#mark = 0;
        this.#now = null;
        this.#waiting.length = 0;
    }

    /** Another floor may be larger: is there more room now? What was asked for is forgotten then. */
    grow(grounds) {
        if (Math.max(...grounds.map((g) => g.cells)) <= this.#g.length) return false;
        this.prepare(grounds);
        return true;
    }

    way() { return this.#kept.pop() ?? new Way(); }

    giveBack(way) { if (way) this.#kept.push(way.empty()); }

    /**
     * @param {{ground: import('./ground.js').Ground, x: number, z: number, goals: {x: number, z: number, extra?: number, then?: {x: number, z: number}[]}[], doors: object[], undo?: () => void, done: (way: Way|null, goal: number) => void}} ask
     */
    ask(ask) { this.#waiting.push(ask); return ask; }

    forget(ask) {
        const n = this.#waiting.indexOf(ask);
        if (n >= 0) this.#waiting.splice(n, 1);
        if (this.#now?.ask === ask) this.#now = null;
        ask.undo?.();
    }

    get left() { return this.#waiting.length + (this.#now ? 1 : 0); }

    /** Goes on with the searches for at most `budget` cells. */
    work(budget) {
        while (budget > 0) {
            if (!this.#now) {
                const ask = this.#waiting.shift();
                if (!ask) return;
                if (!this.#begin(ask)) { this.#now = null; ask.undo?.(); ask.done(null, -1); budget -= 50; continue; }
            }
            budget = this.#search(budget);
        }
    }

    #begin(ask) {
        const { ground } = ask;
        const start = ground.nearest(ask.x, ask.z);
        const goals = ask.goals.map((g, i) => ({ cell: ground.nearest(g.x, g.z, 0.3), extra: g.extra ?? 0, i })).filter((g) => g.cell >= 0);
        if (start < 0 || !goals.length) return false;
        const middle = { x: 0, z: 0 };
        for (const g of goals) { middle.x += ground.x(g.cell) / goals.length; middle.z += ground.z(g.cell) / goals.length; }
        const wide = Math.max(...goals.map((g) => Math.hypot(ground.x(g.cell) - middle.x, ground.z(g.cell) - middle.z)));
        this.#now = { ask, goals, middle, wide, best: Infinity, end: -1, goal: -1 };
        this.#mark += 1;
        this.searched += 1;
        this.#size = 0;
        this.#g[start] = 0;
        this.#from[start] = -1;
        this.#seen[start] = this.#mark;
        this.#push(start, 0);
        return true;
    }

    #push(cell, key) {
        const open = this.#open;
        const keys = this.#key;
        let i = this.#size++;
        while (i > 0) {
            const up = (i - 1) >> 1;
            if (keys[up] <= key) break;
            keys[i] = keys[up]; open[i] = open[up]; i = up;
        }
        keys[i] = key; open[i] = cell;
    }

    #pop() {
        const open = this.#open;
        const keys = this.#key;
        const top = open[0];
        const size = --this.#size;
        const key = keys[size];
        const cell = open[size];
        let i = 0;
        for (let down = 1; down < size; down = 2 * i + 1) {
            if (down + 1 < size && keys[down + 1] < keys[down]) down += 1;
            if (keys[down] >= key) break;
            keys[i] = keys[down]; open[i] = open[down]; i = down;
        }
        keys[i] = key; open[i] = cell;
        return top;
    }

    #search(budget) {
        const now = this.#now;
        const { ask: { ground }, goals, middle, wide } = now;
        const g = this.#g;
        const from = this.#from;
        const seen = this.#seen;
        const mark = this.#mark;
        const done = this.#done;
        const { cols, cost, crowd } = ground;
        const [goalX, goalZ] = [middle.x / CELL, middle.z / CELL];
        const most = this.#open.length - 8;
        while (this.#size && this.#size < most) {
            if (budget-- <= 0) return 0;
            if (this.#key[0] >= now.best) break;
            const cell = this.#pop();
            if (done[cell] === mark) continue; // came here already by a better way
            done[cell] = mark;
            this.worked += 1;
            const c = cell % cols;
            const r = (cell - c) / cols;
            const own = g[cell];
            for (let i = 0; i < goals.length; i++) if (goals[i].cell === cell && own + goals[i].extra / CELL < now.best) { now.best = own + goals[i].extra / CELL; now.end = cell; now.goal = goals[i].i; }
            // The edge of the floor is no ground, so a neighbour is always on the grid.
            for (let k = 0; k < 8; k++) {
                const dc = DC[k];
                const dr = DR[k];
                const next = cell + dc + dr * cols;
                const base = cost[next];
                if (base === Infinity || done[next] === mark || (dc !== 0 && dr !== 0 && (cost[cell + dc] === Infinity || cost[cell + dr * cols] === Infinity))) continue;
                const sum = own + (base + 9 * crowd[next]) * (k < 4 ? 1 : 1.4142);
                if (seen[next] === mark && g[next] <= sum) continue;
                seen[next] = mark; g[next] = sum; from[next] = cell;
                this.#push(next, sum + LEAN * Math.max(0, far(c + dc, r + dr, goalX, goalZ) - wide / CELL));
            }
        }
        this.#now = null;
        const way = now.end < 0 ? null : this.#build(now);
        now.ask.undo?.();
        now.ask.done(way, now.goal);
        return budget - 60;
    }

    #build({ ask, end, goal }) {
        const { ground, x, z } = ask;
        let n = 0;
        for (let cell = end; cell >= 0; cell = this.#from[cell]) this.#cells[n++] = cell;
        const cells = this.#cells;
        const way = this.way();
        way.to(x, z);
        const began = way.n - 1;
        // From where one is as far as the straight line is no worse than the way of the search; from there again.
        let i = n - 1;
        let [px, pz] = [x, z];
        while (i > 0) {
            let reach = i - 1;
            for (let step = 8; step >= 1; step >>= 1) {
                while (reach - step >= 0) {
                    const to = cells[reach - step];
                    if (ground.lineCost(px, pz, ground.x(to), ground.z(to)) > (this.#g[to] - this.#g[cells[i]]) * CELL * 1.03 + 0.12) break;
                    reach -= step;
                }
            }
            px = ground.x(cells[reach]); pz = ground.z(cells[reach]);
            if (reach > 0) way.to(px, pz);
            i = reach;
        }
        const g = ask.goals[goal];
        way.to(g.x, g.z);
        round(way, ground, began, way.n - 1);
        const free = way.n - 1;
        for (const p of g.then ?? []) way.to(p.x, p.z);
        if (g.then?.length) round(way, ground, Math.max(began, free - 3), way.n - 1);
        way.measure();
        gatesOf(way, ask.doors);
        return way;
    }
}

function far(c, r, x, z) {
    const dx = Math.abs(c - x);
    const dz = Math.abs(r - z);
    return dx > dz ? dx + 0.4142 * dz : dz + 0.4142 * dx;
}

/** Which narrow doors a way goes through, where on the way and in which direction. */
export function gatesOf(way, doors) {
    way.gates.length = 0;
    for (const door of doors) {
        const along = door.axis === 'x';
        for (let i = 1; i < way.n; i++) {
            const a = along ? way.z[i - 1] - door.z : way.x[i - 1] - door.x;
            const b = along ? way.z[i] - door.z : way.x[i] - door.x;
            if (a === b || (a < 0) === (b < 0)) continue;
            const at = along ? way.x[i] - door.x : way.z[i] - door.z;
            if (Math.abs(at) > door.width / 2) continue;
            way.gates.push({ door, s: way.s[i - 1] + (way.s[i] - way.s[i - 1]) * (Math.abs(a) / Math.abs(b - a)), dir: b > a ? 1 : -1 });
        }
    }
    way.gates.sort((p, q) => p.s - q.s);
}
