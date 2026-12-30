// names.mjs FILE.vue… (names or paths; in a tree's backend) : what resources/js/templateNames.test.mjs asks, of these files alone.
// Every template is compiled there, which takes one processor twenty seconds; GitHub asks it of all of them at every push.
import { createRequire } from 'node:module';
import { readFileSync, readdirSync } from 'node:fs';
import { pathToFileURL } from 'node:url';
const HERE = pathToFileURL(`${process.cwd()}/resources/js/`);
const from = createRequire(new URL('x.js', HERE));
const { compileScript, compileStyle, compileTemplate, parse } = from('vue/compiler-sfc'); const { transform } = from('lightningcss');
const asked = new Set(process.argv.slice(2).map((one) => one.split('/').pop()));
const files = readdirSync(HERE, { recursive: true }).filter((file) => file.endsWith('.vue') && asked.has(file.split('/').pop()));
async function shared(script, file) {
    const lists = [...script.matchAll(/defineProps\(\{([\s\S]*?)\n\}\)/g)].flatMap(([, given]) => [...given.matchAll(/^\s*\.\.\.(\w+),?$/gm)].map(([, name]) => name));
    const where = (name) => [...script.matchAll(/import\s*\{([^}]*)\}\s*from\s*'(\.[^']+\.js)'/g)].find(([, names]) => names.split(',').some((one) => one.trim() === name))?.[2];
    if (!lists.some(where)) return [];
    await import(new URL('testing/openPage.mjs', HERE));
    const found = await Promise.all(lists.filter(where).map(async (name) => (await import(new URL(where(name), new URL(file, HERE))))[name]));
    return found.flatMap((props) => Object.keys(props));
}
const loose = [], lost = [], refused = [];
for (const file of files) {
    const { descriptor } = parse(readFileSync(new URL(file, HERE), 'utf8'), { filename: file });
    for (const { content, scoped } of descriptor.styles) {
        try { const { code, errors } = compileStyle({ source: content, filename: file, id: 'data-v-held', scoped }); if (errors.length) throw errors[0]; transform({ filename: file, code: Buffer.from(code), minify: true }); } catch (error) { refused.push(`${file}: ${error.message.split('\n')[0]}`); }
    }
    if (!descriptor.template) continue;
    const script = descriptor.scriptSetup ?? descriptor.script;
    let code; try { ({ code } = compileTemplate({ source: descriptor.template.content, filename: file, id: file, compilerOptions: { bindingMetadata: script ? compileScript(descriptor, { id: file }).bindings : {}, prefixIdentifiers: true, mode: 'module' } })); } catch (error) { loose.push(`${file}: ${error.message.split('\n')[0]}`); continue; }
    const names = new Set([...code.matchAll(/\b_ctx\.([A-Za-z_]\w*)/g)].map(([, name]) => name));
    const given = names.size > 0 && script ? await shared(script.content, file) : [];
    loose.push(...[...names].filter((name) => !given.includes(name)).map((name) => `${file}: ${name}`));
    lost.push(...descriptor.template.content.replace(/="[^"]*"/g, '=""').split('\n').filter((line) => /<[a-zA-Z](?:[^<>\/]|\/(?!>))*> +\{\{|\}\} +<\/[a-zA-Z]/.test(line)).map((line) => `${file}: ${line.trim().slice(0, 120)}`));
}
for (const [said, list] of [['every name in a template is one its script gives', loose], ['a space between two words is one the compiler keeps', lost], ['every style is one the build can make smaller', refused]]) if (list.length) console.log(`not ok - ${said}\n${list.map((one) => `    +   '/${one}'`).join('\n')}`);
process.exit(0);
