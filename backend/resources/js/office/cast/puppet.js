/** One figure of the office: a shape of the library, moved by the bones, dressed in its own colours. */
import { BufferGeometry, CapsuleGeometry, DataTexture, FloatType, Group, Matrix4, Mesh, MeshBasicMaterial, Quaternion, RGBAFormat, SkinnedMesh, Sphere, Vector3 } from 'three';
import { clad, cloth, dyeIt } from './dress.js';
import { Face, faceShifts } from './face.js';
import { ACTIONS, Doings } from './movements.js';
import { Bones, HEAD, HOLDS } from './skeleton.js';
import { Steps } from './steps.js';
import { thing } from './things.js';
import { chance, clamp, nearer, turnOf, turnTimes } from './turns.js';

const SIZE = 20; // a picture of 20 by 20 holds the 80 bones, four points each
const AROUND = new Sphere(new Vector3(0, 0.95, 0), 1.25);
const HIT = new CapsuleGeometry(0.27, 1.3, 2, 8).translate(0, 0.92, 0);
const UNSEEN = new MeshBasicMaterial({ visible: false });
const REACH = { yaw: 1.05, up: 0.5, down: 0.55, eyes: 0.42 };
const point = new Vector3(), back = new Matrix4(), rests = new Vector3(), spot = new Float32Array(3);
const RECORDED_TABLE = 0.75;
const FLAT = new Quaternion().setFromAxisAngle(new Vector3(0, 1, 0), 1.35), UPRIGHT = new Quaternion().setFromAxisAngle(new Vector3(1, 0, 0), -Math.PI / 2);
// a pen: its tip before the fingers, its end over the hollow between thumb and forefinger
const PEN = { mid: [0.088, 0.032, 0.03], turn: turnOf([0.759, 0, 0.651], [-0.228, 0.937, 0.265]) };

