/*
 * The table under the chart agrees with the chart.
 *
 * `TrendChart` renders its series twice: once on a canvas, and once as a `<table class="sr-only">`
 * so the figures are reachable without reading pixels. Five screens draw it. The table had
 * two defects, both on the default path for a non-visual reader, and Arabic is this
 * product's default language:
 *
 *  - its two column headings were English literals — `<th scope="col">Date</th>` — in a
 *    component whose caption and row headings go through the translator, so an Arabic
 *    screen-reader user heard two English words in the middle of an Arabic description;
 *  - its cells printed the raw payload value through `figure()`, while every other reading
 *    of the same series goes through `formatDecimal` first. A point with no measurement read
 *    "null KWD", which is a gap the reader cannot tell from a genuine nought — on the one
 *    rendering that exists because they cannot see the gap in the line — and a measured
 *    figure came out ungrouped where the tooltip and the axis group it.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readdirSync, readFileSync } from 'node:fs';

const COMPONENTS = new URL('./', import.meta.url);
const chart = readFileSync(new URL('TrendChart.vue', COMPONENTS), 'utf8');

/** The component's own `cell()`, lifted and run. */
function cellOf({ decimals = 3, currency = 'KWD', locale = 'en', unavailable = 'Not available' } = {}) {
    const at = chart.indexOf('function cell(');
    assert.notEqual(at, -1, 'TrendChart.vue has no cell()');
    const body = chart.slice(at, chart.indexOf('\n}\n', at) + '\n}'.length);

    // eslint-disable-next-line no-new-func
    return new Function(
        't', 'figure', 'formatDecimal', 'props', 'locale',
        `${body}\nreturn cell;`,
    )(
        () => unavailable,
        (amount, code) => (code ? `${amount} ${code}` : amount),
        (value, options) => new Intl.NumberFormat(options.locale, {
            minimumFractionDigits: options.decimals,
            maximumFractionDigits: options.decimals,
        }).format(Number(value)),
        { decimals, currency },
        { value: locale },
    );
}

test('a point with no measurement is not a nought and is not "null"', () => {
    const cell = cellOf();

    for (const missing of [null, undefined, '']) {
        const text = cell(missing);
        assert.ok(!/null/i.test(text), `an unmeasured point reads "${text}"`);
        assert.ok(!/^0/.test(text), `an unmeasured point reads "${text}", which begins as a nought`);
        assert.equal(text, 'Not available');
    }

    // And a figure that is not a figure — the payload can carry a string the engine could
    // not parse — is unavailable rather than "NaN KWD".
    assert.equal(cell('not a number'), 'Not available');
});

test('a genuine nought is still a nought', () => {
    // The distinction the whole thing is for: nothing happened is a measurement.
    const cell = cellOf();
    assert.equal(cell('0'), '0.000 KWD');
    assert.equal(cell(0), '0.000 KWD');
});

test('a measured figure is grouped and carries its code, as the tooltip does', () => {
    const cell = cellOf();
    assert.equal(cell('1234567.5'), '1,234,567.500 KWD');

    // Without a currency the amount stands alone rather than trailing a stray separator.
    assert.equal(cellOf({ currency: null })('1234.5'), '1,234.500');
});

test('the table\'s column headings come from the translator', () => {
    const table = chart.slice(chart.indexOf('<table class="sr-only">'));

    for (const [, heading] of table.matchAll(/<th scope="col">([^<]*)<\/th>/g)) {
        assert.match(
            heading.trim(),
            /^\{\{.*\}\}$/,
            `a column heading reads "${heading.trim()}" rather than going through t()`,
        );
    }

    assert.match(chart, /t\('chart\.table\.period'\)/);
    assert.match(chart, /t\('chart\.table\.value'\)/);

    for (const dictionary of ['en.js', 'ar.js']) {
        const words = readFileSync(new URL(`../i18n/${dictionary}`, import.meta.url), 'utf8');
        assert.match(words, /\n\s{12}period: /, `${dictionary} has no chart table period heading`);
        assert.match(words, /\n\s{12}value: /, `${dictionary} has no chart table value heading`);
    }
});

test('no accessible table anywhere writes a bare word as a column heading', () => {
    /*
     * The class rather than the instance. A `<th scope="col">` whose content is not an
     * interpolation is an untranslated heading, and this is the scan that names them.
     */
    const offenders = [];

    const walk = (dir) => {
        for (const entry of readdirSync(dir, { withFileTypes: true })) {
            const at = new URL(`${entry.name}${entry.isDirectory() ? '/' : ''}`, dir);
            if (entry.isDirectory()) { walk(at); continue; }
            if (!entry.name.endsWith('.vue')) continue;

            const source = readFileSync(at, 'utf8');
            for (const [, heading] of source.matchAll(/<th scope="col"[^>]*>([^<]+)<\/th>/g)) {
                const text = heading.trim();
                if (text === '' || text.startsWith('{{')) continue;
                offenders.push(`${entry.name}: <th scope="col">${text}</th>`);
            }
        }
    };

    walk(new URL('../', COMPONENTS));

    assert.deepEqual(offenders, [], 'these column headings are written in one language');
});

test('the cell goes through the same formatter the canvas uses', () => {
    // The two readings of one series must not disagree about grouping or decimals, which is
    // what calling `figure()` on the raw value did.
    assert.match(chart, /function cell\(value\)[\s\S]{0,400}formatDecimal\(value, \{ decimals: props\.decimals/);
    const table = chart.slice(chart.indexOf('<table class="sr-only">'));
    assert.ok(
        !/figure\(point\.value/.test(table),
        'the table still prints the raw payload value',
    );
});
