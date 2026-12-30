// Loaded beside a test (node --import): which files of the repository it takes in, by import or by reading. near.mjs says what for.
import fs from 'node:fs'; import { registerHooks, syncBuiltinESMExports } from 'node:module'; import { fileURLToPath } from 'node:url'; import { createHash } from 'node:crypto';
const test = process.argv[1] ?? '', root = test.replace(/\/backend\/.*/, '/');
if (test.endsWith('.test.mjs')) {
    const into = new Set(), take = (path) => { if (path.startsWith(root) && !path.includes('node_modules')) into.add(path.slice(root.length)); };
    registerHooks({ resolve(name, context, next) { const found = next(name, context); if (found.url?.startsWith('file:')) take(fileURLToPath(found.url)); return found; } });
    for (const name of ['readFileSync', 'readdirSync', 'statSync', 'globSync']) { const real = fs[name]; if (real) fs[name] = (path, ...rest) => { const at = path instanceof URL ? fileURLToPath(path) : typeof path === 'string' ? path : ''; const full = at.startsWith('/') ? at : `${process.cwd()}/${at}`; take(name === 'readdirSync' ? `${full.replace(/\/$/, '')}/` : full); return real(path, ...rest); }; }
    syncBuiltinESMExports();
    process.on('exit', () => { const name = test.slice(root.length); fs.writeFileSync(`/tmp/premier-v4/tmp/machine/tests/read/${createHash('md5').update(name).digest('hex')}.json`, JSON.stringify({ test: name, took: Math.round(process.cpuUsage().user / 1000), files: [...into] })); });
}
