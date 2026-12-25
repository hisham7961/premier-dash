/**
 * The files of the people: each is asked for once, shared by everybody who looks like that, and counted. What the first
 * picture needs is small (`<key>.glb`, `<key>.small.webp`, the first movements); the rest comes while the office is seen.
 */
import { FileLoader, LinearMipmapLinearFilter, SRGBColorSpace, Texture } from 'three';
import { GLTFLoader } from 'three/addons/loaders/GLTFLoader.js';
import { BONES, clipOf } from './movements.js';

const AT_ONCE = 6;
const FACE = 28;

const fromHere = (url) => new FileLoader().setResponseType('arraybuffer').loadAsync(url);

/** `first`: resolves when the first picture stands; what is only seen from near and what comes after standing and sitting is not asked for before. */
export function createLibrary({ find, read = fromHere, first = Promise.resolve() }) {
    const loader = new GLTFLoader();
    const kept = new Map();
    const waiting = [];
    let going = 0, bytes = 0, closed = false;

    const turn = () => {
        while (going < AT_ONCE && waiting.length) {
            const { job, done, fail } = waiting.shift();
            going += 1;
            job().then(done, fail).finally(() => { going -= 1; turn(); });
        }
    };
    const queued = (job, soon) => new Promise((done, fail) => { waiting[soon ? 'unshift' : 'push']({ job, done, fail }); turn(); });
    const once = (name, job, soon) => {
        if (!kept.has(name)) kept.set(name, queued(job, soon).catch((error) => { kept.delete(name); throw error; }));
        return kept.get(name);
    };
    const raw = async (name) => {
        const url = find(`people/${name}`);
        if (!url) throw new Error(`no file people/${name}`);
        const data = await read(url).catch(() => { throw new Error(`people/${name} did not come`); });
        bytes += data.byteLength;
        return data;
    };
    const shapes = (name, soon) => once(name, async () => loader.parseAsync(await raw(name), ''), soon);
    const picture = (name, colour, soon) => once(name, async () => {
        const url = find(`people/${name}`);
        if (!url) throw new Error(`no file people/${name}`);
        const image = new Image();
        image.decoding = 'async';
        image.src = url;
        await image.decode();
        bytes += performance.getEntriesByName(image.src).at(-1)?.encodedBodySize ?? 0;
        const texture = new Texture(image);
        texture.flipY = false;
        texture.minFilter = LinearMipmapLinearFilter;
        texture.anisotropy = 4;
        if (colour) texture.colorSpace = SRGBColorSpace;
        texture.needsUpdate = true;
        if (closed) texture.dispose();
        return texture;
    }, soon);

    const meshOf = (gltf, name) => {
        let found = null;
        gltf.scene.traverse((o) => { if (o.isMesh && o.name === name) found = o; });
        if (!found) throw new Error(`no ${name} in the file`);
        const { ai, all, human } = found.userData.ai === undefined ? found.geometry.userData : found.userData;
        return { geometry: found.geometry, ranges: { ai: [0, ai + all], human: [ai, all + human], none: [ai, all] } };
    };

    return {
        /** What stands from the first picture on: the bones, three of the four levels, the small picture. */
        async base(key) {
            return once(`#${key}`, async () => {
                const [gltf, map, mask] = await Promise.all([raw(`${key}.glb`).then((d) => loader.parseAsync(d, '')), picture(`${key}.small.webp`, true, true), picture(`${key}.mask.webp`, false, true)]);
                const extras = gltf.asset.extras;
                const face = await gltf.parser.getDependency('accessor', extras.face);
                return { ...skeletonOf(gltf), middle: meshOf(gltf, 'middle'), far: meshOf(gltf, 'far'), away: meshOf(gltf, 'away'), map, mask, tall: extras.tall, wears: extras.wears, face: shiftsOf(face) };
            }, true);
        },
        /** What is only seen from near. */
        async near(key) {
            await first;
            const [gltf, map, normal] = await Promise.all([shapes(`${key}.near.glb`), picture(`${key}.webp`, true), picture(`${key}.normal.webp`, false)]);
            return { near: meshOf(gltf, 'near'), map, normal };
        },
        async clips(kind, more) {
            if (more) await first;
            const gltf = await shapes(`moves.${kind}${more ? '.more' : ''}.glb`, true);
            return gltf.animations.map(clipOf);
        },
        bytes: () => bytes,
        async close() {
            closed = true;
            for (const job of kept.values()) {
                job.then((it) => {
                    it?.dispose?.();
                    it?.scene?.traverse((o) => o.geometry?.dispose());
                    for (const level of ['middle', 'far', 'away']) it?.[level]?.geometry.dispose();
                }).catch(() => {});
            }
            kept.clear();
        },
    };
}

/** `[look, bone, 6]` in metres and radians, out of the numbers of the file. */
function shiftsOf(accessor) {
    const out = new Float32Array(accessor.count * 3);
    for (let i = 0; i < accessor.count; i++) for (let k = 0; k < 3; k++) out[i * 3 + k] = accessor.getComponent(i, k) * (i % 2 ? 1.5 : 0.05);
    return out;
}

/** Bones by the names of movements.js, and the way from a point of the shape at rest to the bone (12 numbers, by columns). */
export function skeletonOf(gltf) {
    let skin = null;
    gltf.scene.traverse((o) => { if (o.isSkinnedMesh) skin = o.skeleton; });
    const names = skin.bones.map((b) => b.name);
    const count = names.length;
    const inverse = new Float32Array(count * 12), rest = new Float32Array(count * 3);
    skin.boneInverses.forEach((m, i) => { for (let c = 0; c < 4; c++) for (let r = 0; r < 3; r++) inverse[i * 12 + c * 3 + r] = m.elements[c * 4 + r]; });
    // where a bone is at rest: the point that comes to its middle
    const e = skin.boneInverses[0].elements;
    const unit = Math.hypot(e[0], e[1], e[2]);
    skin.boneInverses.forEach((m, i) => {
        const v = m.elements;
        for (let k = 0; k < 3; k++) rest[i * 3 + k] = -(v[k * 4] * v[12] + v[k * 4 + 1] * v[13] + v[k * 4 + 2] * v[14]) / (unit * unit);
    });
    const places = new Float32Array(BONES.length * 3);
    BONES.forEach((b, i) => { const bone = skin.bones[names.indexOf(b)]; if (i) bone.position.toArray(places, i * 3); });
    return { names, count, index: BONES.map((b) => names.indexOf(b)), inverse, rest, unit, places, faceAt: names.indexOf('Head') + 1, faceCount: FACE };
}
