/*
 * A card's "What these figures mean" explains the figures that card shows.
 *
 * `MetricNotes` takes a list of dictionary keys. Nothing joined that list to the payload keys
 * the card renders, and nothing noticed when a key it was given had no entry: an unknown key
 * is dropped, silently, and the reader opens the disclosure to find the figure they asked
 * about is not in it. It failed twice in the shipped tree, both on the default path:
 *
 *  - the dashboard's most-read chart plots `SalesMetrics::trend()` — the untaxed total of
 *    sale orders — and published the `net_invoiced_sales` derivation beneath it, telling the
 *    owner that order intake is invoiced revenue;
 *  - the finance revenue card shows three tiles and asked about two, so `credit_notes` had no
 *    published derivation at all and nothing said it is already netted out of the tile beside
 *    it (subtract one from the other and the credits are counted twice).
 *
 * This is the guard. Sources rather than renders, as everything else on the web side is: the
 * tiles and the notes lists are read out of the `.vue` files and compared.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../testing/openPage.mjs';
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const PAGES = dirname(fileURLToPath(import.meta.url));
const FIXTURES = join(PAGES, '../../../../tools/screens/fixtures');

const read = (file) => readFileSync(join(PAGES, file), 'utf8');
const fixture = (file) => JSON.parse(readFileSync(join(FIXTURES, file), 'utf8'));

/** Every `<MetricNotes … :metrics="[…]">` in a page, as a list of literal keys. */
function noteLists(source) {
    // The whole of what is bound, so that a figure asked about on a condition is read as well.
    return [...source.matchAll(/<MetricNotes[^>]*?:metrics="([^"]*)"/gs)].map(([, body]) =>
        [...body.matchAll(/'([a-z_]+)'/g)].map(([, key]) => key),
    );
}

/*
 * ── The key a card renders and the key it explains ────────────────────────────────────────
 *
 * The only case in the tree where a chart's series and the entry beneath it come from
 * different places. Written out rather than derived, because the join is a human one: the
 * series is a method on the server and the entry is a dictionary key, and nothing in the
 * source connects them. The point of writing it down is that changing either half has to
 * change this line too.
 */
const CHART_CARDS = [
    {
        page: 'DashboardPage.vue',
        card: 'the dashboard trend chart',
        // The drawing is given its items already shaped; the series is named where they are shaped.
        series: 'payload.value?.trend?.points',
        // `SalesMetrics::trend()`: SUM of `amount_untaxed` over sale orders, by `date_order`.
        measures: 'confirmed_orders',
    },
];

for (const { page, card, series, measures } of CHART_CARDS) {
    test(`${card} explains the measure it plots`, () => {
        const source = read(page);
        const at = source.indexOf(series);
        assert.notEqual(at, -1, `${page} no longer draws ${series}`);

        // The notes element that follows the drawing of that series.
        const after = source.slice(source.indexOf('<template>', at));
        const notes = /<MetricNotes[^>]*?:metrics="\[([^\]]*)\]"/s.exec(after);
        assert.ok(notes, `${card} publishes no derivation at all`);

        const keys = [...notes[1].matchAll(/'([a-z_]+)'/g)].map(([, key]) => key);
        // One element explains the figures of the whole page. The one that is drawn comes first in it.
        assert.equal(
            keys[0],
            measures,
            `${card} plots ${measures} and publishes the derivation of ${keys.join(', ')}`,
        );
    });
}

