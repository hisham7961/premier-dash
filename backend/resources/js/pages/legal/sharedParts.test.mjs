/*
 * The center is built of the parts the rest of the application is built of.
 *
 * Read from the source: a second table looks exactly like the first until the day one of the two is
 * repaired. Raw markup and chart colours are held for the whole application by
 * `lib/rawMarkup.test.mjs` and `lib/chartPalette.test.mjs`; here is what the center alone could get
 * wrong. `mobile/test/legal_shared_parts_test.dart` asks the same of the handset.
 */
import { strict as assert } from 'node:assert';
import test from 'node:test';
import { existsSync, readFileSync, readdirSync } from 'node:fs';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { LEGAL_MODULES } from '../../lib/legalModules.js';

const ROOT = fileURLToPath(new URL('../../', import.meta.url));
const read = (path) => readFileSync(join(ROOT, path), 'utf8');

/** Every source of the center, as `components/legal/…` and `pages/legal/…`, and no test. */
const SOURCES = ['pages/legal', 'components/legal'].flatMap((dir) => readdirSync(join(ROOT, dir), { recursive: true })
    .filter((name) => /\.(vue|js)$/.test(name))
    .map((name) => `${dir}/${name.replaceAll('\\', '/')}`));
const holding = (pattern, among = SOURCES) => among.filter((path) => pattern.test(read(path)));

/*
 * A list of records is `DataTable`. These are not lists: their columns are the companies, the
 * places, the plans or the versions being compared, the days of a week, or the two sides of a
 * form as its authority prints it, and each line has a heading of its own.
 */
const GRIDS = [
    'components/legal/advisors/MayBeGiven.vue', // what each engagement may be given: a part a line, an engagement a column, and whether it is open where they meet
    'components/legal/calendar/MonthsAhead.vue',
    'components/legal/closing/PartsOfPeople.vue', // who takes which part: a block where a person and a part meet
    'components/legal/crossBorder/EntityColumns.vue',
    'components/legal/expansion/ComparisonTable.vue',
    'components/legal/expansion/PlacesBoard.vue', // the same subjects asked of each place: a block where a subject and a place meet
    'components/legal/expansion/RulesOnFile.vue',
    'components/legal/filings/FormSheet.vue',
    'components/legal/filings/LayoutPreview.vue',
    'components/legal/guardrails/PolicyWords.vue',
    'components/legal/law/LawGrid.vue', // the law on record: a subject a line, a place a column, and the version held where they meet
    'components/legal/risk/RiskGrid.vue',
    'components/legal/rooms/WhoSaw.vue', // who saw what: a paper a line, a guest a column, and whether they opened it where they meet
    'components/legal/scenario/FigureTable.vue',
    'components/workforce/quality/MeasuresOfAll.vue', // what was counted: an employee a line, a measure a column, a bar as full as the share where they meet
    'pages/legal/ScenarioComparePage.vue',
];

/** Longer than this, a page is several pages: its parts belong in `components/legal`. */
const LONGEST_PAGE = 320;

test('the sources are being read', () => {
    assert.ok(SOURCES.length > 250, `only ${SOURCES.length} were found`);
});

test('what a reader narrowed the center to is kept in the one scope store', () => {
    assert.deepEqual(holding(/\bdefineStore\(/), [], 'a store belongs in stores/');
    assert.deepEqual(holding(/\b(?:local|session)Storage\b/), [], 'a page keeps no choice of its own');

    // The center's own stores hold what the server says of it: its companies, its places, its words.
    const stores = readdirSync(join(ROOT, 'stores')).filter((name) => /^(legal|guardrail)\w*\.js$/.test(name)).map((name) => `stores/${name}`);
    assert.ok(stores.length >= 5);
    assert.deepEqual(holding(/\b(?:local|session)Storage\b|\brouter\b|\blocation\.|history\.(?:push|replace)State/, stores), [], 'the choice is kept by stores/filters.js');
});

test('a list of records is the one table', () => {
    assert.deepEqual(holding(/<table\b/).sort(), GRIDS, 'use DataTable, or say here why this is no list');
    // The preview is a picture of a file, and a file has headings for its columns or none at all.
    for (const path of GRIDS.filter((name) => !/MonthsAhead|FigureTable|LayoutPreview/.test(name))) assert.match(read(path), /<th[^>]*scope="row"/, `${path} has no heading for its lines`);
});

test('waiting, refused, offline and empty are drawn by the one state block', () => {
    assert.deepEqual(holding(/@keyframes|\baria-busy=|class="[^"]*\b(?:skeleton|spinner|shimmer)\b/), [], 'use StateBlock or ResourceState');
    // Every page that asks the server something says what became of the question.
    const asking = SOURCES.filter((path) => /^pages\/legal\/\w+Page\.vue$/.test(path) && /\buse(?:Company|Entity)?(?:Resource|LegalList|ListQuery)\(/.test(read(path)));
    assert.ok(asking.length > 70, `only ${asking.length} pages ask`);
    assert.deepEqual(asking.filter((path) => !/<(?:StateBlock|ResourceState|RecordState|DataTable|OptionalSection|BoxedRegion|LegalRegister|Register)\b/.test(read(path))), []);
});

test('a chart is one of the application, in its colours', () => {
    assert.deepEqual(holding(/<svg\b|<canvas\b|\becharts\b|from 'chart/), [], 'draw it with a component of components/');
    assert.deepEqual(holding(/--chart-\w+\s*:|\[\s*'#[0-9a-fA-F]{6}'/), [], 'the colours are in lib/chartPalette.js');
});

test('each module of the center is a page of its own', () => {
    const router = read('router.js');
    const pages = new Map();

    for (const { key, to } of LEGAL_MODULES) {
        const at = router.indexOf(`path: '${to}',`);
        assert.notEqual(at, -1, `${to} is no route`);
        // To the next route, so that a page kept elsewhere is not read as its neighbour's.
        const page = router.slice(at, router.indexOf("path: '", at + 8)).match(/import\('\.\/pages\/legal\/(\w+)\.vue'\)/)?.[1];
        assert.ok(page && existsSync(join(ROOT, `pages/legal/${page}.vue`)), `${key} opens no page of pages/legal`);
        pages.set(page, [...(pages.get(page) ?? []), key]);
    }

    // Internal controls and technology are kept alike, so one page serves both and is told which it is.
    assert.deepEqual([...pages].filter(([, keys]) => keys.length > 1), [['ComplianceWorkspacePage', ['technology', 'controls']]]);
});

test(`no page of the center is longer than ${LONGEST_PAGE} lines`, () => {
    const long = SOURCES.map((path) => [path, read(path).split('\n').length - 1]).filter(([, lines]) => lines > LONGEST_PAGE);
    assert.deepEqual(long, []);
});
