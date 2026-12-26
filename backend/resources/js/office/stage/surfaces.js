/**
 * What the rooms are made of. A few materials for everything, each told point by point (`_tone`, `_surf`) what colour it
 * has, how rough, metallic and bright it is; so all wood is drawn at once, and all that is painted.
 *
 * Every material of the office also reads the map of its floor (`lamps.js`): the warm light of the lamps, the shade
 * along the walls and the daylight below the windows. That costs one look into a small picture instead of a lamp a desk.
 */
import { Color, DoubleSide, Matrix4, MeshDepthMaterial, MeshStandardMaterial, RepeatWrapping, SRGBColorSpace, TextureLoader, Vector2, Vector3, Vector4 } from 'three';
import { fileOf } from '../files.js';
import { MOST } from './lamps.js';
import { ARRANGED, HIGH, SLOPE, TURNS } from './walls.js';

export const REACH = 4; // metres at 1 in the files of `tools/office/space`
/** Picture, its size in metres, and how often it is laid within REACH. */
const PICTURES = { floor_oak: 1.7, floor_walnut: 1.7, floor_stone: 1.5, oak: 1.83, walnut: 1.8, cloth: 0.27, carpet: 0.9 };

const DARK = '#c3cdd0'; // what walnut keeps of its picture: dark beside the floor, and brown rather than red

const f = (n) => n.toFixed(3);
/** `standing` of walls.js for the shader. A part whose foot is below zero lies on its wall and goes down with it. */
const SINK = /* glsl */`
attribute vec4 _wall; // the way it looks (x, z), how low it goes (below zero: floor on both sides), its foot
#ifdef USE_INSTANCING
attribute vec4 _part;
#endif
uniform vec2 uEye;
uniform float uLow; // 0 to 1: somebody arranges the floor, and all walls go down
uniform float uStreet; // seen from the street: the glass of the house stands there, not the rail of the floor
uniform vec4 uHouse; // the middle of the floor, half its width and depth
float standing(vec2 at) {
    float across = dot(_wall.xy, uEye);
    float both = step(_wall.z, 0.0);
    float part = smoothstep(${f(TURNS[0])}, ${f(TURNS[1])}, mix(max(across, 0.0), abs(across), both));
    float outer = (1.0 - both) * step(0.5, dot(_wall.xy, _wall.xy));
    float slope = dot(at - uHouse.xy, uEye) / dot(abs(uEye), uHouse.zw);
    part = max(part, outer * smoothstep(${f(SLOPE[0])}, ${f(SLOPE[1])}, slope));
    float high = mix(${f(HIGH)}, abs(_wall.z), part) * (1.0 - uStreet * outer * smoothstep(0.02, 0.2, across));
    return mix(high, min(high, ${f(ARRANGED)}), uLow);
}`;
const SUNK = /* glsl */`
float foot_ = _wall.w;
vec4 where_ = vec4(position, 1.0);
#ifdef USE_INSTANCING
foot_ = _part.w;
where_ = instanceMatrix * where_;
#endif
where_ = modelMatrix * where_;
float top_ = standing(where_.xz);
if (foot_ < 0.0) transformed.y += min(top_, -foot_) + foot_;
else transformed.y = min(transformed.y, top_ + max(0.0, transformed.y - top_) * 0.02 * uLow); // what lay above stays above by a hair`;
/** Behind the glazing that is seen from within lies the town: in the day a pale one in the haze, in the evening its lights. From outside the same glass is clear. */
const BEYOND = /* glsl */`
vBeyond = step(0.0, _wall.z) * step(0.5, dot(_wall.xy, _wall.xy)) * smoothstep(0.1, 0.35, -dot(_wall.xy, uEye));`;
const TOWN = /* glsl */`
varying float vBeyond;
uniform vec3 uSky;
uniform vec3 uHaze;
uniform vec3 uTown;
uniform float uNight;
float dice(float n) { return fract(sin(n * 91.7) * 4371.3); }
vec3 town(float along, float up) {
    vec3 c = mix(uHaze, uSky, smoothstep(0.7, 2.7, up));
    for (int k = 0; k < 2; k++) {
        float wide = k == 0 ? 0.62 : 0.95;
        float n = floor(along / wide) + float(k) * 57.0;
        float in_ = fract(along / wide);
        float high = (k == 0 ? 1.25 : 0.72) + dice(n) * (k == 0 ? 0.95 : 0.7);
        float house = smoothstep(high + 0.05, high - 0.05, up) * smoothstep(0.0, 0.07, in_) * smoothstep(1.0, 0.93, in_);
        c = mix(c, mix(uHaze, uTown, k == 0 ? 0.5 : 0.95), house * 0.85);
        vec2 cell = vec2(in_ * 6.0, up * 7.0);
        float lit = step(0.84, dice(n * 7.0 + floor(cell.x) * 3.0 + floor(cell.y) * 17.0)) * smoothstep(0.5, 0.15, length(fract(cell) - 0.5));
        c += vec3(1.0, 0.62, 0.28) * lit * house * uNight * 0.45;
    }
    return c;
}`;

