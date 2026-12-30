/** Three measures of care for the picture, and the watch that steps down when a machine cannot follow. No graphics here. */

/**
 * `dense`: pixels of the screen drawn at most for one of the page; `shadow`: side of the shadow picture, 0 for none;
 * `rest`: pictures between two shadows while people only move where they are; `near`: how many pixels a metre has when
 * the fine shapes are taken; `mirror`: a polished floor gives back what stands on it.
 */
export const STEPS = {
    low: { dense: 1, shadow: 0, rest: 0, near: Infinity, grain: 1 },
    middle: { dense: 1.5, shadow: 2048, rest: 3, near: 75, grain: 4 },
    high: { dense: 2, shadow: 4096, rest: 1, near: 48, grain: 8, mirror: true },
};

const SLOW = 1000 / 28; // a picture that takes longer than this is seen
const MANY = 45; // so many pictures are looked at before anything is decided
const HEAVY = 250; // a picture that takes longer than this stands still, and a few of them in a row say enough
const FEW = 6;
const AWAY = 8000; // longer than any picture: the page was away

/** The sign over a head: its radius in metres, larger for whoever is chosen, and in CSS pixels never below `least` nor above `most`. */
export const SIGN = { metres: 0.115, chosen: 0.145, least: 6.5, most: 11 };
/** Its radius in metres where a metre has `px` pixels of the screen, `dense` of them for one of the page. The same sum stands in the shader of marks.js. */
export const signSize = (px, chosen = false, dense = 1) => {
    const own = chosen ? SIGN.chosen : SIGN.metres;
    return Math.min(Math.max(own, (SIGN.least * dense) / px), (SIGN.most * dense * own) / SIGN.metres / px);
};

/** Tells of the last of several wishes: `ask()` gives back whether nothing else has been wished for since. */
export function lastWish() {
    let n = 0;
    return () => { const mine = (n += 1); return () => mine === n; };
}

/** Whether the processor of a machine paints the picture because it has no graphics of its own: a remote desktop, a very old machine. */
export function drawsByItself(gl) {
    const told = gl?.getExtension?.('WEBGL_debug_renderer_info');
    const name = gl?.getParameter?.(told ? told.UNMASKED_RENDERER_WEBGL : gl.RENDERER);
    return /swiftshader|llvmpipe|softpipe|software|basic render/i.test(String(name ?? ''));
}

/** Start with what the machine says of itself; the rest is measured. */
export function firstStep({ small = false, cores = 8, memory = 8, processor = false } = {}) {
    if (processor) return 'low';
    return small || cores <= 4 || memory <= 4 ? 'middle' : 'high';
}

/**
 * How long the picture rests, in milliseconds, before the next one where nobody does more than breathe at their desk and the machine is at
 * its lowest step and still cannot follow. It paints for the whole page as well: without the rest nothing beside the house would
 * scroll or answer in time. Whatever is pressed, walks or turns is drawn at once.
 */
export const restAfter = (step, ms) => (step === 'low' && ms > SLOW ? Math.min(3000, ms * 6) : 0);

/**
 * Told the time between two pictures that followed each other without a pause. Steps down when half of the last pictures
 * came too late, one step at a time, and stays there: a picture that changes back and forth is worse than a plain one.
 */
export function createWatch(step, tell) {
    let now = step;
    let times = [];
    return {
        step: () => now,
        restart(next) { now = next; times = []; },
        saw(ms) {
            if (ms <= 0 || ms > AWAY) return;
            times.push(ms);
            if (times.length < MANY && !(times.length >= FEW && times.slice(-FEW).every((one) => one > HEAVY))) return;
            const middle = times.length < MANY ? HEAVY : [...times].sort((a, b) => a - b)[times.length >> 1];
            times = [];
            if (middle > SLOW && now !== 'low') { now = now === 'high' ? 'middle' : 'low'; tell(now); }
        },
    };
}
