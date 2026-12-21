/*
 * A helper a template calls is a helper that component imports.
 *
 * Five record registers — invoices, orders, payments, purchase orders and targets — each called
 * `moneyDecimals(row.currency_decimals)` in a `<template>` without importing it. In a `<script
 * setup>` component an identifier the setup block does not bind compiles to a lookup on the
 * render context, so the call reaches `undefined` and throws while the row is being drawn. Every
 * money cell on those five pages was in that state, and nothing said so: the build succeeds, the
 * linter is not run over templates, and no test renders those pages.
 *
 * This reads the real `.vue` files and the real `lib/*.js` exports, so it cannot drift from
 * either. It checks only what it can check soundly — a call to a name some helper module exports
 * — and says nothing about any other identifier, because resolving those needs the compiler.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readdirSync, readFileSync, statSync } from 'node:fs';

const root = new URL('../', import.meta.url);

/** Every `.vue` file under `resources/js`, path included for the failure message. */
function components(dir = root, found = []) {
    for (const entry of readdirSync(dir)) {
        const at = new URL(entry, dir);
        if (statSync(at).isDirectory()) {
            components(new URL(`${entry}/`, dir), found);
        } else if (entry.endsWith('.vue')) {
            found.push({ path: at.pathname.slice(at.pathname.indexOf('resources/js')), source: readFileSync(at, 'utf8') });
        }
    }
    return found;
}

/** The function names a helper module exports, read out of the module itself. */
function exportsOf(file) {
    const source = readFileSync(new URL(file, import.meta.url), 'utf8');

    return [...source.matchAll(/^export function (\w+)/gm)].map(([, name]) => name);
}

const HELPERS = ['./money.js', './metric.js', './format.js'].flatMap((file) =>
    exportsOf(file).map((name) => ({ name, file })));

test('every helper a component calls is one it imports', () => {
    assert.ok(HELPERS.length > 10, 'no helper exports were read, so this test checked nothing');

    const broken = [];

    for (const { path, source } of components()) {
        // The script block binds the names; everything after it is template and style.
        const script = source.slice(0, source.lastIndexOf('</script>') + 1);
        const imported = new Set(
            [...script.matchAll(/import\s*\{([^}]*)\}\s*from/g)]
                .flatMap(([, names]) => names.split(','))
                .map((name) => name.trim().split(/\s+as\s+/).pop().trim()),
        );

        // A name the setup block declares itself is bound too — `const unitOf = …`.
        const declared = new Set(
            [...script.matchAll(/^\s*(?:const|let|function)\s+(\w+)/gm)].map(([, name]) => name),
        );

        for (const { name, file } of HELPERS) {
            if (imported.has(name) || declared.has(name)) continue;

            // A call, not a mention: `moneyDecimals(` and not the word in a comment.
            const called = new RegExp(`(?<![\\w.])${name}\\s*\\(`).test(
                source.slice(source.lastIndexOf('</script>') + 1),
            );

            if (called) broken.push(`${path} calls ${name}() and imports nothing from ${file}`);
        }
    }

    assert.deepEqual(broken, [], broken.join('\n'));
});
