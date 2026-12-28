/*
 * The design is the Control Room alone (`docs/design/SYSTEM.md`, 28 December). What a surface still has of the other two
 * directions is found in its source, and no line of the register is closed while something is.
 */
import assert from 'node:assert/strict';
import { mkdirSync, mkdtempSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join } from 'node:path';
import test from 'node:test';
import { borrowedIn, carriedByClass, carriedByVue, hasFigure, ruledIn, saysMore } from '../../../../docs/design/borrowed.mjs';
import { needs } from '../../../../docs/design/coverage.mjs';
import { headingsBy } from '../../../../tools/screens/tour/clothes.mjs';

const lines = (css, many) => ruledIn(css, new Set(many)).map(({ line }) => line);

test('a line between one row and the next is ruled paper, however the style sheet says it', () => {
    for (const css of [
        '.rows li + li { border-block-start: 1px solid var(--line); }',
        '.table td { border-block-end: 1px solid var(--line); }',
        '.paper :is(th, td) { border-top: 1px solid var(--line); }',
        '.one:not(:first-child) { border-block-start: 1px solid var(--line); }',
        '@media (max-width: 640px) { .table tr + tr { border-block-start: 1px solid var(--line); } }',
        '.rows { & li { box-shadow: inset 0 -1px 0 var(--line); } }',
        '.sheet { background: repeating-linear-gradient(to bottom, transparent 0 31px, var(--line) 31px 32px); }',
    ]) assert.equal(lines(css).length, 1, css);
    assert.equal(lines('.fact { border-block-start: 1px solid var(--line); }').length, 0);
    assert.equal(lines('.fact { border-block-start: 1px solid var(--line); }', ['fact']).length, 1);
});

test('the one line under the head and the one over the total stay, and so does a hatched ground', () => {
    for (const css of [
        '.table thead th { border-block-end: 1px solid var(--line); }',
        '.table tfoot td { border-block-start: 1px solid var(--edge); }',
        '.table .is-total > * { border-block-start: 1px solid var(--edge); }',
        '.sheet__foot { border-block-start: 1px solid var(--edge); }',
        '.table tbody tr:last-child td { border-block-end: 0; }',
        '.rows li + li { border-block-start: 0; }',
        '.rows li { border-inline-start: 1px solid var(--line); }',
        '.plan { background: repeating-linear-gradient(135deg, var(--hatch) 0 2px, transparent 2px 6px); }',
    ]) assert.deepEqual(lines(css), [], css);
});

test('it says on which line of the file it stands', () => {
    const source = '<template>\n  <ul class="rows"><li v-for="one in all" :key="one" class="rows__one">{{ one }}</li></ul>\n</template>\n\n<style scoped>\n.rows { margin: 0; }\n.rows__one { border-block-end: 1px solid var(--line); }\n</style>\n';
    assert.deepEqual(carriedByVue(source).map(({ what, line }) => [what, line]), [['paper', 7]]);
});

test('bands as thick as what they carry are found by their curved edges, in the web and in the app', () => {
    const band = "export const band = (a, b) => `M${a.x} ${a.y}C${a.x + 20} ${a.y} ${b.x - 20} ${b.y} ${b.x} ${b.y}z`;\n";
    assert.deepEqual(carriedByVue(band).map(({ what, by }) => [what, by]), [['flow', 'band']]);
    assert.deepEqual(carriedByVue('export const stepped = (x, y) => `M0 0H${x}V${y}L${x} ${y}`;\n'), []);
    assert.deepEqual(carriedByClass('class _Band extends CustomPainter {\n  final path = Path()\n    ..moveTo(a, 0)\n    ..cubicTo(a, m, b, m, b, f);\n}', 10).map(({ what, line }) => [what, line]), [['flow', 13]]);
});

test('a heading names what its panel holds', () => {
    assert.equal(hasFigure('Of every 100 invoiced, {share} was left'), true);
    assert.equal(hasFigure('{n} markets'), true);
    assert.equal(hasFigure('Version {n}'), false);
    assert.equal(hasFigure('Last 30 days'), false);
    assert.equal(hasFigure('What {name} may do'), false);
    assert.equal(saysMore('The balance falls below nought'), true);
    assert.equal(saysMore('What stands in the way'), false);
    assert.equal(saysMore('Working capital'), false);

    const english = new Map([['cash.low', 'The balance falls below nought on {day}'], ['cash.title', 'Cash ahead'], ['cash.asked.other', '{n} waiting']]);
    const page = (template) => carriedByVue(`<script setup>\nconst says = computed(() => t('cash.low'));\n</script>\n<template>\n  ${template}\n</template>\n`, english).map(({ what }) => what);
    assert.deepEqual(page('<Tile :title="t(\'cash.title\')" />'), []);
    assert.deepEqual(page('<Tile :title="says" />'), ['finding']);
    assert.deepEqual(page('<LeadArea :label="t(\'cash.title\')" :finding="says" />'), ['finding']);
    assert.deepEqual(page('<h2>{{ t(\'cash.asked\', { n }) }}</h2>'), ['finding']);
    // A part that says it as a reading under the figure is given it all the same.
    assert.deepEqual(carriedByVue('<template>\n  <LeadArea :finding="says" />\n</template>\n', english, false, () => false), []);
    // A state says what is so, and is no panel.
    assert.deepEqual(page('<UiState :title="t(\'cash.low\')" />'), []);
});

