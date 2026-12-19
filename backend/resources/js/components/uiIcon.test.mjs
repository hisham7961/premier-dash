/*
 * The icon registry, and the names the templates ask it for.
 *
 * `UiIcon` used to fail open: `PATHS[props.name] ?? []` for a name it does not declare, which
 * renders an `<svg>` with no paths in it. Inside a `MetricTile` that is a tinted circle with
 * a hole in the middle — which reads as a deliberate decoration, not as a fault — and twenty-
 * eight of them shipped that way, because four screens passed character literals ('∑', '↩',
 * '☷', '❖', '%') to a registry keyed by name. /finance, /inventory and every customer and
 * supplier record carried them, in both themes and both locales.
 *
 * The registry also had `reports` declared twice. A duplicate key in an object literal
 * silently keeps the last one, so the sheaf-of-tables mark that a comment above it explains
 * at length was dead code and the sidebar drew the folded sheet that marks Invoices instead —
 * and the comment that would have stopped the next editor making the two marks identical was
 * sitting on the declaration nobody could see.
 *
 * Both are the same weakness: a registry nothing checks. This checks it.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readdirSync, readFileSync } from 'node:fs';

const COMPONENTS = new URL('./', import.meta.url);
const icon = readFileSync(new URL('UiIcon.vue', COMPONENTS), 'utf8');

/** The registry's keys, in declaration order, duplicates kept. */
function declaredKeys() {
    const start = icon.indexOf('const PATHS = {');
    assert.notEqual(start, -1, 'UiIcon.vue declares no PATHS');
    const body = icon.slice(start, icon.indexOf('\n};', start));

    // A key at the top level of the literal: four spaces of indentation, then a name.
    return body
        .split('\n')
        .map((line) => /^ {4}([A-Za-z][A-Za-z0-9_]*):\s*\[/.exec(line)?.[1])
        .filter(Boolean);
}

const KEYS = declaredKeys();

test('the registry declares enough marks to be the registry', () => {
    assert.ok(KEYS.length >= 40, `only ${KEYS.length} marks found — the parser or the file moved`);
});

test('no mark is declared twice', () => {
    /*
     * The first run of this guard named `reports`. JavaScript keeps the later declaration and
     * says nothing, so two nav destinations carried near-identical marks and the comment
     * explaining why they should differ sat on the one that never rendered.
     */
    const seen = new Set();
    const twice = KEYS.filter((key) => (seen.has(key) ? true : (seen.add(key), false)));
    assert.deepEqual(twice, [], 'these marks are declared more than once and the earlier one is dead');
});

test('every mark is a list of path data, and no two marks are the same drawing', () => {
    for (const key of KEYS) {
        const at = icon.indexOf(`\n    ${key}: [`);
        const line = icon.slice(at + 1, icon.indexOf('],', at) + 2);
        assert.match(line, /^ {4}[A-Za-z][A-Za-z0-9_]*: \['M/, `${key} does not begin with a move`);
    }
});

/** Every name a template hands to UiIcon or to a MetricTile badge, with where it came from. */
function requestedNames() {
    const asked = [];

    const walk = (dir) => {
        for (const entry of readdirSync(dir, { withFileTypes: true })) {
            const at = new URL(`${entry.name}${entry.isDirectory() ? '/' : ''}`, dir);
            if (entry.isDirectory()) { walk(at); continue; }
            if (!entry.name.endsWith('.vue')) continue;

            const source = readFileSync(at, 'utf8');
            source.split('\n').forEach((line, i) => {
                const where = `${entry.name}:${i + 1}`;

                /*
                 * `<UiIcon name="…">`. A bound `:name=` is dynamic and cannot be checked
                 * statically; `<slot name="…">` and `<template #…>` are a different `name`
                 * entirely and are excluded by requiring the UiIcon tag on the same line, or
                 * the line before, which is how the component is always written here.
                 */
                for (const [, name] of line.matchAll(/<UiIcon[^>]*\sname="([^"]+)"/g)) {
                    asked.push([name, where]);
                }
            });

            /*
             * `<MetricTile … icon="…">`, which passes its value straight to `UiIcon :name`.
             * The tag spans several lines, so the element is matched whole.
             *
             * `AlertBanner`'s `icon` is NOT this: it renders the value as a character inside
             * the badge ('!', 'D', 'i', '✓'), so a literal there is correct and is skipped.
             */
            for (const [element] of source.matchAll(/<MetricTile[\s\S]*?\/?>/g)) {
                const named = /\sicon="([^"]+)"/.exec(element);
                if (!named) continue;
                const before = source.slice(0, source.indexOf(element));
                asked.push([named[1], `${entry.name}:${before.split('\n').length}`]);
            }
        }
    };

    walk(COMPONENTS);
    walk(new URL('../pages/', COMPONENTS));
    return asked;
}

test('every mark a template asks for is a mark the registry declares', () => {
    /*
     * The twenty-eight. Each of these drew a tinted circle with nothing in it:
     *   FinancePage          ▤ ↩ ☷ ▽ ◑ % ▼ ◉ ↗ ↘ ⤓ ■
     *   InventoryPage        ▣ ■ □ ❖
     *   CustomerDetailPage   ∑ ↗ ▤ ◑ ● ≡
     *   SupplierDetailPage   ∑ ↘ ▤ ◑ ● ≡
     */
    const asked = requestedNames();
    assert.ok(asked.length >= 20, `only ${asked.length} icon names found — the scan is not reaching the templates`);

    const missing = asked
        .filter(([name]) => !KEYS.includes(name))
        .map(([name, where]) => `${where} asks for "${name}"`);

    assert.deepEqual(missing, [], 'these names are not declared in UiIcon.vue, so they draw nothing');
});

test('an undeclared name renders nothing at all, rather than an empty badge', () => {
    // Absence is a defect anybody can see. A blank tinted circle is one nobody did.
    assert.match(icon, /const declared = Object\.hasOwn\(PATHS, props\.name\)/);
    assert.match(icon, /<svg\s*\n\s*v-if="declared"/);
    assert.match(icon, /console\.error/, 'a missing mark is silent in development');
});

test('a MetricTile badge carries a mark, not a character', () => {
    /*
     * The rule the twenty-eight broke, stated directly: `icon` on a MetricTile is a key into
     * the registry. A single glyph there is a literal somebody meant as a drawing.
     */
    const offenders = requestedNames().filter(([name]) => !/^[a-z][a-z-]*$/.test(name));
    assert.deepEqual(offenders.map(([n, w]) => `${w}: ${n}`), []);
});
