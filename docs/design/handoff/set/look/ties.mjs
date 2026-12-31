// ties.mjs KEY ID… : the pages a part stands on, with whose they are
import { readFileSync } from 'node:fs'; import { execFileSync } from 'node:child_process'; import { pathToFileURL } from 'node:url'; import { join } from 'node:path'; import { registerHooks } from 'node:module';
const root = process.cwd();
const map = JSON.parse(execFileSync('node', ['/tmp/premier-v4/tools/mine.mjs', '--map'], { cwd: root, maxBuffer: 1 << 28 }).toString());
const { register } = await import(pathToFileURL(join(root, 'docs/design/coverage.mjs')).href);
const lines = await register(root);
for (const one of (lines.lines ?? lines.surfaces ?? lines)) if (process.argv.slice(2).some((ask) => one.id.includes(ask))) console.log(one.id, map[one.id], (one.on ?? []).map((page) => `${page}=${map[page] ?? map[`web:${page.replace(/^web:/, '')}`] ?? '?'}`).join(' '));
