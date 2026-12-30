/** The picture: rooms, furniture, light and camera. What it promises to its neighbours stands in ../README.md. */
import { Color, Mesh, CustomToneMapping, PCFShadowMap, PerspectiveCamera, PlaneGeometry, Raycaster, Plane, Scene, ShaderMaterial, Vector2, Vector3, WebGLRenderer } from 'three';
import { fileNames, fileOf } from '../files.js';
import { createFurniture } from './furniture.js';
import { createGlow } from './glow.js';
import { listen } from './gestures.js';
import { createLight } from './light.js';
import { COLOURS, createMarks } from './marks.js';
import { createMirror } from './mirror.js';
import { createRig, LENS, overWalls, ROOM, towards } from './camera.js';
import { createWatch, drawsByItself, firstStep, lastWish, restAfter, STEPS } from './quality.js';
import { createGround, createRooms } from './rooms.js';
import { createSurfaces } from './surfaces.js';
import { SHELF } from './walls.js';
import { stacked } from './tower/stack.js';

const ARRANGING = { turn: 0, tilt: 58 }; // from where one sees behind every low wall, and along the lines of the floor
const VEIL = 0.2; // seconds the picture takes to go, and again to come, between two floors
const PATIENT = 15_000; // milliseconds the graphics have for their programs before the first picture is drawn all the same
const LATE = 4000; // so long the rooms wait for the people of the first picture
const TALL = 1.55; // of whoever is looked for under a pointer

