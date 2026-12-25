/**
 * What lies on the floor while somebody arranges it: a quiet grid, the line around what is chosen or meant, the lines a
 * piece clings to, the handles, and the hatching over what cannot stand where it is. No word: those the page writes.
 * Everything is told in metres of the floor and drawn in a handful of strokes, however much stands there.
 */
import { BoxGeometry, Color, DynamicDrawUsage, InstancedBufferAttribute, InstancedMesh, Matrix4, Mesh, PlaneGeometry, Quaternion, ShaderMaterial, Vector2, Vector3, Vector4 } from 'three';

const FLAT = new Quaternion().setFromAxisAngle(new Vector3(1, 0, 0), -Math.PI / 2);
const UP = new Vector3(0, 1, 0);
const matrix = new Matrix4();
const spin = new Quaternion();
const spot = new Vector3();
const size = new Vector3();

/** By day and in the evening: `chosen` what is taken, `wrong` what cannot stand, `guide` what it clings to, `line` the grid. */
export const INKS = {
    light: { chosen: '#0b7d72', wrong: '#c3362f', guide: '#b0661c', line: '#3b2a1e', grid: 0.34 },
    dark: { chosen: '#5fe0cf', wrong: '#ff7a6e', guide: '#ffc06a', line: '#ffe9cf', grid: 0.17 },
};
/** What a sheet is: around what is chosen, around what the pointer means, a line it clings to, the bar at a wall, the knob one turns with, the wall that is being moved, a round spot nobody can reach. */
const KINDS = { chosen: 0, meant: 1, guide: 2, bar: 3, knob: 4, wall: 5, spot: 6 };

const SHEET = {
    vertexShader: `attribute vec4 form; attribute vec3 dye; varying vec2 vAt; varying vec2 vHalf; varying float vKind; varying float vHot; varying vec3 vDye;
void main() { vHalf = form.xy * 0.5; vAt = position.xy * form.xy; vKind = form.z; vHot = form.w; vDye = dye; gl_Position = projectionMatrix * modelViewMatrix * instanceMatrix * vec4(position, 1.0); }`,
    fragmentShader: `varying vec2 vAt; varying vec2 vHalf; varying float vKind; varying float vHot; varying vec3 vDye;
float box(vec2 p, vec2 half_, float r) { vec2 d = abs(p) - half_ + r; return length(max(d, 0.0)) + min(max(d.x, d.y), 0.0) - r; }
float on(float d) { float soft = fwidth(d) * 0.75 + 1e-4; return smoothstep(soft, -soft, d); }
void main() {
    int kind = int(vKind + 0.5);
    vec3 ink = vDye; float a = 0.0;
    float px = fwidth(vAt.x) + 1e-5;
    if (kind == 0 || kind == 1) {
        float d = box(vAt, vHalf - 0.03, 0.07);
        float wide = max(kind == 0 ? 0.022 : 0.013, px * (kind == 0 ? 1.1 : 0.7));
        a = max(on(abs(d) - wide) * (kind == 0 ? 1.0 : 0.6), on(d) * (kind == 0 ? 0.16 : 0.05) * (vHalf.x * vHalf.y > 3.0 ? 0.4 : 1.0));
        a = max(a, 0.34 * exp(-max(d, 0.0) * 26.0) * step(0.0, d) * (kind == 0 ? 1.0 : 0.0));
    } else if (kind == 2) {
        float along = vHalf.x > vHalf.y ? vAt.x : vAt.y;
        a = 0.95 * step(0.4, fract(along * 6.0));
    } else if (kind == 5) {
        a = 0.55 + 0.4 * vHot;
    } else if (kind == 6) {
        float r = length(vAt) / vHalf.x;
        a = max(on((abs(r - 0.86) - 0.09) * vHalf.x), on((r - 0.86) * vHalf.x) * (0.25 + 0.5 * step(0.5, fract((vAt.x + vAt.y) * 7.0))));
    } else {
        float least = min(vHalf.x, vHalf.y);
        float d = box(vAt, vHalf, least) / least;
        float face = on(d + 0.12);
        a = max(face, on(d) * 0.35);
        ink = mix(vec3(1.0), vDye, max(vHot, on(abs(d + 0.2) - 0.09)));
        if (kind == 4) { // an arrow that goes round
            vec2 p = vAt / least;
            float turn = atan(p.y, p.x);
            float ring = on(abs(length(p) - 0.42) - 0.075) * step(-2.45, turn) * step(turn, 2.2);
            vec2 q = p - vec2(cos(2.3), sin(2.3)) * 0.42;
            q = mat2(cos(2.3), -sin(2.3), sin(2.3), cos(2.3)) * q;
            float tip = on(max(abs(q.x) * 1.0 + q.y * 0.72 - 0.15, -q.y - 0.12));
            ink = mix(ink, vHot > 0.5 ? vec3(1.0) : vDye, max(ring, tip));
        } else { // three lines to take hold of
            vec2 p = vHalf.x > vHalf.y ? vAt : vAt.yx;
            float lines = on(abs(p.y) - least * 0.38) * on(abs(abs(p.x) - least * 0.5) - least * 0.09);
            lines = max(lines, on(abs(p.y) - least * 0.38) * on(abs(p.x) - least * 0.09));
            ink = mix(ink, vHot > 0.5 ? vec3(1.0) : vDye, lines);
        }
    }
    if (a < 0.004) discard;
    gl_FragColor = vec4(ink, a);
    #include <colorspace_fragment>
}`,
};

