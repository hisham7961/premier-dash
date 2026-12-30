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
import { compileScript, compileStyle, compileTemplate, parse } from 'vue/compiler-sfc';
import { transform } from 'lightningcss';
// The modules read a browser as they load, and this is where one is made up.
import './testing/openPage.mjs';

const HERE = new URL('.', import.meta.url);
const components = readdirSync(fileURLToPath(HERE), { recursive: true }).filter((file) => file.endsWith('.vue'));

/** What a component is given by a list of props it shares with others: `defineProps({ ...frameProps })`. */
async function shared(script, file) {
    const lists = [...script.matchAll(/defineProps\(\{([\s\S]*?)\n\}\)/g)].flatMap(([, given]) => [...given.matchAll(/^\s*\.\.\.(\w+),?$/gm)].map(([, name]) => name));
    const from = (name) => [...script.matchAll(/import\s*\{([^}]*)\}\s*from\s*'(\.[^']+\.js)'/g)].find(([, names]) => names.split(',').some((one) => one.trim() === name))?.[2];
    const found = await Promise.all(lists.filter(from).map(async (name) => (await import(new URL(from(name), new URL(file, HERE))))[name]));

    return found.flatMap((props) => Object.keys(props));
}

test('every name in a template is one its script gives', async () => {
    const loose = [];

    for (const file of components) {
        const { descriptor } = parse(readFileSync(new URL(file, HERE), 'utf8'), { filename: file });
        if (!descriptor.template) continue;

        const script = descriptor.scriptSetup ?? descriptor.script;
        const { code } = compileTemplate({
            source: descriptor.template.content, filename: file, id: file,
            compilerOptions: { bindingMetadata: script ? compileScript(descriptor, { id: file }).bindings : {}, prefixIdentifiers: true, mode: 'module' },
        });
        // What the router and the language give to every page begins with a `$`.
        const names = new Set([...code.matchAll(/\b_ctx\.([A-Za-z_]\w*)/g)].map(([, name]) => name));
        const given = names.size > 0 && script ? await shared(script.content, file) : [];

        loose.push(...[...names].filter((name) => !given.includes(name)).map((name) => `${file}: ${name}`));
    }

    assert.ok(components.length > 1000, `only ${components.length} components were found`);
    assert.deepEqual(loose, [], 'these names are given by nobody');
});

/** A space at the edge of a part is taken away by the compiler, and two words run together: it is written as `{{ ' ' }}` or stands outside. */
test('a space between two words is one the compiler keeps', () => {
    const drawn = compileTemplate({ source: '<p>{{ a }}<b v-if="c"> {{ d }}</b></p>', filename: 'a.vue', id: 'a' }).code;
    assert.ok(!drawn.includes('" "'), 'the compiler keeps it now, and this test can go');

    const lost = components.flatMap((file) => {
        const template = parse(readFileSync(new URL(file, HERE), 'utf8'), { filename: file }).descriptor.template?.content ?? '';

        return template.replace(/="[^"]*"/g, '=""').split('\n').filter((line) => /<[a-zA-Z](?:[^<>\/]|\/(?!>))*> +\{\{|\}\} +<\/[a-zA-Z]/.test(line)).map((line) => `${file}: ${line.trim().slice(0, 120)}`);
    });

    assert.deepEqual(lost, []);
});

/* While one works the page is served as it is written, and a rule the build refuses is only passed over: nobody sees it until it ships. */
test('every style is one the build can make smaller', () => {
    const refused = [];

    for (const file of components) {
        const { descriptor } = parse(readFileSync(new URL(file, HERE), 'utf8'), { filename: file });

        for (const { content, scoped } of descriptor.styles) {
            const { code, errors } = compileStyle({ source: content, filename: file, id: 'data-v-held', scoped });
            assert.deepEqual(errors, [], file);
            try { transform({ filename: file, code: Buffer.from(code), minify: true }); } catch (error) { refused.push(`${file}: ${error.message}`); }
        }
    }

    assert.deepEqual(refused, []);
});