export function createStage(canvas, options = {}) {
    let renderer;
    try {
        renderer = new WebGLRenderer({ canvas, antialias: true, powerPreference: 'high-performance' });
    } catch {
        options.onTrouble?.('no_graphics');
        throw new Error('no_graphics');
    }
    renderer.toneMapping = CustomToneMapping; // light.js
    renderer.shadowMap.type = PCFShadowMap;
    renderer.shadowMap.autoUpdate = false;
    renderer.info.autoReset = false;
    renderer.debug.checkShaderErrors = Boolean(options.checks); // asking for errors waits for each program; the look tool does

    const scene = new Scene();
    const camera = new PerspectiveCamera(LENS, 1, 1, 400);
    const surfaces = stacked(createSurfaces()); // tower: the same materials for a whole house
    const light = createLight(renderer, scene, surfaces.shared);
    const ground = createGround(scene);
    const paper = scene.children.at(-1); // tower: put aside while the house is seen from outside
    const rooms = createRooms({ scene, surfaces });
    const furniture = createFurniture({ scene, surfaces, onTrouble: options.onTrouble });
    const marks = createMarks({ scene, colours: options.marks });
    const glow = createGlow({ scene });
    const mirror = createMirror(surfaces.shared);
    const rig = createRig();
    const veil = new Mesh(new PlaneGeometry(2, 2), new ShaderMaterial({
        transparent: true, depthTest: false, depthWrite: false, toneMapped: false, uniforms: { tone: { value: new Color() }, part: { value: 0 } },
        vertexShader: 'void main() { gl_Position = vec4(position.xy, 0.0, 1.0); }',
        fragmentShader: 'uniform vec3 tone; uniform float part; void main() { gl_FragColor = vec4(tone, part);\n#include <colorspace_fragment>\n}',
    }));
    veil.frustumCulled = false; veil.renderOrder = 100; veil.visible = false;
    scene.add(veil);

    const before = new Set();
    const after = new Set();
    const busy = new Set();
    const at_work = new Set(); // seats somebody works at
    const in_meeting = new Set(); // rooms a meeting is held in
    const burns = (when, key) => (when === 'work' ? at_work : in_meeting).has(key);
    let relit = false;
    const at = new Vector3();
    let world = null;
    let current = null;
    let next = null; // the floor that comes when the veil is closed
    let mood = options.light ?? 'light';
    let still = options.motion === 'still';
    let chosen = null;
    let followed = null;
    let gazed = null; // a place that was gone to: turned about it, one goes on looking over the walls before it
    let asked = options.quality ?? 'auto';
    let step = asked === 'auto' ? firstStep({ small: Math.min(screen.width, screen.height) < 600, cores: navigator.hardwareConcurrency, memory: navigator.deviceMemory, processor: drawsByItself(renderer.getContext()) }) : asked;
    let [asleep, lost, closed, wanted, stale] = [false, false, false, true, true];
    let [frame, last, took, drawn, since] = [0, 0, 0, 0, 0];
    let ringsStale = true;
    let pictured = !options.first;
    options.first?.then(() => { pictured = true; if (!closed) nearer(); });
    let [rest, chained, needed] = [0, false, 0]; // the rest between two pictures, whether this one followed the last at once, and how long it needed then
    let whole = false; // nothing is drawn before everything of the first picture is there: half a picture costs its programs twice
    let looked = { far: 0, x: 0, z: 0 };
    let rims = { top: 0, right: 0, bottom: 0, left: 0, ...options.rims }; // so much of the picture lies under the panels of the page: the house stands in what is left, sky and ground go on beneath them
    /** What is left of the picture: `{x, y, w, h}` in CSS pixels, never less than a third of it. */
    const free = () => {
        const [w, h] = [canvas.clientWidth || 16, canvas.clientHeight || 9];
        const [wide, high] = [Math.min(1, (w * 0.67) / Math.max(1, rims.left + rims.right)), Math.min(1, (h * 0.67) / Math.max(1, rims.top + rims.bottom))];
        return { x: rims.left * wide, y: rims.top * high, w: w - (rims.left + rims.right) * wide, h: h - (rims.top + rims.bottom) * high };
    };
    let hand = null; // arrange: whoever takes the taps while somebody arranges the floor
    let low = 0; // how far the walls are down for it, and how far they have to go
    let lowTo = 0;
    let unseen = false; // tower: the house was arranged meanwhile, and is built from outside when somebody goes there

    // tower: the house from outside. Its files come when somebody goes there; until then only this small memory of what it has to know.
    let tower = null;
    let towering = null;
    let place = null; // what was last told to onPlace
    let shadowed = 1; // how strong the shadows of the sun are on a floor
    const known = { marks: new Map() };
    let hour_ = null; // the hour in the office, once it is told
    const outside = () => Boolean(tower?.outside());
    const fetchTower = () => (towering ??= import('./tower/index.js').then(({ createTower }) => {
        if (closed) return;
        const next = createTower({ scene, surfaces, rooms, furniture, paper, sign: options.sign, colours: { ...COLOURS, ...options.marks }, invalidate });
        next.hour(hour_);
        next.setLight(mood);
        next.size(free(), canvas.clientWidth || 16, canvas.clientHeight || 9);
        if (world) next.setWorld(world, Math.max(0, world.floors.indexOf(current)));
        for (const id of at_work) next.work(id, true);
        for (const id of in_meeting) next.meeting(id, true);
        for (const [id, mark] of known.marks) next.mark(id, mark);
        tower = next;
    }).catch((error) => { towering = null; options.onTrouble?.('files_missing'); throw error; }));
    const tellPlace = () => {
        const now = outside() ? 'building' : (next ?? current)?.id ?? null;
        if (now === place) return;
        place = now;
        options.onPlace?.({ building: now === 'building', floor: now === 'building' ? null : now });
    };
    /** One looks over the wall that would stand before whoever is followed or chosen. */
    const seeOver = (place) => { const floor = world?.floors.find((f) => f.id === place.floor); rig.over_(floor && !outside() ? overWalls(floor, place, rig.want.turn, SHELF) : 0); };
    let starting = null; // the house is the first thing seen
    const wish = lastWish(); // where somebody asked to go: a way out that waited for its files is only gone if nothing else was asked for meanwhile
    async function goOutside(atOnce = still) {
        followed = null;
        const asked_for = wish();
        await fetchTower();
        if (closed || !world || !tower || !asked_for()) return;
        if (unseen) { unseen = false; tower.setWorld(world, Math.max(0, world.floors.indexOf(current))); }
        if (next) { stand(next); next = null; veil.material.uniforms.part.value = 0; }
        tower.out(world.floors.indexOf(current), atOnce || still);
        ringsStale = true;
        tellPlace();
    }
    /** From the street onto a floor: it is put on the stage at once, and the way there leads over it. */
    function goInside(floor) {
        stand(floor);
        tower.in(floor.index, still);
        rig.jump();
        tellPlace();
    }

    /** The room that is looked into from near: that of whoever or whatever is chosen. Its people alone carry signs then. */
    function nearRoom() {
        if (!chosen || !world || !current || next || tower?.on() || !rig.nearBy()) return null;
        const room = world.rooms.get(chosen);
        if (room) return room.floor === current.id ? room : null;
        const at = people().find((p) => p.id === chosen);
        return (at && current.rooms.find((r) => at.x >= r.x && at.x <= r.x + r.w && at.z >= r.z && at.z <= r.z + r.d)) ?? null;
    }
    /** Whose sign is drawn: from near only those of the room, and none that would lie half under a panel of the page. */
    function signed(id, m) {
        const room = near;
        if (!room || id === chosen) return true;
        if (m.x < room.x - 0.2 || m.x > room.x + room.w + 0.2 || m.z < room.z - 0.2 || m.z > room.z + room.d + 0.2) return false;
        const [p, open] = [project(m.floor, m.x, 1.9, m.z), free()];
        return p.x > open.x + 12 && p.x < open.x + open.w - 12 && p.y > open.y + 12 && p.y < open.y + open.h - 4;
    }
    let near = null;

    const watch = createWatch(step, (lower) => { step = lower; fitQuality(); });

    const goOn = () => { if (!frame && !asleep && !lost && !closed && !document.hidden) frame = requestAnimationFrame(draw); };
    const invalidate = () => { wanted = true; goOn(); };
    const recast = () => { stale = true; invalidate(); };

    function fitQuality() {
        const care = STEPS[step];
        const casts = care.shadow > 0;
        if (light.sun.castShadow !== casts) light.sun.castShadow = casts;
        renderer.shadowMap.enabled = casts;
        marks.strength(casts ? 1.1 : 1.2);
        surfaces.anisotropy(Math.min(care.grain, renderer.capabilities.getMaxAnisotropy()));
        if (!care.mirror) mirror.off();
        if (current && casts) light.over(current, care.shadow);
        size();
        nearer();
        recast();
    }
    /** The fine shapes: only once the whole first picture stands (`options.first`), so that they take no room on the line from what it needs. */
    const nearer = () => { if (pictured && STEPS[step].near < Infinity && furniture.has('plain') && !furniture.has('fine')) furniture.load('fine').then((yes) => { if (yes && !closed) { looked.far = 0; under(); tower?.stood(); recast(); } }); };

    function size() {
        const { clientWidth: w, clientHeight: h } = canvas;
        if (!w || !h) return;
        renderer.setPixelRatio(Math.min(globalThis.devicePixelRatio ?? 1, STEPS[step].dense));
        renderer.setSize(w, h, false);
        const open = free();
        marks.size(open.h * renderer.getPixelRatio(), renderer.getPixelRatio());
        camera.aspect = open.w / open.h;
        if (open.w === w && open.h === h) camera.clearViewOffset(); else camera.setViewOffset(open.w, open.h, -open.x, -open.y, w, h);
        rig.over(null, camera.aspect);
        tower?.size(open, w, h);
        if (!drawn) rig.jump();
        invalidate();
    }
    const watchSize = new ResizeObserver(size);
    watchSize.observe(canvas);

    function look() {
        const inTower = tower?.on(); // tower
        const now = inTower ? tower.pose({ ...rig.now, y: (current?.level ?? 0) + rig.now.y, lens: LENS }) : rig.now;
        const back = towards(now.turn, now.tilt);
        if (inTower) tower.aim(camera, now);
        else {
        const y = (current?.level ?? 0) + now.y;
        camera.position.set(now.x + back.x * now.far, y + back.y * now.far, now.z + back.z * now.far);
        camera.lookAt(now.x, y, now.z);
        const reach = current ? Math.hypot(current.width, current.depth) : 20;
        camera.near = Math.max(0.5, now.far - reach);
        camera.far = now.far + reach * 3;
        if (camera.fov !== LENS) camera.fov = LENS;
        camera.updateProjectionMatrix();
        camera.updateMatrixWorld();
        }
        const flat = Math.hypot(back.x, back.z) || 1;
        const eye = surfaces.shared.uEye.value;
        if (Math.abs(eye.x - back.x / flat) + Math.abs(eye.y - back.z / flat) > 1e-4) { eye.set(back.x / flat, back.z / flat); stale = true; furniture.turned(eye); glow.turned(eye); if (inTower) tower.stood(); }
        if (current && !inTower && (Math.abs(looked.far - now.far) > now.far * 0.04 || Math.hypot(looked.x - now.x, looked.z - now.z) > now.far * 0.03)) {
            looked = { far: now.far, x: now.x, z: now.z };
            const high = free().h * renderer.getPixelRatio();
            furniture.look((x, z) => rig.measure(high, camera.position.distanceTo(at.set(x, (current?.level ?? 0) + now.y, z))), STEPS[step].near);
        }
    }

    /** Whoever stands on the shown floor. */
    function people() {
        const own = rooms.floors.get(current?.id);
        const out = [];
        for (const o of own?.guests ?? []) if (o.userData.figure && o.visible) out.push({ id: o.userData.figure, x: o.position.x, y: o.position.y, z: o.position.z });
        return out;
    }

    function draw(time) {
        frame = 0;
        clearTimeout(rest);
        if (asleep || lost || closed) return;
        const flowing = last > 0;
        const dt = Math.min(0.1, flowing ? (time - last) / 1000 : 0.016);
        if (flowing && chained) needed = time - last;
        if (flowing && chained && asked === 'auto') watch.saw(time - last);
        const began = performance.now();
        for (const fn of before) fn(dt);
        if (followed) {
            const place = followed();
            if (place) { if (place.floor && place.floor !== (next ?? current)?.id) { show(place.floor); tellPlace(); } seeOver(place); rig.near(place); }
        }
        const passing = tower?.step(dt); // tower
        if (passing?.done) { looked.far = 0; under(); stale = true; ringsStale = true; }
        const sinks = lowers(dt);
        const deep = tower?.on() ? 0 : still ? shadowed : Math.min(shadowed, light.sun.shadow.intensity + dt * 2.5); // the sun's shadows come softly once the floor lies open
        const dawns = deep !== light.sun.shadow.intensity;
        light.sun.shadow.intensity = deep;
        const moving = rig.step(dt) || passing?.moving || dawns;
        const veiled = lift(dt);
        const here = people();
        const own = rooms.floors.get(current?.id);
        const opening = rooms.entrance(own, here, dt);
        if (opening) stale = true;
        look();
        if (relit) { relit = false; light_(); }
        if (whole && world && canvas.clientWidth) {
            marks.people(here);
            const was = near;
            near = nearRoom();
            if (ringsStale || chosen || near !== was) { marks.rings(tower?.on() ? null : current.id, chosen, tower?.on() ? null : here.find((p) => p.id === chosen), signed); ringsStale = false; }
            const care = STEPS[step];
            const all = outside() && tower.part() === 0; // tower: the lamps of every floor have their halo while the house stands whole
            if (all !== haloed) { haloed = all; halos(); glow.strength(light.mood().halo * (all ? 0.45 : 1)); } // from the street a lamp is a point, not a disc
            if (tower?.on()) { stale = false; mirror.off(); } // tower: under a roof nothing throws the sun's shadow; it is reckoned
            if (care.shadow && !tower?.on() && (stale || (busy.size && (since += 1) >= care.rest))) { renderer.shadowMap.needsUpdate = true; stale = false; since = 0; }
            renderer.info.reset();
            if (care.mirror && !tower?.on()) mirror.draw(renderer, scene, camera, current.level, [ground.sheet, ...own.flat, ...marks.flat()]);
            renderer.render(scene, camera);
            drawn += 1;
            wanted = false;
            for (const fn of after) fn();
        }
        took = took ? took * 0.9 + (performance.now() - began) * 0.1 : performance.now() - began;
        const goesOn = busy.size || moving || veiled || opening || sinks || wanted;
        last = goesOn ? time : 0;
        // Every second picture follows at once, so that a machine that has caught up is seen to have done so.
        const pause = chained && busy.size === 1 && busy.has('motion') && !moving && !veiled && !opening && !sinks && !wanted ? restAfter(step, needed) : 0;
        chained = pause === 0 && Boolean(goesOn);
        if (pause) { cancelAnimationFrame(frame); frame = 0; rest = setTimeout(goOn, pause); } else if (goesOn && !frame && !document.hidden) frame = requestAnimationFrame(draw);
    }

    /** The walls on their way down, or up again. */
    function lowers(dt) {
        const to = outside() ? 0 : lowTo;
        if (low === to) return false;
        low = still ? to : low < to ? Math.min(to, low + dt / 0.55) : Math.max(to, low - dt / 0.55);
        const eased = low * low * (3 - 2 * low);
        surfaces.shared.uLow.value = eased;
        furniture.low(eased);
        glow.low(eased);
        stale = true;
        return true;
    }

    /** The veil between two floors. */
    function lift(dt) {
        const part = veil.material.uniforms.part;
        if (next) {
            part.value = still ? 1 : Math.min(1, part.value + dt / VEIL);
            if (part.value >= 1) { stand(next); next = null; rig.jump(); }
        } else if (part.value > 0) {
            part.value = still ? 0 : Math.max(0, part.value - dt / VEIL);
        }
        veil.visible = part.value > 0;
        return Boolean(next) || part.value > 0;
    }

    let haloed = false;
    /** The soft light around the lamps: of the floor one is on, or of the whole house from outside. */
    function halos() {
        const of = haloed ? world.floors : [current];
        glow.under(of.flatMap((f) => rooms.floors.get(f.id).map().lamps.map((l) => ({ ...l, y: l.y + f.level }))), 0);
        glow.light(burns);
    }

    function stand(floor) {
        current = floor;
        for (const [id, own] of rooms.floors) own.group.visible = id === floor.id;
        const { texture, plan } = rooms.floors.get(floor.id).map();
        surfaces.shared.uMap.value = texture;
        surfaces.shared.uPlan.value.set(plan.x, plan.z, 1 / plan.w, 1 / plan.d);
        surfaces.shared.uHouse.value.set(floor.width / 2, floor.depth / 2, floor.width / 2, floor.depth / 2);
        halos();
        light_();
        surfaces.shared.uLevel.value = floor.level;
        furniture.show(floor.id);
        under();
        tower?.stood(); // tower: seen from outside every floor stays
        ground.under(floor);
        light.over(floor, STEPS[step].shadow || 1024);
        looked.far = 0;
        const room = world.rooms.get(chosen);
        marks.room(room?.floor === floor.id ? room : null, floor.level);
        ringsStale = true;
        recast();
    }
    /** What burns only for somebody: the map of the floor, the lamps and the screens. */
    function light_() {
        rooms.floors.get(current?.id)?.map().light(burns);
        glow.light(burns);
        furniture.light(burns);
    }
    const switch_ = (set, key, yes) => { if (set.has(key) === Boolean(yes)) return; if (yes) set.add(key); else set.delete(key); relit = true; invalidate(); };
    const under = () => { if (current) marks.under(furniture.standing(), current.level); };

    function show(id) {
        const floor = world?.floors.find((f) => f.id === id);
        if (!floor || floor === (next ?? current)) return false;
        rig.over(floor);
        if (!current || !drawn || asleep) { stand(floor); return true; }
        next = floor === current ? null : floor;
        invalidate();
        return true;
    }

    function paint() {
        light.set(mood);
        shadowed = light.sun.shadow.intensity;
        tower?.setLight(mood);
        const { ground: tone, under: strong, wall, pane, halo, spill } = light.mood();
        renderer.setClearColor(tone, 1);
        ground.tone(tone, strong, spill);
        glow.strength(halo * (haloed ? 0.45 : 1));
        veil.material.uniforms.tone.value.set(tone);
        surfaces.materials.wall.color.set(wall);
        surfaces.materials.pane.emissive.set(pane);
        recast();
    }

    /** How high the head of somebody reaches: lower where there is a chair. */
    const reaches = ({ floor, x, z }) => { for (const s of world?.seats.values() ?? []) if (s.floor === floor && s.kind !== 'stand' && Math.abs(s.x - x) < 0.3 && Math.abs(s.z - z) < 0.3) return 1.5; return 1.8; };

    const project = (floorId, x, y, z) => {
        const level = world?.floors.find((f) => f.id === floorId)?.level ?? 0;
        at.set(x, level + y, z);
        const far = at.distanceTo(camera.position);
        at.project(camera);
        const seen = (tower?.on() || (floorId === current?.id && !next)) && Math.abs(at.x) <= 1 && Math.abs(at.y) <= 1 && at.z < 1;
        return { x: ((at.x + 1) / 2) * canvas.clientWidth, y: ((1 - at.y) / 2) * canvas.clientHeight, seen, far };
    };

    const ray = new Raycaster();
    const sheet = new Plane(new Vector3(0, 1, 0), 0);
    const rayTo = (clientX, clientY) => {
        const r = canvas.getBoundingClientRect();
        ray.setFromCamera(new Vector2(((clientX - r.left) / r.width) * 2 - 1, 1 - ((clientY - r.top) / r.height) * 2), camera);
        return ray.ray;
    };
    const under_ = (clientX, clientY, y = 0) => {
        rayTo(clientX, clientY);
        if (outside()) return tower.front(ray.ray); // tower: nearer to the point of the front one means
        sheet.constant = -((current?.level ?? 0) + y);
        return ray.ray.intersectPlane(sheet, new Vector3());
    };

    /** Whoever is nearest to the pointer, then the room under it. A finger is told by `coarse`: it means more than it covers. */
    function pick(clientX, clientY, coarse = false) {
        if (!current) return null;
        if (outside()) { const floor = tower.under(rayTo(clientX, clientY)); return floor ? { kind: 'floor', id: floor.id } : null; } // tower
        const r = canvas.getBoundingClientRect();
        const [px, py] = [clientX - r.left, clientY - r.top];
        let best = null;
        for (const p of people()) {
            const foot = project(current.id, p.x, p.y + 0.1, p.z);
            const head = project(current.id, p.x, p.y + TALL, p.z);
            const [dx, dy] = [head.x - foot.x, head.y - foot.y];
            const t = Math.min(1, Math.max(0, ((px - foot.x) * dx + (py - foot.y) * dy) / (dx * dx + dy * dy || 1)));
            const off = Math.hypot(px - foot.x - dx * t, py - foot.y - dy * t);
            const wide = Math.max(rig.measure(free().h, foot.far) * 0.3, coarse ? 24 : 8);
            if (off <= wide && (!best || off / wide + foot.far * 0.002 < best.score)) best = { id: p.id, score: off / wide + foot.far * 0.002 };
        }
        if (best) return { kind: 'figure', id: best.id };
        for (const y of [0, 1]) {
            const spot = under_(clientX, clientY, y);
            const room = spot && current.rooms.find((o) => spot.x >= o.x && spot.x <= o.x + o.w && spot.z >= o.z && spot.z <= o.z + o.d);
            if (room) return { kind: 'room', id: room.id };
        }
        return null;
    }

    const boxOf = (r) => ({ x1: r.x, z1: r.z, x2: r.x + r.w, z2: r.z + r.d, y1: 0, y2: 1.6 });
    const seen = (fn) => (...what) => { fn(...what); if (still) { rig.jump(); tower?.street()?.jump(); } invalidate(); };
    const view = {
        // tower: Home on a floor that is whole already leads out of the house; in the street the same keys go around it
        home: seen(() => { if (outside()) { tower.street().home(); return; } if (world?.floors.length && !hand && !followed && rig.whole()) { goOutside().catch(() => {}); return; } followed = gazed = null; wish(); rig.home(); }),
        fit: seen(() => { if (outside()) { tower.street().fit(); return; } followed = gazed = null; rig.fit(); }),
        zoomBy: seen((n, point) => (outside() ? tower.street().zoomBy(n, point) : rig.zoomBy(n, followed ? null : point))),
        turnBy: seen((degrees, tilt) => { if (outside()) { tower.street().turnBy(degrees, tilt); return; } rig.turnBy(degrees, tilt); if (gazed) seeOver(gazed); }),
        moveBy: seen((x, z) => { if (outside()) { tower.street().moveBy(x, z); return; } followed = gazed = null; rig.moveBy(x, z); }),
        goTo: seen(({ building, floor, room, point } = {}) => {
            if (building) { if (!outside()) goOutside().catch(() => {}); return; }
            followed = gazed = null;
            const r = room ? world?.rooms.get(room) : null;
            const id = r?.floor ?? floor ?? point?.floor;
            if (id) wish();
            const entered = outside() ? world.floors.find((f) => f.id === id) : null; // tower
            if (entered) { rig.over(entered); rig.home(); }
            const changed = entered ? true : id ? show(id) : false;
            if (r) rig.goTo(boxOf(r), Math.min(rig.want.tilt, ROOM));
            else if (point) { gazed = point; rig.near(point, 11); seeOver(point); }
            else if (changed || floor) rig.home();
            if (entered) goInside(entered); else if (id) tellPlace();
        }),
        follow: seen((fn) => { followed = fn; gazed = null; const place = fn?.(); if (place) { wish(); if (outside()) view.goTo({ point: place }); followed = fn; rig.near(place, Math.min(rig.want.far, 13)); tellPlace(); } }),
        floor: () => (next ?? current)?.id,
        look: () => (outside() ? { turn: tower.street().want.turn, tilt: 90 } : { turn: rig.want.turn, tilt: rig.want.tilt }),
    };

    const hush = listen(canvas, {
        view, under: under_, reach: () => (outside() ? 40 / Math.max(1, canvas.clientWidth) : 1 / rig.measure(Math.max(1, free().h))),
        onTap: (e) => hand && !outside() ? hand.tap(e) : options.onPick?.(pick(e.clientX, e.clientY, e.pointerType !== 'mouse')),
        onHover: (e) => { if (outside()) { const floor = e && tower.under(rayTo(e.clientX, e.clientY)); tower.hover(floor?.index); canvas.style.cursor = floor ? 'pointer' : ''; } else if (hand) { hand.hover(e); return; } else if (tower) canvas.style.cursor = ''; if (options.onHover) options.onHover(e ? pick(e.clientX, e.clientY) : null); },
        floor(n) {
            if (outside()) { // tower: the keys go from floor to floor along the front, Enter goes in
                const k = Math.min(world.floors.length - 1, Math.max(0, (tower.hovered() ?? (n > 0 ? -1 : world.floors.length)) + n));
                tower.hover(k);
                options.onHover?.({ kind: 'floor', id: world.floors[k].id });
                return;
            }
            const k = world?.floors.indexOf(next ?? current) ?? -1; const f = world?.floors[k + n]; if (f) view.goTo({ floor: f.id });
        },
    });

    const onEnter = (e) => { // tower
        const floor = e.key === 'Enter' && outside() && !e.repeat ? world.floors[tower.hovered() ?? -1] : null;
        if (floor) { e.preventDefault(); options.onPick?.({ kind: 'floor', id: floor.id }); }
    };
    canvas.addEventListener('keydown', onEnter);
    const onLost = (e) => { e.preventDefault(); lost = true; cancelAnimationFrame(frame); frame = 0; last = 0; if (!closed) options.onTrouble?.('lost'); };
    const onBack = () => { if (closed) return; lost = false; mirror.renew(); light.renew(); tower?.renew(); recast(); options.onTrouble?.('back'); };
    canvas.addEventListener('webglcontextlost', onLost);
    canvas.addEventListener('webglcontextrestored', onBack);
    const onHidden = () => { last = 0; if (document.hidden) { cancelAnimationFrame(frame); frame = 0; } else invalidate(); };
    document.addEventListener('visibilitychange', onHidden);

    const loaded = Promise.all([surfaces.load(1, options.onTrouble), marks.load(options.onTrouble), furniture.load('plain')]).then(() => { if (!closed) { under(); tower?.stood(); fitQuality(); } });
    paint();
    fitQuality();

    /**
     * What the graphics need to know of every material, asked for at once and worked out beside the page, which stays
     * answerable meanwhile. Only then is the first picture drawn. Whoever comes late, because the line is slow, comes into
     * rooms that stand already.
     */
    const programs = () => (renderer.extensions.has('KHR_parallel_shader_compile') ? renderer.compileAsync(scene, camera).catch(() => {}) : renderer.compile(scene, camera));
    let warming = null;
    function warm() {
        return (warming ??= (async () => {
            if (closed || !world) return;
            look();
            marks.people(people());
            await Promise.race([programs(), new Promise((done) => { setTimeout(done, PATIENT); })]);
            if (closed) return;
            whole = true;
            recast();
        })());
    }
    loaded.then(() => setTimeout(() => { if (!closed && world) warm(); }, LATE));

    return {
        /** Resolves when everything stands that the first picture needs. */
        ready: () => loaded.then(() => starting).then(warm),
        setWorld(nextWorld) {
            const [was, first] = [current?.id, !world];
            world = nextWorld;
            next = null;
            veil.material.uniforms.part.value = 0;
            rooms.setWorld(world, (own) => {
                own.group.addEventListener('childadded', ({ child }) => {
                    child.traverse((o) => { if (o.isMesh) for (const m of [o.material].flat()) if (m?.isMeshStandardMaterial) surfaces.lit(m); });
                    recast();
                });
                own.group.addEventListener('childremoved', recast);
            });
            furniture.setWorld(world, new Map([...rooms.floors].map(([id, own]) => [id, own.windows])));
            const floor = world.floors.find((f) => f.id === (first ? options.start?.floor : was)) ?? world.floors[0];
            rig.over(floor);
            if (first) rig.jump();
            stand(floor);
            if (hand && !tower?.on()) unseen = Boolean(tower); else tower?.setWorld(world, floor.index); // tower
            if (first && options.start?.building) starting = goOutside(true).catch(() => tellPlace()); else if (!towering || tower) tellPlace();
        },
        group: (id) => rooms.floors.get(id)?.group,
        /** Lets a material that is not from here take part in the light of the rooms. Done by itself for whoever is added to a floor. */
        lit: (material) => surfaces.lit(material),
        onFrame(fn) { before.add(fn); return () => before.delete(fn); },
        onDrawn(fn) { after.add(fn); return () => after.delete(fn); },
        busy(key, yes) { if (yes) busy.add(key); else busy.delete(key); if (yes) invalidate(); },
        invalidate,
        seen(floorId, x, z) { const p = project(floorId, x, 1, z); return { seen: p.seen, px: rig.measure(free().h * renderer.getPixelRatio(), p.far) * (tower?.on() ? 0.6 : 1) }; }, // tower: behind the glass of the house a plainer figure is enough
        project, pick,
        select(id) {
            chosen = id;
            const room = world?.rooms.get(id);
            marks.room(room && room.floor === current?.id ? room : null, current?.level ?? 0);
            ringsStale = true;
            invalidate();
        },
        mark(id, what) { marks.mark(id, what && { ...what, high: what.high ?? reaches(what) }); if (what) known.marks.set(id, what.mark); else known.marks.delete(id); tower?.mark(id, what?.mark); ringsStale = true; invalidate(); },
        shown: () => (tower?.on() ? world.floors.map((f) => f.id) : current ? [(next ?? current).id] : []),
        /** Where the lines to the plates of the floors begin; empty while the house is not seen. */
        floorSpots: () => (outside() ? tower.spots(free()) : []),
        /** So much of the picture lies under the panels of the page, in CSS pixels; the house glides into what is left. */
        setRims(next) { if (['top', 'right', 'bottom', 'left'].every((side) => (next[side] ?? 0) === rims[side])) return; rims = { top: 0, right: 0, bottom: 0, left: 0, ...next }; size(); if (still) { rig.jump(); tower?.street()?.jump(); } },
        /** How high the head of whoever is there reaches. Their sign stands a little above it. */
        reaches,
        /** The room one looks into from near, or null where the whole floor or the house is seen. */
        near: () => near?.id ?? null,
        tower: () => tower, // for the look tool and tests
        door(id, part) { if (rooms.door(id, part)) recast(); },
        lift(floorId, part) { if (rooms.lift(floorId, part)) recast(); },
        /**
         * Somebody arranges the shown floor: the walls go down, one looks from further above, and taps and hovering come to
         * `taps` (`{tap(e), hover(e|null)}`); null: all as before.
         */
        arranges(taps) {
            hand = taps;
            lowTo = taps ? 1 : 0;
            rig.lean(taps ? ARRANGING : null);
            if (still) rig.jump();
            invalidate();
        },
        /** The walls up again for a look, while somebody arranges. */
        raises(yes) { lowTo = yes || !hand ? 0 : 1; rig.lean(yes || !hand ? null : ARRANGING); if (still) rig.jump(); invalidate(); },
        /** Draws what belongs to a piece where it is held: `where(pose)`; null: in its place again. */
        carry(piece, where) { for (const t of furniture.carry(piece, where)) marks.shadeOf(t); recast(); },
        ray: (clientX, clientY) => { const r = rayTo(clientX, clientY); const y = r.origin.y - (current?.level ?? 0); return { x: r.origin.x, y, z: r.origin.z, dx: r.direction.x, dy: r.direction.y, dz: r.direction.z }; },
        measure: () => rig.measure(Math.max(1, free().h)),
        outside,
        chair(seatId, place) { const t = furniture.chair(seatId, place); if (t && t.floor === current?.id) { marks.shadeOf(t); recast(); } },
        /** The screens and the lamp of a place, and the light and the screen of a meeting room: only while somebody works there, or a meeting is held. */
        work(seatId, yes) { switch_(at_work, seatId, yes); tower?.work(seatId, yes); },
        meeting(roomId, yes) { switch_(in_meeting, roomId, yes); tower?.meeting(roomId, yes); },
        /** Folders in the trays, cards on the boards: counts of records, by the id of the piece. */
        counts(list) { furniture.counts(list ?? {}); recast(); },
        setHour(hour) { hour_ = hour ?? null; light.hour(hour_); tower?.hour(hour_); recast(); },
        setLight(name) { if (name !== mood) { mood = name; paint(); } },
        setMotion(motion) { still = motion === 'still'; },
        setQuality(quality) { asked = quality; if (quality !== 'auto') step = quality; watch.restart(step); fitQuality(); },
        quality: () => step,
        view,
        pause() { asleep = true; last = 0; cancelAnimationFrame(frame); frame = 0; },
        resume() { asleep = false; invalidate(); },
        stats: () => ({
            frame_ms: took, frames: drawn, draws: renderer.info.render.calls, triangles: renderer.info.render.triangles,
            geometries: renderer.info.memory.geometries, textures: renderer.info.memory.textures, bytes: bytesOfRooms(),
        }),
        close() {
            if (closed) return;
            closed = true;
            cancelAnimationFrame(frame);
            clearTimeout(rest);
            hush();
            watchSize.disconnect();
            canvas.removeEventListener('webglcontextlost', onLost);
            canvas.removeEventListener('webglcontextrestored', onBack);
            document.removeEventListener('visibilitychange', onHidden);
            before.clear(); after.clear(); busy.clear();
            canvas.removeEventListener('keydown', onEnter);
            tower?.close();
            for (const part of [furniture, rooms, marks, glow, mirror, ground, light, surfaces]) part.close();
            veil.geometry.dispose(); veil.material.dispose();
            renderer.renderLists.dispose();
            renderer.dispose();
            // A browser holds few drawings at a time. One whose canvas is gone is let go at once, one that stays can be opened again.
            setTimeout(() => { if (!canvas.isConnected) renderer.forceContextLoss(); }, 0);
        },
        canvas, scene, camera, renderer, // for the look tool and the tests of this folder only
    };
}

/** What has come over the line for the rooms so far. */
function bytesOfRooms() {
    return fileNames().filter((name) => name.startsWith('rooms/')).reduce((sum, name) => {
        const [entry] = performance.getEntriesByName(new URL(fileOf(name), location.href).href);
        return sum + (entry?.decodedBodySize ?? 0);
    }, 0);
}
