/**
 * The office arranged by hand, in the picture itself. The door of this part; see README.md of the office.
 *
 * A layout goes in, a layout comes out (`onChange`), and nothing is written anywhere. `change.js` says what can be done to a
 * layout, `cling.js` where a piece goes when a hand moves it, `plan.js` what may stand, `drawing.js` draws what lies on the floor
 * meanwhile. What is held is moved in the picture alone; only when it is let go is the floor it stands on read, drawn and
 * walked anew, and no other.
 */
import { FURNITURE, footprint, readPlan, turned } from '../plan.js';
import * as change from './change.js';
import { cling, clingLine } from './cling.js';
import { createDrawing } from './drawing.js';
import { freePlace } from './places.js';

const { STEP, find, quarter } = change;
const GLIDE = 20; // how fast a piece comes after the hand
const CLICK = { mouse: 4, touch: 9 }; // pixels a press may move and is still a press
const REACHED = { mouse: 15, touch: 26 }; // so near to a handle one means it
const PAUSE = 320; // milliseconds after the last key until a step is one
const ARROWS = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] };
const TURN_STEP = 15;
const cm = (n) => Math.round(n * 100) / 100;
const short = (a) => ((((a + 180) % 360) + 360) % 360) - 180;
const poseOf = (p) => ({ x: p.x, z: p.z, turn: p.turn ?? 0 });

/** How a pose at a piece is moved when the piece goes from `base` to `now`. */
const taken = (base, now) => (p) => {
    const by = now.turn - base.turn;
    const at = turned(p.x - base.x, p.z - base.z, by);
    return { x: now.x + at.x, z: now.z + at.z, turn: p.turn + by };
};

/**
 * @param {{stage: object, motion: object, canvas: HTMLCanvasElement, reader: object, light: string, still: () => boolean, settle: (world: object, layout: object) => void}} of   what the engine lends
 * @param {import('../contract.js').ArrangeOptions} options
 * @returns {import('../contract.js').Arranging & {close: () => void, frame: (dt: number) => void, spots: () => void, light: (name: string) => void}}
 */
