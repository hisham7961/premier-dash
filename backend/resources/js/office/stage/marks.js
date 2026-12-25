/** What lies flat on the floor: the soft shade under furniture and people, the rings under people, the line around a chosen room. */
import { Color, DynamicDrawUsage, InstancedBufferAttribute, InstancedMesh, Matrix4, Mesh, PlaneGeometry, Quaternion, ShaderMaterial, TextureLoader, Vector2, Vector3 } from 'three';
import shades from '../../../office/rooms/shade.json' with { type: 'json' };
import { MARKS } from '../contract.js';
import { fileOf } from '../files.js';

const FLAT = new Quaternion().setFromAxisAngle(new Vector3(1, 0, 0), -Math.PI / 2);
const matrix = new Matrix4();
const spin = new Quaternion();
const UP = new Vector3(0, 1, 0);
const at = new Vector3();
const wide = new Vector3();

const flat = { transparent: true, depthWrite: false, toneMapped: false, polygonOffset: true, polygonOffsetFactor: -2, polygonOffsetUnits: -2 };

function sheets(count, material, order, extra) {
    const mesh = new InstancedMesh(new PlaneGeometry(1, 1), material, count);
    for (const [name, size] of Object.entries(extra)) {
        const attribute = new InstancedBufferAttribute(new Float32Array(count * size), size);
        attribute.setUsage(DynamicDrawUsage);
        mesh.geometry.setAttribute(name, attribute);
    }
    mesh.instanceMatrix.setUsage(DynamicDrawUsage);
    mesh.frustumCulled = false;
    mesh.renderOrder = order;
    mesh.count = 0;
    return mesh;
}

const put = (mesh, n, x, y, z, turn, w, d) => mesh.setMatrixAt(n, matrix.compose(at.set(x, y, z), spin.setFromAxisAngle(UP, (turn * Math.PI) / 180).multiply(FLAT), wide.set(w, d, 1)));

/** The colours of the marks, when the page gives none. */
export const COLOURS = { busy: '#0f766e', waits: '#b7791f', review: '#4263c0', stopped: '#7b8494', failed: '#b93838', done: '#2f7d46', old: '#9a9285', off: '#a5abb5' };

