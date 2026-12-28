/*
 * A template says no name its script does not have.
 *
 * A name nobody imported compiles, and the page it stands on breaks only when that part of it is drawn, which may be for
 * one record in twenty. So every template is compiled here, and whatever is left for the page itself to know is told.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync, readdirSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { compileScript, compileTemplate, parse } from 'vue/compiler-sfc';

const HERE = fileURLToPath(new URL('.', import.meta.url));
const components = readdirSync(HERE, { recursive: true }).filter((file) => file.endsWith('.vue'));

test('every name in a template is one its script gives', () => {
    const loose = components.flatMap((file) => {
        const { descriptor } = parse(readFileSync(HERE + file, 'utf8'), { filename: file });
        if (!descriptor.template) return [];

        const { code } = compileTemplate({
            source: descriptor.template.content, filename: file, id: file,
            compilerOptions: { bindingMetadata: descriptor.scriptSetup || descriptor.script ? compileScript(descriptor, { id: file }).bindings : {}, prefixIdentifiers: true, mode: 'module' },
        });
        // What the router and the language give to every page begins with a `$`.
        const names = new Set([...code.matchAll(/\b_ctx\.([A-Za-z_]\w*)/g)].map(([, name]) => name));

        return [...names].map((name) => `${file}: ${name}`);
    });

    assert.ok(components.length > 1000, `only ${components.length} components were found`);
    assert.deepEqual(loose, [], 'these names are given by nobody');
});
