// vuecheck.mjs BACKEND_DIR [FILE…] — compiles the script and template of every .vue file (or the ones named) and says what does not.
import { createRequire } from 'node:module';
import { readFileSync, readdirSync } from 'node:fs';
import path from 'node:path';
const [root, ...named] = process.argv.slice(2);
const require = createRequire(path.join(root, 'package.json'));
const { parse, compileScript, compileTemplate } = require('@vue/compiler-sfc');
const files = named.length ? named : readdirSync(path.join(root, 'resources/js'), { recursive: true }).filter((f) => f.endsWith('.vue')).map((f) => path.join('resources/js', f));
let bad = 0;
for (const file of files) {
    const say = (what) => { bad += 1; console.log(`${file}: ${String(what.message ?? what).split('\n')[0]}`); };
    try {
        const { descriptor, errors } = parse(readFileSync(path.join(root, file), 'utf8'), { filename: file });
        errors.forEach(say);
        const script = descriptor.script || descriptor.scriptSetup ? compileScript(descriptor, { id: 'x' }) : null;
        if (descriptor.template) {
            compileTemplate({ source: descriptor.template.content, filename: file, id: 'x', compilerOptions: { bindingMetadata: script?.bindings } }).errors.forEach(say);
        }
    } catch (error) { say(error); }
}
if (!named.length) console.log(`${files.length} files, ${bad} that do not compile`);
