/**
 * The face: blinking, a slight expression, and a mouth that follows a sound. It is moved by the bones of the face, whose
 * shift and turn for each look came with the figure. No graphics here.
 */
import { clamp, nearer } from './turns.js';

export const LOOKS = ['blink', 'smile', 'brow_up', 'brow_down', 'open', 'wide', 'round', 'press'];

/** What a face does by itself at each action: much too little to be a statement, enough not to be a mask. */
const MOOD = { talk_sitting: { smile: 0.16, brow_up: 0.12 }, talk_standing: { smile: 0.16, brow_up: 0.12 }, listen: { smile: 0.14, brow_up: 0.06 }, consider: { brow_down: 0.28 }, read: { brow_down: 0.22 }, type: { brow_down: 0.08 }, wait: { brow_up: 0.18 } };

export class Face {
    constructor(seed) {
        this.seed = seed;
        this.now = Object.fromEntries(LOOKS.map((l) => [l, 0]));
        this.mood = 0.12 + seed() * 0.12;
        this.lid = 0.1 + seed() * 0.07; // nobody at ease has the eyes wide open
        this.next = 0.6 + seed() * 4;
        this.closing = -1;
        this.clock = seed() * 50;
        this.level = 0;
        this.eyes = { yaw: 0, up: 0, goal: [0, 0], next: seed() * 2 };
    }

    /**
     * @param {{level: () => number, shape?: () => {open: number, wide: number, round: number}}|null} voice
     *   How loud it is right now, and where the page can tell it, how the mouth stands. Lips that follow a sound; not a
     *   reading of the words. A speaker without a voice moves the lips a little: a picture of speaking, nothing said.
     */
    move(dt, { action, voice, calm }) {
        this.clock += dt;
        const { now } = this;
        const mood = MOOD[action] ?? {};
        for (const look of ['smile', 'brow_up', 'brow_down']) now[look] = nearer(now[look], (mood[look] ?? 0) + (look === 'smile' && !mood.brow_down ? this.mood : 0), dt, 0.45);
        this.blink(dt, calm);
        const speaks = action === 'talk_sitting' || action === 'talk_standing';
        let level = 0;
        if (voice) level = clamp(Number(voice.level()) || 0, 0, 1);
        else if (speaks && !calm) level = this.murmur();
        // a mouth opens faster than it closes
        this.level = nearer(this.level, level, dt, level > this.level ? 0.035 : 0.075);
        const shape = voice?.shape?.();
        const sway = Math.sin(this.clock * 7.3) * 0.5 + Math.sin(this.clock * 4.1 + 1.7) * 0.5;
        const open = shape ? shape.open * 0.6 : this.level * 0.5;
        const wide = shape ? shape.wide * 0.7 : this.level * clamp(sway, 0, 1) * 0.7;
        const round = shape ? shape.round * 0.7 : this.level * clamp(-sway, 0, 1) * 0.7;
        now.open = nearer(now.open, clamp(open, 0, 1), dt, 0.03);
        now.wide = nearer(now.wide, clamp(wide, 0, 1), dt, 0.05);
        now.round = nearer(now.round, clamp(round, 0, 1), dt, 0.05);
        now.press = nearer(now.press, voice && this.level < 0.04 ? 0.25 : 0, dt, 0.06);
        this.glance(dt, calm);
        return now;
    }

    blink(dt, calm) {
        this.next -= dt;
        if (this.next <= 0 && !calm) { this.closing = 0; this.next = 2.2 + this.seed() * 4.2 + (this.seed() < 0.12 ? -2 : 0); }
        if (this.closing < 0) { this.now.blink = this.lid; return; }
        this.closing += dt;
        const t = this.closing;
        const shut = t < 0.07 ? t / 0.07 : t < 0.1 ? 1 : Math.max(1 - (t - 0.1) / 0.14, 0);
        this.now.blink = this.lid + (1 - this.lid) * shut;
        if (t > 0.24) this.closing = -1;
    }

    /** Half-loud syllables with rests, for somebody who is seen to speak while no sound is played. */
    murmur() {
        const t = this.clock;
        const talks = Math.sin(t * 0.9) + Math.sin(t * 0.37 + 2) > -0.35;
        return talks ? Math.max(0, Math.sin(t * 12.5) * 0.5 + Math.sin(t * 17.9 + 1) * 0.35) * 0.45 : 0;
    }

    /** The eyes are never quite still: small jumps around what is looked at. */
    glance(dt, calm) {
        const e = this.eyes;
        e.next -= dt;
        if (e.next <= 0 && !calm) { e.goal = [(this.seed() - 0.5) * 0.14, (this.seed() - 0.5) * 0.07]; e.next = 0.7 + this.seed() * 2.6; }
        e.yaw = nearer(e.yaw, e.goal[0], dt, 0.02);
        e.up = nearer(e.up, e.goal[1], dt, 0.02);
    }
}

/**
 * The shifts and turns of all face bones for a face: `[bone, 6]` out of `[look, bone, 6]`.
 * @param {Float32Array} table
 */
export function faceShifts(out, table, now) {
    out.fill(0);
    const wide = out.length;
    LOOKS.forEach((look, l) => {
        const part = now[look];
        if (part > 0.002) for (let k = 0; k < wide; k++) out[k] += table[l * wide + k] * part;
    });
    return out;
}
