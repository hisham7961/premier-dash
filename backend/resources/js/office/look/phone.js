/**
 * The small pictures the phone puts its office together from: each piece of furniture and each person by itself, without a
 * ground, seen from one side without perspective. `node tools/office/phone.mjs` asks for them. Never part of the product.
 *
 * Everything here is lit alike, as if it stood below a lamp: day, evening and the light of the rooms are laid over by the phone.
 */
import { BatchedMesh, Color, CustomToneMapping, DataTexture, Matrix4, NoColorSpace, OrthographicCamera, PCFShadowMap, Quaternion, RGBAFormat, Scene, Vector3, Vector4, WebGLRenderer } from 'three';
import { GLTFLoader } from 'three/addons/loaders/GLTFLoader.js';
import CAST from '../../../office/cast.json';
import { createCast } from '../cast/index.js';
import { ACCENTS, CLOTHS } from '../cast/dress.js';
import { fileOf } from '../files.js';
import { towards } from '../stage/camera.js';
import { createLight } from '../stage/light.js';
import { createSurfaces, REACH } from '../stage/surfaces.js';

const canvas = document.getElementById('phone');
const renderer = new WebGLRenderer({ canvas, antialias: true, alpha: true, preserveDrawingBuffer: true });
renderer.setSize(canvas.width, canvas.height, false);
renderer.toneMapping = CustomToneMapping;
renderer.shadowMap.type = PCFShadowMap;
renderer.shadowMap.enabled = true;
renderer.setClearColor(new Color('#000'), 0);

const HALL = { width: 9, depth: 9, level: 0 };
const AT = new Vector3(4.5, 0, 4.5);
const scene = new Scene();
const surfaces = createSurfaces();
const light = createLight(renderer, scene, surfaces.shared);
const loader = new GLTFLoader();
const shapes = new Map(); // name → material → geometry
const strong = Math.sqrt(0.72 / 2.2) * 255; // below a lamp, at the height of the floor and of a table
const even = new DataTexture(new Uint8Array([strong, 235, 60, strong]), 1, 1, RGBAFormat);
even.colorSpace = NoColorSpace;
even.needsUpdate = true;
const camera = new OrthographicCamera(-1, 1, 1, -1, 1, 200);
const cast = createCast({ quality: 'high', invalidate() {} });

async function open() {
    const file = await loader.loadAsync(fileOf('rooms/fine.glb'));
    file.scene.traverse((o) => {
        if (!o.isMesh) return;
        const { name } = file.parser.json.meshes[file.parser.associations.get(o).meshes];
        if (!shapes.has(name)) shapes.set(name, new Map());
        shapes.get(name).set(o.material.name, o.geometry);
    });
    await surfaces.load(4);
    light.set('light');
    surfaces.shared.uMap.value = even;
    surfaces.shared.uPlan.value.set(0, 0, 1 / HALL.width, 1 / HALL.depth);
    surfaces.shared.uHouse.value.set(4.5, 4.5, 4.5, 4.5);
    light.over(HALL, 2048);
    renderer.toneMappingExposure *= 1.04;
    await cast.ready();
}

/** Looks at the middle from one side, so that a metre has `ppm` pixels, and gives what is there with the place of its foot. */
function taken({ turn, tilt, ppm }, reach, from = AT) {
    const [w, h] = [Math.min(canvas.width, Math.ceil(reach.w * ppm)), Math.min(canvas.height, Math.ceil(reach.h * ppm))];
    const up = reach.up * ppm; // so many pixels lie above the foot
    const back = towards(turn, tilt);
    Object.assign(camera, { left: -w / 2 / ppm, right: w / 2 / ppm, top: up / ppm, bottom: (up - h) / ppm });
    camera.position.set(from.x + back.x * 60, from.y + back.y * 60, from.z + back.z * 60);
    camera.lookAt(from);
    camera.updateMatrixWorld();
    camera.updateProjectionMatrix();
    surfaces.shared.uEye.value.set(back.x, back.z).normalize();
    renderer.setViewport(0, 0, w, h);
    renderer.shadowMap.needsUpdate = true;
    renderer.clear();
    renderer.render(scene, camera);
    const small = document.createElement('canvas');
    [small.width, small.height] = [w, h];
    small.getContext('2d').drawImage(canvas, 0, canvas.height - h, w, h, 0, 0, w, h);
    return { png: small.toDataURL('image/png'), x: w / 2, y: up };
}

