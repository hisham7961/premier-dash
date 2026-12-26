/**
 * The light of the rooms, for a whole house at once. `surfaces.js` lights one floor by its map; here the same materials
 * learn to find the map of the floor a point lies on, how brightly its room is lit, that a ceiling keeps the sun out, and
 * to go up with their floor on the way in. Nothing of `surfaces.js` is changed: while no house is seen its sum is as before.
 */
import { Vector2, Vector3, Vector4 } from 'three';
import { STOREY } from '../../plan.js';
import { MOST, SLAB } from './house.js';

/** What has to stand in the shader of a lit material for this to take hold; `stack.test` watches over it. */
export const HOOKS = ['uniform vec4 uPlan;', 'uniform float uLevel;', 'uniform vec3 uLamp;', 'vec3 totalDiffuse = '];

export function stackUniforms() {
    return {
        uStack: { value: new Vector4(0, 1, -9, 0) }, // number of floors, or 0 where only one is seen; how much of the lamps; the floor one goes to; how far it has lost its roof
        uPlans: { value: Array.from({ length: MOST }, () => new Vector4(0, 0, 1, 1)) },
        uRooms: { value: null }, uCast: { value: new Vector3() }, uDeep: { value: new Vector2(18, 0) }, uRise: { value: 0 }, uRoomLight: { value: new Vector3() },
    };
}

export function stackShader(shader, own, shared) {
    if (!shader.fragmentShader.includes(HOOKS[0])) return shader; // a material that takes no part in the light of the rooms
    Object.assign(shader.uniforms, own, { uPlanOne: shared.uPlan, uLevelOne: shared.uLevel, uLampOne: shared.uLamp });
    shader.vertexShader = shader.vertexShader
        .replace('#include <common>', '#include <common>\nuniform vec4 uStack;\nuniform float uRise;')
        .replace('#include <logdepthbuf_vertex>', `if (uStack.x > 0.5 && vAt.y > (uStack.z + 1.0) * ${STOREY.toFixed(2)} - ${(SLAB + 0.08).toFixed(2)} && uRise > 0.0) { mvPosition += viewMatrix * vec4(0.0, uRise, 0.0, 0.0); gl_Position = projectionMatrix * mvPosition; }
#include <logdepthbuf_vertex>`);
    shader.fragmentShader = shader.fragmentShader
        .replace(HOOKS[0], `uniform vec4 uPlanOne; uniform vec4 uStack; uniform vec4 uPlans[${MOST}]; uniform sampler2D uRooms; uniform vec3 uCast; uniform vec2 uDeep; uniform vec3 uRoomLight;
float storey() { return clamp(floor((vAt.y + ${SLAB.toFixed(2)}) / ${STOREY.toFixed(2)}), 0.0, uStack.x - 1.0); }
vec4 planHere() { return uStack.x > 0.5 ? uPlans[int(storey())] : uPlanOne; }
float bared() { return uStack.x < 0.5 ? 1.0 : abs(storey() - uStack.z) < 0.5 ? uStack.w : 0.0; }
float litHere() { vec4 q = planHere(); return uStack.x > 0.5 ? mix(texture2D(uRooms, (vAt.xz - q.xy) * q.zw).r * uStack.y, 1.0, bared()) : 1.0; }
#define uPlan planHere()`)
        .replace(HOOKS[1], `uniform float uLevelOne;\n#define uLevel (uStack.x > 0.5 ? storey() * ${STOREY.toFixed(2)} : uLevelOne)`)
        .replace(HOOKS[2], 'uniform vec3 uLampOne;\n#define uLamp (uLampOne * litHere() * (uStack.x > 0.5 ? 2.5 - 1.5 * bared() : 1.0))')
        .replace(HOOKS[3], `if (uStack.x > 0.5) {
    // under a ceiling: the sun only as far as it falls in below the slab, less of the sky, and the light of the room itself
    float open_ = bared();
    float up_ = vAt.y - storey() * ${STOREY.toFixed(2)};
    float falls = ${(STOREY - SLAB).toFixed(2)} - up_ - (uDeep.x + 1.0 - vAt.z) * uCast.y / max(0.05, uCast.z);
    float sun_ = max(open_, smoothstep(-0.25, 0.25, falls) * uDeep.y);
    reflectedLight.directDiffuse *= sun_; reflectedLight.directSpecular *= sun_;
    float depth_ = smoothstep(9.0, 0.0, uDeep.x - vAt.z);
    float sky_ = mix(mix(0.08, 0.34, depth_) * (0.35 + 0.65 * uDeep.y), 1.0, open_);
    reflectedLight.indirectDiffuse *= sky_; reflectedLight.indirectSpecular *= mix(0.6, 1.0, open_);
    reflectedLight.indirectDiffuse += diffuseColor.rgb * (1.0 - metalnessFactor) * uRoomLight * litHere() * (1.0 - open_) * mix(0.42, 1.25, pow(smoothstep(0.0, 2.8, up_), 1.6)); // it comes from the edge of the ceiling and falls off below it
}
vec3 totalDiffuse = `);
    return shader;
}

/** Lets every material of `surfaces`, and whatever it lights later, take part. */
export function stacked(surfaces, own = stackUniforms()) {
    const known = new WeakSet();
    const join = (material) => {
        if (known.has(material)) return material;
        known.add(material);
        const before = material.onBeforeCompile;
        const key = material.customProgramCacheKey?.bind(material);
        material.onBeforeCompile = (shader, renderer) => { before?.call(material, shader, renderer); stackShader(shader, own, surfaces.shared); };
        material.customProgramCacheKey = () => `${key?.() ?? ''}|house`;
        material.needsUpdate = true;
        return material;
    };
    for (const m of Object.values(surfaces.materials)) join(m);
    const { lit } = surfaces;
    surfaces.lit = (material, how) => join(lit(material, how));
    surfaces.house = own;
    return surfaces;
}