test('what was drawn is judged by the words it was written with, in either language', () => {
    const states = headingsBy({ en: { a: 'Of every 100, {share} was left', b: 'New markets', c: '{n} markets', d: 'The balance falls below nought' }, ar: { a: 'من كل 100 بقي {share}', b: 'أسواق جديدة', c: '{n} سوقاً مفتوحة', d: 'الرصيد ينزل تحت الصفر' } });
    assert.equal(states('Of every 100, 15.8 was left', false), true);
    assert.equal(states('من كل 100 بقي 15.8', false), true);
    assert.equal(states('New markets', true), false);
    assert.equal(states('الرصيد ينزل تحت الصفر', true), true);
    assert.equal(states('الرصيد ينزل تحت الصفر', false), false);
    assert.equal(states('Crescent Distribution 2026', true), false);
});

test('a surface has what the parts have that it is built of, and only what it takes from a file of functions', async () => {
    const root = mkdtempSync(join(tmpdir(), 'borrowed-'));
    const write = (file, text) => { mkdirSync(dirname(join(root, file)), { recursive: true }); writeFileSync(join(root, file), text); };
    try {
        write('backend/resources/js/pages/CashPage.vue', "<script setup>\nimport Rows from '../components/Rows.vue';\nimport { stepped } from '../lib/draw.js';\n</script>\n<template><Rows /></template>\n");
        write('backend/resources/js/components/Rows.vue', '<template><ul><li /></ul></template>\n<style scoped>\nli + li { border-block-start: 1px solid var(--line); }\n</style>\n');
        write('backend/resources/js/lib/draw.js', "export const stepped = (x) => `M0 0H${x}`;\nexport const band = (a, b) => `M${a} ${b}C${a} ${b} ${b} ${a} ${b} ${b}z`;\n");
        write('mobile/lib/ui/kit/rows.dart', 'class RowSheet extends StatelessWidget {\n  build() => Column(children: [\n    for (final (at, child) in all.indexed) ...[\n      if (at > 0) const Divider(),\n      child,\n    ],\n  ]);\n}\n');
        write('mobile/lib/ui/screens/cash_screen.dart', 'class CashScreen extends StatelessWidget {\n  build() => _Body();\n}\n\nclass _Body extends StatelessWidget {\n  build() => RowSheet();\n}\n');
        const { of } = await borrowedIn(root);
        assert.deepEqual(of({ id: 'web:cash', kind: 'page', name: 'cash', file: 'pages/CashPage.vue' }).map(({ what, at }) => `${what} ${at}`), ['paper components/Rows.vue:3']);
        assert.deepEqual(of({ id: 'phone:CashScreen', kind: 'screen', name: 'CashScreen', file: 'screens/cash_screen.dart' }).map(({ what, at }) => `${what} ${at}`), ['paper kit/rows.dart:4']);

        // Somebody other than the program may say that one is none, with a name and a reason.
        const known = { what: 'paper', file: 'components/Rows.vue', why: 'the line parts two languages of one text', by: 'judge', on: '2026-12-28' };
        const lineOf = async (one) => (await borrowedIn(root, { known: [one] })).of({ id: 'web:cash', kind: 'page', name: 'cash', file: 'pages/CashPage.vue' }).length;
        assert.equal(await lineOf(known), 0);
        assert.equal(await lineOf({ ...known, by: undefined }), 1);
    } finally {
        rmSync(root, { recursive: true, force: true });
    }
});

test('no line is closed while one of the three is in it, and no exception excuses it', () => {
    const line = { id: 'web:cash-flow', kind: 'page', name: 'cash-flow' };
    const why = 'the rows of this page were always parted by a line';
    const borrowed = [{ what: 'paper', at: 'components/DataTable.vue:307', says: '' }];
    const open = needs(line, { borrowed, done: { exceptions: [{ what: 'ruled paper', why }, { what: 'old clothes', why }] } });
    assert.ok(open.some((one) => /^rethought: ruled paper .*DataTable\.vue:307/.test(one)), open.join('\n'));
    assert.ok(needs(line, { proven: { borrowed: { finding: 2 } } }).some((one) => /^rethought: a heading that states the finding came out/.test(one)));
    assert.ok(!needs(line, {}).some((one) => /ruled paper/.test(one)));
});
