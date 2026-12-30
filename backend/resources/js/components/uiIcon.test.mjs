/*
 * The marks of the product, and what the templates ask for.
 *
 * `UiIcon` is the only door to a mark and `lib/icons.js` the only place that says which drawing stands for a name. So each
 * name a template hands over has to be declared there, no two names that stand side by side in the navigation may look alike,
 * and no character of a font takes the place of a drawing: it looks different on every device, or is not there at all.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readdirSync, readFileSync } from 'node:fs';
import { ICONS, isMark, OWN } from '../lib/icons.js';

const COMPONENTS = new URL('./', import.meta.url);
const icon = readFileSync(new URL('UiIcon.vue', COMPONENTS), 'utf8');

test('each name leads to one drawing, out of the set or our own', () => {
    assert.ok(Object.keys(ICONS).length >= 90);
    assert.deepEqual(Object.keys(ICONS).filter((name) => typeof ICONS[name] !== 'function' && typeof ICONS[name] !== 'object'), []);
    assert.deepEqual(Object.keys(OWN).filter((name) => name in ICONS), [], 'these are declared twice');
    for (const [name, paths] of Object.entries(OWN)) assert.ok(paths.every((path) => path.startsWith('M')), `${name} does not begin with a move`);
});

test('no name is declared twice, because the later declaration would win in silence', () => {
    const source = readFileSync(new URL('../lib/icons.js', import.meta.url), 'utf8');
    for (const [list, marks] of [['ICONS', ICONS], ['OWN', OWN]]) {
        const from = source.indexOf(`export const ${list} = {`);
        const body = source.slice(from, source.indexOf('\n};', from)).replace(/\/\*[^]*?\*\/|\/\/[^\n]*|'[^'\n]*'/g, '');
        const names = [...body.matchAll(/(?:^|[\s,{])([A-Za-z]\w*)\s*:/g)].map(([, name]) => name);
        assert.deepEqual([...new Set(names)].sort(), Object.keys(marks).sort(), `${list} is read as it is written`);
        assert.deepEqual(names.filter((name, at) => names.indexOf(name) !== at), []);
    }
});

test('no two marks of the product are the same drawing', () => {
    const names = Object.keys(ICONS);
    assert.deepEqual(names.filter((name, at) => names.findIndex((one) => ICONS[one] === ICONS[name]) !== at), []);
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

            // `<MetricTile … icon="…">` and `<UiButton … icon="…">` pass their value straight on. The tag spans several lines, so it is matched whole.
            for (const [element] of source.matchAll(/<(?:MetricTile|UiButton)\b(?:"[^"]*"|[^">])*>/g)) {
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
    const asked = requestedNames();
    assert.ok(asked.length >= 20, `only ${asked.length} icon names found — the scan is not reaching the templates`);

    const missing = asked
        .filter(([name]) => !isMark(name))
        .map(([name, where]) => `${where} asks for "${name}"`);

    assert.deepEqual(missing, [], 'these names are not declared in lib/icons.js, so they draw nothing');
});

test('an undeclared name draws nothing at all, and says so while the product is built', () => {
    assert.equal(isMark('no such mark'), false);
    assert.equal(isMark('constructor'), false);
    assert.match(icon, /console\.error/);
    assert.equal((icon.match(/v-(else-)?if="declared/g) ?? []).length, 2);
});

/*
 * What a mark must not be. Arrows, boxes, signs and pictures of a font; the names of keys on a keyboard are words. A cross, a
 * plus or a chevron alone in an element is a drawing too; in a sentence it is a letter.
 */
const DRAWN = /[\u2190-\u21ff\u2300-\u23ff\u2500-\u27bf\u2900-\u2bff\u{1f000}-\u{1ffff}]/u;
const ALONE = />\s*[×+‹›«»]\s*</;
const KEYS_ON_A_KEYBOARD = 'workforce/arrange/KeysHelp.vue';

test('no template and no style draws with a character of a font', () => {
    const js = new URL('../', COMPONENTS);
    const said = (text) => text
        .replace(/<!--[\s\S]*?-->|\/\*[\s\S]*?\*\//g, '')
        .replace(/(^|\s)\/\/ .*$/gm, '')
        .replace(/&#(x?)([0-9a-f]+);/gi, (_, hex, code) => String.fromCodePoint(parseInt(code, hex ? 16 : 10)))
        .replace(/content:\s*'\\([0-9a-f]{4,5})'/gi, (_, code) => String.fromCodePoint(parseInt(code, 16)))
        .replace(/&times;/g, '×').replace(/&[lr]a?quo;/g, '«');
    const drawn = readdirSync(js, { recursive: true }).map(String)
        .filter((name) => /\.(vue|js)$/.test(name) && !name.startsWith('i18n') && !name.endsWith(KEYS_ON_A_KEYBOARD))
        .flatMap((name) => said(readFileSync(new URL(name, js), 'utf8')).split('\n').filter((line) => DRAWN.test(line) || (name.endsWith('.vue') && ALONE.test(line))).map((line) => `${name}: ${line.trim()}`));
    assert.deepEqual(drawn, []);
});

test('a MetricTile badge carries a mark, not a character', () => {
    const offenders = requestedNames().filter(([name]) => !/^[a-z][A-Za-z]*$/.test(name));
    assert.deepEqual(offenders.map(([n, w]) => `${w}: ${n}`), []);
});
