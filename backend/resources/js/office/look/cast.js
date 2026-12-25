/** The people by themselves, for whoever makes them: `node tools/office/cast/look.mjs`. Never part of the product. */
import { ACESFilmicToneMapping, AmbientLight, BoxGeometry, Color, CylinderGeometry, DirectionalLight, HemisphereLight, Mesh, MeshStandardMaterial, PCFSoftShadowMap, PerspectiveCamera, PlaneGeometry, Scene, Vector3, WebGLRenderer } from 'three';
import { createCast } from '../cast/index.js';

const canvas = document.getElementById('people');
const renderer = new WebGLRenderer({ canvas, antialias: true, preserveDrawingBuffer: true });
renderer.setSize(innerWidth, innerHeight, false);
renderer.shadowMap.enabled = true;
renderer.shadowMap.type = PCFSoftShadowMap;
renderer.toneMapping = ACESFilmicToneMapping;
const scene = new Scene();
const camera = new PerspectiveCamera(30, innerWidth / innerHeight, 0.05, 80);
const sun = new DirectionalLight('#fff2df', 2.6);
sun.position.set(3, 6, 5);
sun.castShadow = true;
sun.shadow.mapSize.set(2048, 2048);
Object.assign(sun.shadow.camera, { left: -7, right: 7, top: 7, bottom: -7 });
sun.shadow.normalBias = 0.02;
const sky = new HemisphereLight('#eef3fa', '#b9a78f', 1.5), low = new AmbientLight('#ffffff', 0.15);
const floor = new Mesh(new PlaneGeometry(60, 60).rotateX(-Math.PI / 2), new MeshStandardMaterial({ color: '#cfc9bf', roughness: 0.9 }));
floor.receiveShadow = true;
scene.add(sun, sun.target, sky, low, floor);
let props = [];
const wood = new MeshStandardMaterial({ color: '#a98863', roughness: 0.6 }), dark = new MeshStandardMaterial({ color: '#33383f', roughness: 0.7 });
const box = (w, h, d, x, y, z, m) => { const it = new Mesh(new BoxGeometry(w, h, d), m); it.position.set(x, y, z); it.castShadow = it.receiveShadow = true; return it; };

const cast = createCast({ quality: 'high', invalidate() {} });
let people = [];
window.stage = {
    async set(list, { light = 'light', quality = 'high' } = {}) {
        for (const p of people) p.puppet.free();
        for (const p of props) p.removeFromParent();
        props = [];
        cast.setQuality(quality);
        scene.background = new Color(light === 'dark' ? '#141b29' : '#dfe2e0');
        floor.material.color.set(light === 'dark' ? '#2b3241' : '#cfc9bf');
        sky.intensity = light === 'dark' ? 0.75 : 1.5;
        sun.intensity = light === 'dark' ? 1.7 : 2.6;
        sun.color.set(light === 'dark' ? '#ffd9ab' : '#fff2df');
        await cast.ready();
        people = await Promise.all(list.map(async (f) => ({ ...f, puppet: await cast.puppet(f, f.being ?? 'ai', f.id ?? f.cast) })));
        for (const p of people) {
            const { object } = p.puppet;
            object.position.set(p.x ?? 0, 0, p.z ?? 0);
            object.rotation.y = ((p.turn ?? 0) * Math.PI) / 180;
            scene.add(object);
            if (p.seat) {
                p.puppet.sitting(p.seat, p.table ? { far: p.table, height: 0.74 } : null);
                const chair = [box(0.46, 0.06, 0.46, 0, p.seat - 0.03, 0, dark), box(0.42, 0.5, 0.05, 0, p.seat + 0.32, -0.25, dark), box(0.06, p.seat - 0.05, 0.06, 0, p.seat / 2 - 0.02, 0, dark)];
                if (p.table && !p.bare) {
                    chair.push(box(1.4, 0.03, 0.7, 0, 0.725, p.table + 0.35, wood), box(0.42, 0.018, 0.13, 0, 0.749, p.table + 0.16, dark), box(0.06, 0.02, 0.1, -0.29, 0.75, p.table + 0.16, dark));
                    if (p.screen) chair.push(box(0.6, 0.35, 0.02, 0, 1.05, p.table + 0.55, dark));
                }
                for (const it of chair) { it.position.applyAxisAngle(new Vector3(0, 1, 0), object.rotation.y).add(object.position); it.rotation.y = object.rotation.y; scene.add(it); props.push(it); }
            }
            if (p.gaze) p.puppet.look(new Vector3(...p.gaze));
            if (p.voice) p.puppet.voice(typeof p.voice === 'object' ? { level: () => p.voice.open, shape: () => p.voice } : null);
            p.puppet.act(p.action ?? 'stand', { fade: 0.001 });
        }
    },
    act(n, action, options) { return people[n].puppet.act(action, options); },
    people: () => people,
    /** Time goes on by itself in steps of a picture. */
    pass(seconds, px = 300, calm = false) {
        for (let t = 0; t < seconds; t += 1 / 30) for (const p of people) {
            if (p.goes) { const o = p.puppet.object, v = p.puppet.pace / 30; o.position.x += Math.sin(o.rotation.y) * v; o.position.z += Math.cos(o.rotation.y) * v; }
            p.puppet.update(1 / 30, { seen: true, px, calm });
        }
    },
    from(eye, to, fov = 30) { camera.fov = fov; camera.aspect = innerWidth / innerHeight; camera.position.set(...eye); camera.lookAt(...to); camera.updateProjectionMatrix(); renderer.render(scene, camera); return { ...renderer.info.render }; },
    loaded: async () => { for (let n = 0; n < 200 && !people.every((p) => p.puppet.plain || p.puppet.fine); n++) await new Promise((r) => setTimeout(r, 50)); await new Promise((r) => setTimeout(r, 100)); return people.map((p) => Boolean(p.puppet.fine)); },
    moves: async () => { for (let n = 0; n < 200 && !people.every((p) => p.puppet.plain || p.puppet.clips.has('walk')); n++) await new Promise((r) => setTimeout(r, 50)); },
    cost(rounds = 100, px = 120) { const t = performance.now(); for (let n = 0; n < rounds; n++) for (const p of people) p.puppet.update(1 / 30, { seen: true, px }); return (performance.now() - t) / rounds; },
    stats: () => cast.stats(),
};
window.isReady = true;
