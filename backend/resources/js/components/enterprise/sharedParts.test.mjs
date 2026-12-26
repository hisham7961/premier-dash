/*
 * The enterprise center is built of the parts the rest of the application is built of, and of those in this folder.
 * Read from the source, so that a second table, a second chart or a colour of its own is found on the day it is written.
 */
import { strict as assert } from 'node:assert';
import test from 'node:test';
import { existsSync, readFileSync, readdirSync } from 'node:fs';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = fileURLToPath(new URL('../../', import.meta.url));
const read = (path) => readFileSync(join(ROOT, path), 'utf8');
const SOURCES = ['pages/enterprise', 'components/enterprise'].filter((dir) => existsSync(join(ROOT, dir)))
    .flatMap((dir) => readdirSync(join(ROOT, dir), { recursive: true }).filter((name) => /\.(vue|js)$/.test(name)).map((name) => `${dir}/${name.replaceAll('\\', '/')}`));
const holding = (pattern) => SOURCES.filter((path) => pattern.test(read(path)));

/** Longer than this, a page is several pages. */
const LONGEST = 320;

test('the sources are being read', () => assert.ok(SOURCES.length > 25, `only ${SOURCES.length} were found`));

test('a list is the one table, and a picture has a place of its own', () => {
    // Its columns are the steps after a beginning, and each line has a heading.
    assert.deepEqual(holding(/<table\b/), ['components/enterprise/blocks/CohortsBlock.vue'], 'use DataTable or CompareTable');
    assert.match(read('components/enterprise/blocks/CohortsBlock.vue'), /<th[^>]*scope="row"/);
    assert.deepEqual(holding(/<svg\b|<canvas\b|\becharts\b/), ['components/enterprise/CourseChart.vue'], 'draw it with a component there is');
    assert.deepEqual(holding(/--chart-\w+\s*:|#[0-9a-fA-F]{6}\b/), [], 'the colours are in lib/chartPalette.js and the tokens');
});

test('a page keeps no choice of its own, and waiting is drawn by the one state block', () => {
    assert.deepEqual(holding(/\bdefineStore\(|\b(?:local|session)Storage\b/), []);
    assert.deepEqual(holding(/@keyframes|\baria-busy=|class="[^"]*\b(?:skeleton|spinner|shimmer)\b/), []);
});

test('nothing stands on a side: what is at the beginning in one language is at the end in the other', () => {
    assert.deepEqual(holding(/(?:margin|padding|border)-(?:left|right)|text-align:\s*(?:left|right)|[^-\w](?:left|right):\s/).filter((path) => !/CourseChart/.test(path)), []);
});

test(`none of them is longer than ${LONGEST} lines`, () => {
    assert.deepEqual(SOURCES.filter((path) => read(path).split('\n').length > LONGEST), []);
});
