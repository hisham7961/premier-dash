/** One figure of the office: a shape of the library, moved by the bones, dressed in its own colours. */
import { BufferGeometry, CapsuleGeometry, DataTexture, FloatType, Group, Matrix4, Mesh, MeshBasicMaterial, RGBAFormat, SkinnedMesh, Sphere, Vector3 } from 'three';
import { clad, cloth, dyeIt } from './dress.js';
import { Face, faceShifts } from './face.js';
import { ACTIONS, Doings } from './movements.js';
import { Bones, HEAD } from './skeleton.js';
import { chance, clamp, nearer } from './turns.js';

const SIZE = 20; // a picture of 20 by 20 holds the 80 bones, four points each
const AROUND = new Sphere(new Vector3(0, 0.95, 0), 1.25);
const HIT = new CapsuleGeometry(0.27, 1.3, 2, 8).translate(0, 0.92, 0);
const UNSEEN = new MeshBasicMaterial({ visible: false });
const REACH = { yaw: 1.05, up: 0.5, down: 0.55, eyes: 0.42 };
const point = new Vector3(), back = new Matrix4();

/** Which level is drawn at so many points a metre, and how long it may stand before it is moved again. */
export const LEVELS = {
    high: { near: 90, middle: 30, wait: [[70, 0], [35, 1 / 32], [0, 1 / 16]] },
    middle: { near: 130, middle: 42, wait: [[110, 0], [55, 1 / 32], [0, 1 / 14]] },
    low: { near: 260, middle: 70, wait: [[160, 1 / 40], [70, 1 / 24], [0, 1 / 10]] },
};
export function levelFor(px, quality, before) {
    const { near, middle } = LEVELS[quality];
    // a tenth of play, so that nobody flickers between two levels
    const play = (at, name) => at * (before === name ? 0.9 : 1.05);
    return px >= play(near, 'near') ? 'near' : px >= (before === 'far' ? middle * 1.05 : middle * 0.95) ? 'middle' : 'far';
}

/** Bones as the renderer wants them: it only asks for the picture that holds their places. */
class Held {
    constructor(count) {
        this.bones = [];
        this.boneMatrices = new Float32Array(SIZE * SIZE * 4);
        for (let i = 0; i < count; i++) this.boneMatrices[i * 16] = this.boneMatrices[i * 16 + 5] = this.boneMatrices[i * 16 + 10] = this.boneMatrices[i * 16 + 15] = 1;
        this.boneTexture = new DataTexture(this.boneMatrices, SIZE, SIZE, RGBAFormat, FloatType);
        this.boneTexture.needsUpdate = true;
    }

    update() {}

    dispose() { this.boneTexture.dispose(); }
}

export class Puppet {
    constructor({ base, clips, being, look, seed, kind, wantNear, invalidate, quality }) {
        Object.assign(this, { base, clips, being, invalidate, wantNear, quality });
        this.seed = chance(seed);
        this.scale = base.tall;
        this.object = new Group();
        this.inner = new Group();
        this.inner.scale.setScalar(this.scale);
        this.object.add(this.inner);
        this.hit = new Mesh(HIT, UNSEEN);
        this.inner.add(this.hit);
        this.skeleton = new Held(base.count);
        this.material = cloth(being);
        clad(this.material, { map: base.map, mask: base.mask });
        this.mesh = new SkinnedMesh(this.rangeOf(base.middle), this.material);
        this.mesh.bindMode = 'detached';
        this.mesh.skeleton = this.skeleton;
        this.mesh.boundingSphere = AROUND;
        this.mesh.raycast = () => {};
        this.mesh.castShadow = this.mesh.receiveShadow = true;
        this.inner.add(this.mesh);
        this.level = 'middle';
        this.body = new Bones(base.places, kind);
        this.doings = new Doings(clips, this.seed);
        this.face = new Face(this.seed);
        this.shifts = new Float32Array(base.faceCount * 6);
        this.head = new Float32Array(12);
        this.goal = null;
        this.sound = null;
        this.owed = 1;
        this.dirty = true;
        this.wear(look);
    }

    rangeOf({ geometry, ranges }) {
        const own = new BufferGeometry();
        own.setIndex(geometry.index);
        for (const name of Object.keys(geometry.attributes)) own.setAttribute(name, geometry.attributes[name]);
        own.setDrawRange(...ranges[this.being]);
        own.boundingSphere = AROUND;
        return own;
    }

    /** Metres and degrees a second that match the steps when nothing else is said. */
    get pace() { return (this.clips.get('walk')?.pace || 1.3) * this.scale; }

    get turnPace() { return (this.clips.get('turn_left')?.turn || 62) * 1.5; }

    /** How far in front of the seat somebody stands who sits down on it without a step. */
    get sitsBack() { return (this.clips.get('sit_down')?.back || 0.45) * this.scale; }

