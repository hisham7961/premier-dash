/*
 * A waterfall in two parts, where one scale would leave the second without a height anybody can read. It is cut at a
 * total that stands in the middle, and what is behind it stands under a glass on a scale of its own.
 */
import { reach } from './scale.js';

const scaleOf = (steps) => reach(steps.flatMap(({ from, to }) => (from === null ? [] : [from, to])), { round: false });

/** Less than this and one scale serves both. More steps than so many before the glass, or behind it, and it is worth its room. */
const WORTH = 1.6;

/** @param {Array<object>} walked rows of `walk()` */
export function partsOf(walked, { glass = true } = {}) {
    const whole = { runs: [{ steps: walked, scale: scaleOf(walked) }], times: null };
    if (!glass) return whole;
    const inner = walked.map((step, index) => ({ step, index })).filter(({ step, index }) => !step.sign && step.to > 0 && index > 0 && index < walked.length - 2);
    const best = inner.map(({ index }) => {
        const [first, second] = [walked.slice(0, index + 1), walked.slice(index)].map((steps) => ({ steps, scale: scaleOf(steps) }));

        return { runs: [first, second], times: first.scale.span / second.scale.span };
    }).sort((a, b) => b.times - a.times)[0];

    return best && best.times >= WORTH ? best : whole;
}