export function createMarks({ scene, colours = {}, chosen = '#0f8a7e' }) {
    const shadeLook = new ShaderMaterial({
        ...flat, uniforms: { sheet: { value: null }, strong: { value: 0.3 }, across: { value: shades.across } },
        vertexShader: `attribute float cell; attribute float part; varying vec2 vUv; varying float vCell; varying float vPart;
void main() { vUv = uv; vCell = cell; vPart = part; gl_Position = projectionMatrix * modelViewMatrix * instanceMatrix * vec4(position, 1.0); }`,
        fragmentShader: `uniform sampler2D sheet; uniform float strong; uniform float across; varying vec2 vUv; varying float vCell; varying float vPart;
void main() {
    float a;
    if (vCell < 0.0) { float r = length(vUv - 0.5) * 2.0; a = pow(max(0.0, 1.0 - r), 1.6); }
    else { float n = floor(vCell + 0.5); float row = floor((n + 0.5) / across); vec2 at = vec2(n - row * across, row); vec2 in_ = clamp(vec2(vUv.x, 1.0 - vUv.y), 0.01, 0.99); a = texture2D(sheet, (at + in_) / across).r; }
    gl_FragColor = vec4(0.05, 0.045, 0.06, min(0.85, a * strong * vPart));
}`,
    });
    const ringLook = new ShaderMaterial({
        ...flat, vertexColors: false,
        vertexShader: `attribute vec3 dye; attribute vec2 kind; varying vec2 vAt; varying vec3 vDye; varying vec2 vKind;
void main() { vAt = position.xy * 1.5; vDye = dye; vKind = kind; gl_Position = projectionMatrix * modelViewMatrix * instanceMatrix * vec4(position, 1.0); }`,
        // Each kind has a line of its own, so that it is told without its colour as well.
        fragmentShader: `varying vec2 vAt; varying vec3 vDye; varying vec2 vKind;
float line(float r, float at, float half_) { float soft = fwidth(r) * 0.9 + 0.002; return smoothstep(half_ + soft, half_ - soft * 0.2, abs(r - at)); }
void main() {
    float r = length(vAt);
    float turn = atan(vAt.y, vAt.x) / 6.2831853 + 0.5;
    float a = 0.0;
    int kind = int(vKind.x + 0.5);
    float dash = 1.0;
    if (kind == 2) dash = step(0.38, fract(turn * 12.0));
    if (kind == 4) dash = step(0.18, fract(turn * 2.0 + 0.09));
    if (kind == 5) dash = step(0.12, fract(turn * 4.0 + 0.06));
    if (kind == 7) dash = step(0.55, fract(turn * 24.0));
    float thin = kind == 7 || kind == 8 ? 0.011 : 0.02;
    if (kind > 0) a = line(r, 0.4, thin) * dash;
    if (kind == 3) a = max(a, line(r, 0.33, 0.009));
    if (kind > 0) a = max(a, 0.16 * smoothstep(0.4, 0.28, r));
    if (vKind.y > 0.5) a = max(a, max(line(r, 0.52, 0.024), 0.22 * smoothstep(0.52, 0.2, r)));
    if (a < 0.004) discard;
    gl_FragColor = vec4(vDye, a * 0.95);
    #include <colorspace_fragment>
}`,
    });
    const roomLook = new ShaderMaterial({
        ...flat, uniforms: { size: { value: new Vector2(1, 1) }, dye: { value: new Color(chosen) } },
        vertexShader: 'varying vec2 vUv; void main() { vUv = uv; gl_Position = projectionMatrix * modelViewMatrix * vec4(position, 1.0); }',
        fragmentShader: `uniform vec2 size; uniform vec3 dye; varying vec2 vUv;
void main() {
    vec2 in_ = min(vUv, 1.0 - vUv) * size;
    float d = min(in_.x, in_.y);
    float soft = fwidth(d);
    float a = 0.9 * smoothstep(0.028 + soft, 0.028, abs(d - 0.1)) + 0.13 * smoothstep(0.9, 0.0, d);
    gl_FragColor = vec4(dye, a);
    #include <colorspace_fragment>
}`,
    });
    let shade = null;
    let rings = sheets(8, ringLook, 2, { dye: 3, kind: 2 });
    scene.add(rings);
    const room = new Mesh(new PlaneGeometry(1, 1), roomLook);
    room.quaternion.copy(FLAT);
    room.visible = false;
    room.renderOrder = 1;
    scene.add(room);
    const marked = new Map();
    const palette = { ...COLOURS, ...colours };
    const dye = new Color();
    let things = [];
    let level = 0;

    return {
        async load(onTrouble) {
            try {
                const sheet = await new TextureLoader().loadAsync(fileOf('rooms/shade.webp') ?? '');
                sheet.flipY = false; // counted from the top, as it was made
                shadeLook.uniforms.sheet.value = sheet;
            } catch { onTrouble?.('files_missing'); }
        },
        /** The furniture of the shown floor; people come after it at each picture. */
        under(list, y) {
            things = list.filter((t) => shades.pieces[t.shape]);
            level = y;
            const room_ = things.length + 160;
            if (!shade || shade.instanceMatrix.count < room_) {
                if (shade) { shade.removeFromParent(); shade.geometry.dispose(); shade.dispose(); }
                shade = sheets(room_, shadeLook, 1, { cell: 1, part: 1 });
                scene.add(shade);
            }
            things.forEach((t, n) => { t.shadeAt = n; this.shadeOf(t); });
            shade.count = things.length;
        },
        shadeOf(t) {
            if (t.shadeAt === undefined || things[t.shadeAt] !== t) return;
            const { cell, ground: [x1, z1, x2, z2] } = shades.pieces[t.shape];
            const a = (t.now.turn * Math.PI) / 180;
            const [cx, cz] = [(x1 + x2) / 2, (z1 + z2) / 2];
            put(shade, t.shadeAt, t.now.x + cx * Math.cos(a) + cz * Math.sin(a), level + 0.017, t.now.z + cz * Math.cos(a) - cx * Math.sin(a), t.now.turn, x2 - x1, z2 - z1);
            shade.geometry.attributes.cell.setX(t.shadeAt, cell);
            shade.geometry.attributes.part.setX(t.shadeAt, 1);
            shade.instanceMatrix.needsUpdate = shade.geometry.attributes.cell.needsUpdate = shade.geometry.attributes.part.needsUpdate = true;
        },
        /** @param {{x: number, z: number, low: number}[]} people on the shown floor; `low`: how near to the floor their shade begins */
        people(list) {
            if (!shade) return;
            const most = shade.instanceMatrix.count - things.length;
            list.slice(0, most).forEach((p, n) => {
                put(shade, things.length + n, p.x, level + 0.0175, p.z, 0, 1.0, 1.0);
                shade.geometry.attributes.cell.setX(things.length + n, -1);
                shade.geometry.attributes.part.setX(things.length + n, 1.7);
            });
            shade.count = things.length + Math.min(most, list.length);
            shade.instanceMatrix.needsUpdate = shade.geometry.attributes.cell.needsUpdate = shade.geometry.attributes.part.needsUpdate = true;
        },
        mark(id, what) { if (what && what.mark && what.mark !== 'none') marked.set(id, what); else marked.delete(id); },
        /** Rings of the shown floor, and the ring of whoever is chosen, marked or not. */
        rings(floorId, chosenId, chosenAt) {
            const list = [...marked].filter(([, m]) => m.floor === floorId).map(([id, m]) => ({ x: m.x, z: m.z, kind: MARKS.indexOf(m.mark), colour: palette[m.mark], chosen: id === chosenId }));
            if (chosenAt && !list.some((r) => r.chosen)) list.push({ x: chosenAt.x, z: chosenAt.z, kind: 0, colour: chosen, chosen: true });
            if (list.length > rings.instanceMatrix.count) { rings.removeFromParent(); rings.geometry.dispose(); rings.dispose(); rings = sheets(list.length * 2, ringLook, 2, { dye: 3, kind: 2 }); scene.add(rings); }
            list.forEach((r, n) => {
                put(rings, n, r.x, level + 0.022, r.z, 0, 1.5, 1.5);
                dye.set(r.colour ?? chosen);
                rings.geometry.attributes.dye.setXYZ(n, dye.r, dye.g, dye.b);
                rings.geometry.attributes.kind.setXY(n, r.kind, r.chosen ? 1 : 0);
            });
            rings.count = list.length;
            rings.instanceMatrix.needsUpdate = rings.geometry.attributes.dye.needsUpdate = rings.geometry.attributes.kind.needsUpdate = true;
        },
        room(r, y) {
            room.visible = Boolean(r);
            if (!r) return;
            room.position.set(r.centre.x, y + 0.02, r.centre.z);
            room.scale.set(r.w - 0.1, r.d - 0.1, 1);
            roomLook.uniforms.size.value.set(r.w - 0.1, r.d - 0.1);
        },
        /** What lies on the floor and is not seen in its shine. */
        flat: () => [shade, rings, room],
        strength(n) { shadeLook.uniforms.strong.value = n; },
        close() {
            for (const m of [shade, rings]) { m?.geometry.dispose(); m?.dispose(); }
            room.geometry.dispose();
            shadeLook.uniforms.sheet.value?.dispose();
            for (const m of [shadeLook, ringLook, roomLook]) m.dispose();
        },
    };
}
