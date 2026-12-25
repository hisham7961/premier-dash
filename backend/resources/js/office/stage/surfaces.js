/**
 * What the rooms are made of. A few materials for everything, each told point by point (`_tone`, `_surf`) what colour it
 * has, how rough, metallic and bright it is; so all wood is drawn at once, and all that is painted.
 *
 * Every material of the office also reads the map of its floor (`lamps.js`): the warm light of the lamps, the shade
 * along the walls and the daylight below the windows. That costs one look into a small picture instead of a lamp a desk.
 */
import { DoubleSide, MeshDepthMaterial, MeshStandardMaterial, RepeatWrapping, SRGBColorSpace, TextureLoader, Vector2, Vector3, Vector4 } from 'three';
import { fileOf } from '../files.js';
import { HIGH, LOW } from './walls.js';

export const REACH = 4; // metres at 1 in the files of `tools/office/space`
/** Picture, its size in metres, and how often it is laid within REACH. */
const PICTURES = { floor_oak: 1.7, floor_walnut: 1.7, floor_stone: 1.5, oak: 1.83, walnut: 1.8, cloth: 0.27, carpet: 0.9 };

const SINK = /* glsl */`
attribute vec4 _wall; // across x or z, floor behind it, floor before it, its foot
uniform vec2 uEye;
float standing() {
    float across = mix(uEye.y, uEye.x, _wall.x);
    float hides = max(across, 0.0) * _wall.y + max(-across, 0.0) * _wall.z;
    return mix(${HIGH.toFixed(2)}, ${LOW.toFixed(2)}, smoothstep(0.08, 0.42, hides));
}`;
const SUNK = /* glsl */`
float top_ = standing();
if (_wall.w > top_ - 0.02) transformed = vec3(0.0, -50.0, 0.0);
else transformed.y = min(transformed.y, top_);`;

