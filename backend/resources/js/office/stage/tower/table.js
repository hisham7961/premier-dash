/**
 * The table of the group: the houses of several offices side by side, as the models of one architect on one table. From
 * outside only. What a house is made of comes from its own name, how high it is from its floors, and a window is lit
 * where work is said to go on. The page writes the names; nothing here knows more of an office than it is handed.
 */
import { DataTexture, NearestFilter, PerspectiveCamera, RedFormat, Raycaster, Scene, UnsignedByteType, Vector2, WebGLRenderer } from 'three';
import { seedOf } from '../dress.js';
import { createWatch, drawsByItself, firstStep } from '../quality.js';
import { dice, gardenOf } from './garden.js';
import { GROUND, houseOf, MOST, OUT } from './house.js';
import { createLook } from './look.js';
import { inPicture, standpoint } from './path.js';
import { createBody, KIND, PART, solidOf, windowsOf } from './shapes.js';
import { addMark } from './sign.js';

const LENS = 22;
export const BODY = { width: 24, depth: 15, cut: 3 }; // of every model: a table shows how high they are, not how wide
export const BOARD = { x1: -13, x2: 34, z1: -5, z2: 26 }; // of one model, around its origin
const BETWEEN = 7;
const DENSE = { low: 1, middle: 1.5, high: 2 };
const clamp = (n, a, b) => Math.min(b, Math.max(a, n));

/** Which windows are lit when `part` of a floor works: none at 0, all at 1, at least one above 0; the same tomorrow. */
export function litBays(count, part, seed) {
    const lit = part <= 0 || !Number.isFinite(part) ? 0 : clamp(Math.round(count * part), 1, count);
    const roll = dice(seed);
    const order = Array.from({ length: count }, (_, n) => ({ n, at: roll() })).sort((a, b) => a.at - b.at);
    const on = new Array(count).fill(false);
    for (const { n } of order.slice(0, lit)) on[n] = true;
    return on;
}

/**
 * Where so many models stand, as large as the picture allows: `[{x, z}]`, one for each in the order they are given.
 * Side by side rather than one behind the other; where there are rows, the higher houses stand behind, each row looks
 * through the gaps of the one before it, and rows of high houses keep further apart. `tops`: how high each of them is.
 */
export function settle(count, aspect, tops = []) {
    if (count < 1) return [];
    const far = clamp((Math.max(0, ...tops) - 8) * 1.2, 0, 24);
    const [w, d] = [BOARD.x2 - BOARD.x1 + BETWEEN, BOARD.z2 - BOARD.z1 + BETWEEN + far];
    let best = null;
    for (let columns = 1; columns <= count; columns++) {
        const places = laid(count, columns, w, d, tops);
        const shifted = places.map((p, n) => ({ x: p.x - (BOARD.x1 + BOARD.x2) / 2, z: p.z - (BOARD.z1 + BOARD.z2) / 2, top: tops[n] ?? 12 }));
        // how far one has to stand back for all of them; and rather three and two than four and one
        const far = firstLook(shifted, aspect).far * (1 + 0.04 * (columns * Math.ceil(count / columns) - count)) * (1 + 0.08 * Math.max(0, Math.ceil(count / columns) - 2));
        if (!best || far < best.far * 0.98) best = { places, far };
    }
    return best.places;
}

/** So many in rows of `columns`, each on `w` by `d` metres. */
function laid(count, columns, w, d, tops) {
    const rows = Math.ceil(count / columns);
    if (rows > 2) d += 4; // the more rows, the lower one looks over the first of them
    const inRow = Array.from({ length: rows }, (_, r) => (r === rows - 1 ? count - columns * (rows - 1) : columns));
    const alike = (r) => r > 0 && inRow[r] % 2 === inRow[r - 1] % 2; // both even or both odd: in the middle of the table they would stand exactly behind one another
    const order = Array.from({ length: count }, (_, n) => n).sort((a, b) => (tops[b] ?? 0) - (tops[a] ?? 0) || a - b);
    const places = [];
    let aside = inRow.some((_, r) => alike(r)) ? -0.25 : 0;
    for (let r = 0; r < rows; r++) {
        if (alike(r)) aside = -aside;
        order.splice(0, inRow[r]).sort((a, b) => a - b).forEach((n, i) => { places[n] = { x: (i - (inRow[r] - 1) / 2 + aside) * w, z: (r - (rows - 1) / 2) * d }; });
    }
    return places;
}