export function createSurfaces() {
    const shared = {
        uEye: { value: new Vector2(0, 1) }, uStreet: { value: 0 }, uLow: { value: 0 }, uHouse: { value: new Vector4(0, 0, 1, 1) }, uMap: { value: null }, uPlan: { value: new Vector4(0, 0, 1, 1) }, uLevel: { value: 0 },
        uLamp: { value: new Vector3() }, uDay: { value: new Vector3() }, uGlow: { value: 1 }, uCorner: { value: 1 }, uGleam: { value: 0.7 }, uMirror: { value: null }, uMirrorAt: { value: new Matrix4() }, uShine: { value: 0 }, uSky: { value: new Color() }, uHaze: { value: new Color() }, uTown: { value: new Color() }, uNight: { value: 0 }, uAbove: { value: new Color('#7d6a5a') },
    };
    const textures = {};
    const own = [];

    /** Let a material take part in the light of its floor. `toned`: it carries _tone and _surf; `sinks`: it is a wall. */
    function lit(material, { toned = false, sinks = false, glass = false, shines = false } = {}) {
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
${toned ? 'attribute vec4 _tone;\nattribute vec4 _surf;\nvarying vec4 vTone;\nvarying vec4 vSurf;\nvarying float vOn;' : ''}
${sinks ? SINK : ''}${sinks && glass ? '\nvarying float vBeyond;' : ''}`)
                .replace('#include <begin_vertex>', `#include <begin_vertex>
${sinks ? SUNK : ''}${sinks && glass ? BEYOND : ''}
${toned ? `vec3 dye = vec3(1.0);
vOn = 1.0;
#ifdef USE_BATCHING_COLOR
vec4 own_ = getBatchingColor(getIndirectIndex(gl_DrawID));
dye = own_.rgb;
vOn = own_.a;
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
${shines ? 'uniform sampler2D uMirror;\nuniform mat4 uMirrorAt;\nuniform float uShine;' : ''}
uniform sampler2D uMap;
uniform vec4 uPlan;
uniform vec3 uLamp;
uniform vec3 uDay;
uniform float uLevel;
uniform float uGlow;
uniform float uCorner;
${glass ? 'uniform float uGleam;' : ''}
${toned ? 'varying vec4 vTone;\nvarying vec4 vSurf;\nvarying float vOn;' : ''}
${glass && sinks ? TOWN : ''}
vec3 lampsAt(vec2 at) { vec4 m = texture2D(uMap, (at - uPlan.xy) * uPlan.zw); return vec3(m.r * m.r, m.a * m.a, m.g) * vec3(${MOST.toFixed(2)}, ${MOST.toFixed(2)}, 1.0); }`);
            if (toned) {
                f = f.replace('#include <color_fragment>', '#include <color_fragment>\ndiffuseColor.rgb *= vTone.rgb;\nfloat isScreen = step(0.02, vSurf.b) * step(0.5, vSurf.g);\ndiffuseColor.rgb *= mix(1.0, mix(0.035, 1.0, vOn), isScreen);')
                    .replace('#include <roughnessmap_fragment>', '#include <roughnessmap_fragment>\nroughnessFactor = max(0.05, vSurf.r);')
                    .replace('#include <metalnessmap_fragment>', '#include <metalnessmap_fragment>\nmetalnessFactor = vSurf.g * (1.0 - isScreen);')
                    .replace('#include <emissivemap_fragment>', '#include <emissivemap_fragment>\ntotalEmissiveRadiance += diffuseColor.rgb * vSurf.b * uGlow * vOn;');
            }
            if (glass) f = f.replace('#include <normal_fragment_maps>', `#include <normal_fragment_maps>
float edgeOn = pow(1.0 - abs(dot(normal, normalize(vViewPosition))), 3.0);
diffuseColor.a = min(0.85, diffuseColor.a * 0.8 + edgeOn * 0.5);`);
            shader.fragmentShader = f.replace('#include <aomap_fragment>', `#include <aomap_fragment>
{
    vec3 facing = (vec4(normal, 0.0) * viewMatrix).xyz;
    vec2 at = vAt.xz + facing.xz * 0.28;
    vec3 here = lampsAt(at);
    float day = texture2D(uMap, (at - uPlan.xy) * uPlan.zw).b;
    float up = vAt.y - uLevel;
    float corner = mix(1.0, mix(here.z, 1.0, smoothstep(0.0, 1.5, up)), uCorner);
    float own = ${toned ? 'vTone.a' : '1.0'};
    reflectedLight.indirectDiffuse *= own * corner;
    reflectedLight.indirectSpecular *= mix(own, 1.0, 0.25) * corner;
    reflectedLight.directDiffuse *= mix(1.0, own, 0.55);
    // the lamps: how much of them is here, and from where: towards where it gets brighter
    float level = smoothstep(0.0, 1.25, up);
    float lamp = mix(here.x, here.y, level) * mix(1.0, 0.42, smoothstep(1.7, 2.8, up));
    vec2 rise = vec2(lampsAt(at + vec2(0.34, 0.0)).y, lampsAt(at + vec2(0.0, 0.34)).y) - here.y;
    vec3 from = normalize(vec3(rise * 3.2 / (here.y + 0.12), mix(1.0, 0.2, smoothstep(0.7, 1.9, up))).xzy);
    float upright = 1.0 - abs(facing.y);
    lamp *= mix(1.0, 0.66 + 0.6 * exp(-pow((up - 1.72) * 1.35, 2.0)), upright * upright);
    float turned = max(0.0, 0.42 + 0.58 * dot(facing, from));
    vec3 base = diffuseColor.rgb * (1.0 - metalnessFactor);
    reflectedLight.indirectDiffuse += base * own * corner * (uLamp * lamp * turned + uDay * day * max(0.0, facing.y) * smoothstep(1.4, 0.0, up));
    // and their soft shine on wood, stone and leather
    vec3 eye_ = (vec4(normalize(vViewPosition), 0.0) * viewMatrix).xyz;
    float smooth_ = 1.0 - roughnessFactor;
    float shine = pow(max(0.0, dot(reflect(-eye_, facing), from)), mix(5.0, 60.0, smooth_ * smooth_)) * smooth_ * smooth_;
    reflectedLight.indirectSpecular += uLamp * lamp * shine * own * mix(vec3(0.16), diffuseColor.rgb, metalnessFactor);
${glass ? `{ // what a sheet of glass gives back: soft bands of light that wander as one moves
        float slant = dot(vAt.xz, vec2(0.62, 0.46)) + up * 0.42 + (eye_.x - eye_.z) * 5.0;
        float band = smoothstep(0.35, 0.8, sin(slant * 2.1)) * 0.6 + smoothstep(0.55, 0.85, sin(slant * 5.3 + 1.3)) * 0.4;
        float gleam = band * (1.0 - abs(facing.y)) * smoothstep(-0.1, 1.2, up);
        totalEmissiveRadiance += vec3(1.0, 0.95, 0.88) * gleam * uGleam;
        diffuseColor.a += gleam * 0.16;
    }` : ''}
${glass && sinks ? `if (vBeyond > 0.0) {
        vec3 way_ = vAt - cameraPosition;
        vec3 far_ = town(atan(way_.x, -way_.z) * 34.0 + 40.0 + vAt.z * 0.35, up);
        reflectedLight.directDiffuse *= 1.0 - vBeyond; reflectedLight.indirectDiffuse *= 1.0 - vBeyond; reflectedLight.directSpecular *= 1.0 - vBeyond;
        totalEmissiveRadiance = totalEmissiveRadiance * mix(1.0, 0.35, vBeyond) + far_ * vBeyond;
        diffuseColor.a = mix(diffuseColor.a, 0.96, vBeyond);
    }` : ''}
${shines ? `if (uShine > 0.0) {
        vec4 back = uMirrorAt * vec4(vAt.x, uLevel, vAt.z, 1.0);
        float grain = dot(diffuseColor.rgb, vec3(0.6));
        vec2 spot = back.xy / back.w + (grain - 0.15) * 0.004;
        vec3 seen_ = textureLod(uMirror, spot, 1.6).rgb * 0.6 + textureLod(uMirror, spot, 3.2).rgb * 0.4;
        float keen = 0.17 + 0.7 * pow(1.0 - max(0.0, eye_.y), 3.0);
        reflectedLight.indirectSpecular = mix(reflectedLight.indirectSpecular, seen_, clamp(keen * smooth_ * 1.5, 0.0, 0.55) * facing.y);
    }` : ''}
}`);
        };
        material.customProgramCacheKey = () => `${key?.() ?? ''}|lit${+toned}${+sinks}${+glass}${+shines}`;
        return material;
    }

    const made = (extra, how) => { const m = lit(new MeshStandardMaterial({ roughness: 0.7, envMapIntensity: 1, ...extra }), how); own.push(m); return m; };
    const materials = {
        plain: made({}, { toned: true }),
        leaf: made({ side: DoubleSide }, { toned: true }),
        oak: made({}, { toned: true }), walnut: made({ color: DARK }, { toned: true }), cloth: made({}, { toned: true }), stone: made({}, { toned: true }),
        glass: made({ transparent: true, opacity: 0.28, depthWrite: false }, { toned: true, glass: true }),
        floor_oak: made({ color: '#efe7dd' }, { toned: true, shines: true }), floor_walnut: made({ color: '#dde4e6' }, { toned: true, shines: true }), floor_stone: made({}, { toned: true, shines: true }), carpet: made({}, { toned: true }),
        wall: made({}, { toned: true, sinks: true }), wall_stone: made({}, { toned: true, sinks: true }), wall_walnut: made({ color: DARK }, { toned: true, sinks: true }),
        pane: made({ transparent: true, opacity: 0.1, depthWrite: false, side: DoubleSide }, { toned: true, sinks: true, glass: true }),
    };
    const sunkenShadow = new MeshDepthMaterial();
    sunkenShadow.onBeforeCompile = (shader) => {
        Object.assign(shader.uniforms, { uEye: shared.uEye, uStreet: shared.uStreet, uLow: shared.uLow, uHouse: shared.uHouse });
        shader.vertexShader = shader.vertexShader.replace('#include <common>', `#include <common>\n${SINK}`).replace('#include <begin_vertex>', `#include <begin_vertex>\n${SUNK}`);
    };
    own.push(sunkenShadow);

    return {
        shared, materials, sunkenShadow, lit,
        /** The pictures. Resolves when all are there; one that does not come leaves its material plain and is told. */
        load(anisotropy, onTrouble) {
            const loader = new TextureLoader();
            const wear = { floor_oak: ['floor_oak'], floor_walnut: ['floor_walnut'], floor_stone: ['floor_stone', 'stone', 'wall_stone'], oak: ['oak'], walnut: ['walnut', 'wall_walnut'], cloth: ['cloth', 'carpet'] };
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
