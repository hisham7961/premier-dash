/**
 * The picture: rooms, furniture, light and camera. A first plain version: walls and furniture as boxes of the right size.
 */
import { AmbientLight, BoxGeometry, Color, DirectionalLight, Group, Mesh, MeshBasicMaterial, MeshStandardMaterial, PerspectiveCamera, PlaneGeometry, Raycaster, RingGeometry, Scene, Vector2, Vector3, WebGLRenderer } from 'three';

const LOOKS = { light: { ground: '#eef0ee', floor: '#d9c7ae', wall: '#f4f1ec', piece: '#9a7b5b' }, dark: { ground: '#0d1524', floor: '#4a4038', wall: '#2b3446', piece: '#5d4c3d' } };

export function createStage(canvas, options = {}) {
    let renderer;
    try {
        renderer = new WebGLRenderer({ canvas, antialias: true, powerPreference: 'high-performance' });
    } catch {
        options.onTrouble?.('no_graphics');
        throw new Error('no_graphics');
    }
    const scene = new Scene();
    const camera = new PerspectiveCamera(22, 1, 1, 400);
    const sun = new DirectionalLight('#fff4e4', 2.4);
    sun.position.set(-12, 24, 16);
    scene.add(sun, new AmbientLight('#ffffff', 1.1));
    const floors = new Map();
    const marks = new Map();
    const before = new Set();
    const after = new Set();
    const busy = new Set();
    let world = null;
    let current = null;
    let light = options.light ?? 'light';
    let wanted = true;
    let asleep = false;
    let frame = 0;
    let last = 0;
    let took = 0;
    const eye = { x: 0, z: 0, far: 60, turn: 35, tilt: 38 };

    const paint = () => { for (const [mesh, key] of painted) mesh.material.color.set(LOOKS[light][key]); scene.background = new Color(LOOKS[light].ground); };
    const painted = [];
    const box = (into, key, w, h, d, x, y, z, turn = 0) => {
        const mesh = new Mesh(new BoxGeometry(w, h, d), new MeshStandardMaterial({ roughness: 0.8 }));
        mesh.position.set(x, y, z);
        mesh.rotation.y = (turn * Math.PI) / 180;
        painted.push([mesh, key]);
        into.add(mesh);
        return mesh;
    };
    const aim = () => {
        const [t, u] = [(eye.turn * Math.PI) / 180, (eye.tilt * Math.PI) / 180];
        const y = current?.level ?? 0;
        camera.position.set(eye.x + eye.far * Math.cos(u) * Math.sin(t), y + eye.far * Math.sin(u), eye.z + eye.far * Math.cos(u) * Math.cos(t));
        camera.lookAt(eye.x, y, eye.z);
        invalidate();
    };
    const invalidate = () => { wanted = true; if (!frame && !asleep) frame = requestAnimationFrame(draw); };
    const size = () => {
        const { clientWidth: w, clientHeight: h } = canvas;
        if (!w || !h) return;
        renderer.setPixelRatio(Math.min(globalThis.devicePixelRatio ?? 1, 2));
        renderer.setSize(w, h, false);
        camera.aspect = w / h;
        camera.updateProjectionMatrix();
        invalidate();
    };
    const watch = new ResizeObserver(size);
    watch.observe(canvas);
    function draw(now) {
        frame = 0;
        if (asleep) return;
        const dt = Math.min(0.1, last ? (now - last) / 1000 : 0.016);
        last = busy.size ? now : 0;
        const began = performance.now();
        for (const fn of before) fn(dt);
        if (wanted || busy.size) { wanted = false; renderer.render(scene, camera); for (const fn of after) fn(); }
        took = took * 0.9 + (performance.now() - began) * 0.1;
        if (busy.size || wanted) frame = requestAnimationFrame(draw);
    }
    const show = (id) => { current = world.floors.find((f) => f.id === id) ?? world.floors[0]; for (const [key, group] of floors) group.visible = key === current.id; };
    const fit = () => { if (!current) return; Object.assign(eye, { x: current.width / 2, z: current.depth / 2, far: Math.max(current.width / Math.min(camera.aspect, 2), current.depth) * 2.9, turn: 35 }); aim(); };
    const at = new Vector3();
    const project = (floorId, x, y, z) => {
        const level = world?.floors.find((f) => f.id === floorId)?.level ?? 0;
        at.set(x, level + y, z);
        const far = at.distanceTo(camera.position);
        at.project(camera);
        const seen = floorId === current?.id && Math.abs(at.x) <= 1 && Math.abs(at.y) <= 1 && at.z < 1;
        return { x: ((at.x + 1) / 2) * canvas.clientWidth, y: ((1 - at.y) / 2) * canvas.clientHeight, seen, far };
    };
    const ray = new Raycaster();

    return {
        setWorld(next) {
            for (const group of floors.values()) { scene.remove(group); group.traverse((o) => { if (o.userData.own) { o.geometry?.dispose(); o.material?.dispose(); } }); }
            floors.clear();
            painted.length = 0;
            world = next;
            for (const floor of world.floors) {
                const group = new Group();
                group.position.y = floor.level;
                for (const r of floor.rooms) box(group, 'floor', r.w, 0.1, r.d, r.x + r.w / 2, -0.05, r.z + r.d / 2).userData.room = r.id;
                for (const w of floor.walls) box(group, 'wall', w.axis === 'x' ? w.x2 - w.x1 : w.thick, 1.1, w.axis === 'x' ? w.thick : w.z2 - w.z1, (w.x1 + w.x2) / 2, 0.55, (w.z1 + w.z2) / 2);
                for (const p of floor.pieces) box(group, 'piece', p.w, p.h, p.d, p.x, p.h / 2, p.z, p.turn);
                group.traverse((o) => { o.userData.own = true; });
                floors.set(floor.id, group);
                scene.add(group);
            }
            paint();
            show(current?.id);
            fit();
        },
        group: (id) => floors.get(id),
        onFrame(fn) { before.add(fn); return () => before.delete(fn); },
        onDrawn(fn) { after.add(fn); return () => after.delete(fn); },
        busy(key, yes) { if (yes) busy.add(key); else busy.delete(key); if (yes) invalidate(); },
        invalidate,
        seen(floorId, x, z) { const p = project(floorId, x, 1, z); return { seen: p.seen, px: canvas.clientHeight / (2 * p.far * Math.tan((camera.fov * Math.PI) / 360)) }; },
        project,
        pick(clientX, clientY) {
            const r = canvas.getBoundingClientRect();
            ray.setFromCamera(new Vector2(((clientX - r.left) / r.width) * 2 - 1, 1 - ((clientY - r.top) / r.height) * 2), camera);
            for (const hit of ray.intersectObjects(scene.children, true)) {
                for (let o = hit.object; o; o = o.parent) {
                    if (!o.visible) break;
                    if (o.userData.figure) return { kind: 'figure', id: o.userData.figure };
                    if (o.userData.room) return { kind: 'room', id: o.userData.room };
                }
            }
            return null;
        },
        select() { invalidate(); },
        mark(id, what) {
            let ring = marks.get(id);
            if (!what || what.mark === 'none') { ring?.removeFromParent(); marks.delete(id); return; }
            if (!ring) { ring = new Mesh(new RingGeometry(0.34, 0.42, 32), new MeshBasicMaterial({ transparent: true, opacity: 0.8 })); ring.rotation.x = -Math.PI / 2; marks.set(id, ring); }
            ring.material.color.set(options.marks?.[what.mark] ?? '#0f766e');
            ring.position.set(what.x, 0.015, what.z);
            floors.get(what.floor)?.add(ring);
        },
        door() {}, lift() {}, chair() {},
        setLight(next) { light = next; paint(); invalidate(); },
        setQuality() { size(); },
        view: {
            home: fit, fit,
            zoomBy(n) { eye.far = Math.min(200, Math.max(6, eye.far / n)); aim(); },
            turnBy(degrees) { eye.turn += degrees; aim(); },
            moveBy(x, z) { eye.x += x; eye.z += z; aim(); },
            goTo({ floor, room, point }) {
                const r = room ? world.rooms.get(room) : null;
                const id = floor ?? r?.floor ?? point?.floor;
                if (id) show(id);
                if (r) Object.assign(eye, { x: r.centre.x, z: r.centre.z, far: Math.max(r.w, r.d) * 3.4 });
                else if (point) Object.assign(eye, { x: point.x, z: point.z, far: 14 });
                else return fit();
                return aim();
            },
            follow() {},
            floor: () => current?.id,
        },
        pause() { asleep = true; cancelAnimationFrame(frame); frame = 0; },
        resume() { asleep = false; last = 0; invalidate(); },
        stats: () => ({ frame_ms: took, frames: renderer.info.render.frame, draws: renderer.info.render.calls, triangles: renderer.info.render.triangles, geometries: renderer.info.memory.geometries, textures: renderer.info.memory.textures }),
        close() { asleep = true; cancelAnimationFrame(frame); watch.disconnect(); renderer.dispose(); },
        canvas, scene, camera, renderer, // for the look tool and the tests of this folder only
    };
}
