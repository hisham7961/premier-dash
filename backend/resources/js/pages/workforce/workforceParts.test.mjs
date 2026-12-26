/*
 * The AI Workforce Center is built of the parts the rest of the application is built of, and of those in
 * `components/workforce`. Read from the source, so that a second table or a second chart is found on the
 * day it is written.
 */
import { strict as assert } from 'node:assert';
import test from 'node:test';
import { readFileSync, readdirSync } from 'node:fs';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = fileURLToPath(new URL('../../', import.meta.url));
const read = (path) => readFileSync(join(ROOT, path), 'utf8');
const SOURCES = ['pages/workforce', 'components/workforce'].flatMap((dir) => readdirSync(join(ROOT, dir), { recursive: true })
    .filter((name) => /\.(vue|js)$/.test(name))
    .map((name) => `${dir}/${name.replaceAll('\\', '/')}`));
const holding = (pattern) => SOURCES.filter((path) => pattern.test(read(path)));

/** Longer than this, a page is several pages: its parts belong in `components/workforce/<piece>`. */
const LONGEST_PAGE = 320;

test('the sources are being read', () => {
    assert.ok(SOURCES.length > 20, `only ${SOURCES.length} were found`);
});

test('a list of records is the one table', () => {
    assert.deepEqual(holding(/<table\b/), [], 'use DataTable, or CompareTable of components/strategy');
});

test('a chart is one of the application, and the office is drawn by the engine alone', () => {
    assert.deepEqual(holding(/<svg\b|\becharts\b|from 'three/), [], 'draw it with a component there is, or with resources/js/office');
    assert.deepEqual(holding(/--chart-\w+\s*:|#[0-9a-fA-F]{6}\b/), [], 'the colours are in lib/chartPalette.js and the tokens');
});

test('what a reader chose is kept by the view of the center, and by nothing beside it', () => {
    assert.deepEqual(holding(/\bdefineStore\(/), [], 'a store belongs in stores/');
    assert.deepEqual(holding(/\b(?:local|session)Storage\b/), [], 'a page keeps no choice of its own');
});

test('waiting, refused and empty are drawn by the one state block', () => {
    assert.deepEqual(holding(/@keyframes|\baria-busy=|class="[^"]*\b(?:skeleton|spinner|shimmer)\b/), [], 'use WorkforceRegion or StateBlock');
    const asking = SOURCES.filter((path) => path.startsWith('pages/') && /\buseWorkforce(?:Resource|List)\(/.test(read(path)));
    // A record's own states are the same two parts, with what stands there when the record is gone.
    assert.match(read('components/legal/RecordState.vue'), /<StateBlock\b[\s\S]*<ResourceState\b/);
    assert.deepEqual(asking.filter((path) => !/<(?:WorkforceRegion|StateBlock|ResourceState|RecordState|DataTable)\b/.test(read(path))), []);
});

test('a page has one heading of the first level, also while it waits and where it cannot be shown', () => {
    // The page names itself. What stands in it, a record that is still read or is not there, is no page of its own.
    const twice = holding(/<WorkforcePage\b/).filter((path) => /<(?:RecordState|ResourceState|StateBlock)\b[^>]*\s:?page[\s>=/]/.test(read(path)));
    assert.deepEqual(twice, []);
});

test('a page of another\'s words is never read as markup', () => {
    assert.deepEqual(holding(/\bv-html\b|\binnerHTML\b/), []);
});

test(`no page and no part is longer than ${LONGEST_PAGE} lines`, () => {
    assert.deepEqual(SOURCES.map((path) => [path, read(path).split('\n').length - 1]).filter(([, lines]) => lines > LONGEST_PAGE), []);
});

test('an answer is asked for behind the door of an office, and never by an address of its own', () => {
    assert.deepEqual(SOURCES.filter((path) => path.startsWith('pages/') && !/WorkforceCenter\.vue$|shell\/SettingsPage\.vue$/.test(path) && /from '[^']*api\/(client|workforce)\.js'/.test(read(path))), [], 'use useWorkforceResource and useWorkforceApi');
});

test('no page and no part tells time by a clock it did not name: the one of the office is in lib/format.js', () => {
    const more = ['lib/workforce', 'composables'].flatMap((dir) => readdirSync(join(ROOT, dir), { recursive: true }).filter((name) => /\.js$/.test(name)).map((name) => `${dir}/${name}`));
    const guilty = [...SOURCES, ...more].filter((name) => {
        const words = read(name);

        return /\.toLocale(Date|Time)String\(|\.get(Hours|Minutes|Date|Day)\(/.test(words) || (words.match(/DateTimeFormat\([^)]*\)/g) ?? []).some((call) => !call.includes('timeZone'));
    });
    assert.deepEqual(guilty, []);
});
