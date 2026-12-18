/*
 * One palette for every chart that draws more than one series.
 *
 * Canvas cannot read a CSS custom property, so chart colour is written in JavaScript; written
 * once here rather than per component, because two charts on the same screen using different
 * ramps for the same categories is how a dashboard stops reading as one product.
 *
 * Three constraints shaped these:
 *
 *   - Each hue is given a light-theme and a dark-theme value. The same hex cannot serve both:
 *     a mid indigo that reads as deliberate on white disappears against #0B1120.
 *   - Neighbours are far enough apart in hue to be told apart by someone with the common forms
 *     of colour blindness, which rules out a smooth rainbow ramp.
 *   - Colour is never the only signal. A line series also takes a dash pattern and a marker
 *     from `DASHES` and `MARKERS`, so a printed export is still readable. A stacked bar relies
 *     on the legend and on stack order, which is why the order here is stable.
 *
 * Red and green are deliberately late in the ramp: early in a financial chart they read as
 * loss and gain rather than as "the second category".
 */

/** The categorical ramp, in the order series take it. */
export const SERIES = [
    { light: '#4f46e5', dark: '#818cf8' }, // indigo
    { light: '#0891b2', dark: '#22d3ee' }, // cyan
    { light: '#b45309', dark: '#fbbf24' }, // amber
    { light: '#7c3aed', dark: '#c4b5fd' }, // violet
    { light: '#047857', dark: '#34d399' }, // emerald
    { light: '#be185d', dark: '#f472b6' }, // pink
    { light: '#1d4ed8', dark: '#93c5fd' }, // blue
    { light: '#65a30d', dark: '#bef264' }, // lime
];

/** The summed remainder, grey on purpose: it is a residue, not a category. */
export const REMAINDER = { light: '#94a3b8', dark: '#64748b' };

/** Line dash patterns, so a series is distinguishable in a printed export. */
export const DASHES = ['solid', [6, 3], [2, 3], [9, 3, 2, 3], [4, 2], [12, 4], [1, 3], [7, 2, 2, 2]];

/** Markers, for the same reason. */
export const MARKERS = ['circle', 'rect', 'triangle', 'diamond', 'roundRect', 'pin', 'arrow', 'emptyCircle'];

/**
 * The colour for the series at `position`, in the theme asked for.
 *
 * @param {number} position zero-based index in the chart's series list
 * @param {boolean} dark whether the dark theme is in force
 * @param {boolean} [remainder] whether this series is the summed tail
 */
export function seriesColour(position, dark, remainder = false) {
    const tone = remainder ? REMAINDER : SERIES[position % SERIES.length];

    return dark ? tone.dark : tone.light;
}

export function seriesDash(position) {
    return DASHES[position % DASHES.length];
}

export function seriesMarker(position) {
    return MARKERS[position % MARKERS.length];
}
