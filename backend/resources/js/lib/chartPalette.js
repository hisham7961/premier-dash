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

/*
 * ---------------------------------------------------------------------------------------
 * Chart chrome
 * ---------------------------------------------------------------------------------------
 *
 * The axis, the labels, the tooltip and the ring around a marker. These are not categories,
 * so they are not in `SERIES`; they are the furniture a chart is drawn on.
 *
 * They are declared in `app.css` as `--chart-*` and repeated here because a canvas cannot read
 * a custom property: ECharts takes an option object of strings, so the value has to exist in
 * JavaScript. Two copies of a colour is exactly the drift this module was written to stop, so
 * `chartPalette.test.mjs` parses the stylesheet and fails if either copy moves without the
 * other. Add a value here only together with its `--chart-*` declaration.
 *
 * Chrome is its own layer rather than a reference to `--border` or `--surface-raised` because
 * the two layers answer to different rules: a tooltip floats above the page and wants the
 * raised surface in light and a lifted one in dark, while an axis line wants to be quieter
 * than any border in the DOM. Naming them separately lets the test bind one to one.
 */
const CHROME = {
    axis: { light: '#e2e8f0', dark: '#334155' },
    label: { light: '#64748b', dark: '#94a3b8' },
    tooltipBg: { light: '#ffffff', dark: '#16203a' },
    tooltipText: { light: '#111827', dark: '#f1f5f9' },
    // The ring punched out of a data marker so it reads as a point rather than a blob. It is
    // the page behind the chart, not a colour of its own.
    markerRing: { light: '#ffffff', dark: '#0b1120' },
    // Gain and loss on a waterfall. These are the product's `--positive-text` and
    // `--danger-text`, not a brighter pair chosen for the chart: a green that means "up" here
    // and a different green that means "up" on the tile beside it is the inconsistency §43
    // asks to remove, and the deeper pair also clears 4.5:1 on white where the brighter one
    // did not.
    gain: { light: '#047857', dark: '#34d399' },
    loss: { light: '#b91c1c', dark: '#f87171' },
    // A projection, drawn beside the measured line. Paler than the series it continues, in
    // both themes, because a forecast may not look more certain than a fact.
    ahead: { light: '#818cf8', dark: '#a5b4fc' },
    // The rule a waterfall's net line is drawn with.
    marker: { light: '#b45309', dark: '#f59e0b' },
    markerText: { light: '#92400e', dark: '#fbbf24' },
};

/**
 * The chart furniture for one theme.
 *
 * @param {boolean} dark whether the dark theme is in force
 * @returns {Record<string, string>} every key of `CHROME`, resolved
 */
export function chrome(dark) {
    const out = {};
    for (const [name, tone] of Object.entries(CHROME)) out[name] = dark ? tone.dark : tone.light;

    return out;
}

/** The `--chart-*` token each chrome key mirrors, for the stylesheet test. */
export const CHROME_TOKENS = {
    axis: '--chart-axis',
    label: '--chart-label',
    tooltipBg: '--chart-tooltip-bg',
    tooltipText: '--chart-tooltip-text',
    markerRing: '--chart-marker-ring',
    gain: '--chart-gain',
    loss: '--chart-loss',
    ahead: '--chart-ahead',
    marker: '--chart-marker',
    markerText: '--chart-marker-text',
};

/**
 * An ECharts vertical gradient under a line series, built from that series' own colour.
 *
 * Written here because two of the four chart components used to hard-code the light-theme
 * indigo with no dark branch at all, so a dark dashboard drew a pale lilac wash under a
 * series that was no longer pale lilac.
 *
 * @param {number} position zero-based index in the chart's series list
 * @param {boolean} dark whether the dark theme is in force
 * @param {number} top alpha at the top of the fill
 * @param {number} bottom alpha at the bottom
 */
export function seriesArea(position, dark, top = 0.28, bottom = 0.02) {
    const [r, g, b] = rgb(seriesColour(position, dark));

    return {
        type: 'linear',
        x: 0,
        y: 0,
        x2: 0,
        y2: 1,
        colorStops: [
            { offset: 0, color: `rgba(${r},${g},${b},${top})` },
            { offset: 1, color: `rgba(${r},${g},${b},${bottom})` },
        ],
    };
}

/** A flat `rgba()` of a series colour, for a single fill rather than a gradient. */
export function seriesWash(position, dark, alpha) {
    const [r, g, b] = rgb(seriesColour(position, dark));

    return `rgba(${r},${g},${b},${alpha})`;
}

/** `#rrggbb` to its three channels. */
function rgb(hex) {
    const value = Number.parseInt(hex.replace('#', ''), 16);

    return [(value >> 16) & 255, (value >> 8) & 255, value & 255];
}
