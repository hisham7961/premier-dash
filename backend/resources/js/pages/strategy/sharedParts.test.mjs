/*
 * The strategic center is built of the parts the rest of the application is built of, and of those in
 * `components/strategy`. Read from the source, so that a second table or a second chart is found on the
 * day it is written.
 */
import { strict as assert } from 'node:assert';
import test from 'node:test';
import { readFileSync, readdirSync } from 'node:fs';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = fileURLToPath(new URL('../../', import.meta.url));
const read = (path) => readFileSync(join(ROOT, path), 'utf8');
const SOURCES = ['pages/strategy', 'components/strategy'].flatMap((dir) => readdirSync(join(ROOT, dir), { recursive: true })
    .filter((name) => /\.(vue|js)$/.test(name))
    .map((name) => `${dir}/${name.replaceAll('\\', '/')}`));
const holding = (pattern) => SOURCES.filter((path) => pattern.test(read(path)));

/** The columns of the one are the things being compared, those of the other the steps of an axis. Neither is a list. */
const GRIDS = ['components/strategy/CompareTable.vue', 'components/strategy/StepMatrix.vue'];

/** Longer than this, a page is several pages: its parts belong in `components/strategy/<piece>`. */
const LONGEST_PAGE = 320;

test('the sources are being read', () => {
    assert.ok(SOURCES.length > 25, `only ${SOURCES.length} were found`);
});

test('a list of records is the one table', () => {
    assert.deepEqual(holding(/<table\b/).sort(), GRIDS, 'use DataTable, CompareTable or StepMatrix');
    for (const path of GRIDS) assert.match(read(path), /<th[^>]*scope="row"/, `${path} has no heading for its lines`);
});

test('a chart is one of the application', () => {
    assert.deepEqual(holding(/<svg\b|<canvas\b|\becharts\b/), ['components/strategy/ScatterPlot.vue'], 'draw it with a component there is');
    assert.deepEqual(holding(/--chart-\w+\s*:|#[0-9a-fA-F]{6}\b/), [], 'the colours are in lib/chartPalette.js and the tokens');
});

test('what a reader chose is kept by the view of the center, and by nothing beside it', () => {
    assert.deepEqual(holding(/\bdefineStore\(/), [], 'a store belongs in stores/');
    assert.deepEqual(holding(/\b(?:local|session)Storage\b/), [], 'a page keeps no choice of its own');
});

test('waiting, refused and empty are drawn by the one state block', () => {
    assert.deepEqual(holding(/@keyframes|\baria-busy=|class="[^"]*\b(?:skeleton|spinner|shimmer)\b/), [], 'use CenterRegion or StateBlock');
    const asking = SOURCES.filter((path) => path.startsWith('pages/') && /\buseStrategy(?:Resource|List)\(/.test(read(path)));
    // A record's own states are the same two parts, with what stands there when the record is gone.
    assert.match(read('components/legal/RecordState.vue'), /<StateBlock\b[\s\S]*<ResourceState\b/);
    assert.deepEqual(asking.filter((path) => !/<(?:CenterRegion|StateBlock|ResourceState|RecordState|DataTable)\b/.test(read(path))), []);
});

test('a page of another\'s words is never read as markup', () => {
    assert.deepEqual(holding(/\bv-html\b|\binnerHTML\b/), []);
});

test(`no page and no part is longer than ${LONGEST_PAGE} lines`, () => {
    assert.deepEqual(SOURCES.map((path) => [path, read(path).split('\n').length - 1]).filter(([, lines]) => lines > LONGEST_PAGE), []);
});