export function createArranging({ stage, motion, canvas, reader, light, still, settle }, options) {
    let { layout } = options;
    let world = reader.read(layout);
    let problems = reader.problems(layout);
    let shownProblems = problems;
    const past = [];
    const future = [];
    let chosen = []; // ids: several pieces, or one room, door or floor
    let meant = null; // what the pointer is over
    let meantHandle = null;
    let held = null; // what is in the hand
    let snap = options.snap !== false;
    let looking = false; // only looking: no tools
    let closed = false;
    let floorId = null;
    let marksStale = true;
    let shown = 0; // how clear the grid is
    const drawn = new Map(); // piece → where it is drawn, as long as that is not where it stands
    const press = { down: null, others: 0 };
    let nudge = null;
    const drawing = createDrawing({ scene: stage.scene, invalidate: stage.invalidate });
    drawing.light(light);

    const floorNow = () => world.floors.find((f) => f.id === stage.view.floor()) ?? world.floors[0];
    const pieceNow = (id) => world.pieces.get(id);
    const isPiece = (id) => world.pieces.has(id);
    const steady = () => { floorId = null; marksStale = true; stage.invalidate(); };

    // ------------------------------------------------------------------------------------------------------ what holds

    const tell = (what) => options.onChange?.(layout, problems, { ...what, undo: past.length, redo: future.length });
    const tellProblems = (list) => {
        if (list === shownProblems || (list.length === shownProblems.length && list.every((p, n) => p.line === shownProblems[n].line))) { shownProblems = list; return; }
        shownProblems = list;
        options.onProblems?.(list);
    };
    /** Another layout holds: drawn, walked and judged where it is another. What was drawn elsewhere glides to its new place. */
    function hold(next, from = null) {
        const before = world;
        layout = next;
        world = reader.read(layout);
        problems = reader.problems(layout);
        const sameRooms = before.floors.every((f) => { const now = world.floors.find((o) => o.id === f.id); return !now || now === f || (now.level === f.level && f.rooms.every((r) => { const o = world.rooms.get(r.id); return o && o.x === r.x && o.z === r.z; })); });
        const goes = new Map(drawn);
        drawn.clear();
        stage.setWorld(world);
        settle(world, layout);
        const here = floorNow();
        if (!still()) for (const p of here.pieces) {
            const was = goes.get(p.id) ?? (sameRooms && !from ? before.pieces.get(p.id) : null);
            if (was && p.kind !== 'lift' && p.kind !== 'entrance' && (was.floor ?? here.id) === here.id && (Math.abs(was.x - p.x) + Math.abs(was.z - p.z) > 0.004 || short((was.turn ?? 0) - p.turn))) drawn.set(p.id, { x: was.x, z: was.z, turn: p.turn + short((was.turn ?? 0) - p.turn) });
        }
        if (drawn.size > 60) drawn.clear();
        carry();
        chosen = chosen.filter((id) => find(layout, id));
        tellProblems(problems);
        steady();
    }
    function commit(next, what) {
        if (next === layout) return false;
        past.push({ layout, chosen });
        future.length = 0;
        const picked = chosen;
        if (what.chosen) chosen = what.chosen;
        const { chosen: _, ...told } = what;
        hold(next);
        tell(told);
        if (picked.join() !== chosen.join()) tellPick();
        return true;
    }
    function back(from, to, what) {
        letGo(false);
        if (!from.length) return false;
        to.push({ layout, chosen });
        const { layout: next, chosen: were } = from.pop();
        chosen = were;
        hold(next);
        tell({ what });
        tellPick();
        return true;
    }

    /** What is drawn elsewhere than it stands, told to the furniture and to whoever sits at it. */
    function carry() {
        const where = new Map();
        for (const [id, now] of drawn) { const p = pieceNow(id); if (p) where.set(id, taken(poseOf(p), now)); }
        for (const id of carried) if (!where.has(id)) stage.carry(id, null);
        for (const [id, fn] of where) stage.carry(id, fn);
        carried = new Set(where.keys());
        motion.carry(where.size ? (id) => where.get(id) : null);
    }
    let carried = new Set();

    // ------------------------------------------------------------------------------------------------------ what is chosen

    const whoSits = (id) => (options.whoSits?.(id) ?? []);
    /** What an id is, as the page is told: with everything its panel needs. */
    function tellOf(id) {
        const at = id && find(layout, id);
        if (!at) return null;
        const own = { kind: at.on, id, floor: at.floor.id, room: at.room?.id ?? null };
        if (at.on === 'piece') return { ...own, piece: at.piece, figures: whoSits(id) };
        if (at.on === 'door') return { ...own, door: at.door };
        if (at.on === 'room') return { ...own, value: at.room };
        return { ...own, value: at.floor };
    }
    const tellPick = () => options.onPick?.(chosen.length ? { ...tellOf(chosen[0]), all: [...chosen] } : null);
    function choose(ids, { quiet = false } = {}) {
        const next = ids.filter((id) => find(layout, id));
        if (next.join() === chosen.join()) return;
        chosen = next;
        marksStale = true;
        stage.invalidate();
        if (!quiet) tellPick();
    }

    // ------------------------------------------------------------------------------------------------------ what lies under a pointer

    /** Where a straight look meets a box that stands turned on the floor: how far away, or null. */
    function meets(ray, { x, z, w, d, turn = 0, y1 = 0, y2 }) {
        const from = turned(ray.x - x, ray.z - z, -turn);
        const way = turned(ray.dx, ray.dz, -turn);
        let [near, far] = [0, Infinity];
        for (const [o, dir, lo, hi] of [[from.x, way.x, -w / 2, w / 2], [ray.y, ray.dy, y1, y2], [from.z, way.z, -d / 2, d / 2]]) {
            if (Math.abs(dir) < 1e-9) { if (o < lo || o > hi) return null; continue; }
            const [a, b] = [(lo - o) / dir, (hi - o) / dir];
            near = Math.max(near, Math.min(a, b)); far = Math.min(far, Math.max(a, b));
        }
        return near <= far ? near : null;
    }
    const onFloor = (ray, y = 0) => { const t = (y - ray.y) / ray.dy; return t > 0 ? { x: ray.x + ray.dx * t, z: ray.z + ray.dz * t } : null; };
    const tall = (p) => (FURNITURE[p.kind].wall ? Math.min(1.2, p.w > 0.5 ? 1.1 : 0.5) : Math.min(p.kind === 'lift' || p.kind === 'entrance' ? 0.6 : p.h, 1.9));

    function under(clientX, clientY, coarse = false) {
        const ray = stage.ray(clientX, clientY);
        const floor = floorNow();
        const spare = (coarse ? 14 : 4) / stage.measure(); // a finger means more than it covers
        let best = null;
        const say = (t, id) => { if (t !== null && (!best || t < best.t)) best = { t, id }; };
        for (const p of floor.pieces) {
            const at = drawn.get(p.id) ?? p;
            const flat = p.h < 0.05;
            say(meets(ray, { x: at.x, z: at.z, turn: at.turn, w: p.w + (flat ? 0 : spare), d: Math.max(p.d, 0.12) + (flat ? 0 : spare), y2: tall(p) }), p.id);
            for (const s of FURNITURE[p.kind].seats) if (!['stand', 'lift', 'entry'].includes(s.kind)) { const a = turned(s.x, s.z, at.turn); say(meets(ray, { x: at.x + a.x, z: at.z + a.z, turn: at.turn, w: 0.52, d: 0.52, y2: 1.15 }), p.id); }
        }
        for (const d of floor.doors) {
            const [w, deep] = d.axis === 'x' ? [d.width, 0.24 + spare] : [0.24 + spare, d.width];
            say(meets(ray, { x: d.x, z: d.z, w, d: deep, y2: 0.4 }), d.id);
        }
        if (best) return best.id;
        const at = onFloor(ray);
        const room = at && floor.rooms.find((r) => at.x >= r.x && at.x <= r.x + r.w && at.z >= r.z && at.z <= r.z + r.d);
        return room?.id ?? null;
    }

    /** The handles of what is chosen: `{kind: 'turn'|'edge'|'move', side?, x, z, w?, d?}` on the floor, as large as a finger needs. */
    function handles() {
        if (looking || !chosen.length || held?.what === 'pieces' || held?.what === 'door') return [];
        const px = 1 / stage.measure();
        const floor = floorNow();
        if (isPiece(chosen[0]) && chosen.length === 1) {
            const p = pieceNow(chosen[0]);
            const kind = FURNITURE[p.kind];
            if (p.floor !== floor.id || kind.wall || kind.way) return [];
            const at = drawn.get(p.id) ?? p;
            const out = held?.what === 'turn' ? { turn: held.at } : at;
            const far = Math.max(p.d / 2, ...kind.seats.filter((s) => s.z > 0).map((s) => s.z + 0.25)) + Math.max(0.24, 20 * px);
            const off = turned(0, far, out.turn);
            return [{ kind: 'turn', x: at.x + off.x, z: at.z + off.z, r: Math.max(0.13, 12 * px) }];
        }
        const r = held?.trial ? find(held.trial, chosen[0])?.room : world.rooms.get(chosen[0]);
        if (!r || (r.floor ?? floor.id) !== floor.id || find(layout, chosen[0])?.on !== 'room') return [];
        const [long, wide] = [Math.max(0.5, 42 * px), Math.max(0.14, 13 * px)];
        const bar = (side, x, z, across) => ({ kind: 'edge', side, x, z, w: across ? long : wide, d: across ? wide : long });
        return [
            bar('n', r.x + r.w / 2, r.z, true), bar('s', r.x + r.w / 2, r.z + r.d, true), bar('w', r.x, r.z + r.d / 2, false), bar('e', r.x + r.w, r.z + r.d / 2, false),
            { kind: 'move', x: r.x + Math.max(0.45, 26 * px), z: r.z + r.d - Math.max(0.45, 26 * px), r: Math.max(0.15, 14 * px) },
        ];
    }
    function handleUnder(clientX, clientY, coarse) {
        const box = canvas.getBoundingClientRect();
        const floor = floorNow();
        let best = null;
        for (const h of handles()) {
            const at = stage.project(floor.id, h.x, 0.04, h.z);
            const [dx, dy] = [Math.abs(clientX - box.left - at.x), Math.abs(clientY - box.top - at.y)];
            const [w, d] = h.kind === 'edge' ? [h.side === 'n' || h.side === 's' ? 21 : 7, h.side === 'n' || h.side === 's' ? 5 : 17] : [0, 0];
            const off = Math.hypot(Math.max(0, dx - w), Math.max(0, dy - d));
            if (off < REACHED[coarse ? 'touch' : 'mouse'] && (!best || off < best.off)) best = { ...h, off };
        }
        return best;
    }

    // ------------------------------------------------------------------------------------------------------ in the hand

    /** Takes pieces into the hand. `start`: the layout they come from when it is let go again without a place. */
    function take(ids, at, { how = 'pointer', added = null } = {}) {
        const pieces = ids.map(pieceNow).filter(Boolean);
        const main = pieces[0];
        if (!main) return;
        const bases = new Map(pieces.map((p) => [p.id, poseOf(p)]));
        held = { what: 'pieces', how, ids: pieces.map((p) => p.id), main: main.id, bases, grip: at ? { x: main.x - at.x, z: main.z - at.z } : { x: 0, z: 0 }, turn: 0, turnedByHand: false, now: new Map(bases), guides: [], trial: null, added, moved: Boolean(added), last: '' };
        stage.busy('arrange', true);
        marksStale = true;
    }
    /** The hand is here now, on the floor: where do the pieces go? */
    function reach(at, { loose = false } = {}) {
        const h = held;
        const main = pieceNow(h.main);
        const base = h.bases.get(h.main);
        const want = { id: main.id, kind: main.kind, x: at.x + h.grip.x, z: at.z + h.grip.z, turn: base.turn + h.turn };
        const spot = cling(floorNow(), want, { snap: snap && !loose, mayTurn: h.ids.length === 1 && !h.turnedByHand, except: new Set(h.ids) });
        const by = h.ids.length === 1 ? spot.turn - base.turn : h.turn;
        h.guides = spot.guides;
        const next = new Map();
        for (const [id, b] of h.bases) {
            const off = turned(b.x - base.x, b.z - base.z, by);
            next.set(id, id === h.main ? { x: spot.x, z: spot.z, turn: base.turn + by } : { x: cm(spot.x + off.x), z: cm(spot.z + off.z), turn: b.turn + by });
        }
        lay(next);
    }
    /** So they would stand: judged at once, drawn a moment later. */
    function lay(next) {
        const h = held;
        const key = [...next.values()].map((p) => [p.x, p.z, p.turn].join()).join(';');
        if (key === h.last) return;
        h.last = key;
        h.now = next;
        h.moved = true;
        h.trial = change.changePieces(layout_(h), floorNow().id, (p) => next.get(p.id) ?? null);
        tellProblems(reader.problems(h.trial));
        for (const [id, p] of next) if (!drawn.has(id)) drawn.set(id, { ...poseOf(pieceNow(id)) });
        marksStale = true;
        stage.invalidate();
    }
    const layout_ = (h) => h.added?.layout ?? layout;

    /** Lets go of what is held: where it is (`yes`), or as it was before. */
    function letGo(yes = true) {
        clearTimeout(nudge);
        nudge = null;
        const h = held;
        if (!h) return;
        held = null;
        stage.busy('arrange', false);
        canvas.style.cursor = '';
        marksStale = true;
        if (yes && h.moved && h.trial) {
            let next = h.trial;
            if (h.what === 'pieces') {
                const lift = h.ids.map(pieceNow).find((p) => p?.kind === 'lift');
                if (lift && !h.added) next = change.alongTheShaft(next, lift.floor, lift, h.now.get(lift.id));
            }
            commit(next, { what: h.added ? 'added' : { pieces: h.how === 'turn' ? 'turned' : 'moved', turn: 'turned', edge: 'resized', room: 'moved', door: 'moved' }[h.what], id: h.id ?? h.main, ...(h.added ? { chosen: h.ids } : {}) });
            return;
        }
        if (h.added || h.live) { drawn.clear(); hold(layout); if (h.added) choose([]); return; }
        if (h.what === 'pieces' && still()) { drawn.clear(); carry(); }
        tellProblems(problems);
        stage.invalidate();
    }

    /** Walls, rooms and doors: the trial is drawn as often as this machine has time for it; whoever walks there learns of it when it is let go. */
    function tryOut(trial) {
        const h = held;
        if (trial === h.trial) return;
        h.trial = trial;
        h.moved = trial !== layout;
        tellProblems(reader.problems(trial));
        h.stale = true;
        marksStale = true;
        stage.invalidate();
    }
    function drawTrial(now) {
        const h = held;
        if (!h?.stale || now - h.drawnAt < Math.max(60, h.cost * 4)) return;
        const began = performance.now();
        h.stale = false;
        h.live = true;
        const next = reader.read(h.trial);
        stage.setWorld(next);
        const where = new Map();
        for (const p of floorNow().pieces) { const to = next.pieces.get(p.id); if (to && (to.x !== p.x || to.z !== p.z)) where.set(p.id, taken(poseOf(p), poseOf(to))); }
        motion.carry(where.size ? (id) => where.get(id) : null);
        h.cost = performance.now() - began;
        h.drawnAt = now;
    }
    const takeWall = (what, id, at, more = {}) => {
        held = { what, how: 'pointer', id, from: at, trial: null, moved: false, stale: false, live: false, cost: 0, drawnAt: 0, guides: [], ...more };
        stage.busy('arrange', true);
        marksStale = true;
    };
    function pull(at, loose) {
        const h = held;
        const room = world.rooms.get(h.id);
        const floor = floorNow();
        const upright = h.side === 'n' || h.side === 's';
        const line = { n: room.z, s: room.z + room.d, w: room.x, e: room.x + room.w }[h.side];
        const others = floor.rooms.filter((r) => r.id !== h.id).flatMap((r) => (upright ? [r.z, r.z + r.d] : [r.x, r.x + r.w])).filter((n) => Math.abs(n - line) > 0.02);
        const to = clingLine(line + (upright ? at.z - h.from.z : at.x - h.from.x), [0, upright ? floor.depth : floor.width, line, ...others], snap && !loose);
        const { layout: trial, by } = change.moveWall(layout_(h), h.id, h.side, to - line, { alone: loose });
        h.by = by;
        h.guides = others.some((n) => Math.abs(n - line - by) < 0.005) ? [upright ? { x1: 0, x2: floor.width, z1: line + by, z2: line + by } : { z1: 0, z2: floor.depth, x1: line + by, x2: line + by }] : [];
        tryOut(trial);
    }
    function shift(at, loose) {
        const h = held;
        const room = world.rooms.get(h.id);
        const floor = floorNow();
        const others = floor.rooms.filter((r) => r.id !== h.id);
        const one = (from, long, limit, lines) => clingLine(from, [...lines, ...lines.map((n) => n - long), 0, limit - long], snap && !loose);
        const x = one(room.x + at.x - h.from.x, room.w, floor.width, others.flatMap((r) => [r.x, r.x + r.w]));
        const z = one(room.z + at.z - h.from.z, room.d, floor.depth, others.flatMap((r) => [r.z, r.z + r.d]));
        tryOut(change.moveRoom(layout_(h), h.id, x - room.x, z - room.z));
    }
    function slide(at, loose) {
        const h = held;
        const { room, door } = find(layout, h.id);
        const own = change.wallAt(room, at.x, at.z, [door.side]);
        const next = change.wallAt(room, at.x, at.z);
        const on = own.far - next.far > 0.6 ? next : own; // to another wall only when one means it
        const long = change.longOf(room, on.side);
        tryOut(change.changeDoor(layout, h.id, { side: on.side, at: clingLine(on.at, [long / 2], snap && !loose) }));
    }
    function twist(at, loose) {
        const h = held;
        const p = pieceNow(h.main);
        const angle = (Math.atan2(at.x - p.x, at.z - p.z) * 180) / Math.PI;
        const square = Math.round(angle / 90) * 90;
        const to = loose ? Math.round(angle / 5) * 5 : Math.abs(angle - square) < 9 ? square : Math.round(angle / TURN_STEP) * TURN_STEP;
        h.at = angle;
        lay(new Map([[p.id, { x: p.x, z: p.z, turn: p.turn + short(to - p.turn) }]]));
    }

    // ------------------------------------------------------------------------------------------------------ pointers

    const stop = (e) => { e.preventDefault(); e.stopImmediatePropagation(); };
    const coarse = (e) => e.pointerType !== 'mouse';
    const spotOf = (e, y = 0) => onFloor(stage.ray(e.clientX, e.clientY), y);
    const within_ = (e) => { const b = canvas.getBoundingClientRect(); return e.clientX >= b.left && e.clientX <= b.right && e.clientY >= b.top && e.clientY <= b.bottom; };

    const own = {
        pointerdown(e) {
            if (looking || stage.outside()) return;
            if (bringing) { stop(e); return; }
            if (press.down) { // a second finger: the picture is meant, not the furniture
                press.down = null;
                letGo(false);
                return;
            }
            if (e.button !== 0 || e.isPrimary === false) return;
            if (held?.how === 'keys') letGo();
            const handle = handleUnder(e.clientX, e.clientY, coarse(e));
            const id = handle ? null : under(e.clientX, e.clientY, coarse(e));
            const on = id && find(layout, id)?.on;
            const adds = e.shiftKey || e.ctrlKey || e.metaKey;
            const takes = handle || ((on === 'piece' || on === 'door') && !e.ctrlKey && (!coarse(e) || chosen.includes(id)));
            if (!takes) return; // the picture is moved; a press that stays a press comes to `tap`
            stop(e);
            canvas.focus({ preventScroll: true });
            press.down = { id: e.pointerId, x: e.clientX, y: e.clientY, handle, thing: id, on, adds, type: e.pointerType };
            try { canvas.setPointerCapture(e.pointerId); } catch { /* it is gone already */ }
        },
        pointermove(e) {
            if (bringing) return;
            const d = press.down;
            if (!d) return;
            if (d.id !== e.pointerId) return;
            stop(e);
            if (!held) {
                if (Math.hypot(e.clientX - d.x, e.clientY - d.y) < CLICK[coarse(e) ? 'touch' : 'mouse']) return;
                begin(d);
                if (!held) return;
            }
            press.at = e; // worked out once a picture, however often it is told
            stage.invalidate();
        },
        pointerup(e) {
            if (bringing) return;
            const d = press.down;
            if (!d || d.id !== e.pointerId) return;
            stop(e);
            press.down = null;
            if (held) { follow(); letGo(); } else if (d.thing) tapped(d.thing, d.adds);
            press.at = null;
        },
        pointercancel(e) { if (press.down?.id === e.pointerId) { press.down = null; press.at = null; letGo(false); } },
        dblclick(e) { stop(e); },
        keydown(e) { if (!looking && !stage.outside() && key(e)) stop(e); },
        keyup(e) { if (held?.how === 'keys' && ARROWS[e.key]) { clearTimeout(nudge); nudge = setTimeout(letGo, PAUSE); } },
        blur() { if (held?.how === 'keys') letGo(); },
    };
    function begin(d) {
        const at = onFloor(stage.ray(d.x, d.y), d.on === 'piece' ? Math.min(0.7, tall(pieceNow(d.thing))) : 0);
        press.y = d.on === 'piece' ? Math.min(0.7, tall(pieceNow(d.thing))) : 0; // one holds it where one took it, not where the floor is behind it
        if (d.handle?.kind === 'turn') {
            take([chosen[0]], null, { how: 'turn' });
            held.what = 'turn'; held.at = pieceNow(chosen[0]).turn;
        } else if (d.handle?.kind === 'edge') takeWall('edge', chosen[0], at, { side: d.handle.side });
        else if (d.handle?.kind === 'move') takeWall('room', chosen[0], at);
        else if (d.on === 'door') { choose([d.thing]); takeWall('door', d.thing, at); } else {
            if (!chosen.includes(d.thing)) choose(d.adds && isPiece(chosen[0]) ? [...chosen, d.thing] : [d.thing]);
            take([d.thing, ...chosen.filter((id) => id !== d.thing)], at);
        }
        canvas.style.cursor = 'grabbing';
        hover(null);
    }
    /** What is held goes where the pointer was last. */
    function follow() {
        const e = press.at;
        if (!e || !held) return;
        press.at = null;
        const at = spotOf(e, press.y ?? 0);
        if (!at) return;
        const loose = e.altKey;
        ({ pieces: reach, turn: twist, edge: pull, room: shift, door: slide })[held.what](at, held.what === 'pieces' ? { loose } : loose);
    }
    function tapped(id, adds) {
        if (id && adds && isPiece(id) && (isPiece(chosen[0]) || !chosen.length)) choose(chosen.includes(id) ? chosen.filter((o) => o !== id) : [...chosen, id]);
        else choose(id ? [id] : []);
    }
    const CURSORS = { turn: 'grab', move: 'move', n: 'ns-resize', s: 'ns-resize', w: 'ew-resize', e: 'ew-resize' };
    function hover(e) {
        if (held || looking) return;
        const handle = e && handleUnder(e.clientX, e.clientY, false);
        const id = e && !handle ? under(e.clientX, e.clientY) : null;
        canvas.style.cursor = handle ? CURSORS[handle.side ?? handle.kind] : !id ? '' : world.rooms.has(id) ? 'default' : 'grab';
        const name = handle ? handle.side ?? handle.kind : null;
        if (id === meant && name === meantHandle) return;
        if (id !== meant) options.onHover?.(id ? tellOf(id) : null);
        [meant, meantHandle] = [id, name];
        marksStale = true;
        stage.invalidate();
    }

    // Something new comes from outside, a catalogue: it is in the hand as soon as the pointer is over the picture.
    let bringing = null;
    const outside_ = {
        pointermove(e) {
            const b = bringing;
            if (!b || (b.pointer !== undefined && e.pointerId !== b.pointer)) return;
            b.far += b.at ? Math.hypot(e.clientX - b.at.clientX, e.clientY - b.at.clientY) : 0;
            b.at = e;
            const inside = within_(e) && !stage.outside();
            if (inside && !held) start(b, e);
            if (!inside && held) { letGo(false); b.in = true; }
            if (!held) return;
            press.at = e; press.y = 0;
            stage.invalidate();
        },
        pointerup(e) {
            const b = bringing;
            if (!b || (b.pointer !== undefined && e.pointerId !== b.pointer)) return;
            if (held) { press.at = e; follow(); const once = !e.shiftKey || b.pointer !== undefined; if (once) { endBringing(); letGo(); } else { letGo(); start(b, e); } return; }
            endBringing();
            if (!b.in && b.far < 12) b.pressed(); // pressed and not carried: it finds a place by itself
        },
        keydown(e) { if (e.key === 'Escape' && bringing) { stop(e); endBringing(); letGo(false); } else if (e.code === 'KeyR' && held && bringing) { stop(e); turnHeld(e.shiftKey ? -90 : 90); } },
        pointercancel() { if (bringing) { endBringing(); letGo(false); } },
    };
    function start(b, e) {
        const at = spotOf(e);
        const floor = floorNow();
        if (!at || !floor) return;
        const { layout: next, ids } = b.make(at, floor);
        // drawn where it is, and part of nothing yet
        world = reader.read(next);
        stage.setWorld(world);
        b.in = true;
        chosen = ids;
        if (b.room) { takeWall('room', ids[0], at, { added: { layout: next }, trial: next, moved: true, ids }); return; }
        take(ids, null, { added: { layout: next } });
        held.trial = next;
    }
    function endBringing() {
        if (!bringing) return;
        bringing = null;
        for (const [name, fn] of Object.entries(outside_)) globalThis.removeEventListener(name, fn, true);
    }
    function bring(what, event = null) {
        endBringing();
        letGo();
        bringing = { ...what, pointer: event?.pointerId, at: event, far: 0, in: false };
        for (const [name, fn] of Object.entries(outside_)) globalThis.addEventListener(name, fn, true);
        if (event?.target?.hasPointerCapture?.(event.pointerId)) event.target.releasePointerCapture(event.pointerId);
    }

    // ------------------------------------------------------------------------------------------------------ keys

    /** An arrow as it is seen: which way that is on the floor. */
    const asSeen = ([x, z]) => { const at = turned(x, z, Math.round(stage.view.look().turn / 90) * 90); return [Math.round(at.x), Math.round(at.z)]; };
    const stepped = (n, by) => (by ? cm((by > 0 ? Math.floor(n / STEP + 0.001) + by : Math.ceil(n / STEP - 0.001) + by) * STEP) : n);
    function turnHeld(by) {
        const h = held;
        const main = h.now.get(h.main);
        h.turn = main.turn - h.bases.get(h.main).turn + by; // from here on this turn is kept
        h.turnedByHand = true;
        const next = new Map();
        for (const [id, p] of h.now) { const off = turned(p.x - main.x, p.z - main.z, by); next.set(id, { x: cm(main.x + off.x), z: cm(main.z + off.z), turn: p.turn + by }); }
        lay(next);
    }
    function push(dx, dz) {
        const id = chosen[0];
        const { on } = find(layout, id);
        if (on === 'piece') {
            if (held?.how !== 'keys') { letGo(); take(chosen, null, { how: 'keys' }); }
            const main = held.now.get(held.main);
            const kind = pieceNow(held.main).kind;
            let to = { x: stepped(main.x, dx), z: stepped(main.z, dz) };
            if (FURNITURE[kind].wall || kind === 'entrance') { // along its wall, and around the corner at its end
                const spot = cling(floorNow(), { ...pieceNow(held.main), ...main, x: main.x + dx * STEP, z: main.z + dz * STEP }, { snap: false, except: new Set(held.ids) });
                to = spot;
            }
            const next = new Map();
            for (const [k, p] of held.now) next.set(k, k === held.main ? { ...p, x: to.x, z: to.z, turn: to.turn ?? p.turn } : { ...p, x: cm(p.x + to.x - main.x), z: cm(p.z + to.z - main.z) });
            lay(next);
        } else if (on === 'room' || on === 'door') {
            if (held?.how !== 'keys') { letGo(); takeWall(on, id, null, { how: 'keys' }); }
            const from = held.trial ?? layout;
            const { room, door } = find(from, id);
            if (on === 'room') tryOut(change.moveRoom(from, id, stepped(room.x, dx) - room.x, stepped(room.z, dz) - room.z));
            else tryOut(change.changeDoor(from, id, { at: stepped(door.at, door.side === 'n' || door.side === 's' ? dx : dz) }));
        }
        clearTimeout(nudge);
        nudge = setTimeout(letGo, 1200); // the key was let go somewhere else
    }
    function key(e) {
        const command = e.ctrlKey || e.metaKey;
        if (command && e.code === 'KeyZ') return (e.shiftKey ? tools.redo() : tools.undo()), true;
        if (command && e.code === 'KeyY') return tools.redo(), true;
        if (command && e.code === 'KeyD') { tools.copy(); return true; }
        if (command || e.altKey) return false;
        if (e.key === 'Escape') {
            if (press.down || held) { press.down = null; press.at = null; letGo(false); return true; }
            if (chosen.length) { const at = find(layout, chosen[0]); choose(at.on === 'piece' && chosen.length > 1 ? [chosen[0]] : at.on === 'piece' || at.on === 'door' ? (at.room ? [at.room.id] : []) : []); return true; } // out of it, one step at a time
            return false;
        }
        if (e.code === 'KeyN') { next(e.shiftKey ? -1 : 1); return true; }
        if (e.key === 'Enter' && !chosen.length) { next(1); return true; }
        if (!chosen.length) return false;
        if (e.key === 'Enter') { const { on, room } = find(layout, chosen[0]); if (on === 'room' && room.pieces?.length) choose([readingOrder(room)[0].id]); return true; }
        if (ARROWS[e.key]) { const [x, z] = asSeen(ARROWS[e.key]); const by = e.shiftKey ? 5 : 1; push(x * by, z * by); return true; }
        if (e.code === 'KeyR') { if (held?.what === 'pieces' && held.how === 'pointer') turnHeld(e.shiftKey ? -90 : 90); else tools.turn(chosen, e.shiftKey ? -90 : 90); return true; }
        if (e.key === 'Delete' || e.key === 'Backspace') { tools.remove(); return true; }
        return false;
    }
    const readingOrder = (room) => [...(room.pieces ?? [])].sort((a, b) => Math.round(a.z) - Math.round(b.z) || a.x - b.x);
    /** From one thing to the next with the keys: rooms while a room is chosen or nothing is, else what stands in the same room. */
    function next(by) {
        letGo();
        const floor = layout.floors.find((f) => f.id === floorNow().id);
        const at = chosen.length ? find(layout, chosen[0]) : null;
        const list = !at || at.on === 'room' ? floor.rooms.map((r) => r.id)
            : [...readingOrder(at.room ?? floor).map((p) => p.id), ...(at.room?.doors ?? []).map((_, n) => `${at.room.id}/${n + 1}`)];
        if (!list.length) return;
        const n = list.indexOf(chosen[0]);
        choose([list[(n < 0 ? (by > 0 ? 0 : list.length - 1) : n + by + list.length) % list.length]]);
    }

    // ------------------------------------------------------------------------------------------------------ what is drawn

    const boxOf = (p, at = p) => ({ x: at.x, z: at.z, turn: at.turn ?? 0, w: p.w, d: p.d });
    /** What a problem is about, as boxes on the shown floor. */
    function wrongBoxes(floor, read) {
        const out = new Map();
        const pieces = (id) => {
            const p = read.pieces.get(id);
            if (!p || p.floor !== floor.id || out.has(id)) return;
            const at = drawn.get(id) ?? p;
            const hung = FURNITURE[p.kind].wall;
            out.set(id, { ...boxOf(p, at), w: p.w + 0.05, d: Math.max(p.d, 0.1) + 0.05, h: hung ? tall(p) : Math.max(0.06, Math.min(p.h, 2) + 0.03) });
        };
        const rounds = [];
        for (const p of shownProblems) {
            if (p.on === 'piece') { pieces(p.id); if (p.other) pieces(p.other); } else if (p.on === 'seat') {
                for (const id of [p.id, p.other]) { const s = id && read.seats.get(id); if (s && s.floor === floor.id) { const base = read.pieces.get(s.piece); const at = drawn.has(s.piece) ? taken(poseOf(base), drawn.get(s.piece))(s) : s; rounds.push({ kind: 'spot', x: at.x, z: at.z, w: 0.95, d: 0.95, wrong: true }); } }
            } else if (p.on === 'room') {
                const r = read.rooms.get(p.id);
                const o = p.other && read.rooms.get(p.other);
                if (!r || r.floor !== floor.id) continue;
                const box = o ? { x1: Math.max(r.x, o.x), z1: Math.max(r.z, o.z), x2: Math.min(r.x + r.w, o.x + o.w), z2: Math.min(r.z + r.d, o.z + o.d) } : { x1: r.x, z1: r.z, x2: r.x + r.w, z2: r.z + r.d };
                out.set(`${p.id}+${p.other}`, { x: (box.x1 + box.x2) / 2, z: (box.z1 + box.z2) / 2, w: Math.max(0.1, box.x2 - box.x1), d: Math.max(0.1, box.z2 - box.z1), h: o ? 0.42 : 0.05 });
            }
        }
        return { boxes: [...out.values()], rounds };
    }
    function mark() {
        const floor = floorNow();
        const px = 1 / stage.measure();
        const read = held?.trial ? reader.read(held.trial) : world;
        const list = [];
        if (!looking) {
            const { boxes, rounds } = wrongBoxes(floor, read);
            drawing.hatch(boxes);
            list.push(...rounds);
            const wrong = new Set(shownProblems.flatMap((p) => [p.id, p.other, p.id?.split(':')[0]]));
            const around = (id, kind) => {
                const p = read.pieces.get(id) ?? world.pieces.get(id);
                if (p && p.floor === floor.id) { const at = drawn.get(id) ?? p; const rim = Math.max(0.16, 7 * px); list.push({ kind, ...boxOf(p, at), w: p.w + rim, d: Math.max(p.d, 0.06) + rim, wrong: wrong.has(id) }); return; }
                const r = read.rooms.get(id);
                if (r && r.floor === floor.id) { list.push({ kind, x: r.x + r.w / 2, z: r.z + r.d / 2, w: r.w - 0.14, d: r.d - 0.14, wrong: wrong.has(id) }); return; }
                const d = read.floors.find((f) => f.id === floor.id)?.doors.find((o) => o.id === id);
                if (d) list.push({ kind, x: d.x, z: d.z, w: d.axis === 'x' ? d.width + 0.1 : 0.42, d: d.axis === 'x' ? 0.42 : d.width + 0.1 });
            };
            if (meant && !chosen.includes(meant) && !held) around(meant, 'meant');
            for (const id of chosen) around(id, 'chosen');
            for (const h of handles()) {
                if (h.kind === 'edge') list.push({ kind: 'bar', x: h.x, z: h.z, w: h.w, d: h.d, hot: held ? held.side === h.side : meantHandle === h.side });
                else list.push({ kind: h.kind === 'turn' ? 'knob' : 'bar', x: h.x, z: h.z, w: h.r * 2, d: h.r * 2, turn: 0, hot: held ? held.what === (h.kind === 'turn' ? 'turn' : 'room') : meantHandle === h.kind });
            }
            const thin = Math.max(0.018, 1.6 * px);
            for (const g of held?.guides ?? []) list.push({ kind: 'guide', x: (g.x1 + g.x2) / 2, z: (g.z1 + g.z2) / 2, w: Math.max(thin, g.x2 - g.x1), d: Math.max(thin, g.z2 - g.z1) });
        } else drawing.hatch([]);
        drawing.sheets(list);
        const main = held && (drawn.get(held.main) ?? pieceNow(held.main));
        drawing.focus(main ?? null);
    }
    let measured = 0;
    /** Once before each picture. */
    function frame(dt) {
        if (closed) return;
        const floor = floorNow();
        if (floor && floor.id !== floorId) { floorId = floor.id; drawing.floor(floor); if (meant || held?.how === 'pointer') { meant = null; } marksStale = true; }
        const to = looking || stage.outside() ? 0 : 1;
        if (shown !== to) { shown = still() ? to : to > shown ? Math.min(1, shown + dt / 0.5) : Math.max(0, shown - dt / 0.3); drawing.grid(shown); stage.invalidate(); }
        follow();
        if (held && ['edge', 'room', 'door'].includes(held.what)) { drawTrial(performance.now()); if (held?.stale) stage.invalidate(); }
        if (drawn.size) {
            const part = still() ? 1 : 1 - Math.exp(-dt * GLIDE);
            for (const [id, now] of drawn) {
                const goal = held?.now?.get(id) ?? pieceNow(id);
                if (!goal) { drawn.delete(id); continue; }
                const left = [goal.x - now.x, goal.z - now.z, short(goal.turn - now.turn)];
                if (Math.abs(left[0]) + Math.abs(left[1]) < 0.002 && Math.abs(left[2]) < 0.2) {
                    if (held?.now?.has(id)) Object.assign(now, { x: goal.x, z: goal.z, turn: now.turn + left[2] }); else drawn.delete(id);
                } else { now.x += left[0] * part; now.z += left[1] * part; now.turn += left[2] * part; }
            }
            carry();
            marksStale = true;
            if (drawn.size) stage.invalidate();
        }
        const scale = stage.measure();
        if (Math.abs(scale - measured) > measured * 0.02) { measured = scale; marksStale = true; }
        if (marksStale) { marksStale = false; mark(); }
    }
    /** After each picture: where the page writes its words. */
    function spots() {
        if (!options.onSpots || closed) return;
        const read = held?.trial ? reader.read(held.trial) : world;
        const floor = floorNow();
        const at = (id) => {
            const p = read.pieces.get(id) ?? read.pieces.get(read.seats.get(id)?.piece);
            if (p) { const now = drawn.get(p.id) ?? p; return { floor: p.floor, x: now.x, y: Math.min(p.h, 1.9) + 0.12, z: now.z }; }
            const r = read.rooms.get(id);
            if (r) return { floor: r.floor, x: r.centre.x, y: 0.4, z: r.centre.z };
            const f = read.floors.find((o) => o.id === id);
            if (f) return { floor: f.id, x: f.width / 2, y: 0.4, z: f.depth / 2 };
            const d = read.floors.flatMap((o) => o.doors.map((door) => ({ ...door, floor: o.id }))).find((o) => o.id === id);
            return d ? { floor: d.floor, x: d.x, y: 0.4, z: d.z } : null;
        };
        const on = (id) => { const s = at(id); return s ? { floor: s.floor, ...stage.project(s.floor, s.x, s.y, s.z) } : null; };
        options.onSpots({
            problems: looking ? [] : shownProblems.filter((p) => p.floor === floor.id).map((p) => ({ ...p, ...on(p.id) })),
            chosen: looking || !chosen.length ? null : { id: chosen[0], ...on(chosen[0]) }, held: Boolean(held),
        });
    }

    // ------------------------------------------------------------------------------------------------------ the tools

    const listOf = (ids) => [ids ?? chosen].flat().filter((id) => find(layout, id));
    const piecesOf = (ids) => listOf(ids).filter(isPiece);
    /** Would the house be no worse with this? The only judge is the law. */
    const noWorse = (next) => reader.problems(next).length <= problems.length;
    const middleOfView = () => { const b = canvas.getBoundingClientRect(); return onFloor(stage.ray(b.left + b.width / 2, b.top + b.height / 2)); };

    const tools = {
        layout: () => layout,
        problems: () => problems,
        chosen: () => [...chosen],
        find: (id) => tellOf(id),
        choose(ids) { letGo(); choose([ids ?? []].flat()); },
        /** Chooses it and goes there, on whatever floor it is. */
        goTo(id) {
            letGo();
            const seat = world.seats.get(id);
            const name = seat ? seat.piece : id;
            const at = find(layout, name);
            if (!at) return false;
            choose([name]);
            if (at.on === 'floor') stage.view.goTo({ floor: name }); else if (at.on === 'room') stage.view.goTo({ room: name });
            else { const p = at.piece ?? world.floors.flatMap((f) => f.doors).find((d) => d.id === name); stage.view.goTo({ point: { floor: at.floor.id, x: p.x, z: p.z } }); }
            return true;
        },
        snap(yes) { if (yes !== undefined) snap = Boolean(yes); return snap; },

        /** A piece of a kind; without a place where one is free: in the chosen room, else where one looks. Gives back its id. */
        add(kind, { x, z, turn, tint, room } = {}) {
            if (!FURNITURE[kind]) return null;
            letGo();
            const floor = floorNow();
            const own = room ? world.rooms.get(room) : chosen.length ? world.rooms.get(find(layout, chosen[0])?.room?.id) : null;
            const id = change.newId(layout);
            const near = own && own.floor === floor.id ? own.centre : middleOfView() ?? { x: floor.width / 2, z: floor.depth / 2 };
            const make = (at) => change.addPieces(layout, floor.id, [{ id, kind, x: at.x, z: at.z, turn: at.turn, ...(tint ? { tint } : {}) }]);
            const told = x !== undefined && z !== undefined;
            const right = (at) => noWorse(make(at));
            const spot = told ? { x, z, turn: turn ?? 0 } : freePlace(floor, kind, near, right, { room: own && own.floor === floor.id ? own : null, turn: turn ?? null }) ?? freePlace(floor, kind, near, right, { turn: turn ?? null }) ?? cling(floor, { id, kind, x: near.x, z: near.z, turn: turn ?? 0 });
            commit(make(spot), { what: 'added', id, chosen: [id] });
            return id;
        },
        /**
         * From a catalogue: in the hand from the press on (`event`, a pointerdown), put down where it is let go. A mere press lets it find
         * its place. Without an event it goes with the mouse until the next click. `kind`: of furniture, or a room set.
         */
        hold(kind, event = null, { tint } = {}) {
            if (typeof kind === 'object' && kind) {
                bring({ room: true, pressed: () => tools.addRoom(kind), make: (at, floor) => { const { id, layout: next } = change.addRoom(layout, floor.id, kind, { x: change.grid(at.x - kind.w / 2), z: change.grid(at.z - kind.d / 2) }); return { ids: [id], layout: next }; } }, event);
                return;
            }
            if (!FURNITURE[kind]) return;
            bring({
                pressed: () => tools.add(kind, { tint }),
                make: (at, floor) => { const id = change.newId(layout); return { ids: [id], layout: change.addPieces(layout, floor.id, [{ id, kind, x: at.x, z: at.z, ...(tint ? { tint } : {}) }]) }; },
            }, event);
        },
        move(ids, { x, z, dx = 0, dz = 0 }) {
            letGo();
            const list = listOf(ids);
            const at = list.length ? find(layout, list[0]) : null;
            if (!at) return false;
            if (at.on === 'room') return commit(change.moveRoom(layout, list[0], x === undefined ? dx : x - at.room.x, z === undefined ? dz : z - at.room.z), { what: 'moved', id: list[0] });
            if (at.on !== 'piece') return false;
            const by = { x: x === undefined ? dx : x - at.piece.x, z: z === undefined ? dz : z - at.piece.z };
            const all = new Set(list);
            let next = change.changePieces(layout, at.floor.id, (p) => (all.has(p.id) ? { x: p.x + by.x, z: p.z + by.z } : null));
            if (at.piece.kind === 'lift') next = change.alongTheShaft(next, at.floor.id, at.piece, { x: cm(at.piece.x + by.x), z: cm(at.piece.z + by.z), turn: at.piece.turn });
            return commit(next, { what: 'moved', id: list[0] });
        },
        /** Several turn around the first of them. */
        turn(ids, degrees = 90) {
            letGo();
            const list = piecesOf(ids);
            const at = list.length ? find(layout, list[0]) : null;
            if (!at || (list.length === 1 && FURNITURE[at.piece.kind].wall)) return false;
            const all = new Set(list);
            return commit(change.changePieces(layout, at.floor.id, (p) => { if (!all.has(p.id)) return null; const off = turned(p.x - at.piece.x, p.z - at.piece.z, degrees); return { x: at.piece.x + off.x, z: at.piece.z + off.z, turn: (p.turn ?? 0) + degrees }; }), { what: 'turned', id: list[0] });
        },
        /** Another kind in the same place; what had its back at a wall has it there again. Whoever sits at a desk stays at the new one. */
        exchange(ids, kind) {
            letGo();
            const list = piecesOf(ids);
            if (!list.length || !FURNITURE[kind]) return false;
            const all = new Set(list);
            const read = world;
            return commit(change.changePieces(layout, find(layout, list[0]).floor.id, (p) => {
                if (!all.has(p.id) || FURNITURE[p.kind].way) return null;
                const own = read.pieces.get(p.id);
                const back = turned(0, (FURNITURE[kind].d - own.d) / 2, own.turn);
                const spot = cling(read.floors.find((f) => f.id === own.floor), { id: p.id, kind, x: p.x + back.x, z: p.z + back.z, turn: own.turn }, { snap: Boolean(FURNITURE[kind].wall), mayTurn: false });
                return FURNITURE[kind].wall ? { kind, x: spot.x, z: spot.z, turn: spot.turn } : { kind, x: p.x + back.x, z: p.z + back.z };
            }), { what: 'exchanged', id: list[0] });
        },
        /** The same again beside it. Gives back the new ids. */
        copy(ids) {
            letGo();
            const list = listOf(ids);
            const at = list.length ? find(layout, list[0]) : null;
            if (!at) return [];
            if (at.on === 'room') {
                const spot = change.placeForRoom(at.floor, at.room.w, at.room.d, { x: at.room.x + at.room.w / 2, z: at.room.z + at.room.d / 2 }) ?? { x: Math.min(at.floor.width - at.room.w, at.room.x + 0.5), z: Math.min(at.floor.depth - at.room.d, at.room.z + 0.5) };
                return tools.addRoom({ ...change.asSet(at.room), names: at.room.names }, spot);
            }
            const pieces = piecesOf(list).map(pieceNow).filter((p) => !FURNITURE[p.kind].way);
            if (at.on !== 'piece' || !pieces.length) return [];
            const floor = world.floors.find((f) => f.id === at.floor.id);
            const names = pieces.map(() => change.newId(layout));
            const box = pieces.map((p) => footprint(p, FURNITURE[p.kind])).reduce((a, b) => ({ x1: Math.min(a.x1, b.x1), z1: Math.min(a.z1, b.z1), x2: Math.max(a.x2, b.x2), z2: Math.max(a.z2, b.z2) }));
            const [w, d] = [box.x2 - box.x1, box.z2 - box.z1];
            const make = (x, z) => change.addPieces(layout, floor.id, pieces.map(({ kind, tint, turn, ...p }, n) => ({ id: names[n], kind, turn, ...(tint ? { tint } : {}), x: p.x + x, z: p.z + z })));
            const hung = FURNITURE[pieces[0].kind].wall ? 0.12 : 0;
            const ways = [1, 2, 3].flatMap((k) => [[k * (w + hung), 0], [-k * (w + hung), 0], [0, k * (d + hung)], [0, -k * (d + hung)], [0, k * (d + 1)], [0, -k * (d + 1)], [k * (w + 1), 0], [-k * (w + 1), 0]]).sort((a, b) => Math.hypot(...a) - Math.hypot(...b));
            let next = ways.map(([x, z]) => [cm(x), cm(z)]).map(([x, z]) => make(x, z)).find(noWorse);
            if (!next && pieces.length === 1) { const p = pieces[0]; const spot = freePlace(floor, p.kind, p, (o) => noWorse(make(o.x - p.x, o.z - p.z)), { turn: p.turn }); if (spot) next = make(spot.x - p.x, spot.z - p.z); }
            commit(next ?? make(0.5, 0.5), { what: 'copied', id: names[0], chosen: names });
            return names;
        },
        /** Pieces, a room with what is in it, a door, or a floor. The lift and the entrance stay, and the ground floor. */
        remove(ids) {
            letGo();
            const list = listOf(ids);
            const at = list.length ? find(layout, list[0]) : null;
            if (!at) return false;
            const rest = { what: 'removed', id: list[0], chosen: at.on === 'piece' && at.room ? [at.room.id] : [] };
            if (at.on === 'room') return commit(change.removeRoom(layout, at.room.id), rest);
            if (at.on === 'door') return commit(change.removeDoor(layout, list[0]), { ...rest, chosen: [at.room.id] });
            if (at.on === 'floor') return layout.floors[0].id !== list[0] && commit(change.removeFloor(layout, list[0]), rest);
            const pieces = piecesOf(list).filter((id) => !FURNITURE[pieceNow(id).kind].way);
            return pieces.length > 0 && commit(change.removePieces(layout, pieces), rest);
        },
        /** By fields, for the panel: of a piece `x z turn kind tint`; of a room `x z w d finish tint kind trade walls names department cut`; of a door `side at width leaf`; of a floor `names`. */
        set(id, fields) {
            letGo();
            const at = find(layout, id);
            if (!at) return false;
            const what = { what: 'set', id };
            if (at.on === 'piece') {
                const { kind, ...rest } = fields;
                if (kind && kind !== at.piece.kind && !Object.keys(rest).length) return tools.exchange([id], kind);
                let next = change.changePieces(layout, at.floor.id, (p) => (p.id === id ? { ...(rest.turn === undefined && rest.x === undefined && rest.z === undefined ? {} : { x: p.x, z: p.z }), ...fields } : null));
                if (at.piece.kind === 'lift') next = change.alongTheShaft(next, at.floor.id, at.piece, find(next, id).piece);
                return commit(next, what);
            }
            if (at.on === 'door') return commit(change.changeDoor(layout, id, fields), what);
            if (at.on === 'floor') return commit(change.changeFloor(layout, id, fields), what);
            const { x, z, w, d, ...rest } = fields;
            let next = layout;
            if (x !== undefined || z !== undefined) next = change.moveRoom(next, id, (x ?? at.room.x) - at.room.x, (z ?? at.room.z) - at.room.z);
            if (w !== undefined) next = change.moveWall(next, id, 'e', cm(w - at.room.w)).layout;
            if (d !== undefined) next = change.moveWall(next, id, 's', cm(d - at.room.d)).layout;
            if (Object.keys(rest).length) next = change.changeRoom(next, id, rest);
            return commit(next, what);
        },
        /** A wall of a room by so many metres, along x or z; the rooms behind it give or take as much, except `alone`. */
        wall: (id, side, by, how) => (letGo(), commit(change.moveWall(layout, id, side, by, how).layout, { what: 'resized', id })),
        addDoor(room, door) { letGo(); if (!world.rooms.has(room)) return null; const { id, layout: next } = change.addDoor(layout, room, door); commit(next, { what: 'added', id, chosen: [id] }); return id; },
        /** A room, or a room set with its furniture; without a place where one is free. Gives back `[id]`, or `[]` where there is none and `force` is not said. */
        addRoom(room, { x, z, floor = floorNow().id, force = true } = {}) {
            letGo();
            const on = world.floors.find((f) => f.id === floor);
            const spot = x !== undefined && z !== undefined ? { x, z } : change.placeForRoom(on, room.w, room.d, middleOfView() ?? undefined);
            if (!spot && !force) return [];
            const { id, layout: next } = change.addRoom(layout, floor, room, spot ?? { x: cm((on.width - room.w) / 2), z: cm((on.depth - room.d) / 2) });
            commit(next, { what: 'added', id, chosen: [id] });
            return [id];
        },
        /** What a room is as a set, to be kept: from its corner, with keys, without names, people or a department. */
        asSet: (id) => { const at = find(layout, id); return at?.on === 'room' ? change.asSet(at.room) : null; },
        addFloor(how) { letGo(); const { id, layout: next } = change.addFloor(layout, how); commit(next, { what: 'added', id, chosen: [] }); stage.view.goTo({ floor: id }); return id; },
        moveFloor: (id, to) => (letGo(), commit(change.moveFloor(layout, id, to), { what: 'moved', id })),
        character: (fields) => (letGo(), commit({ ...layout, character: { ...layout.character, ...fields } }, { what: 'set', id: null })),
        house: (fields) => (letGo(), commit(change.changeHouse(layout, fields), { what: 'resized', id: null })),

        undo: () => back(past, future, 'undone'),
        redo: () => back(future, past, 'redone'),
        can: () => ({ undo: past.length, redo: future.length }),
        /** The layout as the server gave it back: it holds from now on and is no step. `anew`: another draft altogether, nothing to go back to. */
        take(next, { anew = false } = {}) {
            letGo();
            if (anew) { past.length = 0; future.length = 0; }
            hold(next);
        },
        /** Only looking, with the walls up and without tools, by day, in the evening and from outside; `false`: on with it. */
        look(yes = true) { letGo(); looking = Boolean(yes); hover(null); meant = null; stage.raises(looking); steady(); },
    };

    for (const [name, fn] of Object.entries(own)) canvas.addEventListener(name, fn, { capture: true });
    stage.arranges({ tap: (e) => { if (!looking) tapped(under(e.clientX, e.clientY, coarse(e)), e.shiftKey || e.ctrlKey || e.metaKey); }, hover });
    stage.setWorld(world);
    settle(world, layout);

    return {
        ...tools,
        frame, spots,
        light: (name) => { drawing.light(name); marksStale = true; },
        world: () => world,
        close() {
            if (closed) return;
            endBringing();
            letGo(false);
            closed = true;
            for (const [name, fn] of Object.entries(own)) canvas.removeEventListener(name, fn, { capture: true });
            canvas.style.cursor = '';
            drawn.clear(); carry();
            stage.arranges(null);
            drawing.close();
        },
    };
}

/** For tests and the light plan of the page: the tools of `change.js` and the law, without a picture. */
export { change, readPlan };
