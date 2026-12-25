/** The picture: rooms, furniture, light and camera. What it promises to its neighbours stands in ../README.md. */
import { Color, Mesh, CustomToneMapping, PCFShadowMap, PerspectiveCamera, PlaneGeometry, Raycaster, Plane, Scene, ShaderMaterial, Vector2, Vector3, WebGLRenderer } from 'three';
import { fileNames, fileOf } from '../files.js';
import { createFurniture } from './furniture.js';
import { createGlow } from './glow.js';
import { listen } from './gestures.js';
import { createLight } from './light.js';
import { createMarks } from './marks.js';
import { createMirror } from './mirror.js';
import { createRig, LENS, ROOM, towards } from './camera.js';
import { createWatch, firstStep, STEPS } from './quality.js';
import { createGround, createRooms } from './rooms.js';
import { createSurfaces } from './surfaces.js';

const VEIL = 0.2; // seconds the picture takes to go, and again to come, between two floors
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

    const scene = new Scene();
    const camera = new PerspectiveCamera(LENS, 1, 1, 400);
    const surfaces = createSurfaces();
    const light = createLight(renderer, scene, surfaces.shared);
    const ground = createGround(scene);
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
    let asked = options.quality ?? 'auto';
    let step = asked === 'auto' ? firstStep({ small: Math.min(screen.width, screen.height) < 600, cores: navigator.hardwareConcurrency, memory: navigator.deviceMemory }) : asked;
    let [asleep, lost, closed, wanted, stale] = [false, false, false, true, true];
    let [frame, last, took, drawn, since] = [0, 0, 0, 0, 0];
    let ringsStale = true;
    let looked = { far: 0, x: 0, z: 0 };

    const watch = createWatch(step, (lower) => { step = lower; fitQuality(); });

    const invalidate = () => { wanted = true; if (!frame && !asleep && !lost && !closed) frame = requestAnimationFrame(draw); };
    const recast = () => { stale = true; invalidate(); };

    function fitQuality() {
        const care = STEPS[step];
        const casts = care.shadow > 0;
        if (light.sun.castShadow !== casts) light.sun.castShadow = casts;
        renderer.shadowMap.enabled = casts;
        marks.strength(casts ? 0.8 : 0.95);
        surfaces.anisotropy(Math.min(care.grain, renderer.capabilities.getMaxAnisotropy()));
        if (!care.mirror) mirror.off();
        if (current && casts) light.over(current, care.shadow);
        size();
        nearer();
        recast();
    }
    const nearer = () => { if (STEPS[step].near < Infinity && furniture.has('plain') && !furniture.has('fine')) furniture.load('fine').then((yes) => { if (yes && !closed) { looked.far = 0; under(); recast(); } }); };

    function size() {
        const { clientWidth: w, clientHeight: h } = canvas;
        if (!w || !h) return;
        renderer.setPixelRatio(Math.min(globalThis.devicePixelRatio ?? 1, STEPS[step].dense));
        renderer.setSize(w, h, false);
        marks.size(h * renderer.getPixelRatio(), renderer.getPixelRatio());
        camera.aspect = w / h;
        rig.over(null, camera.aspect);
        if (!drawn) rig.jump();
        invalidate();
    }
    const watchSize = new ResizeObserver(size);
    watchSize.observe(canvas);

    function look() {
        const { now } = rig;
        const back = towards(now.turn, now.tilt);
        const y = (current?.level ?? 0) + now.y;
        camera.position.set(now.x + back.x * now.far, y + back.y * now.far, now.z + back.z * now.far);
        camera.lookAt(now.x, y, now.z);
        const reach = current ? Math.hypot(current.width, current.depth) : 20;
        camera.near = Math.max(0.5, now.far - reach);
        camera.far = now.far + reach * 3;
        camera.updateProjectionMatrix();
        camera.updateMatrixWorld();
        const flat = Math.hypot(back.x, back.z) || 1;
        const eye = surfaces.shared.uEye.value;
        if (Math.abs(eye.x - back.x / flat) + Math.abs(eye.y - back.z / flat) > 1e-4) { eye.set(back.x / flat, back.z / flat); stale = true; furniture.turned(eye); glow.turned(eye); }
        if (current && (Math.abs(looked.far - now.far) > now.far * 0.04 || Math.hypot(looked.x - now.x, looked.z - now.z) > now.far * 0.03)) {
            looked = { far: now.far, x: now.x, z: now.z };
            const high = canvas.clientHeight * renderer.getPixelRatio();
            furniture.look((x, z) => rig.measure(high, camera.position.distanceTo(at.set(x, y, z))), STEPS[step].near);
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
        if (asleep || lost || closed) return;
        const flowing = last > 0;
        const dt = Math.min(0.1, flowing ? (time - last) / 1000 : 0.016);
        if (flowing && asked === 'auto') watch.saw(time - last);
        const began = performance.now();
        for (const fn of before) fn(dt);
        if (followed) {
            const place = followed();
            if (place) { if (place.floor && place.floor !== (next ?? current)?.id) show(place.floor); rig.near(place); }
        }
        const moving = rig.step(dt);
        const veiled = lift(dt);
        const here = people();
        const own = rooms.floors.get(current?.id);
        const opening = rooms.entrance(own, here, dt);
        if (opening) stale = true;
        look();
        if (relit) { relit = false; light_(); }
        if (world && canvas.clientWidth) {
            marks.people(here);
            if (ringsStale || chosen) { marks.rings(current.id, chosen, here.find((p) => p.id === chosen)); ringsStale = false; }
            const care = STEPS[step];
            if (care.shadow && (stale || (busy.size && (since += 1) >= care.rest))) { renderer.shadowMap.needsUpdate = true; stale = false; since = 0; }
            renderer.info.reset();
            if (care.mirror) mirror.draw(renderer, scene, camera, current.level, [ground.sheet, ...own.flat, ...marks.flat()]);
            renderer.render(scene, camera);
            drawn += 1;
            wanted = false;
            for (const fn of after) fn();
        }
        took = took ? took * 0.9 + (performance.now() - began) * 0.1 : performance.now() - began;
        const goesOn = busy.size || moving || veiled || opening || wanted;
        last = goesOn ? time : 0;
        if (goesOn && !frame) frame = requestAnimationFrame(draw);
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

    function stand(floor) {
        current = floor;
        for (const [id, own] of rooms.floors) own.group.visible = id === floor.id;
        const { texture, plan, lamps } = rooms.floors.get(floor.id).map();
        surfaces.shared.uMap.value = texture;
        surfaces.shared.uPlan.value.set(plan.x, plan.z, 1 / plan.w, 1 / plan.d);
        surfaces.shared.uHouse.value.set(floor.width / 2, floor.depth / 2, floor.width / 2, floor.depth / 2);
        glow.under(lamps, floor.level);
        light_();
        surfaces.shared.uLevel.value = floor.level;
        furniture.show(floor.id);
        under();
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
        const { ground: tone, under: strong, wall, pane, halo, spill } = light.mood();
        renderer.setClearColor(tone, 1);
        ground.tone(tone, strong, spill);
        glow.strength(halo);
        veil.material.uniforms.tone.value.set(tone);
        surfaces.materials.wall.color.set(wall);
        surfaces.materials.pane.emissive.set(pane);
        recast();
    }

    /** How high the head of somebody reaches: lower where there is a chair. */
    const reaches = ({ floor, x, z }) => { for (const s of world?.seats.values() ?? []) if (s.floor === floor && s.kind !== 'stand' && Math.abs(s.x - x) < 0.3 && Math.abs(s.z - z) < 0.3) return 1.36; return 1.78; };

    const project = (floorId, x, y, z) => {
        const level = world?.floors.find((f) => f.id === floorId)?.level ?? 0;
        at.set(x, level + y, z);
        const far = at.distanceTo(camera.position);
        at.project(camera);
        const seen = floorId === current?.id && !next && Math.abs(at.x) <= 1 && Math.abs(at.y) <= 1 && at.z < 1;
        return { x: ((at.x + 1) / 2) * canvas.clientWidth, y: ((1 - at.y) / 2) * canvas.clientHeight, seen, far };
    };

    const ray = new Raycaster();
    const sheet = new Plane(new Vector3(0, 1, 0), 0);
    const under_ = (clientX, clientY, y = 0) => {
        const r = canvas.getBoundingClientRect();
        ray.setFromCamera(new Vector2(((clientX - r.left) / r.width) * 2 - 1, 1 - ((clientY - r.top) / r.height) * 2), camera);
        sheet.constant = -((current?.level ?? 0) + y);
        return ray.ray.intersectPlane(sheet, new Vector3());
    };

    /** Whoever is nearest to the pointer, then the room under it. A finger is told by `coarse`: it means more than it covers. */
    function pick(clientX, clientY, coarse = false) {
        if (!current) return null;
        const r = canvas.getBoundingClientRect();
        const [px, py] = [clientX - r.left, clientY - r.top];
        let best = null;
        for (const p of people()) {
            const foot = project(current.id, p.x, p.y + 0.1, p.z);
            const head = project(current.id, p.x, p.y + TALL, p.z);
            const [dx, dy] = [head.x - foot.x, head.y - foot.y];
            const t = Math.min(1, Math.max(0, ((px - foot.x) * dx + (py - foot.y) * dy) / (dx * dx + dy * dy || 1)));
            const off = Math.hypot(px - foot.x - dx * t, py - foot.y - dy * t);
            const wide = Math.max(rig.measure(canvas.clientHeight, foot.far) * 0.3, coarse ? 24 : 8);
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
    const seen = (fn) => (...what) => { fn(...what); if (still) rig.jump(); invalidate(); };
    const view = {
        home: seen(() => { followed = null; rig.home(); }),
        fit: seen(() => { followed = null; rig.fit(); }),
        zoomBy: seen((n, point) => rig.zoomBy(n, followed ? null : point)),
        turnBy: seen((degrees, tilt) => rig.turnBy(degrees, tilt)),
        moveBy: seen((x, z) => { followed = null; rig.moveBy(x, z); }),
        goTo: seen(({ floor, room, point } = {}) => {
            followed = null;
            const r = room ? world?.rooms.get(room) : null;
            const id = r?.floor ?? floor ?? point?.floor;
            const changed = id ? show(id) : false;
            if (r) rig.goTo(boxOf(r), Math.min(rig.want.tilt, ROOM));
            else if (point) rig.near(point, 11);
            else if (changed || floor) rig.home();
        }),
        follow: seen((fn) => { followed = fn; const place = fn?.(); if (place) rig.near(place, Math.min(rig.want.far, 13)); }),
        floor: () => (next ?? current)?.id,
        look: () => ({ turn: rig.want.turn, tilt: rig.want.tilt }),
    };

    const hush = listen(canvas, {
        view, under: under_, reach: () => 1 / rig.measure(Math.max(1, canvas.clientHeight)),
        onTap: (e) => options.onPick?.(pick(e.clientX, e.clientY, e.pointerType !== 'mouse')),
        onHover: (e) => { if (options.onHover) options.onHover(e ? pick(e.clientX, e.clientY) : null); },
        floor(n) { const k = world?.floors.indexOf(next ?? current) ?? -1; const f = world?.floors[k + n]; if (f) view.goTo({ floor: f.id }); },
    });

    const onLost = (e) => { e.preventDefault(); lost = true; cancelAnimationFrame(frame); frame = 0; last = 0; if (!closed) options.onTrouble?.('lost'); };
    const onBack = () => { if (closed) return; lost = false; mirror.renew(); light.renew(); recast(); options.onTrouble?.('back'); };
    canvas.addEventListener('webglcontextlost', onLost);
    canvas.addEventListener('webglcontextrestored', onBack);
    const onHidden = () => { last = 0; if (document.hidden) { cancelAnimationFrame(frame); frame = 0; } else invalidate(); };
    document.addEventListener('visibilitychange', onHidden);

    const loaded = Promise.all([surfaces.load(1, options.onTrouble), marks.load(options.onTrouble), furniture.load('plain')]).then(() => { if (!closed) { under(); fitQuality(); } });
    paint();
    fitQuality();

    return {
        /** Resolves when everything stands that the first picture needs. */
        ready: () => loaded,
        setWorld(nextWorld) {
            const [was, first] = [current?.id, !world];
            world = nextWorld;
            next = null;
            veil.material.uniforms.part.value = 0;
            rooms.setWorld(world);
            for (const own of rooms.floors.values()) {
                own.group.addEventListener('childadded', ({ child }) => {
                    child.traverse((o) => { if (o.isMesh) for (const m of [o.material].flat()) if (m?.isMeshStandardMaterial) surfaces.lit(m); });
                    recast();
                });
                own.group.addEventListener('childremoved', recast);
            }
            furniture.setWorld(world, new Map([...rooms.floors].map(([id, own]) => [id, own.windows])));
            const floor = world.floors.find((f) => f.id === was) ?? world.floors[0];
            rig.over(floor);
            if (first) rig.jump();
            stand(floor);
        },
        group: (id) => rooms.floors.get(id)?.group,
        /** Lets a material that is not from here take part in the light of the rooms. Done by itself for whoever is added to a floor. */
        lit: (material) => surfaces.lit(material),
        onFrame(fn) { before.add(fn); return () => before.delete(fn); },
        onDrawn(fn) { after.add(fn); return () => after.delete(fn); },
        busy(key, yes) { if (yes) busy.add(key); else busy.delete(key); if (yes) invalidate(); },
        invalidate,
        seen(floorId, x, z) { const p = project(floorId, x, 1, z); return { seen: p.seen, px: rig.measure(canvas.clientHeight * renderer.getPixelRatio(), p.far) }; },
        project, pick,
        select(id) {
            chosen = id;
            const room = world?.rooms.get(id);
            marks.room(room && room.floor === current?.id ? room : null, current?.level ?? 0);
            ringsStale = true;
            invalidate();
        },
        mark(id, what) { marks.mark(id, what && { ...what, high: what.high ?? reaches(what) }); ringsStale = true; invalidate(); },
        door(id, part) { if (rooms.door(id, part)) recast(); },
        lift(floorId, part) { if (rooms.lift(floorId, part)) recast(); },
        chair(seatId, place) { const t = furniture.chair(seatId, place); if (t && t.floor === current?.id) { marks.shadeOf(t); recast(); } },
        /** The screens and the lamp of a place, and the light and the screen of a meeting room: only while somebody works there, or a meeting is held. */
        work(seatId, yes) { switch_(at_work, seatId, yes); },
        meeting(roomId, yes) { switch_(in_meeting, roomId, yes); },
        /** Folders in the trays, cards on the boards: counts of records, by the id of the piece. */
        counts(list) { furniture.counts(list ?? {}); recast(); },
        shown: () => (current ? [current.id] : []),
        setHour(hour) { light.hour(hour ?? null); recast(); },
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
            hush();
            watchSize.disconnect();
            canvas.removeEventListener('webglcontextlost', onLost);
            canvas.removeEventListener('webglcontextrestored', onBack);
            document.removeEventListener('visibilitychange', onHidden);
            before.clear(); after.clear(); busy.clear();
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