export function createSurfaces() {
    const shared = {
        uEye: { value: new Vector2(0, 1) }, uMap: { value: null }, uPlan: { value: new Vector4(0, 0, 1, 1) }, uLevel: { value: 0 },
        uLamp: { value: new Vector3() }, uDay: { value: new Vector3() }, uGlow: { value: 1 }, uCorner: { value: 1 },
    };
    const textures = {};
    const own = [];

    /** Let a material take part in the light of its floor. `toned`: it carries _tone and _surf; `sinks`: it is a wall. */
    function lit(material, { toned = false, sinks = false, glass = false } = {}) {
        if (material.userData.lit) return material;
        material.userData.lit = true;
        const before = material.onBeforeCompile;
        const key = material.customProgramCacheKey?.bind(material);
        material.onBeforeCompile = (shader, renderer) => {
            before?.call(material, shader, renderer);
            Object.assign(shader.uniforms, shared);
            shader.vertexShader = shader.vertexShader
                .replace('#include <common>', `#include <common>
varying vec3 vAt;
${toned ? 'attribute vec4 _tone;\nattribute vec4 _surf;\nvarying vec4 vTone;\nvarying vec4 vSurf;' : ''}
${sinks ? SINK : ''}`)
                .replace('#include <begin_vertex>', `#include <begin_vertex>
${sinks ? SUNK : ''}
${toned ? `vec3 dye = vec3(1.0);
#ifdef USE_BATCHING_COLOR
dye = getBatchingColor(getIndirectIndex(gl_DrawID)).rgb;
#endif
vTone = vec4(_tone.rgb * _tone.rgb * mix(vec3(1.0), dye, _surf.a), _tone.a);
vSurf = _surf;` : ''}`)
                .replace('#include <project_vertex>', `#include <project_vertex>
vec4 stands = vec4(transformed, 1.0);
#ifdef USE_BATCHING
stands = batchingMatrix * stands;
#endif
#ifdef USE_INSTANCING
stands = instanceMatrix * stands;
#endif
vAt = (modelMatrix * stands).xyz;`);
            if (toned) shader.vertexShader = shader.vertexShader.replace('#include <color_vertex>', `#if defined(USE_COLOR) || defined(USE_COLOR_ALPHA) || defined(USE_INSTANCING_COLOR) || defined(USE_BATCHING_COLOR)
vColor = vec4(1.0);
#endif`);
            let f = shader.fragmentShader.replace('#include <common>', `#include <common>
varying vec3 vAt;
uniform sampler2D uMap;
uniform vec4 uPlan;
uniform vec3 uLamp;
uniform vec3 uDay;
uniform float uLevel;
uniform float uGlow;
uniform float uCorner;
${toned ? 'varying vec4 vTone;\nvarying vec4 vSurf;' : ''}`);
            if (toned) {
                f = f.replace('#include <color_fragment>', '#include <color_fragment>\ndiffuseColor.rgb *= vTone.rgb;')
                    .replace('#include <roughnessmap_fragment>', '#include <roughnessmap_fragment>\nroughnessFactor = max(0.05, vSurf.r);')
                    .replace('#include <metalnessmap_fragment>', '#include <metalnessmap_fragment>\nmetalnessFactor = vSurf.g;')
                    .replace('#include <emissivemap_fragment>', '#include <emissivemap_fragment>\ntotalEmissiveRadiance += diffuseColor.rgb * vSurf.b * uGlow;');
            }
            if (glass) f = f.replace('#include <normal_fragment_maps>', `#include <normal_fragment_maps>
float edgeOn = pow(1.0 - abs(dot(normal, normalize(vViewPosition))), 3.0);
diffuseColor.a = min(0.85, diffuseColor.a + edgeOn * 0.3);`);
            shader.fragmentShader = f.replace('#include <aomap_fragment>', `#include <aomap_fragment>
{
    vec3 facing = (vec4(normal, 0.0) * viewMatrix).xyz;
    vec3 map = texture2D(uMap, (vAt.xz + facing.xz * 0.3 - uPlan.xy) * uPlan.zw).rgb;
    float up = vAt.y - uLevel;
    float corner = mix(1.0, mix(map.g, 1.0, smoothstep(0.0, 1.3, up)), uCorner);
    float own = ${toned ? 'vTone.a' : '1.0'};
    reflectedLight.indirectDiffuse *= own * corner;
    reflectedLight.indirectSpecular *= own * corner;
    reflectedLight.directDiffuse *= mix(1.0, own, 0.55);
    vec3 base = diffuseColor.rgb * (1.0 - metalnessFactor);
    float fromAbove = 0.62 + 0.38 * facing.y;
    reflectedLight.indirectDiffuse += base * own * corner * (uLamp * map.r * fromAbove * mix(1.0, 0.5, smoothstep(0.6, 2.7, up)) + uDay * map.b * max(0.0, facing.y) * smoothstep(1.2, 0.0, up));
}`);
        };
        material.customProgramCacheKey = () => `${key?.() ?? ''}|lit${+toned}${+sinks}${+glass}`;
        return material;
    }

    const made = (extra, how) => { const m = lit(new MeshStandardMaterial({ roughness: 0.7, envMapIntensity: 1, ...extra }), how); own.push(m); return m; };
    const materials = {
        plain: made({}, { toned: true }),
        leaf: made({ side: DoubleSide }, { toned: true }),
        oak: made({}, { toned: true }), walnut: made({}, { toned: true }), cloth: made({}, { toned: true }), stone: made({}, { toned: true }),
        glass: made({ transparent: true, opacity: 0.28, depthWrite: false }, { toned: true, glass: true }),
        floor_oak: made({}, { toned: true }), floor_walnut: made({}, { toned: true }), floor_stone: made({}, { toned: true }), carpet: made({}, { toned: true }),
        wall: made({}, { toned: true, sinks: true }), wall_oak: made({}, { toned: true, sinks: true }), wall_walnut: made({}, { toned: true, sinks: true }),
        pane: made({ transparent: true, opacity: 0.1, depthWrite: false, side: DoubleSide }, { toned: true, sinks: true, glass: true }),
    };
    const sunkenShadow = new MeshDepthMaterial();
    sunkenShadow.onBeforeCompile = (shader) => {
        shader.uniforms.uEye = shared.uEye;
        shader.vertexShader = shader.vertexShader.replace('#include <common>', `#include <common>\n${SINK}`).replace('#include <begin_vertex>', `#include <begin_vertex>\n${SUNK}`);
    };
    own.push(sunkenShadow);

    return {
        shared, materials, sunkenShadow, lit,
        /** The pictures. Resolves when all are there; one that does not come leaves its material plain and is told. */
        load(anisotropy, onTrouble) {
            const loader = new TextureLoader();
            const wear = { floor_oak: ['floor_oak'], floor_walnut: ['floor_walnut'], floor_stone: ['floor_stone', 'stone'], oak: ['oak', 'wall_oak'], walnut: ['walnut', 'wall_walnut'], cloth: ['cloth', 'carpet'] };
            return Promise.all(Object.entries(wear).map(async ([name, worn]) => {
                try {
                    const file = fileOf(`rooms/${name}.webp`);
                    if (!file) throw new Error(name);
                    const picture = await loader.loadAsync(file);
                    for (const key of worn) {
                        const texture = key === worn[0] ? picture : picture.clone();
                        texture.colorSpace = SRGBColorSpace;
                        texture.wrapS = texture.wrapT = RepeatWrapping;
                        texture.anisotropy = anisotropy;
                        const metres = PICTURES[key.replace('wall_', '')] ?? PICTURES[name];
                        const scale = (key.startsWith('floor') || key === 'carpet' ? 1 : REACH) / metres;
                        texture.repeat.set(scale, scale);
                        textures[key] = texture;
                        materials[key].map = texture;
                        materials[key].needsUpdate = true;
                    }
                } catch {
                    onTrouble?.('files_missing');
                }
            }));
        },
        anisotropy(n) { for (const t of Object.values(textures)) { t.anisotropy = n; t.needsUpdate = true; } },
        close() {
            for (const t of Object.values(textures)) t.dispose();
            for (const m of own) m.dispose();
        },
    };
}
