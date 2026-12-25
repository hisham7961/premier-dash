/*
 * Every name the web uses is declared or brought in.
 *
 * A build says nothing of a name that is missing: it is found out where somebody opens the page. Much of the office
 * engine needs a graphics card, which no test here has, so it is read instead. All that is declared anywhere in a file
 * counts for the whole of it: what is asked is whether a name exists at all.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { glob } from 'node:fs/promises';
import { fileURLToPath } from 'node:url';
import { babelParse, parse } from '@vue/compiler-sfc';

const root = fileURLToPath(new URL('.', import.meta.url));

/** What the browser and the language bring, and what Vue and Vite give to every file. */
const THERE = new Set([...Object.getOwnPropertyNames(globalThis), 'arguments', 'undefined', 'window', 'document', 'navigator', 'location', 'history', 'localStorage', 'sessionStorage', 'screen',
    'self', 'getComputedStyle', 'matchMedia', 'requestAnimationFrame', 'cancelAnimationFrame', 'requestIdleCallback', 'cancelIdleCallback', 'IntersectionObserver', 'ResizeObserver', 'MutationObserver', 'Image', 'Audio',
    'AudioContext', 'MediaRecorder', 'FileReader', 'Node', 'Element', 'HTMLElement', 'HTMLInputElement', 'HTMLSelectElement', 'HTMLTextAreaElement', 'KeyboardEvent', 'MouseEvent', 'PointerEvent', 'NodeFilter',
    'WebGL2RenderingContext', 'devicePixelRatio', 'innerWidth', 'innerHeight', 'scrollTo', 'confirm', 'alert', 'CSS', 'DOMParser', 'XMLHttpRequest', 'createImageBitmap', 'open', 'print',
    'defineProps', 'defineEmits', 'defineExpose', 'defineModel', 'defineOptions', 'defineSlots', 'withDefaults', '__APP_VERSION__']);

/** Names a pattern declares. */
const names = (pattern, into) => {
    if (!pattern) return;
    if (pattern.type === 'Identifier') into.add(pattern.name);
    else if (pattern.type === 'ObjectPattern') pattern.properties.forEach((p) => names(p.type === 'RestElement' ? p.argument : p.value, into));
    else if (pattern.type === 'ArrayPattern') pattern.elements.forEach((e) => names(e, into));
    else if (pattern.type === 'AssignmentPattern') names(pattern.left, into);
    else if (pattern.type === 'RestElement') names(pattern.argument, into);
};

/** What a file uses and nobody declares. */
function missing(code) {
    const [declared, used] = [new Set(), new Set()];
    const walk = (node, key, parent) => {
        if (Array.isArray(node)) { node.forEach((one) => walk(one, key, parent)); return; }
        if (!node || typeof node.type !== 'string' || node.type === 'PrivateName') return;
        if (node.type === 'ExportNamedDeclaration' && node.source) return; // handed on from another file, not used here
        if (node.type.startsWith('Import') && node.local) declared.add(node.local.name);
        if (node.type === 'VariableDeclarator') names(node.id, declared);
        if (/Function|ArrowFunction|ObjectMethod|ClassMethod|ClassPrivateMethod/.test(node.type)) (node.params ?? []).forEach((p) => names(p, declared));
        if (/^(Function|Class)/.test(node.type) && node.id) declared.add(node.id.name);
        if (node.type === 'CatchClause') names(node.param, declared);
        if (node.type === 'Identifier') {
            const isLabel = ['LabeledStatement', 'BreakStatement', 'ContinueStatement'].includes(parent.type);
            const isKey = (key === 'property' && !parent.computed) || (key === 'key' && !parent.computed) || parent.type.startsWith('Import') || parent.type.startsWith('Export') && key !== 'declaration' && key !== 'local' || parent.type === 'MetaProperty';
            if (!isLabel && !isKey) used.add(node.name);
        }
        for (const [k, child] of Object.entries(node)) if (!['loc', 'start', 'end', 'leadingComments', 'trailingComments', 'innerComments', 'extra', 'errors', 'comments', 'tokens'].includes(k) && child && typeof child === 'object') walk(child, k, node);
    };
    walk(babelParse(code, { sourceType: 'module', plugins: ['importAttributes'] }).program, 'program', { type: 'File' });

    return [...used].filter((name) => !declared.has(name) && !THERE.has(name));
}

test('the reader finds a name that nobody declares, and none in what is right', () => {
    assert.deepEqual(missing('import { a } from "./a.js"; const { b: [c] = [] } = a; export function d(e = c, ...f) { return e.g + h({ i: f, [j]: 1 }); }'), ['h', 'j']);
    assert.deepEqual(missing('class A { #b = 1; c() { return this.#b + this.#d(...arguments); } #d() {} } export { e as f } from "./e.js"; export default A;'), []);
    assert.deepEqual(missing('l: for (const [k, v] of Object.entries(window)) try { if (k) break l; else v(); } catch (x) { console.log(x?.message); }'), []);
});

test('every name of the web is declared or brought in', async () => {
    const found = [];
    let read = 0;
    for await (const file of glob('**/*.{js,vue}', { cwd: root })) {
        const text = readFileSync(root + file, 'utf8');
        const parts = file.endsWith('.vue') ? parse(text, { filename: file, ignoreEmpty: false }).descriptor : null;
        const code = parts ? [parts.script?.content, parts.scriptSetup?.content].filter(Boolean).join('\n') : text;
        read += 1;
        const lost = missing(code);
        if (lost.length > 0) found.push(`${file}: ${lost.join(', ')}`);
    }
    assert.ok(read > 1000);
    assert.deepEqual(found, []);
});