/** The nearest look that holds all models: `{x, z, top}` is where the corner of a house stands and how high it is. */
export function firstLook(models, aspect) {
    const home = { x: 0, y: 6, z: 0, far: 200, turn: models.length > 1 ? 14 : 24, tilt: new Set(models.map((m) => m.z)).size > 1 ? 30 : 17, lens: LENS };
    const points = models.flatMap((m) => [m.top + 3, 0].flatMap((y) => [BOARD.x1, BOARD.x2].flatMap((x) => [y ? 0 : BOARD.z1, BOARD.z2].map((z) => ({ x: x + m.x, y, z: z + m.z })))));
    const rim = { x: 0.05, y: 0.08 };
    for (let round = 0; round < 40 && points.length; round++) {
        const seen = points.map((p) => inPicture(p, home, aspect));
        const [x1, x2, y1, y2] = [Math.min(...seen.map((s) => s.x)), Math.max(...seen.map((s) => s.x)), Math.min(...seen.map((s) => s.y)), Math.max(...seen.map((s) => s.y))];
        const half = Math.tan((LENS / 2 / 180) * Math.PI) * home.far;
        home.x += Math.cos((home.turn / 180) * Math.PI) * ((x1 + x2) / 2) * half * aspect * 0.8;
        home.z -= Math.sin((home.turn / 180) * Math.PI) * ((x1 + x2) / 2) * half * aspect * 0.8;
        home.y += ((y1 + y2) / 2) * half * 0.8;
        home.far *= 1 + (Math.max((x2 - x1) / 2 / (1 - rim.x), (y2 - y1) / 2 / (1 - rim.y)) - 1) * 0.8;
    }
    return home;
}

/**
 * @param {HTMLCanvasElement} canvas
 * @param {{offices: {id: string, floors: number, character?: object, lit?: number[]}[], light?: 'light'|'dark', motion?: 'full'|'calm'|'still', quality?: string,
 *   rims?: {top?: number, right?: number, bottom?: number, left?: number}, onPick?: Function, onHover?: Function, onSpots?: Function, onReady?: Function, onTrouble?: Function}} options
 */
