/**
 * What a body can do, and how one thing goes over into the next. No graphics here: turns of bones in, turns of bones out.
 */
import { between, eased, turnTimes } from './turns.js';

export const BONES = [
    'Pelvis', 'Spine', 'Spine1', 'Spine2', 'Neck', 'Head',
    ...['L', 'R'].flatMap((s) => ['Clavicle', 'UpperArm', 'Forearm', 'Hand', 'Thigh', 'Calf', 'Foot', 'Toe0'].map((b) => `${s}_${b}`)),
    ...['L', 'R'].flatMap((s) => [0, 1, 2, 3, 4].flatMap((n) => ['', '1', '2'].map((k) => `${s}_Finger${n}${k}`))),
];
const N = BONES.length;
const bent = new Float32Array(4);
const HEAD = ['Neck', 'Head'].map((b) => BONES.indexOf(b));
const BACK = ['Spine1', 'Spine2'].map((b) => BONES.indexOf(b));
const ARM = ['L', 'R'].map((s) => BONES.flatMap((b, i) => (b.startsWith(`${s}_`) && !/Thigh|Calf|Foot|Toe/.test(b) ? [i] : [])));

/**
 * Every action by the clips it is made of. `at`: where it is done; a clip for a table and one without; `over`: what is laid
 * over the seated body (`head`: only the head; `talk`: head, back and whichever arm is making a gesture). `eyes`: where the
 * look rests when nobody says otherwise, in front of the figure. `rests`: at a table one posture is not held for ever: these
 * follow each other, each for its time (SPELL), so that hands come together, go to the chin or note something, and lie down again.
 */
export const ACTIONS = {
    stand: { clip: 'stand', fade: 0.4 },
    walk: { clip: 'walk', fade: 0.24 },
    turn_left: { clip: 'turn_left', fade: 0.22 },
    turn_right: { clip: 'turn_right', fade: 0.22 },
    sit_down: { clip: 'sit_down', fade: 0.22, once: true },
    stand_up: { clip: 'stand_up', fade: 0.3, once: true },
    sit: { clip: 'sit_chair', table: 'sit_table', fade: 0.6, rests: { women: ['sit_table', 'wait'], men: ['sit_table', 'wait', 'sit_table', 'read'] } },
    type: { clip: 'sit_chair', table: 'type', fade: 0.6, eyes: [0, 1.12, 1.0] },
    read: { clip: 'sit_chair', table: 'read', fade: 0.9, eyes: [0, 1.1, 1.0] },
    wait: { clip: 'sit_chair', table: 'wait', fade: 0.8 },
    write: { clip: 'sit_chair', table: 'write', fade: 0.7, eyes: [0.02, 0.9, 0.5], things: ['pen', 'sheet'] },
    listen: { clip: 'sit_chair', table: 'sit_table', over: 'listen', only: 'head', fade: 0.6, rests: { women: ['sit_table', 'write', 'wait'], men: ['sit_table', 'read', 'wait'] } },
    talk_sitting: { clip: 'sit_chair', table: 'sit_table', over: 'talk', only: 'talk', fade: 0.6 },
    listen_standing: { clip: 'stand', over: 'listen', only: 'head', fade: 0.6 },
    talk_standing: { clip: 'talk', fade: 0.5 },
    consider: { clip: 'consider', fade: 0.8 },
};
/** Until the second file has come: something of the first that is near enough. */
const INSTEAD = { walk: 'stand', turn_left: 'stand', turn_right: 'stand', sit_down: 'sit_chair', stand_up: 'stand', read: 'sit_table', wait: 'sit_table', write: 'sit_table', talk: 'stand', consider: 'stand' };

/** Tracks as the loader gives them (`Bone.quaternion`, `Bone.position`) into lists that are quick to read. */
export function clipOf({ name, duration, tracks, userData = {} }) {
    const turns = [], places = {};
    for (const track of tracks) {
        const [bone, what] = track.name.split('.');
        const step = track.times.length > 1 ? track.times[1] - track.times[0] : 1;
        const own = { values: track.values, count: track.times.length, step, end: track.times[track.times.length - 1] };
        if (what === 'quaternion') turns.push({ ...own, bone: BONES.indexOf(bone) });
        else places[bone] = own;
    }
    return { name, length: duration, loop: Boolean(userData.loop), pace: userData.pace ?? 0, turn: userData.turn ?? 0, back: userData.back ?? 0, pass: userData.pass ?? [], turns, places };
}

/** How a body stands at one moment: turns against the parents, the hips, the hands over the table and how much they are on it. */
export const newPose = () => ({ turns: new Float32Array(N * 4), hips: new Float32Array(3), hands: [new Float32Array(3), new Float32Array(3)], laid: [0, 0] });

function where(track, t) {
    if (track.count < 2) return [0, 0, 0];
    const i = Math.min(Math.floor(t / track.step), track.count - 2);
    const next = i === track.count - 2 ? track.end : (i + 1) * track.step;
    return [i, i + 1, Math.min((t - i * track.step) / (next - i * track.step), 1)];
}

