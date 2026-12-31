// open.mjs 'PATTERN' [N]: what the register still wants of the lines that match, grouped (run in a tree's root)
import { readFileSync, existsSync } from 'node:fs'; import { join } from 'node:path'; import { pathToFileURL } from 'node:url'; import { registerHooks } from 'node:module';
const src = readFileSync('/tmp/premier-v4/tools/mine.mjs', 'utf8'); const hook = /registerHooks\(.*\);/.exec(src)[0]; (0, eval)(`(registerHooks, readFileSync) => { ${hook} }`)(registerHooks, readFileSync);
const root = process.cwd(); const { register, standing } = await import(pathToFileURL(join(root, 'docs/design/coverage.mjs')).href);
const lines = standing(await register(root)); const pat = new RegExp(process.argv[2]), n = Number(process.argv[3] ?? 20);
const by = new Map(); for (const one of lines.filter(({ id }) => pat.test(id))) for (const said of one.open) { const k = said.replace(/\d+/g, '#').slice(0, 170); by.set(k, [...(by.get(k) ?? []), one.id]); }
for (const [k, ids] of [...by].sort((a, b) => b[1].length - a[1].length).slice(0, n)) console.log(`${String(ids.length).padStart(5)}  ${k}   e.g. ${ids.slice(0, 2).join(' ')}`);