export function openTable(canvas, options = {}) {
    let renderer;
    try { renderer = new WebGLRenderer({ canvas, antialias: true, powerPreference: 'high-performance' }); } catch { options.onTrouble?.('no_graphics'); throw new Error('no_graphics'); }
    renderer.info.autoReset = false;
    const scene = new Scene();
    const camera = new PerspectiveCamera(LENS, 1, 1, 2000);
    const table = createLook();
    let models = [];
    let light = options.light ?? 'light';
    let still = options.motion === 'still';
    let asked = options.quality ?? 'auto';
    let step = asked === 'auto' ? firstStep({ small: Math.min(screen.width, screen.height) < 600, cores: navigator.hardwareConcurrency, memory: navigator.deviceMemory, processor: drawsByItself(renderer.getContext()) }) : asked;
    let [frame, last, closed, asleep, lost, ready, chosen, hovered] = [0, 0, false, false, false, false, null, null];
    let aspect = 1.6;
    let rims = { top: 0, right: 0, bottom: 0, left: 0, ...options.rims }; // so much of the picture lies under the panels of the page: the houses stand in what is left, the table goes on beneath them
    /** What is left of the picture, in CSS pixels: never less than a third of it. */
    const open = () => {
        const [w, h] = [canvas.clientWidth || 16, canvas.clientHeight || 9];
        const [wide, high] = [Math.min(1, (w * 0.67) / Math.max(1, rims.left + rims.right)), Math.min(1, (h * 0.67) / Math.max(1, rims.top + rims.bottom))];
        return { x: rims.left * wide, y: rims.top * high, w: w - (rims.left + rims.right) * wide, h: h - (rims.top + rims.bottom) * high };
    };
    const home = { x: 0, y: 4, z: 0, far: 200, turn: 18, tilt: 20, lens: LENS };
    const want = { ...home };
    const now = { ...home };
    const watch = createWatch(step, (lower) => { step = lower; size(); });

    const wood = createBody();
    wood.quad([[-1500, 0, 1500], [1500, 0, 1500], [1500, 0, -1500], [-1500, 0, -1500]], [[0, 1, 0]], { kind: KIND.table, part: PART.ground });
    const top = table.solid(wood.done());
    top.position.y = 0;
    const back = table.dome;
    scene.add(back, top);
    table.u.uModel.value = 1;

    /** One house on its board, with a look of its own. */
    function model(office) {
        const floors = clamp(Math.round(office.floors) || 1, 1, MOST);
        const look = createLook();
        look.u.uModel.value = 1;
        const world = { id: office.id, floors: Array.from({ length: floors }, (_, index) => ({ id: `${index}`, index, ...BODY, rooms: [], pieces: [] })) };
        const house = houseOf(world, office.character);
        house.lantern = { x: BODY.width / 2, z: BODY.depth / 2 - 0.5, w: 6.6, d: 5.4, cut: 1.7, rooms: [] }; // the shaft of glass is told by its crown; whether a meeting is held is not known here
        house.trees = house.trees.map((t) => ({ ...t, x: clamp(t.x, BOARD.x1 + 2.6, BOARD.x2 - 2.6), z: clamp(t.z, BOARD.z1 + 3, BOARD.z2 - 2.4) }));
        house.hedges = house.hedges.map((h) => ({ ...h, x1: Math.max(h.x1, BOARD.x1 + 1), x2: Math.min(h.x2, BOARD.x2 - 1) }));
        if (house.pool) house.pool.z2 = Math.min(house.pool.z2, BOARD.z2 - 1.4);
        const body = solidOf(house, { model: true });
        const { sign } = house;
        addMark(body, sign.mark * 1.5, (x, y, o) => [sign.x + (sign.flat ? 0 : -sign.mark * 0.48) + x, sign.y - sign.mark * 0.5 + y, sign.z + o]);
        const { x1, x2, z1, z2 } = BOARD;
        body.quad([[x1, GROUND, z2], [x2, GROUND, z2], [x2, GROUND, z1], [x1, GROUND, z1]], [[0, 1, 0]], { kind: KIND.earth, part: PART.ground });
        body.box([x1 - 0.25, GROUND - 1.1, z1 - 0.25], [x2 + 0.25, GROUND - 0.02, z2 + 0.25], { kind: KIND.board, part: PART.ground, bare: ['foot'] });
        const leaves = gardenOf(house, body, 0.3);
        const { b: windows, bays } = windowsOf(house);
        const parts = [look.solid(body.done()), look.glass(windows.done()), look.leaves(leaves)];
        parts[1].renderOrder = 0;
        look.materials.panes.transparent = false; look.materials.panes.depthWrite = true;
        look.wear(house);
        // how brightly a floor shines on its slabs and before its door: one point a floor
        const levels = new DataTexture(new Uint8Array(floors), 1, floors, RedFormat, UnsignedByteType);
        levels.magFilter = levels.minFilter = NearestFilter; levels.unpackAlignment = 1;
        look.u.uRooms.value = look.u.uMapAll.value = levels;
        for (let k = 0; k < floors; k++) look.u.uPlans.value[k].set(0, (-(k + 0.5) / floors) * 1e6, 0, 1e-6);
        scene.add(...parts);
        const own = { id: office.id, house, look, parts, levels, bays, told: '' };
        lightUp(own, office.lit ?? []);
        look.hour(light);
        return own;
    }

    function lightUp(own, lit) {
        const told = JSON.stringify(lit);
        if (told === own.told) return;
        own.told = told;
        const goes = own.parts[1].geometry.attributes._goes;
        let first = 0;
        for (let k = 0; k < own.house.floors; k++) {
            const count = own.bays.filter((b) => b.k === k).length;
            const part = clamp(Number(lit[k]) || 0, 0, 1);
            litBays(count, part, seedOf(`${own.id}/${k}`)).forEach((on, n) => { for (let v = 0; v < 4; v++) goes.setY((first + n) * 4 + v, on ? 1 : 0); });
            own.levels.image.data[k] = Math.round(255 * (0.1 + 0.9 * Math.sqrt(part)));
            first += count;
        }
        goes.needsUpdate = own.levels.needsUpdate = true;
    }

    const free = (own) => { for (const m of own.parts) { m.removeFromParent(); m.geometry.dispose(); m.dispose?.(); } own.levels.dispose(); own.look.close(); };

    function place() {
        const spots = settle(models.length, aspect, models.map((m) => m.house.core.top));
        models.forEach((m, n) => {
            const at = { x: spots[n].x - (BOARD.x1 + BOARD.x2) / 2, z: spots[n].z - (BOARD.z1 + BOARD.z2) / 2 };
            m.at = at;
            m.look.u.uPlace.value.set(at.x, 1.1 - GROUND, at.z);
            table.u.uBoards.value[n].set(spots[n].x, spots[n].z, (BOARD.x2 - BOARD.x1) / 2, (BOARD.z2 - BOARD.z1) / 2);
        });
        for (let n = models.length; n < MOST; n++) table.u.uBoards.value[n].set(0, 0, -99, -99);
        const [wide, deep] = [Math.max(...models.map((m) => Math.abs(m.at.x + (BOARD.x1 + BOARD.x2) / 2)), 0) + 40, Math.max(...models.map((m) => Math.abs(m.at.z + (BOARD.z1 + BOARD.z2) / 2)), 0) + 40];
        table.u.uBox.value.set(0, 0, Math.max(wide, deep) * 1.2, 1);
        Object.assign(home, firstLook(models.map((m) => ({ ...m.at, top: m.house.core.top })), aspect));
        Object.assign(want, home);
        if (still || !ready) Object.assign(now, want);
        invalidate();
    }

    const invalidate = () => { if (!frame && !closed && !asleep && !lost) frame = requestAnimationFrame(draw); };
    function size() {
        const { clientWidth: w, clientHeight: h } = canvas;
        if (!w || !h) return;
        renderer.setPixelRatio(Math.min(globalThis.devicePixelRatio ?? 1, DENSE[step]));
        renderer.setSize(w, h, false);
        const left = open();
        const changed = Math.abs(aspect - left.w / left.h) > 1e-3;
        aspect = left.w / left.h;
        if (left.w === w && left.h === h) camera.clearViewOffset(); else camera.setViewOffset(left.w, left.h, -left.x, -left.y, w, h);
        if (changed && models.length) place();
        invalidate();
    }

    function draw(time) {
        frame = 0;
        if (closed || asleep || lost) return;
        const dt = last ? Math.min(0.1, (time - last) / 1000) : 0.016;
        if (last && asked === 'auto') watch.saw(time - last);
        let rests = true;
        for (const key of ['x', 'y', 'z', 'far', 'turn', 'tilt']) {
            const left = want[key] - now[key];
            if (Math.abs(left) < 0.01) now[key] = want[key]; else { now[key] += left * (1 - Math.exp(-dt * 6)); rests = false; }
        }
        for (const m of models) {
            const { uChosen } = m.look.u;
            const goal = m.id === chosen ? 1 : m.id === hovered ? 0.55 : 0;
            if (Math.abs(goal - uChosen.value) < 0.02 || still) uChosen.value = goal; else { uChosen.value += (goal - uChosen.value) * Math.min(1, dt * 9); rests = false; }
        }
        const eye = standpoint(now);
        camera.position.set(eye.x, eye.y, eye.z);
        camera.aspect = aspect; camera.near = Math.max(2, now.far * 0.2); camera.far = now.far * 6;
        camera.lookAt(now.x, now.y, now.z);
        camera.updateProjectionMatrix(); camera.updateMatrixWorld();
        renderer.info.reset();
        renderer.render(scene, camera);
        const { x, y, w, h } = open();
        options.onSpots?.(models.map((m) => {
            const at = inPicture({ x: m.at.x + (BOARD.x1 + BOARD.x2) / 2, y: 0.4, z: m.at.z + BOARD.z2 }, now, aspect);
            return { id: m.id, x: x + ((at.x + 1) / 2) * w, y: y + ((1 - at.y) / 2) * h, seen: Math.abs(at.x) <= 1 && Math.abs(at.y) <= 1, far: at.deep };
        }));
        last = rests ? 0 : time;
        if (!rests) invalidate();
        if (!ready) { ready = true; options.onReady?.(); }
    }

    const ray = new Raycaster();
    /** The house under a point of the page: the one whose board or body is met first. */
    function pick(clientX, clientY) {
        const r = canvas.getBoundingClientRect();
        ray.setFromCamera(new Vector2(((clientX - r.left) / r.width) * 2 - 1, 1 - ((clientY - r.top) / r.height) * 2), camera);
        const { origin: o, direction: d } = ray.ray;
        let best = null;
        for (const m of models) for (const [x1, y1, z1, x2, y2, z2] of [[BOARD.x1, 0, BOARD.z1, BOARD.x2, 2.4, BOARD.z2], [m.house.core.x1, 0, -OUT.slab, BODY.width + OUT.slab, m.house.top + 3.4, m.house.core.z2]]) {
            const box = [[x1 + m.at.x, x2 + m.at.x, o.x, d.x], [y1, y2, o.y, d.y], [z1 + m.at.z, z2 + m.at.z, o.z, d.z]];
            let [near, far] = [0, Infinity];
            for (const [a, b, from, way] of box) { const [p, q] = [(a - from) / (way || 1e-9), (b - from) / (way || 1e-9)]; near = Math.max(near, Math.min(p, q)); far = Math.min(far, Math.max(p, q)); }
            if (near <= far && (!best || near < best.near)) best = { near, id: m.id };
        }
        return best ? { kind: 'office', id: best.id } : null;
    }

    const bound = () => { want.turn = clamp(want.turn, -48, 58); want.tilt = clamp(want.tilt, 9, 58); want.far = clamp(want.far, home.far * 0.3, home.far * 1.2); const free = 1 - want.far / home.far; const room = home.far * 0.45 * Math.max(0, free); want.x = clamp(want.x, home.x - room, home.x + room); want.z = clamp(want.z, home.z - room, home.z + room); if (still) Object.assign(now, want); invalidate(); };
    const view = {
        home() { Object.assign(want, home); bound(); },
        zoomBy(n) { want.far /= n; if (n < 1) { want.x += (home.x - want.x) * 0.3; want.z += (home.z - want.z) * 0.3; } bound(); },
        turnBy(turn, tilt = 0) { want.turn += turn; want.tilt += tilt; bound(); },
        goTo(id) { const m = models.find((o) => o.id === id); if (!m) return; Object.assign(want, { x: m.at.x + (BOARD.x1 + BOARD.x2) / 2, z: m.at.z + (BOARD.z1 + BOARD.z2) / 2, y: 6, far: home.far * Math.max(0.3, Math.min(1, 1.5 / Math.sqrt(models.length))) }); bound(); },
    };
    const down = new Map();
    let [moved, pinch] = [0, 0];
    const spread = () => { const [a, b] = [...down.values()]; return Math.max(12, Math.hypot(a.x - b.x, a.y - b.y)); };
    const on = {
        pointerdown(e) { down.set(e.pointerId, { x: e.clientX, y: e.clientY }); moved = down.size === 1 ? 0 : Infinity; pinch = down.size === 2 ? spread() : 0; try { canvas.setPointerCapture(e.pointerId); } catch { /* gone already */ } },
        pointermove(e) {
            const p = down.get(e.pointerId);
            if (!p) { const at = e.pointerType === 'mouse' ? pick(e.clientX, e.clientY) : null; if ((at?.id ?? null) !== hovered) { hovered = at?.id ?? null; canvas.style.cursor = at ? 'pointer' : ''; options.onHover?.(at); invalidate(); } return; }
            const [dx, dy] = [e.clientX - p.x, e.clientY - p.y];
            moved += Math.hypot(dx, dy);
            if (moved < (e.pointerType === 'mouse' ? 4 : 9)) return;
            Object.assign(p, { x: e.clientX, y: e.clientY });
            if (down.size === 1) view.turnBy(-dx * 0.16, dy * 0.12); else if (down.size === 2 && pinch) { const next = spread(); view.zoomBy(next / pinch); pinch = next; }
        },
        pointerup(e) { const had = down.delete(e.pointerId); pinch = 0; if (had && !down.size && moved < (e.pointerType === 'mouse' ? 4 : 9)) options.onPick?.(pick(e.clientX, e.clientY)); },
        pointercancel(e) { down.delete(e.pointerId); pinch = 0; },
        pointerleave() { if (!down.size && hovered) { hovered = null; options.onHover?.(null); invalidate(); } },
        wheel(e) { e.preventDefault(); view.zoomBy(Math.exp(-clamp(e.deltaY * (e.deltaMode === 1 ? 16 : 1), -240, 240) * 0.0016)); },
        keydown(e) {
            if (e.altKey || e.metaKey || e.ctrlKey) return;
            const go = (n) => { const seen = [...models].sort((a, b) => a.at.z - b.at.z || a.at.x - b.at.x); const k = seen.findIndex((m) => m.id === hovered); hovered = seen[(k < 0 ? (n > 0 ? 0 : seen.length - 1) : k + n + seen.length) % seen.length]?.id ?? null; options.onHover?.(hovered ? { kind: 'office', id: hovered } : null); invalidate(); };
            const act = e.shiftKey ? { ArrowLeft: () => view.turnBy(-12), ArrowRight: () => view.turnBy(12), ArrowUp: () => view.turnBy(0, 6), ArrowDown: () => view.turnBy(0, -6), '+': () => view.zoomBy(1.25) }
                : { ArrowLeft: () => go(-1), ArrowRight: () => go(1), ArrowUp: () => go(-1), ArrowDown: () => go(1), '+': () => view.zoomBy(1.25), '=': () => view.zoomBy(1.25), '-': () => view.zoomBy(0.8), 0: view.home, Home: view.home, Enter: () => { if (hovered) options.onPick?.({ kind: 'office', id: hovered }); } };
            if (!act[e.key]) return;
            e.preventDefault(); act[e.key]();
        },
        webglcontextlost(e) { e.preventDefault(); lost = true; cancelAnimationFrame(frame); frame = 0; if (!closed) options.onTrouble?.('lost'); },
        webglcontextrestored() { if (closed) return; lost = false; for (const m of models) m.levels.needsUpdate = true; invalidate(); options.onTrouble?.('back'); },
    };
    for (const [name, fn] of Object.entries(on)) canvas.addEventListener(name, fn, name === 'wheel' ? { passive: false } : undefined);
    const touch = canvas.style.touchAction;
    canvas.style.touchAction = 'none';
    if (!canvas.hasAttribute('tabindex')) canvas.tabIndex = 0;
    const hidden = () => { last = 0; if (document.hidden) { cancelAnimationFrame(frame); frame = 0; } else invalidate(); };
    document.addEventListener('visibilitychange', hidden);
    const watching = new ResizeObserver(size);
    watching.observe(canvas);

    const out = {
        /** The whole list each time, at most twelve; a house that stays only changes its lights. */
        setOffices(list) {
            const shape = (o) => JSON.stringify([o.id, o.floors, o.character ?? null]);
            const old = new Map(models.map((m) => [m.shape, m]));
            const next = list.slice(0, MOST).map((o) => { const m = old.get(shape(o)); if (m) { old.delete(m.shape); lightUp(m, o.lit ?? []); return m; } return Object.assign(model(o), { shape: shape(o) }); });
            const same = next.length === models.length && next.every((m, n) => m === models[n]);
            for (const m of old.values()) free(m);
            models = next;
            if (!same) place();
            invalidate();
        },
        setLight(name) { light = name; for (const l of [table, ...models.map((m) => m.look)]) l.hour(name, name === 'dark' ? 23 : null); invalidate(); }, // the night of the one house, not the last light of its evening
        setMotion(motion) { still = motion === 'still'; invalidate(); },
        setRims(next) { rims = { ...rims, ...next }; size(); },
        setQuality(quality) { asked = quality; step = quality === 'auto' ? step : quality; watch.restart(step); size(); },
        select(id) { chosen = id; invalidate(); },
        view, pick,
        pause() { asleep = true; last = 0; cancelAnimationFrame(frame); frame = 0; },
        resume() { asleep = false; invalidate(); },
        stats: () => ({ draws: renderer.info.render.calls, triangles: renderer.info.render.triangles, geometries: renderer.info.memory.geometries, textures: renderer.info.memory.textures, offices: models.length }),
        close() {
            if (closed) return;
            closed = true;
            cancelAnimationFrame(frame);
            watching.disconnect();
            for (const [name, fn] of Object.entries(on)) canvas.removeEventListener(name, fn);
            document.removeEventListener('visibilitychange', hidden);
            canvas.style.touchAction = touch;
            for (const m of models) free(m);
            models = [];
            top.geometry.dispose(); table.close();
            renderer.renderLists.dispose(); renderer.dispose();
            setTimeout(() => { if (!canvas.isConnected) renderer.forceContextLoss(); }, 0);
        },
    };
    size();
    out.setLight(light);
    out.setOffices(options.offices ?? []);
    return out;
}