function placeInto(out, track, t) {
    const [a, b, f] = where(track, t);
    for (let k = 0; k < 3; k++) out[k] = 2 * (track.values[a * 3 + k] * (1 - f) + track.values[b * 3 + k] * f); // kept as halves of two metres
}

export function sample(pose, clip, time) {
    const t = clip.loop ? ((time % clip.length) + clip.length) % clip.length : Math.min(Math.max(time, 0), clip.length);
    for (const track of clip.turns) {
        const [a, b, f] = where(track, t);
        between(pose.turns, track.bone * 4, track.values, a * 4, track.values, b * 4, f);
    }
    placeInto(pose.hips, clip.places.Pelvis, t);
    for (let s = 0; s < 2; s++) {
        const wrist = clip.places[s ? 'wrist_R' : 'wrist_L'];
        pose.laid[s] = wrist ? 1 : 0;
        if (wrist) placeInto(pose.hands[s], wrist, t);
    }
    return pose;
}

/** The middle of a movement that comes round: an arm between it and what was recorded swings less. */
function middleOf(clip) {
    if (clip.middle) return clip.middle;
    const middle = newPose(), one = newPose();
    for (let k = 0; k < 16; k++) { sample(one, clip, (clip.length * k) / 16); if (!k) middle.turns.set(one.turns); else for (let i = 0; i < N; i++) between(middle.turns, i * 4, middle.turns, i * 4, one.turns, i * 4, 1 / (k + 1)); }
    return (clip.middle = middle);
}

/** How somebody carries themselves, from their seed: quicker or slower, a wider or smaller swing, more upright or less. */
export function bearing(seed) {
    return { speed: 0.94 + seed() * 0.13, swing: 0.62 + seed() * 0.4, lean: (seed() - 0.45) * 0.075, first: seed() < 0.5 ? 0 : 1 };
}
const STANDING = new Set(['stand', 'walk', 'turn_left', 'turn_right', 'talk_standing', 'listen_standing', 'consider']);

const mix = (pose, over, bones, part) => { for (const b of bones) between(pose.turns, b * 4, pose.turns, b * 4, over.turns, b * 4, part); };
const rise = (v, low, high) => { const x = Math.min(Math.max((v - low) / (high - low), 0), 1); return x * x * (3 - 2 * x); };

const SPELL = 9; // seconds
const OVER = 1.5; // and so long is the way from one posture into the next
/** All of a pose between two others; it may be written into either of them. */
function amid(out, from, to, part) {
    for (let i = 0; i < N; i++) between(out.turns, i * 4, from.turns, i * 4, to.turns, i * 4, part);
    for (let k = 0; k < 3; k++) out.hips[k] = from.hips[k] * (1 - part) + to.hips[k] * part;
    for (let s = 0; s < 2; s++) {
        const a = from.laid[s] * (1 - part), b = to.laid[s] * part;
        out.laid[s] = a + b;
        if (a + b > 0) for (let k = 0; k < 3; k++) out.hands[s][k] = (from.hands[s][k] * a + to.hands[s][k] * b) / (a + b);
    }
    return out;
}

/** One action that is being done: which clips, since when, how fast. */
export class Doing {
    constructor(action, clips, { table = false, from = 0, speed = 1, own = null, kind = 'men' } = {}) {
        this.action = action;
        this.what = ACTIONS[action] ?? ACTIONS.stand;
        const named = (n) => clips.get(n) ?? clips.get(INSTEAD[n]) ?? clips.get('stand');
        this.wants = [table && this.what.table ? this.what.table : this.what.clip, this.what.over].filter(Boolean);
        this.clip = named(this.wants[0]);
        this.over = this.what.over ? clips.get(this.what.over) : null;
        this.time = this.clip.loop && !this.what.once ? from * this.clip.length : 0;
        // the first step begins where one foot stands and the other has just come beside it
        if (action === 'walk' && this.clip.pass?.length) this.time = this.clip.pass[own?.first ?? 0];
        this.names = table ? this.what.rests?.[kind] : null;
        this.rests = this.names?.map(named) ?? null;
        this.turn = Math.floor(from * 97); // each begins with another posture
        this.own = own;
        this.speed = speed;
        this.table = table;
        this.whole = this.wants.every((n) => clips.has(n));
    }

    /** What is in the hand or lies there while this is done. */
    get things() {
        if (!this.names) return this.what.things ?? [];
        const spell = this.time / SPELL + this.turn;
        return (spell % 1) * SPELL > OVER / 2 ? ACTIONS[this.names[Math.floor(spell) % this.names.length]]?.things ?? [] : [];
    }

    get length() { return this.what.once ? this.clip.length / this.speed : Infinity; }

