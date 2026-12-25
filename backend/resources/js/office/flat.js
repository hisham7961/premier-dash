/**
 * The light plan of an office arranged by hand: the very tools of `arrange/` over a plan the page draws itself, without WebGL
 * and without a line of the picture. One looks straight down. Hands, keys, clinging, the law and the way back are the same.
 */
import { createArranging } from './arrange/index.js';
import { createReader } from './plan.js';

/** So many metres of paper lie round the house. The page draws the plan with the same. */
export const RIM = 0.7;
const STILL = { mouse: 5, touch: 9 }; // pixels a press may move and is still a press

/**
 * @param {HTMLElement} host  lies exactly over the drawing of the floor with its rim
 * @param {import('./contract.js').ArrangeOptions & {
 *   layout: import('./contract.js').Layout, floor?: string, whoSits?: (piece: string) => string[], still?: () => boolean,
 *   onDraw: (what: {floor: object, seats: object[], sheets: object[], wrong: object[]}) => void, onPlace?: (floor: string) => void,
 *   onRooms?: (spots: {id: string, x: number, y: number, seen: boolean}[]) => void }} options
 *   `onDraw`: before each picture, the floor as `readPlan` tells it, with what is in the hand where the hand is
 * @returns {{tools: import('./contract.js').Arranging, show: (floor: string) => void, draw: () => void, close: () => void}}
 */
export function arrangeFlat(host, { layout, floor = null, whoSits, still = () => false, onDraw, onPlace, onRooms, ...options }) {
    const reader = createReader();
    const carried = new Map();
    const running = new Set();
    let world = reader.read(layout);
    let on = world.floors.some(({ id }) => id === floor) ? floor : world.floors[0].id;
    let [sheets, wrong] = [[], []];
    let taps = null;
    let press = null;
    let asked = null;
    let last = null;
    let tools = null;

    const now = () => world.floors.find(({ id }) => id === on) ?? world.floors[0];
    const box = () => host.getBoundingClientRect();
    const measure = () => (box().width || 1000) / (now().width + 2 * RIM);
    const invalidate = () => { asked ??= requestAnimationFrame(draw); };
    const go = (id) => { if (id && id !== on && world.floors.some((one) => one.id === id)) { on = id; onPlace?.(id); } invalidate(); };

    function draw(time = performance.now()) {
        asked = null;
        if (tools === null) return;
        const since = last === null ? 0 : Math.min(0.1, (time - last) / 1000);
        last = running.size > 0 || carried.size > 0 ? time : null;
        tools.frame(since);
        const read = now();
        const pieces = read.pieces.map((piece) => (carried.has(piece.id) ? { ...piece, ...carried.get(piece.id)({ x: piece.x, z: piece.z, turn: piece.turn }) } : piece));
        onDraw({ floor: { ...read, pieces }, seats: [...world.seats.values()].filter((seat) => seat.floor === read.id && !carried.has(seat.piece)), sheets, wrong });
        const metre = measure();
        onRooms?.(read.rooms.map((room) => ({ id: room.id, x: (room.centre.x + RIM) * metre, y: (room.z + RIM) * metre, seen: true })));
        tools.spots();
        if (running.size > 0) invalidate();
    }

    const stage = {
        invalidate,
        busy(key, yes) { if (yes) running.add(key); else running.delete(key); invalidate(); },
        outside: () => false,
        measure,
        raises() {},
        ray(clientX, clientY) { const at = box(); const metre = measure(); return { x: (clientX - at.left) / metre - RIM, y: 50, z: (clientY - at.top) / metre - RIM, dx: 0, dy: -1, dz: 0 }; },
        project(where, x, _, z) { const metre = measure(); return { x: (x + RIM) * metre, y: (z + RIM) * metre, seen: where === now().id, far: 50 }; },
        setWorld(next) { world = next; go(now().id); },
        carry(id, where) { if (where) carried.set(id, where); else carried.delete(id); invalidate(); },
        arranges(next) { taps = next; },
        view: { floor: () => on, look: () => ({ turn: 0 }), goTo({ floor: id, room, point }) { go(id ?? point?.floor ?? world.rooms.get(room)?.floor); } },
    };
    const drawing = {
        floor() {}, light() {}, grid() {}, focus() {}, close() {},
        sheets(list) { sheets = list; invalidate(); },
        hatch(list) { wrong = list; invalidate(); },
    };

    tools = createArranging({ stage, motion: { carry() {} }, canvas: host, reader, light: 'light', still, settle(next) { world = next; }, drawing }, { ...options, whoSits, layout });

    const heard = {
        pointerdown(e) { press = e.isPrimary === false ? null : { id: e.pointerId, x: e.clientX, y: e.clientY }; },
        pointermove(e) { if (!press) taps?.hover(e); },
        pointerup(e) {
            const at = press;
            press = null;
            if (at?.id === e.pointerId && Math.hypot(e.clientX - at.x, e.clientY - at.y) <= (STILL[e.pointerType] ?? STILL.touch)) taps?.tap(e);
        },
        pointercancel() { press = null; },
        pointerleave() { taps?.hover(null); },
    };
    for (const [name, act] of Object.entries(heard)) host.addEventListener(name, act);
    invalidate();

    return {
        tools,
        show: go,
        /** Once now: the size of the plan is another, or nothing waits for a picture. */
        draw() { if (asked !== null) cancelAnimationFrame(asked); draw(); },
        close() {
            for (const [name, act] of Object.entries(heard)) host.removeEventListener(name, act);
            if (asked !== null) cancelAnimationFrame(asked);
            const was = tools;
            tools = null;
            was.close();
        },
    };
}
