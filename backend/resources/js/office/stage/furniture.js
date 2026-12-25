/**
 * All furniture of all floors, drawn in one stroke a material (`BatchedMesh`), each shape kept once. Far away the plain
 * shapes stand; the fine ones come from a second file when somebody looks closely.
 */
import { BatchedMesh, BufferAttribute, Color, Matrix4, Quaternion, Vector3, Vector4 } from 'three';
import { GLTFLoader } from 'three/addons/loaders/GLTFLoader.js';
import { fileOf } from '../files.js';
import { within } from '../plan.js';
import { dressed, FULL } from './dress.js';
import { REACH } from './surfaces.js';
import { HIGH, LOW, standing } from './walls.js';

const UP = new Vector3(0, 1, 0);
const matrix = new Matrix4();
const spot = new Vector3();
const spin = new Quaternion();
const size = new Vector3(REACH, REACH, REACH);

export function createFurniture({ scene, surfaces, onTrouble }) {
    const files = { plain: null, fine: null }; // name of a shape → material → geometry
    let batches = new Map();
    let things = [];
    let seats = new Map();
    let world = null;
    let shown = null;
    let closed = false;
    let burns = () => true;
    let counts = {};
    let eye = { x: 0, z: 1 };
    const dye = new Color();
    const tinge = new Vector4();

    async function load(level) {
        if (files[level]) return true;
        const address = fileOf(`rooms/${level}.glb`);
        try {
            if (!address) throw new Error(level);
            const read = await new GLTFLoader().loadAsync(address);
            if (closed) return false;
            const shapes = new Map();
            read.scene.traverse((o) => {
                if (!o.isMesh) return;
                const name = shapeName(o, read.parser);
                if (!shapes.has(name)) shapes.set(name, new Map());
                shapes.get(name).set(o.material.name, surfaced(o.geometry));
                o.material.dispose();
            });
            files[level] = shapes;
        } catch {
            onTrouble?.('files_missing');
            return false;
        }
        if (world) build();
        return true;
    }

    /** How the surface answers light, written out for each point: the file says it once for all that follow one another alike (`write_glb`). */
    function surfaced(geometry) {
        const told = geometry.userData.surf;
        const surf = new Uint8Array(geometry.attributes.position.count * 4);
        for (let k = 0, n = 0; k < told.length; k += 5) for (const end = n + told[k]; n < end; n++) for (let i = 0; i < 4; i++) surf[n * 4 + i] = told[k + 1 + i];
        geometry.setAttribute('_surf', new BufferAttribute(surf, 4, true));
        return geometry;
    }

    function shapeName(mesh, parser) {
        const link = parser.associations.get(mesh);
        return parser.json.meshes[link.meshes].name;
    }

    function clear() {
        for (const b of batches.values()) { b.mesh.removeFromParent(); b.mesh.dispose(); }
        batches = new Map();
    }

    function build() {
        clear();
        if (!files.plain) return;
        const levels = Object.entries(files).filter(([, shapes]) => shapes);
        const used = new Set(things.flatMap((t) => (t.many ? Array.from({ length: FULL }, (_, n) => `${t.many}_${n + 1}`) : [t.shape])));
        const need = new Map(); // material → what it has to hold
        for (const [level, shapes] of levels) for (const name of used) for (const [mat, geometry] of shapes.get(name) ?? []) {
            if (!need.has(mat)) need.set(mat, { points: 0, corners: 0, shapes: [] });
            const n = need.get(mat);
            n.points += geometry.attributes.position.count;
            n.corners += geometry.index.count;
            n.shapes.push([level, name, geometry]);
        }
        for (const [mat, n] of need) {
            const count = things.filter((t) => files.plain.get(t.shape)?.has(mat) || files.fine?.get(t.shape)?.has(mat)).length;
            const mesh = new BatchedMesh(count, n.points, n.corners, surfaces.materials[mat]);
            mesh.sortObjects = false;
            mesh.castShadow = mat !== 'glass';
            mesh.receiveShadow = true;
            mesh.frustumCulled = false; // each piece is looked at by itself
            if (mat === 'glass') mesh.renderOrder = 3;
            const ids = { plain: new Map(), fine: new Map() };
            for (const [level, name, geometry] of n.shapes) ids[level].set(name, mesh.addGeometry(geometry));
            batches.set(mat, { mesh, ids });
            scene.add(mesh);
        }
        for (const t of things) {
            t.parts = [];
            t.fine = false;
            for (const [mat, { mesh, ids }] of batches) {
                const plain = ids.plain.get(t.shape);
                const fine = ids.fine.get(t.shape);
                if (plain === undefined && fine === undefined) continue;
                const id = mesh.addInstance(plain ?? fine);
                t.parts.push({ mesh, id, plain, fine });
            }
            place(t);
            colour(t);
        }
        for (const t of things) if (t.many) fill(t);
        show(shown);
    }

    const place = (t, at = t) => {
        const level = world.floors.find((f) => f.id === t.floor).level;
        matrix.compose(spot.set(at.x, level + (t.y ?? 0), at.z), spin.setFromAxisAngle(UP, (at.turn * Math.PI) / 180), size);
        for (const p of t.parts) p.mesh.setMatrixAt(p.id, matrix);
    };
    /** Its cloth, and whether what is on it burns. */
    const colour = (t) => {
        dye.set(t.dye);
        tinge.set(dye.r, dye.g, dye.b, t.when && !burns(t.when, t.key) ? 0 : 1);
        for (const p of t.parts) p.mesh.setColorAt(p.id, tinge);
    };
    /** As many folders or cards as wait: another shape each time. */
    const fill = (t) => {
        const n = Math.min(FULL, Math.max(0, Math.floor(counts[t.of] ?? 0)));
        t.none = n === 0;
        if (t.none) return;
        t.shape = `${t.many}_${n}`;
        for (const p of t.parts) {
            const { ids } = [...batches.values()].find((b) => b.mesh === p.mesh);
            Object.assign(p, { plain: ids.plain.get(t.shape), fine: ids.fine.get(t.shape) });
            const g = t.fine ? p.fine : p.plain;
            if (g !== undefined) p.mesh.setGeometryIdAt(p.id, g);
        }
    };
    // what hangs on a wall goes with it: it is gone where the wall behind it has sunk
    const bare = (t) => t.hangs && standing([t.hangs.x, 0, t.outer ? 1 : 0, t.hangs.z], eye) < (HIGH + LOW) / 2;
    const seen = (t) => { for (const p of t.parts) p.mesh.setVisibleAt(p.id, t.floor === shown && !t.none && !bare(t) && (t.fine ? p.fine : p.plain) !== undefined); };
    const show = (floorId) => { shown = floorId; if (batches.size) things.forEach(seen); };

    return {
        load, show,
        has: (level) => Boolean(files[level]),
        setWorld(next, windows) {
            world = next;
            things = dressed(world, windows);
            for (const t of things) if (t.hangs) { const f = world.floors.find((o) => o.id === t.floor); t.outer = !within(f.outline, t.x - t.hangs.x * 0.6, t.z - t.hangs.z * 0.6); }
            seats = new Map(things.filter((t) => t.seat).map((t) => [t.seat, t]));
            for (const t of things) t.now = { x: t.x, z: t.z, turn: t.turn };
            build();
        },
        /** `is(when, key)`: does what burns for this place or room burn now? */
        light(is) { burns = is; for (const t of things) if (t.when && t.parts) colour(t); },
        /** How many folders and cards wait, by the id of the piece. */
        counts(next) { counts = next; if (batches.size) for (const t of things) if (t.many) { fill(t); seen(t); } },
        /** The look comes from another side: what hangs on a wall that sinks goes. */
        turned(from) { eye = { x: from.x, z: from.y }; if (batches.size) for (const t of things) if (t.hangs) seen(t); },
        /** What stands on the shown floor, for the shade below it. */
        standing: () => things.filter((t) => t.floor === shown),
        chair(seatId, at) {
            const t = seats.get(seatId);
            if (!t) return null;
            t.now = at ? { x: at.x, z: at.z, turn: at.turn } : { x: t.x, z: t.z, turn: t.turn };
            if (t.parts) place(t, t.now);
            return t;
        },
        /** Take the fine shapes where a metre has many pixels, the plain ones elsewhere. `measure(x, z)`: pixels a metre. */
        look(measure, near) {
            if (!files.fine) return;
            for (const t of things) {
                if (t.floor !== shown) continue;
                const px = measure(t.now.x, t.now.z);
                const fine = t.fine ? px > near * 0.88 : px > near;
                if (fine === t.fine) continue;
                t.fine = fine;
                for (const p of t.parts) { const g = fine ? p.fine : p.plain; if (g !== undefined) p.mesh.setGeometryIdAt(p.id, g); }
                seen(t);
            }
        },
        close() {
            closed = true;
            clear();
            for (const shapes of Object.values(files)) for (const parts of shapes?.values() ?? []) for (const g of parts.values()) g.dispose();
        },
    };
}
