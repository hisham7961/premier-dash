/**
 * What the people of the office are made of: skin, cloth and hair out of one picture each, cloth and accent dyed while it is
 * drawn. A mask says where: red the cloth, green the accent, blue how dull the surface is (nothing at all: the inside
 * of the mouth, where hardly any light comes in).
 */
import { Color, DoubleSide, MeshStandardMaterial, Vector2 } from 'three';

export const CLOTHS = { navy: '#1d283b', charcoal: '#2f3238', sand: '#a99272', slate: '#434d59', olive: '#363a2e', burgundy: '#431d28', ivory: '#ded7ca', black: '#18191d' };
export const ACCENTS = { teal: '#1b716c', white: '#f1f0ec', sky: '#a9c6e2', sand: '#d2bd9c', rose: '#cf8f92', silver: '#b9c0c8' };
const DYED = 1 / 0.35; // the pictures hold the light and shade of dyed cloth around this mean

export function cloth(being) {
    const material = new MeshStandardMaterial({ side: DoubleSide, alphaTest: 0.42, alphaToCoverage: true, metalness: 0, roughness: 1 });
    const dye = { cloth: { value: new Color(CLOTHS.navy) }, accent: { value: new Color(ACCENTS.white) }, mask: { value: null }, part: { value: 1 } };
    material.name = `office-people-${being}`;
    material.userData.dye = dye;
    material.onBeforeCompile = (shader) => {
        Object.assign(shader.uniforms, { dyeCloth: dye.cloth, dyeAccent: dye.accent, dyeMask: dye.mask, seenPart: dye.part });
        shader.fragmentShader = shader.fragmentShader
            .replace('#include <common>', '#include <common>\nuniform vec3 dyeCloth;\nuniform vec3 dyeAccent;\nuniform sampler2D dyeMask;\nuniform float seenPart;\nvec3 dyeAt;')
            .replace('#include <map_fragment>', `#include <map_fragment>
    dyeAt = texture2D(dyeMask, vMapUv).rgb;
    diffuseColor.rgb = mix(diffuseColor.rgb, diffuseColor.rgb * dyeCloth * ${DYED.toFixed(4)}, dyeAt.r);
    diffuseColor.rgb = mix(diffuseColor.rgb, diffuseColor.rgb * dyeAccent * ${DYED.toFixed(4)}, dyeAt.g);
    diffuseColor.rgb = min(diffuseColor.rgb, vec3(0.93));`)
            .replace('#include <roughnessmap_fragment>', 'bool inMouth = dyeAt.b < 0.06;\nfloat roughnessFactor = inMouth ? 1.0 : dyeAt.b;')
            .replace('#include <opaque_fragment>', `if (inMouth) outgoingLight *= 0.42;
#ifdef ALPHA_TO_COVERAGE
    diffuseColor.a *= seenPart; // the edge of the hair is as soft as the picture has samples
#else
    diffuseColor.a = seenPart;
#endif
#include <opaque_fragment>`);
    };
    material.customProgramCacheKey = () => 'office-people';
    return material;
}

export function dyeIt(material, clothKey, accentKey) {
    const { dye } = material.userData;
    dye.cloth.value.set(CLOTHS[clothKey] ?? CLOTHS.navy);
    dye.accent.value.set(ACCENTS[accentKey] ?? ACCENTS.white);
}

export function clad(material, { map, mask, normal }) {
    const before = Boolean(material.normalMap);
    material.map = map;
    material.normalMap = normal ?? null;
    if (normal) material.normalScale = new Vector2(0.9, 0.9);
    material.userData.dye.mask.value = mask;
    if (before !== Boolean(normal) || !material.userData.once) material.needsUpdate = true;
    material.userData.once = true;
}
