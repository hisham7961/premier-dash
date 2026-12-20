/*
 * Motion, in one place.
 *
 * The four durations and the two easings are the ones docs/DESIGN_SYSTEM.md §5 states, and the
 * same ones the handset keeps in `mobile/lib/ui/widgets/motion.dart`. They are here as numbers
 * because ECharts animates on a canvas, where no CSS custom property reaches; the stylesheet
 * carries the identical values as `--motion-*` for everything that is laid out in the document.
 *
 * Two rules decide every use, and both come from the fact that this is a finance tool:
 *
 *  1. A chart animates when it ARRIVES and not when its data changes. Morphing one dataset into
 *     another paints a run of intermediate figures that were never measured — a line sweeping
 *     from last month's total to this month's passes through a dozen amounts the business never
 *     had — and the reader cannot tell a drawn frame from a settled one.
 *  2. A figure that changed CROSS-FADES. It never counts up. A number mid-count is a different
 *     number, legible and wrong, and someone reading a figure aloud off a screen does not know
 *     they are reading a frame of an animation.
 *
 * Reduced motion is honoured twice over: the stylesheet neutralises every duration under
 * `prefers-reduced-motion: reduce`, and `motionAllowed()` below is what the canvas consults,
 * since that media query cannot reach inside it.
 */

/** @type {Readonly<{quick: number, base: number, settle: number, reveal: number}>} */
export const MOTION = Object.freeze({
    /** A control answering a press. */
    quick: 120,
    /** The ordinary change: a figure swapping, a panel fading. */
    base: 180,
    /** Something settling into place after it moved. */
    settle: 240,
    /** A panel or a chart arriving for the first time. */
    reveal: 320,
});

/**
 * Whether this reader wants movement at all.
 *
 * Written defensively because it is called from a canvas render path that also runs under the
 * test runner, where `matchMedia` may not exist: no media query means no stated preference,
 * which is motion allowed.
 *
 * @returns {boolean}
 */
export function motionAllowed() {
    return !globalThis.window?.matchMedia?.('(prefers-reduced-motion: reduce)')?.matches;
}

/**
 * The animation block for an ECharts option.
 *
 * `animationDurationUpdate: 0` is the whole point: the first paint of a chart reveals its
 * series over `reveal`, and every later `setOption` — a changed period, a switched company, a
 * theme flip — lands at once, with no intermediate values drawn.
 *
 * @param {boolean} firstPaint Whether this is the chart's first `setOption`.
 * @returns {{animation: boolean, animationDuration: number, animationDurationUpdate: number, animationEasing: string}}
 */
export function chartMotion(firstPaint) {
    return {
        animation: Boolean(firstPaint) && motionAllowed(),
        animationDuration: MOTION.reveal,
        animationDurationUpdate: 0,
        animationEasing: 'cubicOut',
    };
}