/** Which level is drawn at so many points a metre, and how long it may stand before it is moved again. */
export const LEVELS = {
    high: { near: 90, middle: 30, far: 13, wait: [[70, 0], [35, 1 / 32], [13, 1 / 16], [0, 1 / 8]] },
    middle: { near: 130, middle: 42, far: 16, wait: [[110, 0], [55, 1 / 32], [16, 1 / 14], [0, 1 / 6]] },
    low: { near: 260, middle: 70, far: 24, wait: [[160, 1 / 40], [70, 1 / 24], [24, 1 / 10], [0, 1 / 4]] },
};
export function levelFor(px, quality, before) {
    const steps = LEVELS[quality], names = ['near', 'middle', 'far', 'away'];
    // a little play, so that nobody flickers between two levels
    const was = names.indexOf(before);
    return names.find((name, i) => name === 'away' || px >= steps[name] * (was < 0 ? 1 : was <= i ? 0.93 : 1.05));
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
    constructor({ base, clips, paint, being, look, seed, kind, wantNear, invalidate, quality }) {
        Object.assign(this, { base, clips, paint, being, invalidate, wantNear, quality });
        this.seed = chance(seed);
        this.first = chance(`${seed} first`)();
        this.scale = base.tall;
        this.object = new Group();
        this.inner = new Group();
        this.inner.scale.setScalar(this.scale);
        this.object.add(this.inner);
        this.hit = new Mesh(HIT, UNSEEN);
        this.inner.add(this.hit);
        // never seen: the stage gives the light of the rooms to what stands in a figure when it is added, things to come included
        const later = new Mesh(new BufferGeometry(), paint);
        later.visible = false;
        this.inner.add(later);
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
        this.steps = new Steps();
        this.where = { x: 0, z: 0, yaw: 0, scale: 1 };
        this.stride = 1;
        this.doings = new Doings(clips, this.seed, kind);
        this.face = new Face(this.seed);
        this.shifts = new Float32Array(base.faceCount * 6);
        this.head = new Float32Array(12);
        this.goal = null;
        this.sound = null;
        this.carried = null;
        this.props = [];
        this.away = 0;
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
    get pace() { return (this.clips.get('walk')?.pace || 1.3) * this.scale * this.doings.own.speed; }

    get turnPace() { return (this.clips.get('turn_left')?.turn || 62) * 1.5; }

    /** How far in front of the seat somebody stands who sits down on it without a step. */
    get sitsBack() { return (this.clips.get('sit_down')?.back || 0.45) * this.scale; }

    act(action, { fade, speed = 1 } = {}) {
        const name = action in ACTIONS ? action : 'stand';
        // whoever goes slowly takes fewer steps and shorter ones, each by its part
        this.stride = name === 'walk' ? Math.min(1, Math.sqrt(speed)) : 1;
        const own = name.startsWith('turn_') ? speed * 1.5 : name === 'walk' ? (speed / this.stride) * this.doings.own.speed : speed;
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

    /**
     * A folder, a tablet or a cup in the hand; it lies on the table, or on the knees, while somebody sits. `from`: the point
     * of the world where another had it, from there it comes. Whoever sits at a table and is to have nothing any more takes
     * it down beside him, and there it is gone.
     */
    hold(what, from = null) {
        const name = what in HOLDS ? what : null;
        if (name === (this.carried?.name ?? null)) { this.puts = false; return; }
        if (!name && this.away > 0.5 && this.body.fit.on && this.level !== 'away') { this.puts = true; this.dirty = true; this.invalidate(); return; }
        if (this.carried) this.inner.remove(this.carried.mesh);
        this.puts = false;
        this.comes = null;
        this.carried = name ? { name, mesh: thing(name, this.paint) } : null;
        if (name && from) {
            this.object.updateWorldMatrix(true, false);
            const at = new Vector3(from.x, from.y, from.z).applyMatrix4(back.copy(this.object.matrixWorld).invert()).divideScalar(this.scale);
            this.comes = { at, t: 0 };
        }
        if (name) { this.inner.add(this.carried.mesh); this.body.hold = HOLDS[name]; this.away = this.body.low > 0.5 ? 1 : 0; }
        this.dirty = true;
        this.invalidate();
    }

    /** Holds out what he has, or takes it back to his side. */
    offer(yes) { this.offers = Boolean(yes); this.dirty = true; this.invalidate(); }

    /** Where the thing in his hand is in the world, for whoever takes it. */
    thingAt() {
        if (!this.carried) return null;
        this.object.updateWorldMatrix(true, false);
        const { x, y, z } = point.copy(this.carried.mesh.position).multiplyScalar(this.scale).applyMatrix4(this.object.matrixWorld);
        return { x, y, z };
    }

    /** Fainter, for somebody who comes in or leaves: 0 to 1. */
    fade(part) {
        this.material.userData.dye.part.value = part;
        if (this.material.transparent !== part < 1) { this.material.transparent = part < 1; this.material.alphaToCoverage = part >= 1; this.material.needsUpdate = true; }
        this.mesh.castShadow = part > 0.6;
        for (const m of [this.carried?.mesh, ...this.props]) if (m) m.visible = part > 0.6;
        this.invalidate();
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
        const own = Math.min(Math.max(this.owed, 0), 0.25);
        this.owed = 0;
        if (this.first) { this.owed = -this.first * wait; this.first = 0; } // not all of a floor at the same picture
        this.dirty = false;
        this.gaze(own, calm);
        this.arm(own);
        this.body.reckon(this.doings.reckon());
        this.stand(own);
        this.lay();
        this.write(own, calm);
        return true;
    }

    /** The feet on the floor they stand on; from afar nobody sees them. */
    stand(dt) {
        if (this.level === 'away' || this.level === 'far') { this.steps.forget(); return; }
        const { position, rotation } = this.object;
        const { action } = this.doings.now;
        const how = action === 'walk' ? 'walk' : action.startsWith('turn_') ? 'turn' : this.body.low > 0.35 ? 'sit' : 'stand';
        Object.assign(this.where, { x: position.x, z: position.z, yaw: rotation.y, scale: this.scale });
        this.steps.hold(this.body, this.where, dt, how, this.stride);
        if (this.steps.going) this.dirty = true;
    }

    moving() { return this.steps.going || this.puts || Boolean(this.comes) || ['walk', 'turn_left', 'turn_right'].includes(this.doings.now.action); }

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

    /** The arm comes to what it carries, and leaves it when somebody sits. */
    arm(dt) {
        const { body } = this;
        const sits = body.low > 0.45;
        const goal = this.carried && (!sits || this.puts) ? 1 : 0;
        body.held = body.held + clamp(goal - body.held, -dt / 0.32, dt / 0.32);
        body.gives += clamp((this.offers && this.carried ? 1 : 0) - body.gives, -dt / 0.5, dt / 0.5);
        this.away = clamp(this.away + (sits && !(this.puts && body.held >= 1) ? dt : -dt) / 0.4, 0, 1);
        if (this.comes) { this.comes.t += dt / 0.45; if (this.comes.t >= 1) this.comes = null; }
        if (this.puts && (!sits || this.away <= 0)) { this.puts = false; this.away = 0; this.hold(null); }
        if (this.puts || this.comes || (body.gives > 0 && body.gives < 1)) this.dirty = true;
    }

    /** What is held or used is put where the hand, or the table, has it. */
    lay() {
        const { body, carried } = this;
        const wants = this.level !== 'away' && this.doings.part > 0.6 && body.fit.on ? this.doings.now.things : [];
        if (this.props.length !== wants.length) {
            for (const m of this.props) this.inner.remove(m);
            this.props = wants.map((name) => thing(name, this.paint));
            if (wants.length) this.inner.add(...this.props);
        }
        if (this.props.length) {
            const [pen, sheet] = this.props;
            const k = body.inHand(spot, 1, PEN.mid);
            turnTimes(pen.quaternion_ ??= new Float32Array(4), 0, body.turn, k, PEN.turn, 0);
            pen.position.fromArray(spot);
            pen.quaternion.fromArray(pen.quaternion_);
            sheet.position.set(-0.035, RECORDED_TABLE + body.fit.high + 0.002, body.fit.far + 0.2);
            sheet.rotation.y = 0.12;
        }
        if (!carried) return;
        carried.mesh.visible = this.level !== 'away' && this.material.userData.dye.part.value > 0.6;
        const { hold } = body, k = body.inHand(spot, hold.side, hold.mid);
        const { mesh } = carried;
        mesh.position.fromArray(spot);
        mesh.quaternion.set(body.turn[k], body.turn[k + 1], body.turn[k + 2], body.turn[k + 3]);
        if (this.away > 0) {
            const table = body.fit.on, side = hold.side ? -1 : 1;
            if (table) rests.set(side * 0.37, RECORDED_TABLE + body.fit.high + hold.thick / 2 + 0.002, body.fit.far + 0.2);
            else rests.set(0.02, body.place[1] + 0.115, body.place[2] + 0.27);
            const part = this.away * this.away * (3 - 2 * this.away);
            mesh.position.lerp(rests, part);
            mesh.quaternion.slerp(carried.name === 'cup' ? UPRIGHT : FLAT, part);
        }
        if (this.comes) { const t = this.comes.t; mesh.position.lerp(this.comes.at, 1 - t * t * (3 - 2 * t)); }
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