window.shapes = () => [...shapes.keys()];
/** One piece in one direction. `dye`: its cloth; `on`: what is on it burns. */
window.piece = ({ shape, facing = 0, dye = '#dccbb3', on = true, look, reach }) => {
    const put = [];
    const at = new Matrix4().compose(AT, new Quaternion().setFromAxisAngle(new Vector3(0, 1, 0), (facing * Math.PI) / 180), new Vector3(REACH, REACH, REACH));
    const c = new Color(dye);
    for (const [mat, geometry] of shapes.get(shape)) {
        const mesh = new BatchedMesh(1, geometry.attributes.position.count, geometry.index.count, surfaces.materials[mat]);
        mesh.castShadow = mat !== 'glass';
        mesh.receiveShadow = true;
        if (mat === 'glass') mesh.renderOrder = 3;
        const id = mesh.addInstance(mesh.addGeometry(geometry));
        mesh.setMatrixAt(id, at);
        mesh.setColorAt(id, new Vector4(c.r, c.g, c.b, on ? 1 : 0));
        scene.add(mesh);
        put.push(mesh);
    }
    const out = taken(look, reach);
    for (const mesh of put) { mesh.removeFromParent(); mesh.dispose(); }
    return out;
};

let who = null;
/** Somebody comes: they stay until the next one is asked for. */
window.comes = async (key) => {
    who?.free();
    who = await cast.puppet({ cast: key, cloth: CAST.cast[key].usual[0], accent: CAST.cast[key].usual[1] }, 'none', key);
    who.object.traverse((o) => { if (o.isMesh) { for (const m of [o.material].flat()) surfaces.lit(m); o.castShadow = o.receiveShadow = true; } });
    scene.add(who.object);
    who.object.position.copy(AT);
    who.act('stand', { fade: 0.001 });
    for (let n = 0; n < 400 && !(who.fine && who.clips.has('walk')); n++) { who.update(1 / 30, { seen: true, px: 400 }); await new Promise((r) => setTimeout(r, 25)); }
    return { fine: Boolean(who.fine), walk: who.clips.has('walk') };
};
const pass = (seconds, walks = false) => {
    for (let t = 0; t < seconds - 1e-6; t += 1 / 60) {
        if (walks) { const o = who.object; const v = who.pace / 60; o.position.x += Math.sin(o.rotation.y) * v; o.position.z += Math.cos(o.rotation.y) * v; }
        who.update(1 / 60, { seen: true, px: 400, calm: true });
    }
};
/** What they do: sitting on a chair with a table so far before them, or standing. Seen from ahead by the eyes. */
window.does = ({ action, seat = 0, table = 0, holds = null, settle = 2.2 }) => {
    who.object.position.copy(AT);
    who.object.rotation.y = 0;
    who.sitting(seat || null, table ? { far: table, height: 0.74 } : null);
    who.hold(holds);
    who.act(action, { fade: 0.001 });
    pass(settle, action === 'walk');
    return { pace: who.pace, cycle: who.clips.get(action)?.length ?? null };
};
window.goesOn = (seconds) => pass(seconds, true);
/** The one who is there, in one direction. `dress`: the usual cloth, or `{cloth, accent}` as colours. */
window.person = ({ facing = 0, dress = null, look, reach }) => {
    const materials = new Set();
    who.object.traverse((o) => { if (o.isMesh) for (const m of [o.material].flat()) if (m.userData.dye) materials.add(m); });
    const [cloth, accent] = CAST.cast[who.look?.cast ?? Object.keys(CAST.cast)[0]]?.usual ?? [];
    for (const m of materials) {
        const { dye } = m.userData;
        dye.cloth.value.set(dress?.cloth ?? window.usual?.cloth ?? CLOTHS[cloth] ?? CLOTHS.navy);
        dye.accent.value.set(dress?.accent ?? window.usual?.accent ?? ACCENTS[accent] ?? ACCENTS.white);
    }
    const { rotation, position } = who.object;
    const before = rotation.y;
    const held = scene.position.clone();
    // the camera goes round and the light with it would change: so the one who is looked at is turned instead
    const parent = who.object;
    const spot = position.clone();
    rotation.y = (facing * Math.PI) / 180;
    parent.updateMatrixWorld(true);
    const out = taken(look, reach, new Vector3(spot.x, 0, spot.z));
    rotation.y = before;
    parent.updateMatrixWorld(true);
    scene.position.copy(held);
    return out;
};
window.colours = { CLOTHS, ACCENTS, cast: CAST.cast };
open().then(() => { window.isReady = true; }, (e) => { window.trouble = String(e?.stack ?? e); });
