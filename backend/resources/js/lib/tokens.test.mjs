/*
 * Every design token a component asks for has to exist.
 *
 * `fill: var(--brand)` where the stylesheet defines `--brand-600` is not an error anywhere: CSS
 * drops the declaration, the element falls back to its initial value, and a Pareto chart meant
 * to be brand-coloured renders in solid black. Nothing throws, nothing logs, and the screenshot
 * tool reports "no console errors" — which is how this shipped once already.
 *
 * So the tokens are read out of the stylesheet and every `var(--name)` in the sources is checked
 * against them. A fallback (`var(--name, #fff)`) is still checked, because a token that only
 * works by its fallback is a token nobody meant to write.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync, readdirSync, statSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const JS_ROOT = join(dirname(fileURLToPath(import.meta.url)), '..');
<<<<<<< HEAD
const CSS = [...['tokens.css', 'app.css', 'office.css'].map((name) => join(JS_ROOT, '..', 'css', name)), join(JS_ROOT, 'components/ui/controls.css')];
=======
const CSS = [
    ...['tokens.css', 'app.css', 'office.css'].map((name) => join(JS_ROOT, '..', 'css', name)),
    // What a family of parts shares stands in a stylesheet beside them.
    ...readdirSync(join(JS_ROOT, 'components'), { recursive: true }).filter((name) => String(name).endsWith('.css')).map((name) => join(JS_ROOT, 'components', String(name))),
];
>>>>>>> wt/da1

/**
 * Tokens defined outside the two stylesheets, with the reason each is safe.
 *
 * Empty, and meant to stay that way: a component that defines its own custom property in a
 * scoped block is defining it for itself, which this scan sees as a definition rather than a
 * use, so nothing legitimate needs listing here.
 *
 * @type {string[]}
 */
const DEFINED_ELSEWHERE = [];

function sources(dir, out = []) {
    for (const name of readdirSync(dir)) {
        const full = join(dir, name);
        if (statSync(full).isDirectory()) sources(full, out);
        else if (/\.(vue|js)$/.test(full)) out.push(full);
    }
    return out;
}

test('every design token a component uses is defined in the stylesheet', () => {
    const css = CSS.map((file) => readFileSync(file, 'utf8')).join('\n');
<<<<<<< HEAD
    const defined = new Set([...css.matchAll(/(?:^|[;{])\s*(--[a-z0-9-]+)\s*:/gm)].map(([, name]) => name));
=======
    const defined = new Set([...css.matchAll(/(?:^|[{;"'`])\s*(--[a-z0-9-]+)\s*:/gm)].map(([, name]) => name));
>>>>>>> wt/da1
    defined.add(...DEFINED_ELSEWHERE);

    assert.ok(defined.size > 30, `only ${defined.size} tokens were read from the stylesheets — the scan is not reaching it`);

    const used = new Map();

    for (const file of sources(JS_ROOT)) {
        const text = readFileSync(file, 'utf8');

        /*
         * A component may define a property of its own; that is a definition, not a use. Two
         * forms count: a declaration in its `<style>` block, and a key in a `:style` binding —
         * `:style="{ '--cols': columns }"` is how a grid is told how many columns to draw, and
         * the property exists only because that binding put it there.
         */
<<<<<<< HEAD
        for (const [, name] of text.matchAll(/(?:^|[;{])\s*(--[a-z0-9-]+)\s*:/gm)) defined.add(name);
=======
        for (const [, name] of text.matchAll(/(?:^|[{;"'`])\s*(--[a-z0-9-]+)\s*:/gm)) defined.add(name);
>>>>>>> wt/da1
        for (const [, name] of text.matchAll(/['"](--[a-z0-9-]+)['"]\s*:/g)) defined.add(name);

        for (const [, name] of text.matchAll(/var\(\s*(--[a-z0-9-]+)/g)) {
            // Every site, not the first: one name is usually wrong in several files at once,
            // and a list that names one of them turns a single fix into several test runs.
            if (!used.has(name)) used.set(name, new Set());
            used.get(name).add(file.slice(JS_ROOT.length));
        }
    }

    const missing = [...used]
        .filter(([name]) => !defined.has(name))
        .map(([name, where]) => `${name} (${[...where].join(', ')})`);

    assert.deepEqual(missing, [], 'these render as the property\'s initial value — black text, no fill, no border');
});
