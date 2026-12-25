/**
 * All furniture of all floors, drawn in one stroke a material (`BatchedMesh`), each shape kept once. Far away the plain
 * shapes stand; the fine ones come from a second file when somebody looks closely. When the layout changes only the things
 * that are not the same any more are put anew; `carry` moves a piece in the picture alone, while somebody has it in hand.
 */
import { BatchedMesh, BufferAttribute, Color, Matrix4, Quaternion, Vector3, Vector4 } from 'three';
import { GLTFLoader } from 'three/addons/loaders/GLTFLoader.js';
import { fileOf } from '../files.js';
import { FURNITURE, within } from '../plan.js';
import { dressedFloor, FULL } from './dress.js';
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
    let own = new Map(); // floor → {floor, things}
    const carried = new Map(); // piece → where what stands at a spot is drawn while the piece is held
    let low = 0; // how far the walls are down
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

    const levels = () => Object.entries(files).filter(([, shapes]) => shapes);
    const shapesOf = (t) => (t.many ? Array.from({ length: FULL }, (_, n) => `${t.many}_${n + 1}`) : [t.shape]);
    const holds = (t, mat) => files.plain.get(t.shape)?.has(mat) || files.fine?.get(t.shape)?.has(mat);

    function build() {
        clear();
        if (!files.plain) return;
        const used = new Set(things.flatMap(shapesOf));
        const need = new Map(); // material → what it has to hold
        for (const [, shapes] of levels()) for (const name of used) for (const [mat, geometry] of shapes.get(name) ?? []) {
            if (!need.has(mat)) need.set(mat, { points: 0, corners: 0 });
            need.get(mat).points += geometry.attributes.position.count;
            need.get(mat).corners += geometry.index.count;
        }
        for (const [mat, n] of need) batch(mat, things.filter((t) => holds(t, mat)).length, n.points, n.corners);
        for (const t of things) stand(t);
        show(shown);
    }

    function batch(mat, count, points, corners) {
        const mesh = new BatchedMesh(count, points, corners, surfaces.materials[mat]);
        mesh.sortObjects = false;
        mesh.castShadow = mat !== 'glass';
        mesh.receiveShadow = true;
        mesh.frustumCulled = false; // each piece is looked at by itself
        if (mat === 'glass') mesh.renderOrder = 3;
        batches.set(mat, { mesh, ids: { plain: new Map(), fine: new Map() } });
        scene.add(mesh);
        return batches.get(mat);
    }

    /** The shapes a thing can take, in the strokes that need them. A shape that comes later makes room for itself, and for a few after it. */
    function teach(t) {
        for (const [level, shapes] of levels()) for (const name of shapesOf(t)) for (const [mat, geometry] of shapes.get(name) ?? []) {
            const [points, corners] = [geometry.attributes.position.count, geometry.index.count];
            const { mesh, ids } = batches.get(mat) ?? batch(mat, 8, points * 2, corners * 2);
            if (ids[level].has(name)) continue;
            if (mesh.unusedVertexCount < points || mesh.unusedIndexCount < corners) {
                const [all, most] = [mesh.geometry.attributes.position?.count ?? 0, mesh.geometry.index?.count ?? 0];
                mesh.setGeometrySize(Math.ceil(all * 1.25) + points, Math.ceil(most * 1.25) + corners);
            }
            ids[level].set(name, mesh.addGeometry(geometry));
        }
    }

    /** Puts a new thing in its place. */
    function stand(t) {
        teach(t);
        t.parts = [];
        t.fine = false;
        for (const { mesh, ids } of batches.values()) {
            const plain = ids.plain.get(t.shape);
            const fine = ids.fine.get(t.shape);
            if (plain === undefined && fine === undefined) continue;
            if (mesh.instanceCount >= mesh.maxInstanceCount) mesh.setInstanceCount(Math.ceil(mesh.maxInstanceCount * 1.4) + 8);
            t.parts.push({ mesh, id: mesh.addInstance(plain ?? fine), plain, fine });
        }
        place(t);
        colour(t);
        if (t.many) fill(t);
    }

    /** How far what hangs on a wall comes down when the walls are low: until it stands on the floor, or on what stands below it. */
    function settle(t, floor) {
        const before = (p) => (p.x - t.x) * t.hangs.x + (p.z - t.z) * t.hangs.z; // how far in front of the wall; what is behind it is in another room
        const on = floor.pieces.filter((p) => FURNITURE[p.kind].solid && Math.hypot(p.x - t.x, p.z - t.z) < (p.w + 0.3) / 2 && before(p) > 0 && before(p) < p.d + 0.2);
        t.down = { above: Math.max(0.03, ...on.map((p) => p.h + 0.03)) };
    }
    const foot = (shape) => {
        let low = Infinity;
        for (const g of files.plain?.get(shape)?.values() ?? []) { if (!g.boundingBox) g.computeBoundingBox(); low = Math.min(low, g.boundingBox.min.y * REACH); }
        return low === Infinity ? 0 : low;
    };

    /** Where a thing is drawn: in its place, or where the piece it belongs to is held just now. */
    const place = (t) => {
        const level = world.floors.find((f) => f.id === t.floor).level;
        const at = t.at = carried.get(t.piece)?.(t.now) ?? t.now;
        const down = low > 0 && t.down ? Math.max(0, foot(t.shape) - t.down.above) * low : 0;
        matrix.compose(spot.set(at.x, level + (t.y ?? 0) - down, at.z), spin.setFromAxisAngle(UP, (at.turn * Math.PI) / 180), size);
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
    const bare = (t) => t.hangs && (low > 0.5 ? t.shape === 'curtain' : standing([t.hangs.x, 0, t.outer ? 1 : 0, t.hangs.z], eye) < (HIGH + LOW) / 2);
    const seen = (t) => { for (const p of t.parts) p.mesh.setVisibleAt(p.id, t.floor === shown && !t.none && !bare(t) && (t.fine ? p.fine : p.plain) !== undefined); };
    const show = (floorId) => { shown = floorId; if (batches.size) things.forEach(seen); };

    return {
        load, show,
        has: (level) => Boolean(files[level]),
        /** Every thing in its place. What stood there before stays, thing by thing, and nothing is built anew that did not change. */
        setWorld(next, windows) {
            const before = own;
            world = next;
            own = new Map();
            carried.clear();
            const seatsOf = new Map(world.floors.map((f) => [f.id, []]));
            for (const seat of world.seats.values()) seatsOf.get(seat.floor).push(seat);
            const fresh = [];
            for (const floor of world.floors) {
                const was = before.get(floor.id);
                if (was?.floor === floor) { own.set(floor.id, was); before.delete(floor.id); continue; }
                const old = new Map((was?.things ?? []).map((t) => [t.is, t]));
                const now = dressedFloor(world, floor, windows.get(floor.id) ?? [], seatsOf.get(floor.id));
                for (const t of now) {
                    if (t.hangs) { t.outer = !within(floor.outline, t.x - t.hangs.x * 0.6, t.z - t.hangs.z * 0.6); settle(t, floor); }
                    t.now = { x: t.x, z: t.z, turn: t.turn };
                    const o = old.get(t.is);
                    if (!o?.parts || shapesOf(o)[0] !== shapesOf(t)[0]) { fresh.push(t); continue; }
                    old.delete(t.is);
                    const { shape, parts, fine, none } = o;
                    Object.assign(t, { shape, parts, fine, none });
                    o.parts = null;
                }
                own.set(floor.id, { floor, things: now, moved: true });
            }
            for (const { things: old } of before.values()) for (const t of old) { for (const p of t.parts ?? []) p.mesh.deleteInstance(p.id); t.parts = null; }
            const first = !things.length;
            things = [...own.values()].flatMap((o) => o.things);
            seats = new Map(things.filter((t) => t.seat).map((t) => [t.seat, t]));
            if (!files.plain) return;
            if (first || !batches.size) { build(); return; }
            for (const t of fresh) stand(t);
            for (const o of own.values()) {
                if (!o.moved) continue;
                o.moved = false;
                for (const t of o.things) { place(t); colour(t); seen(t); }
            }
        },
        /** The walls are so far down, 0 to 1: what hangs on them comes down with them. */
        low(part) {
            low = part;
            if (batches.size) for (const t of own.get(shown)?.things ?? []) if (t.hangs) { place(t); seen(t); }
        },
        /** `where(pose)`: where what belongs to this piece is drawn while somebody holds it; null: in its place again. Gives back the things. */
        carry(piece, where, floorId = shown) {
            if (where) carried.set(piece, where); else carried.delete(piece);
            const list = (own.get(floorId)?.things ?? []).filter((t) => t.piece === piece);
            if (batches.size) for (const t of list) if (t.parts) place(t);
            return list;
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
            if (t.parts) place(t);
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
