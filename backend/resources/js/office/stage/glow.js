/**
 * The soft light around a lamp, as the eye sees it: a round sheet that always looks to the one who looks, added to the
 * picture behind it. One stroke for all lamps of a floor.
 */
import { AdditiveBlending, Color, DynamicDrawUsage, InstancedBufferAttribute, InstancedMesh, Matrix4, PlaneGeometry, ShaderMaterial } from 'three';
import { HIGH, LOW, standing } from './walls.js';

export function createGlow({ scene }) {
    const look = new ShaderMaterial({
        transparent: true, depthWrite: false, toneMapped: false, blending: AdditiveBlending,
        uniforms: { tone: { value: new Color('#ffb469') }, strong: { value: 0.3 } },
        vertexShader: `attribute vec2 halo; varying vec2 vAt; varying float vOn;
void main() {
    vAt = position.xy * 2.0; vOn = halo.y;
    vec4 middle = modelViewMatrix * instanceMatrix * vec4(0.0, 0.0, 0.0, 1.0);
    middle.xy += position.xy * 2.0 * halo.x;
    middle.z += 0.25;
    gl_Position = projectionMatrix * middle;
}`,
        fragmentShader: `uniform vec3 tone; uniform float strong; varying vec2 vAt; varying float vOn;
void main() {
    float r = length(vAt);
    if (r > 1.0 || vOn < 0.01) discard;
    float a = pow(1.0 - r, 2.2);
    gl_FragColor = vec4(tone * a * strong * vOn, 1.0);
    #include <colorspace_fragment>
}`,
    });
    let mesh = null;
    let lamps = [];
    let is = () => true;
    let eye = { x: 0, z: 1 };
    let low = 0;
    const matrix = new Matrix4();
    const light = () => {
        if (!mesh) return;
        const halo = mesh.geometry.attributes.halo;
        lamps.forEach((l, n) => {
            const gone = low > 0.05 && l.y > 1.6 ? true : l.hangs && standing([l.hangs.x, 0, 1, l.hangs.z], eye) < (HIGH + LOW) / 2;
            halo.setXY(n, l.halo, !gone && (l.when === 'always' || is(l.when, l.key)) ? 1 : 0);
        });
        halo.needsUpdate = true;
    };
    const clear = () => { mesh?.removeFromParent(); mesh?.geometry.dispose(); mesh?.dispose(); mesh = null; };
    return {
        /** The lamps of the shown floor (`lampsOf` of lamps.js). */
        under(list, level) {
            clear();
            lamps = list.filter((l) => l.halo > 0);
            if (!lamps.length) return;
            mesh = new InstancedMesh(new PlaneGeometry(1, 1), look, lamps.length);
            mesh.geometry.setAttribute('halo', new InstancedBufferAttribute(new Float32Array(lamps.length * 2), 2).setUsage(DynamicDrawUsage));
            mesh.frustumCulled = false;
            mesh.renderOrder = 6;
            lamps.forEach((l, n) => mesh.setMatrixAt(n, matrix.makeTranslation(l.x, level + l.y, l.z)));
            light();
            scene.add(mesh);
        },
        light(now) { is = now; light(); },
        turned(from) { eye = { x: from.x, z: from.y }; light(); },
        /** The walls go down: what hangs on them comes down, and its halo is gone. */
        low(part) { const was = low > 0.05; low = part; if (was !== low > 0.05) light(); },
        strength(n) { look.uniforms.strong.value = n; },
        close() { clear(); look.dispose(); },
    };
}
