// dupkeys.mjs FILE… — a key written twice in one object of a string table: the later one silently wins.
import { createRequire } from 'node:module';
import { readFileSync } from 'node:fs';
const require = createRequire('/home/user/premier-dash/backend/package.json');
const { parse } = require('@babel/parser');
for (const file of process.argv.slice(2)) {
    const walk = (node, path) => {
        if (!node || typeof node !== 'object') return;
        if (Array.isArray(node)) { node.forEach((n) => walk(n, path)); return; }
        if (node.type === 'ObjectExpression') {
            const seen = new Map();
            for (const p of node.properties) {
                const key = p.key?.name ?? p.key?.value;
                if (key === undefined) { walk(p, path); continue; }
                if (seen.has(key)) console.log(`${file.split('/').pop()}:${p.loc.start.line} ${[...path, key].join('.')} also at line ${seen.get(key)}`);
                seen.set(key, p.loc.start.line);
                walk(p.value, [...path, key]);
            }
            return;
        }
        for (const [k, v] of Object.entries(node)) if (k !== 'loc' && k !== 'extra') walk(v, path);
    };
    walk(parse(readFileSync(file, 'utf8'), { sourceType: 'module' }).program, []);
}
