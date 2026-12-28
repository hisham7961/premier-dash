/**
 * The house seen from the street, and the way in and out. Loaded only when somebody goes there. `stage/index.js` hands over
 * what stands on the floors; around it this folder builds the rest, and gives everything back as it was on the way in.
 */
import { Mesh, PlaneGeometry, Vector3 } from 'three';
import { STOREY } from '../../plan.js';
import { floorUnder, houseOf, MOST, OUT, outline, SLAB } from './house.js';
import { createDots } from './dots.js';
import { gardenOf } from './garden.js';
import { createLife, levelsOf, stripsOf } from './life.js';
import { createLook, HOURS } from './look.js';
import { addMark, createSign, layOut, readsLeft } from './sign.js';
import { createStreet, inPicture, PASSAGE, passage, plateOf, poseAt, standpoint } from './path.js';
import { glassOf, solidOf } from './shapes.js';

/**
 * @param {{scene: object, surfaces: object, rooms: object, furniture: object, paper: object, sign?: {name: string, font?: string}, colours: object, invalidate: Function}} from
 *   `paper`: the sheet of the page the floor lies on, put aside while the house is seen
 */
export function createTower({ scene, surfaces, rooms, furniture, paper, sign: said, colours, invalidate }) {
    const look = createLook();
    const { u } = look;
    const inside = surfaces.house; // what `stack.js` gave the materials of the rooms
    const sign = createSign(u);
    const dots = createDots(colours, u);
    const life = createLife();
    // the page itself, closing over what lies below a floor: the look of the paper, only that it can be seen through
    const cover = new Mesh(new PlaneGeometry(600, 600), paper.material.clone());
    const part = { value: 0 };
    cover.material.uniforms = { ...paper.material.uniforms, uPart: part };
    cover.material.fragmentShader = `uniform float uPart;\n${paper.material.fragmentShader.replace(/\}\s*$/, '    gl_FragColor.a = uPart;\n}')}`;
    Object.assign(cover.material, { transparent: true, depthWrite: true });
    cover.rotation.x = -Math.PI / 2; cover.frustumCulled = false; cover.renderOrder = -1; cover.visible = false;
    const outside = [look.dome, look.street, sign.mesh];
    scene.add(...outside, cover);

    let world = null;
    let house = null;
    let street = null;
    let line = [];
    let built = [];
    let light = 'light';
    let hour = null;
    let aspect = 1.6;
    let into = 0; // the floor one goes to or comes from
    let p = 1; // 0 in the street, 1 on the floor
    let goal = 1;
    let dressed = false; // is the house in the picture
    let levels = null;
    let stale = true;
    // by evening glass and walls carry the blue of the night for a floor seen from above; from outside the rooms are warm
    const nightly = [[surfaces.materials.pane.emissive, 0x000000], [surfaces.materials.wall.color, 0xffffff]].map(([colour, own]) => ({ colour, own, was: colour.clone() }));
    const working = new Set();
    const meetings = new Set();
    const marks = new Map();
    u.uRooms.value = inside.uRooms.value = life.rooms;

    /** The map of a floor: `{texture, plan}`, and `light` where some of its lamps burn only for somebody. */
    const mapAt = (f) => { const own = rooms.floors.get(f.id); return typeof own.map === 'function' ? own.map() : own; };
    const burns = (when, key) => (when === 'work' ? working : meetings).has(key);
    const unbuild = () => { for (const m of built) { m.removeFromParent(); m.geometry.dispose(); m.dispose?.(); } built = []; };

    function build() {
        unbuild();
        house = houseOf(world, world.character);
        line = outline(house, OUT.slab);
        const body = solidOf(house);
        const left = readsLeft(said?.name ?? '');
        const lay = layOut(house.sign, left);
        const [x0, y0, z0] = [house.sign.x + (house.sign.flat ? 0 : -house.sign.w / 2) + lay.mark.x, house.sign.y + lay.mark.y, house.sign.z];
        addMark(body, house.sign.mark, (x, y, o) => [x0 + x, y0 + y, z0 + o]);
        const leaves = gardenOf(house, body);
        built = [look.solid(body.done()), look.glass(glassOf(house).done()), look.leaves(leaves)];
        scene.add(...built);
        look.wear(house);
        sign.write(house.sign, said, invalidate);
        const strips = stripsOf(world.floors.map((f) => mapAt(f).plan));
        strips.forEach((s, k) => { u.uPlans.value[k]?.set(...s); inside.uPlans.value[k]?.set(...s); });
        inside.uDeep.value.set(house.depth, 1);
        street = createStreet(house, aspect);
        levels = null;
    }

    /** Which pieces of furniture there are on all floors: asked floor by floor, as `furniture.js` tells it. */
    function furnish(all) {
        if (!world) return;
        if (!all) { furniture.show(world.floors[into]?.id); return; }
        const things = [];
        const seen = new Map(); // what of it is seen, one by one: an empty tray and what hangs on a sunken wall are not
        for (const f of world.floors) { furniture.show(f.id); for (const t of furniture.standing()) { things.push(t); seen.set(t, (t.parts ?? []).map((one) => one.mesh.getVisibleAt(one.id))); } }
        furniture.show(world.floors[into]?.id); // the floor one stands on stays the one that is asked about
        for (const t of things) for (const [n, one] of (t.parts ?? []).entries()) {
            const plain = one.plain ?? one.fine;
            if (t.fine && one.plain !== undefined) one.mesh.setGeometryIdAt(one.id, one.plain);
            one.mesh.setVisibleAt(one.id, plain !== undefined && (one.plain !== undefined || !t.fine) && seen.get(t)[n]);
        }
        for (const t of things) t.fine = false;
    }

    function dress(yes) {
        for (const n of nightly) { if (yes && !dressed) n.was.copy(n.colour); if (yes) n.colour.set(n.own); else if (dressed) n.colour.copy(n.was); }
        dressed = yes;
        for (const m of [...outside, ...built]) m.visible = yes;
        paper.visible = !yes;
        cover.visible = false;
        for (const [id, own] of rooms.floors) own.group.visible = yes || id === world.floors[into]?.id;
        furnish(yes);
        inside.uStack.value.x = yes ? world.floors.length : 0;
        if (yes && life.maps()) surfaces.shared.uMap.value = life.maps();
        if (!yes && world.floors[into]) surfaces.shared.uMap.value = mapAt(world.floors[into]).texture;
        if (!yes) { dots.hide(); inside.uRise.value = 0; surfaces.shared.uStreet.value = 0; }
        stale = true;
    }

    /** Whoever is on any floor, where they are drawn now. */
    function people() {
        const out = [];
        for (const f of world.floors) for (const o of rooms.floors.get(f.id)?.guests ?? []) {
            if (!o.userData.figure || !o.visible) continue;
            const room = f.rooms.find((r) => o.position.x >= r.x && o.position.x <= r.x + r.w && o.position.z >= r.z && o.position.z <= r.z + r.d);
            out.push({ id: o.userData.figure, floor: f.id, room: room?.id ?? null, x: o.position.x, y: f.level + o.position.y, z: o.position.z, k: f.index });
        }
        return out;
    }

    /** What is lit, told anew only for the floors where something has changed. */
    function relight(here) {
        const next = levelsOf(world, { people: here, working, meetings });
        const seats = [...working].map((id) => [world.seats.get(id)?.floor, id]);
        const now = world.floors.map((f) => JSON.stringify([next.floors.get(f.id), f.rooms.map((r) => [next.rooms.get(r.id), meetings.has(r.id)]), seats.filter(([on]) => on === f.id)]));
        if (levels && now.every((n, k) => n === levels[k])) return;
        const maps = world.floors.map(mapAt);
        const other = maps.map((_, k) => !levels || now[k] !== levels[k]);
        levels = now;
        maps.forEach((m, k) => { if (other[k]) m.light?.(burns); });
        u.uMapAll.value = surfaces.shared.uMap.value = life.gather(maps.map((m, k) => (other[k] ? m.texture?.image : null)));
        life.light(world, maps.map((m) => m.plan), next);
        const shaft = u.uShaft.value.fill(0);
        for (const { floor, room } of house.lantern?.rooms ?? []) if (meetings.has(room)) shaft[floor] = shaft[house.floors] = 1;
    }

    function set() {
        const now = passage(p);
        inside.uStack.value.z = u.uInto.value = p > 0 ? into : -9;
        inside.uStack.value.w = now.roofless;
        inside.uRise.value = u.uRise.value = now.rise;
        u.uFront.value = now.front;
        surfaces.shared.uStreet.value = 1 - now.front;
        u.uGone.value = Math.min(1, now.roofless * 1.02);
        const low = into * STOREY - SLAB - 0.4;
        u.uCut.value = p > 0 ? house.core.top + 0.1 + (low - house.core.top - 0.1) * now.roofless : 1e3;
        part.value = now.paper;
        cover.visible = now.paper > 0;
        cover.position.set(paper.position.x, into * STOREY - SLAB + 0.004, paper.position.z);
        return now;
    }

    const eye = new Vector3();
    const tower = {
        /** The page asks for the house: `floor` is where one comes from. */
        out(floor, still) {
            into = floor;
            goal = 0;
            if (p === 1) dress(true);
            if (still) { p = 0; street.jump(); }
            invalidate();
        },
        /** Onto a floor. `stand` has been called for it already. */
        in(floor, still) {
            into = floor;
            goal = 1;
            u.uHover.value = -9;
            if (still) p = 1;
            invalidate();
        },
        outside: () => goal === 0,
        on: () => goal === 0 || p < 1,
        part: () => p,
        house: () => house,
        street: () => street,
        into: () => into,
        /** After a new layout. */
        setWorld(next, k) { world = next; into = Math.min(k, next.floors.length - 1); build(); if (goal === 0 || p < 1) dress(true); else for (const m of [...outside, ...built]) m.visible = false; },
        /** A floor was put on the stage; while the house is seen all of them stay. */
        stood() { if (tower.on() || dressed) dress(true); },
        setLight(name) {
            light = name;
            look.hour(name, hour);
            if (dressed) for (const n of nightly) { n.was.copy(n.colour); n.colour.set(n.own); }
            const h = HOURS[name] ?? HOURS.light;
            inside.uStack.value.y = 1;
            inside.uRoomLight.value.set(1, name === 'dark' ? 0.63 : 0.8, name === 'dark' ? 0.33 : 0.58).multiplyScalar(name === 'dark' ? 1.4 : 1.75);
            inside.uCast.value.copy(u.uFrom.value);
            inside.uDeep.value.y = name === 'dark' ? 0 : 1;
            return h;
        },
        light: () => light,
        /** The hour in the office: from where the sun stands, and what colour the sky has. */
        hour(n) { hour = n; if (world) invalidate(); tower.setLight(light); },
        /** `open`: what of the picture is left beside the panels of the page. */
        size(open, w, h) { aspect = open.w / open.h; street?.over(null, aspect); dots.over(w, h, w < 600); },
        work(seat, yes) { if (yes) working.add(seat); else working.delete(seat); stale = true; },
        meeting(room, yes) { if (yes) meetings.add(room); else meetings.delete(room); stale = true; },
        mark(id, mark) { if (mark && mark !== 'none') marks.set(id, mark); else marks.delete(id); },
        hover(k) { const next = k ?? -9; if (u.uHover.value === next) return; u.uHover.value = next; invalidate(); },
        hovered: () => (u.uHover.value >= 0 ? u.uHover.value : null),
        /** One step of time. Tells whether anything still moves, and `done` when the floor stands by itself again. */
        step(dt) {
            if (!world || (!dressed && goal === 1)) return { moving: false, done: false };
            const moved = street.step(dt);
            const before = p;
            p = goal > p ? Math.min(goal, p + dt / PASSAGE) : Math.max(goal, p - dt / PASSAGE);
            if (p === 1 && goal === 1) { set(); dress(false); return { moving: false, done: true }; }
            const now = set();
            const here = people();
            relight(here);
            dots.put(now.roofless < 1 ? here.filter((o) => marks.has(o.id) && (p === 0 || o.k <= into)).map((o) => ({ x: o.x, y: o.y + 2.02, z: o.z, mark: marks.get(o.id) })) : [], scene);
            stale = false;
            return { moving: moved || p !== before, done: false };
        },
        /** The pose of the eye, between the street and `floor` (a pose in the measure of the house). */
        pose: (floor) => poseAt(street.now, floor, passage(p).eye),
        /** Sets the camera to a pose. */
        aim(camera, pose) {
            const at = standpoint(pose);
            camera.position.set(at.x, at.y, at.z);
            camera.fov = pose.lens;
            camera.lookAt(pose.x, pose.y, pose.z);
            camera.near = Math.max(0.6, Math.min(24, pose.far * 0.14));
            camera.far = pose.far + 700;
            camera.updateProjectionMatrix();
            camera.updateMatrixWorld();
        },
        /** The floor under a ray of the camera. */
        under(ray) { const k = floorUnder(house, ray.origin, ray.direction); return k === null ? null : world.floors[k]; },
        /** The point of the front a ray meets, for whoever goes nearer to it. */
        front(ray) { const t = (house.depth - ray.origin.z) / ray.direction.z; return t > 0 && t < 1e4 ? { x: ray.origin.x + ray.direction.x * t, y: ray.origin.y + ray.direction.y * t } : null; },
        /** Where the lines to the plates of the floors begin, on a canvas so large. */
        spots({ x: left, y: top, w, h }) {
            const pose = street.now;
            const from = standpoint(pose);
            return world.floors.map((f, k) => {
                const { at, x, y, z } = plateOf(line, k, pose, aspect);
                return { id: f.id, x: left + ((at.x + 1) / 2) * w, y: top + ((1 - at.y) / 2) * h, seen: goal === 0 && p < 0.02 && Math.abs(at.x) <= 1.02 && Math.abs(at.y) <= 1, far: eye.set(x - from.x, y - from.y, z - from.z).length() };
            });
        },
        stale: () => stale,
        inPicture: (point) => inPicture(point, street.now, aspect),
        renew() { if (life.maps()) life.maps().needsUpdate = true; life.rooms.needsUpdate = true; },
        close() {
            unbuild();
            for (const m of [...outside, cover]) m.removeFromParent();
            cover.geometry.dispose(); cover.material.dispose();
            sign.close(); dots.close(); life.close(); look.close();
        },
    };
    tower.setLight(light);
    return tower;
}

export { MOST };