    act(action, { fade, speed = 1 } = {}) {
        const name = action in ACTIONS ? action : 'stand';
        const own = name.startsWith('turn_') ? speed * 1.5 : speed;
        const doing = this.doings.start(name, { fade, speed: own, table: this.body.fit.on });
        this.dirty = true;
        this.invalidate();
        return { length: doing.length };
    }

    sitting(height, table) {
        const s = this.scale;
        const far = typeof table === 'object' && table ? table.far : table;
        const high = typeof table === 'object' && table ? table.height : undefined;
        const had = this.body.fit.on;
        this.body.sitting(height ? height / s : undefined, far > 0 ? { far: far / s, high: (high ?? 0.74) / s } : null);
        const { now } = this.doings;
        if (had !== this.body.fit.on && now.what.table) this.doings.start(now.action, { speed: now.speed, table: this.body.fit.on });
        this.dirty = true;
    }

    look(at) { this.goal = at ? [at.x, at.y, at.z] : null; }

    voice(voice) { this.sound = voice ?? null; this.dirty = true; }

    wear(look) {
        const [clothKey, accentKey] = this.base.wears;
        dyeIt(this.material, look?.cloth ?? clothKey, look?.accent ?? accentKey);
        this.invalidate();
    }

    /** Whether the picture has changed. */
    update(dt, { seen = true, px = 100, calm = false } = {}) {
        this.doings.move(calm && this.doings.settled && !this.moving() ? 0 : dt);
        this.owed += dt;
        if (!seen) return false;
        const level = levelFor(px, this.quality, this.level);
        const changed = level !== this.level || this.dirty;
        if (level !== this.level) this.show(level);
        const wait = LEVELS[this.quality].wait.find(([from]) => px >= from)[1];
        if (this.owed < wait && !changed) return false;
        if (calm && !changed && this.doings.settled && !this.sound && !this.moving()) { this.owed = 0; return false; }
        const own = Math.min(this.owed, 0.25);
        this.owed = 0;
        this.dirty = false;
        this.gaze(own, calm);
        this.body.reckon(this.doings.reckon());
        this.write(own, calm);
        return true;
    }

    moving() { return ['walk', 'turn_left', 'turn_right'].includes(this.doings.now.action); }

    show(level) {
        if (level === 'near' && !this.fine) {
            if (this.quality !== 'low' && !this.asked) {
                this.asked = true;
                this.wantNear().then((fine) => { if (this.freed) return; this.fine = fine; this.dirty = true; this.invalidate(); }).catch(() => {});
            }
            level = 'middle'; // what is there until the finer one has come
            if (this.level === 'middle') return;
        }
        this.level = level;
        const old = this.mesh.geometry;
        this.mesh.geometry = this.rangeOf(level === 'near' ? this.fine.near : this.base[level]);
        old.dispose();
        clad(this.material, { map: this.fine && level !== 'far' ? this.fine.map : this.base.map, mask: this.base.mask, normal: level === 'near' ? this.fine.normal : null });
        this.dirty = true;
    }

    /** Head and eyes towards a point: the head as far as a neck goes, the eyes the rest. */
    gaze(dt, calm) {
        const { body, doings } = this;
        const rest = doings.now.what.eyes;
        let yaw = 0, up = 0, eyeYaw = 0, eyeUp = 0;
        const k = HEAD * 3;
        let to = null;
        if (this.goal) {
            this.object.updateWorldMatrix(true, false);
            back.copy(this.object.matrixWorld).invert();
            point.set(...this.goal).applyMatrix4(back).divideScalar(this.scale);
            to = [point.x, point.y, point.z];
        } else if (rest) to = rest;
        const own = this.facing ?? [0, 0];
        if (to && body.place[k + 1] > 0.5) {
            const x = to[0] - body.place[k], y = to[1] - (body.place[k + 1] + 0.09), z = to[2] - body.place[k + 2] - 0.05;
            const wantYaw = Math.atan2(x, z), wantUp = Math.atan2(y, Math.hypot(x, z));
            if (Math.abs(wantYaw) < 2.2) { // nobody turns the head to what is behind
                const partly = this.goal ? 0.8 : 0.5;
                yaw = clamp(wantYaw * partly, -REACH.yaw, REACH.yaw) - own[0] * partly;
                up = clamp(wantUp * partly, -REACH.down, REACH.up) - own[1] * partly;
                eyeYaw = clamp(wantYaw - (own[0] + yaw), -REACH.eyes, REACH.eyes);
                eyeUp = clamp(wantUp - (own[1] + up), -0.3, 0.25);
            }
        }
        const { head } = body;
        const slow = calm ? 0.05 : 0.22;
        head.yaw = nearer(head.yaw, yaw, dt, slow);
        head.up = nearer(head.up, up, dt, slow);
        this.eyes = { yaw: nearer(this.eyes?.yaw ?? 0, eyeYaw, dt, 0.05), up: nearer(this.eyes?.up ?? 0, eyeUp, dt, 0.05) };
    }

