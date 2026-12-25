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

/** Start with what the machine says of itself; the rest is measured. */
export function firstStep({ small = false, cores = 8, memory = 8 } = {}) {
    return small || cores <= 4 || memory <= 4 ? 'middle' : 'high';
}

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
            if (ms <= 0 || ms > 1000) return; // the page was away
            times.push(ms);
            if (times.length < MANY) return;
            const middle = [...times].sort((a, b) => a - b)[MANY >> 1];
            times = [];
            if (middle > SLOW && now !== 'low') { now = now === 'high' ? 'middle' : 'low'; tell(now); }
        },
    };
}