test('the dashboard draws that series under its heading, the same in its table, and explains it after the drawing', () => {
    const source = read('DashboardPage.vue');
    assert.match(source, /const course = computed\(\(\) => \(payload\.value\?\.trend\?\.points \?\? \[\]\)\.map\(/);

    const drawing = /<ChartFrame v-if="course\.length"[^>]*:label="t\('dashboard\.trend'\)"[^>]*:table="courseTable"[^>]*>\s*<Posts :items="course"[^>]*:label="t\('dashboard\.trend'\)"/.exec(source);
    assert.ok(drawing, 'the page no longer draws the course it shapes');
    assert.match(source, /const courseTable = computed\([\s\S]*?rows: course\.value\.map\(/);
    assert.match(source.slice(drawing.index), /<MetricNotes[^>]*?:metrics="\['confirmed_orders'/s);
});

test('opened, the dashboard says every day of that series with its own amount, and a day nobody measured is no nought', async () => {
    const home = JSON.parse(readFileSync(new URL('../../../../tools/screens/fixtures/dashboard.json', import.meta.url), 'utf8'));
    Object.assign(home.data.trend, { points: [
        { bucket: '2026-12-01 00:00:00', value: '57182.706', count: 3, state: 'ok' },
        { bucket: '2026-12-02 00:00:00', value: null, count: 0, state: 'unavailable', reason: 'missing_rate' },
        { bucket: '2026-12-03 00:00:00', value: '0.000', count: 0, state: 'ok' },
    ] });
    const page = await openPage('/', { answers: { '/dashboard': home }, otherwise: () => new Response('{}', { status: 500 }) });
    try {
        assert.match(page.text(), /Order value over time\nPeriod\nValue\nDec 1, 2026\n57,182\.706 KWD\nDec 2, 2026\nNot available\nDec 3, 2026\n0\.000 KWD\n/);
    } finally {
        page.close();
    }
});

test('the dashboard trend card is not headed as revenue', () => {
    /*
     * The heading is the other half of the same sentence. "Revenue over the period" over a
     * chart of order value says the same wrong thing the dictionary entry said, and both
     * pages that draw this series share the string.
     */
    // `dashboard.trend` specifically: `trend` is a key in several blocks of the dictionary,
    // so the block is located first and only its own leaf read.
    for (const [language, file] of [['English', 'en.js'], ['Arabic', 'ar.js']]) {
        const dictionary = readFileSync(join(PAGES, `../i18n/${file}`), 'utf8');
        const opens = dictionary.indexOf('\n    dashboard: {');
        assert.notEqual(opens, -1, `${language} has no dashboard block`);
        const block = dictionary.slice(opens, dictionary.indexOf('\n    },', opens));

        const trend = /\n        trend: '([^']+)'/.exec(block);
        assert.ok(trend, `${language} dashboard.trend is gone`);
        assert.ok(
            !/revenue|الإيراد/i.test(trend[1]),
            `${language} dashboard.trend reads "${trend[1]}" over a chart of confirmed order value`,
        );
    }
});

/*
 * ── Every tile on a card is a figure the card explains ────────────────────────────────────
 */
const TILE_CARDS = [
    {
        page: 'FinancePage.vue',
        card: 'the finance statement',
        /*
         * The keys the payload publishes under the two sections this page draws, from the captured response.
         *
         * They were two cards with a notes list each. The statement is one instrument for both, so what is held here
         * is the rule and not the old shape: every figure the page draws, wherever it draws it, is explained
         * somewhere on the page. That holds however the figures are grouped tomorrow.
         */
        published: () => [
            ...Object.keys(fixture('finance.json').data.revenue),
            ...Object.keys(fixture('finance.json').data.profitability),
        ],
    },
];

for (const { page, card, published } of TILE_CARDS) {
    test(`${card} asks about every figure it shows`, () => {
        const asked = noteLists(read(page)).flat();
        const missing = published().filter((key) => !asked.includes(key));

        assert.deepEqual(
            missing,
            [],
            `${card} renders these figures and does not ask what they mean`,
        );
    });
}

/*
 * ── Every key a card asks for is a key some dictionary carries ────────────────────────────
 */
test('every key a card asks about resolves to a published derivation', () => {
    /*
     * `MetricNotes` drops an unknown key without a word, which is how two figures went out
     * with no derivation and nothing said so. The two dictionaries here are the captured
     * responses of the two endpoints the composable reads: `/kpis/definitions` (the
     * dashboard service's own definitions, `source="kpis"`) and `/analytics/metrics` (the
     * registry, which `useMetricDictionary.entry()` falls back to for either source).
     *
     * `ScreenFixtureDriftTest` keeps `analytics-metrics.json` equal to the live registry, so
     * this is a check against the server and not against a stale snapshot.
     */
    const published = new Set([
        ...Object.keys(fixture('definitions.json').data),
        ...fixture('analytics-metrics.json').data.map((metric) => metric.id),
    ]);

    const unexplained = [];
    for (const page of ['DashboardPage.vue', 'FinancePage.vue', 'SalesPage.vue', 'InventoryPage.vue']) {
        for (const keys of noteLists(read(page))) {
            for (const key of keys) {
                if (!published.has(key)) unexplained.push(`${page}: ${key}`);
            }
        }
    }

    assert.deepEqual(
        unexplained,
        [],
        'these keys are asked about and no dictionary describes them, so the card says nothing',
    );
});