    /** The last step: the feet go on to where they are beside each other, and rest there. */
    lands() {
        const { pass, length } = this.clip;
        if (!pass?.length) return;
        const turns = pass.flatMap((p) => { const n = Math.round((this.time - p) / length); return [p + n * length, p + (n + 1) * length]; });
        this.land = turns.reduce((a, b) => (Math.abs(b - this.time - 0.04) < Math.abs(a - this.time - 0.04) ? b : a));
    }

    carried(into) {
        const { swing, lean } = this.own;
        if (this.action === 'walk') for (const arm of ARM) mix(into, middleOf(this.clip), arm.slice(0, 3), 1 - Math.min(swing, 1));
        bent.set([0, 0, Math.sin(-lean / 2), Math.cos(lean / 2)]);
        turnTimes(into.turns, BACK[0] * 4, into.turns, BACK[0] * 4, bent, 0);
        bent[2] *= -0.8;
        turnTimes(into.turns, HEAD[0] * 4, into.turns, HEAD[0] * 4, bent, 0);
    }

    /** How the body rests now: the clip itself, or one posture after the other, begun as this action began. */
    posture(into, spare) {
        if (!this.rests) { sample(into, this.clip, this.time); return; }
        const spell = this.time / SPELL + this.turn;
        const n = Math.floor(spell);
        const of = (k) => this.rests[(k + this.rests.length) % this.rests.length];
        sample(into, of(n), this.time);
        const part = ((spell - n) * SPELL) / OVER;
        if (part < 1 && of(n - 1) !== of(n)) { sample(spare, of(n - 1), this.time); amid(into, spare, into, eased(part)); }
    }

    pose(into, spare) {
        this.posture(into, spare);
        if (this.own && STANDING.has(this.action)) this.carried(into);
        if (!this.over) return into;
        sample(spare, this.over, this.time * 0.97 + 3);
        if (this.what.only === 'head') { mix(into, spare, HEAD, 0.85); return into; }
        mix(into, spare, HEAD, 0.9);
        mix(into, spare, BACK, 0.55);
        for (let s = 0; s < 2; s++) {
            // an arm that hangs in the recording of somebody standing stays on the table or the thigh of somebody sitting
            const lifted = rise(spare.hands[s][1] - spare.hips[1], 0.0, 0.15);
            mix(into, spare, ARM[s], lifted);
            into.laid[s] *= 1 - lifted;
        }
        return into;
    }
}

/** What somebody does, one thing after the other. The one before goes on under the next until it is covered. */
export class Doings {
    constructor(clips, seed, kind) {
        this.clips = clips;
        this.kind = kind;
        this.seed = seed;
        this.own = bearing(seed);
        this.now = new Doing('stand', clips, { from: seed(), own: this.own });
        this.was = null;
        this.part = 1;
        this.fade = 0.3;
        this.pose = newPose();
        this.held = newPose();
        this.a = newPose();
        this.b = newPose();
        this.spare = newPose();
        this.now.pose(this.pose, this.spare);
    }

    start(action, { fade, speed = 1, table = false } = {}) {
        // quicker or slower is the same walk: the foot that is in the air comes down where it was going
        if (this.now.action === action && action === 'walk' && this.now.whole) { this.now.speed = speed; return this.now; }
        const next = new Doing(action, this.clips, { table, speed, from: this.seed(), own: this.own, kind: this.kind });
        // interrupted while going over: what is seen now is held and left from there
        if (this.part < 1) { this.keep(); this.was = null; } else this.was = this.now;
        if (this.was?.action === 'walk') this.was.lands();
        this.now = next;
        this.fade = Math.max(fade ?? next.what.fade, 0.001);
        this.part = 0;
        return next;
    }

    keep() {
        this.held.turns.set(this.pose.turns);
        this.held.hips.set(this.pose.hips);
        for (let s = 0; s < 2; s++) { this.held.hands[s].set(this.pose.hands[s]); this.held.laid[s] = this.pose.laid[s]; }
    }

    /** Clips that came later take the place of what stood in for them. */
    refresh() {
        if (this.now.whole) return false;
        const time = this.now.time;
        const { action, speed, table } = this.now;
        this.start(action, { speed, table, fade: 0.5 });
        if (this.now.what.once) this.now.time = Math.min(time, this.now.clip.length);
        return true;
    }

    move(dt) {
        this.now.time += dt * this.now.speed;
        if (this.was) this.was.time += this.was.land === undefined ? dt * this.was.speed : (this.was.land - this.was.time) * Math.min(dt / 0.13, 1);
        this.part = Math.min(this.part + dt / this.fade, 1);
        if (this.part >= 1) this.was = null;
    }

    reckon() {
        const { pose } = this;
        if (this.part >= 1) return this.now.pose(pose, this.spare);
        const from = this.was ? this.was.pose(this.a, this.spare) : this.held;
        const to = this.now.pose(this.b, this.spare);
        const part = eased(this.part);
        return amid(pose, from, to, part);
    }

    /** Is anything still to be seen moving that is more than rest? */
    get settled() { return this.part >= 1 && (!this.now.what.once || this.now.time >= this.now.clip.length); }
}