export function createDrawing({ scene, invalidate }) {
    let ink = INKS.light;
    let level = 0;
    const flat = { transparent: true, depthWrite: false, toneMapped: false, polygonOffset: true, polygonOffsetFactor: -3, polygonOffsetUnits: -3 };
    const gridLook = new ShaderMaterial({
        ...flat, uniforms: { size: { value: new Vector2(1, 1) }, cut: { value: 0 }, line: { value: new Color() }, strong: { value: 0 }, focus: { value: new Vector4(0, 0, 0, 1) } },
        vertexShader: 'uniform vec2 size; varying vec2 vAt; void main() { vAt = vec2(uv.x, 1.0 - uv.y) * size; gl_Position = projectionMatrix * modelViewMatrix * vec4(position, 1.0); }',
        // Metres are always seen, ten centimetres only from near; around what is held it is clearer.
        fragmentShader: `uniform vec2 size; uniform float cut; uniform vec3 line; uniform float strong; uniform vec4 focus; varying vec2 vAt;
float lines(float each, float wide, vec2 px) { vec2 d = abs(fract(vAt / each - 0.5) - 0.5) * each; vec2 w = max(vec2(wide), px * 0.7); vec2 l = smoothstep(w + px * 0.7, w - px * 0.2, d) * min(vec2(1.0), wide / px * 1.6); return max(l.x, l.y); }
void main() {
    vec2 in_ = min(vAt, size - vAt);
    if (min(in_.x, in_.y) < 0.0 || in_.x + in_.y < cut) discard;
    vec2 px = fwidth(vAt);
    float held = focus.z * smoothstep(focus.w, 0.4, distance(vAt, focus.xy));
    float a = lines(1.0, 0.012, px) * 0.62;
    a = max(a, lines(0.5, 0.007, px) * (0.3 + 0.35 * held));
    a = max(a, lines(0.1, 0.0035, px) * (0.12 + 0.5 * held) * smoothstep(0.022, 0.009, max(px.x, px.y)));
    a *= strong * (1.0 + held * 0.9);
    if (a < 0.003) discard;
    gl_FragColor = vec4(line, a);
    #include <colorspace_fragment>
}`,
    });
    const grid = new Mesh(new PlaneGeometry(1, 1), gridLook);
    grid.quaternion.copy(FLAT);
    grid.frustumCulled = false;
    grid.renderOrder = 1;
    grid.visible = false;
    scene.add(grid);

    const sheets = (count, over) => {
        const look = new ShaderMaterial({ ...SHEET, ...flat, depthTest: !over });
        const mesh = new InstancedMesh(new PlaneGeometry(1, 1), look, count);
        mesh.geometry.setAttribute('form', new InstancedBufferAttribute(new Float32Array(count * 4), 4).setUsage(DynamicDrawUsage));
        mesh.geometry.setAttribute('dye', new InstancedBufferAttribute(new Float32Array(count * 3), 3).setUsage(DynamicDrawUsage));
        mesh.instanceMatrix.setUsage(DynamicDrawUsage);
        mesh.frustumCulled = false;
        mesh.renderOrder = over ? 30 : 3;
        mesh.count = 0;
        scene.add(mesh);
        return mesh;
    };
    const MOST = 96;
    const below = sheets(MOST, false);
    const above = sheets(MOST, true); // handles and guides: seen through what stands before them
    const hatchLook = new ShaderMaterial({
        transparent: true, depthWrite: false, toneMapped: false, polygonOffset: true, polygonOffsetFactor: -2, polygonOffsetUnits: -2, uniforms: { dye: { value: new Color() } },
        vertexShader: 'varying vec3 vAt; varying vec3 vSide; varying vec3 vIn; varying vec3 vSize; void main() { vSide = normal; vIn = position; vSize = vec3(length(instanceMatrix[0].xyz), length(instanceMatrix[1].xyz), length(instanceMatrix[2].xyz)); vec4 at = modelMatrix * instanceMatrix * vec4(position, 1.0); vAt = at.xyz; gl_Position = projectionMatrix * viewMatrix * at; }',
        fragmentShader: `uniform vec3 dye; varying vec3 vAt; varying vec3 vSide; varying vec3 vIn; varying vec3 vSize;
void main() {
    float along = (vAt.x + vAt.y + vAt.z) * 5.2;
    float soft = fwidth(along);
    float stripe = smoothstep(0.24 + soft, 0.24 - soft, abs(fract(along) - 0.5));
    vec3 rim = (0.5 - abs(vIn)) * vSize + abs(vSide) * 9.0;
    float d = min(rim.x, min(rim.y, rim.z));
    float a = max(0.13 + 0.5 * stripe, 0.95 * smoothstep(0.022 + fwidth(d), 0.02, d));
    gl_FragColor = vec4(dye, a);
    #include <colorspace_fragment>
}`,
    });
    const hatch = new InstancedMesh(new BoxGeometry(1, 1, 1), hatchLook, MOST);
    hatch.instanceMatrix.setUsage(DynamicDrawUsage);
    hatch.frustumCulled = false;
    hatch.renderOrder = 12;
    hatch.count = 0;
    scene.add(hatch);

    const dye = new Color();
    const put = (mesh, list, y) => {
        const { form, dye: dyes } = mesh.geometry.attributes;
        mesh.count = Math.min(MOST, list.length);
        for (let n = 0; n < mesh.count; n++) {
            const { x, z, w, d, turn = 0, kind, hot = false, wrong = false } = list[n];
            mesh.setMatrixAt(n, matrix.compose(spot.set(x, level + y, z), spin.setFromAxisAngle(UP, (turn * Math.PI) / 180).multiply(FLAT), size.set(w, d, 1)));
            form.setXYZW(n, w, d, KINDS[kind], hot ? 1 : 0);
            dye.set(wrong ? ink.wrong : kind === 'guide' ? ink.guide : ink.chosen);
            dyes.setXYZ(n, dye.r, dye.g, dye.b);
        }
        mesh.instanceMatrix.needsUpdate = form.needsUpdate = dyes.needsUpdate = true;
        mesh.visible = mesh.count > 0;
    };

    return {
        /** The floor it lies on, as `readPlan` tells it. */
        floor(floor) {
            level = floor.level;
            grid.position.set(floor.width / 2, level + 0.0125, floor.depth / 2);
            grid.scale.set(floor.width, floor.depth, 1);
            gridLook.uniforms.size.value.set(floor.width, floor.depth);
            gridLook.uniforms.cut.value = floor.cut;
        },
        light(name) { ink = INKS[name] ?? INKS.light; gridLook.uniforms.line.value.set(ink.line); hatchLook.uniforms.dye.value.set(ink.wrong); },
        /** How clear the grid is, 0 to 1. */
        grid(part) { gridLook.uniforms.strong.value = part * ink.grid; grid.visible = part > 0; },
        /** What is held, `{x, z}`: there the grid is clearer. */
        focus(at) { gridLook.uniforms.focus.value.set(at?.x ?? 0, at?.z ?? 0, at ? 1 : 0, 2.6); },
        /** @param {{x: number, z: number, w: number, d: number, turn?: number, kind: keyof typeof KINDS, hot?: boolean, wrong?: boolean}[]} list */
        sheets(list) {
            put(below, list.filter((s) => s.kind === 'chosen' || s.kind === 'meant' || s.kind === 'spot'), 0.03);
            put(above, list.filter((s) => !['chosen', 'meant', 'spot'].includes(s.kind)), 0.04);
            invalidate();
        },
        /** What cannot stand where it is: `{x, z, w, d, h, turn, y}`, each a box of stripes around the thing. */
        hatch(list) {
            hatch.count = Math.min(MOST, list.length);
            for (let n = 0; n < hatch.count; n++) {
                const { x, z, w, d, h, turn = 0, y = 0 } = list[n];
                hatch.setMatrixAt(n, matrix.compose(spot.set(x, level + y + h / 2, z), spin.setFromAxisAngle(UP, (turn * Math.PI) / 180), size.set(w, h, d)));
            }
            hatch.instanceMatrix.needsUpdate = true;
            hatch.visible = hatch.count > 0;
            invalidate();
        },
        close() {
            for (const m of [grid, below, above, hatch]) { m.removeFromParent(); m.geometry.dispose(); m.material.dispose(); m.dispose?.(); }
        },
    };
}
