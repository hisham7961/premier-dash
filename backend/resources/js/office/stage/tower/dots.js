/** The state of everybody in the house, seen from the street: a small sign over each head, always as large, each state with a form of its own. */
import { Color, DynamicDrawUsage, InstancedBufferAttribute, InstancedMesh, Matrix4, PlaneGeometry, ShaderMaterial, Vector2 } from 'three';
import { MARKS } from '../../contract.js';

export function createDots(colours, uniforms) {
    const screen = { value: new Vector2(1, 1) };
    const size = { value: 13 };
    const look = new ShaderMaterial({
        toneMapped: false, transparent: true, depthWrite: false,
        uniforms: { uScreen: screen, uSize: size, uGone: uniforms.uGone },
        vertexShader: `uniform vec2 uScreen; uniform float uSize; attribute vec3 _dye; attribute float _mark; varying vec2 vAt; varying vec3 vDye; varying float vMark;
void main() { vAt = position.xy * 2.0; vDye = _dye; vMark = _mark; vec4 p = projectionMatrix * viewMatrix * vec4(instanceMatrix[3].xyz, 1.0); p.xy += position.xy * uSize * 2.0 / uScreen * p.w; p.z -= 0.0006 * p.w; gl_Position = p; }`,
        fragmentShader: `uniform float uSize; uniform float uGone; varying vec2 vAt; varying vec3 vDye; varying float vMark;
float fill(float d) { return clamp(0.5 - d * uSize * 0.5, 0.0, 1.0); }
void main() {
    int m = int(vMark + 0.5);
    float r = length(vAt);
    vec2 a = abs(vAt);
    float back = fill(r - 0.94);
    float d = r - 0.62; // busy: full
    if (m == 2) d = a.x + a.y - 0.86; // waits: a square on its corner
    else if (m == 3) d = min(abs(r - 0.58) - 0.13, r - 0.24); // review: a ring with a point
    else if (m == 4) d = max(a.x, a.y) - 0.5; // stopped: a square
    else if (m == 5) d = min(max(abs(vAt.x - vAt.y) - 0.24, max(a.x, a.y) - 0.56), max(abs(vAt.x + vAt.y) - 0.24, max(a.x, a.y) - 0.56)); // failed: a cross
    else if (m == 6) d = max(vAt.y - 0.5, max(-vAt.y - 0.42, abs(vAt.x) - 0.62 * (0.5 - vAt.y))); // done: a peak
    else if (m >= 7) d = abs(r - 0.5) - 0.1; // old, off: an empty ring
    float in_ = fill(d);
    vec3 c = mix(vec3(0.03, 0.045, 0.07), vDye, in_);
    float o = max(back * 0.78, in_) * (1.0 - uGone);
    if (o < 0.01) discard;
    gl_FragColor = vec4(c, o);
    #include <colorspace_fragment>
}`,
    });
    let mesh = null;
    const matrix = new Matrix4();
    const dye = new Color();
    return {
        /** `list`: [{x, y, z, mark}] in the measure of the house. Gives back the drawing when it is a new one. */
        put(list, scene) {
            if (!mesh || mesh.instanceMatrix.count < list.length) {
                if (mesh) { mesh.removeFromParent(); mesh.geometry.dispose(); mesh.dispose(); }
                const most = Math.max(32, Math.ceil(list.length * 1.5));
                mesh = new InstancedMesh(new PlaneGeometry(1, 1), look, most);
                for (const [name, n] of [['_dye', 3], ['_mark', 1]]) mesh.geometry.setAttribute(name, new InstancedBufferAttribute(new Float32Array(most * n), n).setUsage(DynamicDrawUsage));
                mesh.frustumCulled = false; mesh.renderOrder = 8;
                scene.add(mesh);
            }
            list.forEach((p, n) => {
                mesh.setMatrixAt(n, matrix.makeTranslation(p.x, p.y, p.z));
                dye.set(colours[p.mark] ?? '#a5abb5');
                mesh.geometry.attributes._dye.setXYZ(n, dye.r, dye.g, dye.b);
                mesh.geometry.attributes._mark.setX(n, MARKS.indexOf(p.mark));
            });
            mesh.count = list.length;
            mesh.visible = list.length > 0;
            mesh.instanceMatrix.needsUpdate = mesh.geometry.attributes._dye.needsUpdate = mesh.geometry.attributes._mark.needsUpdate = true;
        },
        over(width, height, narrow) { screen.value.set(width, height); size.value = narrow ? 9 : 13; },
        hide() { if (mesh) mesh.visible = false; },
        close() { mesh?.removeFromParent(); mesh?.geometry.dispose(); mesh?.dispose(); look.dispose(); },
    };
}
