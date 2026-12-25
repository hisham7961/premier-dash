/**
 * All furniture of all floors, drawn in one stroke a material (`BatchedMesh`), each shape kept once. Far away the plain
 * shapes stand; the fine ones come from a second file when somebody looks closely.
 */
import { BatchedMesh, Color, Matrix4, Quaternion, Vector3 } from 'three';
import { GLTFLoader } from 'three/addons/loaders/GLTFLoader.js';
import { fileOf } from '../files.js';
import { dressed } from './dress.js';
import { REACH } from './surfaces.js';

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
                shapes.get(name).set(o.material.name, o.geometry);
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
        const used = new Set(things.map((t) => t.shape));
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
                mesh.setColorAt(id, new Color(t.dye));
                t.parts.push({ mesh, id, plain, fine });
            }
            place(t);
        }
        show(shown);
    }

    const place = (t, at = t) => {
        const level = world.floors.find((f) => f.id === t.floor).level;
        matrix.compose(spot.set(at.x, level, at.z), spin.setFromAxisAngle(UP, (at.turn * Math.PI) / 180), size);
        for (const p of t.parts) p.mesh.setMatrixAt(p.id, matrix);
    };
    const seen = (t) => { for (const p of t.parts) p.mesh.setVisibleAt(p.id, t.floor === shown && (t.fine ? p.fine : p.plain) !== undefined); };
    const show = (floorId) => { shown = floorId; if (batches.size) things.forEach(seen); };

    return {
        load, show,
        has: (level) => Boolean(files[level]),
        setWorld(next) {
            world = next;
            things = dressed(world);
            seats = new Map(things.filter((t) => t.seat).map((t) => [t.seat, t]));
            for (const t of things) t.now = { x: t.x, z: t.z, turn: t.turn };
            build();
        },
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