    /** The places of the bones into the picture the graphics read. */
    write(dt, calm) {
        const { base, body, skeleton: { boneMatrices: out, boneTexture } } = this;
        const { inverse, index } = base;
        for (let i = 0; i < index.length; i++) compose(out, index[i] * 16, body.turn, i * 4, body.place, i * 3, inverse, index[i] * 12);
        const h = index[HEAD] * 16;
        // where the head looks without what gaze() adds, for the next time
        const wayX = out[h + 8], wayY = out[h + 9], wayZ = out[h + 10];
        this.facing = [Math.atan2(wayX, wayZ) - body.head.yaw, Math.atan2(wayY, Math.hypot(wayX, wayZ)) - body.head.up];
        if (this.level === 'near') {
            const now = this.face.move(dt, { action: this.doings.now.action, voice: this.sound, calm });
            faceShifts(this.shifts, base.face, now);
            const eyes = { yaw: this.eyes.yaw + this.face.eyes.yaw, up: this.eyes.up + this.face.eyes.up };
            for (let i = 0; i < base.faceCount; i++) {
                const bone = base.faceAt + i;
                const isEye = base.names[bone] === 'REye' || base.names[bone] === 'LEye';
                faceBone(out, bone * 16, out, h, base, bone, isEye ? [0, 0, 0, -eyes.up, eyes.yaw, 0] : this.shifts, isEye ? 0 : i * 6);
            }
        } else {
            for (let i = 0; i < base.faceCount; i++) out.copyWithin((base.faceAt + i) * 16, h, h + 16);
        }
        boneTexture.needsUpdate = true;
    }

    free() {
        this.freed = true;
        this.object.removeFromParent();
        this.mesh.geometry.dispose();
        this.material.dispose();
        this.skeleton.dispose();
    }
}

/** A turn and a place, times twelve numbers: the matrix of one bone. */
function compose(out, o, q, i, p, k, m, n) {
    const x = q[i], y = q[i + 1], z = q[i + 2], w = q[i + 3];
    const xx = x * x * 2, yy = y * y * 2, zz = z * z * 2, xy = x * y * 2, xz = x * z * 2, yz = y * z * 2, wx = w * x * 2, wy = w * y * 2, wz = w * z * 2;
    const a = 1 - yy - zz, b = xy + wz, c = xz - wy, d = xy - wz, e = 1 - xx - zz, f = yz + wx, g = xz + wy, h = yz - wx, j = 1 - xx - yy;
    for (let s = 0; s < 4; s++) {
        const u = m[n + s * 3], v = m[n + s * 3 + 1], t = m[n + s * 3 + 2], last = s === 3 ? 1 : 0;
        out[o + s * 4] = a * u + d * v + g * t + p[k] * last;
        out[o + s * 4 + 1] = b * u + e * v + h * t + p[k + 1] * last;
        out[o + s * 4 + 2] = c * u + f * v + j * t + p[k + 2] * last;
        out[o + s * 4 + 3] = last;
    }
}

/** A bone of the face: the head, and before it a small shift and turn around its own place at rest. */
function faceBone(out, o, head, h, { rest, unit }, bone, shift, s) {
    const rx = shift[s + 3], ry = shift[s + 4], rz = shift[s + 5];
    const angle = Math.hypot(rx, ry, rz) || 1e-9;
    const half = Math.sin(angle / 2) / angle;
    const x = rx * half, y = ry * half, z = rz * half, w = Math.cos(angle / 2);
    const px = rest[bone * 3], py = rest[bone * 3 + 1], pz = rest[bone * 3 + 2];
    // rest is kept in the numbers of the shape: a shift in metres is divided by its unit
    const a = [1 - 2 * (y * y + z * z), 2 * (x * y + w * z), 2 * (x * z - w * y), 2 * (x * y - w * z), 1 - 2 * (x * x + z * z), 2 * (y * z + w * x), 2 * (x * z + w * y), 2 * (y * z - w * x), 1 - 2 * (x * x + y * y)];
    const tx = px + shift[s] / unit - (a[0] * px + a[3] * py + a[6] * pz), ty = py + shift[s + 1] / unit - (a[1] * px + a[4] * py + a[7] * pz), tz = pz + shift[s + 2] / unit - (a[2] * px + a[5] * py + a[8] * pz);
    const m = [head[h], head[h + 1], head[h + 2], head[h + 4], head[h + 5], head[h + 6], head[h + 8], head[h + 9], head[h + 10], head[h + 12], head[h + 13], head[h + 14]];
    for (let c = 0; c < 3; c++) for (let r = 0; r < 3; r++) out[o + c * 4 + r] = m[r] * a[c * 3] + m[3 + r] * a[c * 3 + 1] + m[6 + r] * a[c * 3 + 2];
    for (let r = 0; r < 3; r++) out[o + 12 + r] = m[r] * tx + m[3 + r] * ty + m[6 + r] * tz + m[9 + r];
    out[o + 3] = out[o + 7] = out[o + 11] = 0; out[o + 15] = 1;
}
