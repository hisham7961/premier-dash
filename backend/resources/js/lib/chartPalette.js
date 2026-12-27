/*
 * One palette for every chart that draws more than one series.
 *
 * Canvas cannot read a CSS custom property, so chart colour is written in JavaScript; written
 * once here rather than per component, because two charts on the same screen using different
 * ramps for the same categories is how a dashboard stops reading as one product.
 *
 * The colours are those of `design/tokens.json`. Three constraints shaped them:
 *
 *   - Each hue is given a light-theme and a dark-theme value, because the same hex cannot serve both.
 *   - Neighbours are far enough apart in hue to be told apart by someone with the common forms
 *     of colour blindness, which rules out a smooth rainbow ramp.
 *   - Colour is never the only signal. A line series also takes a dash pattern and a marker
 *     from `DASHES` and `MARKERS`, so a printed export is still readable. A stacked bar relies
 *     on the legend and on stack order, which is why the order here is stable.
 *
 * The first two are the hues of what comes in and what goes out, and there is no red and no green among them.
 */

import { COLOUR, FACE } from './designTokens.js';

/** The letters of the product, as a chart takes them: `echarts.init(host, LETTERS, …)`. A canvas inherits nothing from the page. */
export const LETTERS = { textStyle: { fontFamily: `${FACE}, sans-serif` } };

/** One colour laid over another, so that a hue has a second step without a value of its own. */
function mixed(colour, ground, share) {
    const [a, b] = [rgb(colour), rgb(ground)];

    return `#${a.map((channel, at) => Math.round(channel * share + b[at] * (1 - share)).toString(16).padStart(2, '0')).join('')}`;
}

/** The second step of a hue, nearer to the ink of its theme. */
const nearer = (tone) => ({ light: mixed(tone.light, COLOUR.text.light, 0.55), dark: mixed(tone.dark, COLOUR.text.dark, 0.5) });

const HUES = [COLOUR.in, COLOUR.out, COLOUR.third, COLOUR.fourth];

/** The categorical ramp, in the order series take it: the four hues of the system, then the second step of each. */
export const SERIES = [...HUES.map(({ light, dark }) => ({ light, dark })), ...HUES.map(nearer)];

/** The summed remainder, grey on purpose: it is a residue, not a category. */
export const REMAINDER = COLOUR['text-3'];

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
 * They are declared in `app.css` as `--chart-*`, each an alias of a token, and named here once more because a canvas
 * cannot read a custom property. `chartPalette.test.mjs` fails if the two stop naming the same token.
 */
const CHROME = {
    axis: COLOUR.line,
    label: COLOUR['text-3'],
    tooltipBg: COLOUR.float,
    tooltipText: COLOUR.text,
    // The ring punched out of a data marker so it reads as a point rather than a blob: the tile behind the chart.
    markerRing: COLOUR.tile,
    // Gain and loss are what comes in and what goes out, here and beside every figure.
    gain: COLOUR.in,
    loss: COLOUR.out,
    // A projection, drawn beside the measured line and quieter than it: a forecast may not look more certain than a fact.
    ahead: COLOUR.edge,
    // The rule a waterfall's net line is drawn with.
    marker: COLOUR['text-2'],
    markerText: COLOUR.text,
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
 * Every chart takes it from here, so that the wash follows the series in both themes.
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
