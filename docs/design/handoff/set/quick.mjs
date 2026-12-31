// quick.mjs — imported first by mine.mjs, line.mjs and standing.mjs. The three readers of docs/design/surfaces.mjs (the web, the papers, the
// app) keep what they found in tmp/register, by the state of every file they read, so that what has not changed is not read again. A tree on an
// older base reads by the quicker reader, which finds the same. `node docs/design/coverage.mjs`, which the pipeline runs, keeps nothing.
import { createHash } from 'node:crypto';
import { existsSync, mkdirSync, readFileSync, readdirSync, renameSync, rmSync, statSync, writeFileSync } from 'node:fs';
import { registerHooks } from 'node:module';
import { join } from 'node:path';
import { deserialize, serialize } from 'node:v8';

const KEPT = '/tmp/premier-v4/tmp/register';
const READS = {
    web: ['backend/resources/js', 'backend/resources/views'],
    papers: ['backend/app', 'backend/routes', 'backend/config', 'backend/bootstrap/app.php', 'backend/resources/views', 'backend/lang'],
    phone: ['mobile/lib'],
};

/** Every file below these folders with its size and the moment it was written, as one short word. */
function stateOf(root, places, reader) {
    const hash = createHash('sha1').update(reader);
    const told = (at) => { const { size, mtimeNs } = statSync(at, { bigint: true }); hash.update(`${at}:${size}:${mtimeNs}\n`); };
    for (const place of places.map((one) => join(root, one)).filter(existsSync)) {
        if (statSync(place).isFile()) { told(place); continue; }
        for (const one of readdirSync(place, { recursive: true, withFileTypes: true })) if (one.isFile()) told(join(one.parentPath, one.name));
    }

    return hash.digest('hex').slice(0, 20);
}

globalThis.premierKept = (name, root, reader, read) => {
    const tree = root.split('/').at(-1), at = join(KEPT, `${name}.${tree}.${stateOf(root, READS[name], reader)}`);
    if (existsSync(at)) return deserialize(readFileSync(at));
    const keep = (found) => {
        mkdirSync(KEPT, { recursive: true });
        writeFileSync(`${at}.${process.pid}`, serialize(found));
        renameSync(`${at}.${process.pid}`, at);
        const older = readdirSync(KEPT).filter((one) => one.startsWith(`${name}.${tree}.`)).map((one) => join(KEPT, one)).sort((a, b) => statSync(b).mtimeMs - statSync(a).mtimeMs).slice(4);
        for (const one of older) rmSync(one, { force: true });

        return found;
    };
    const found = read();

    return found instanceof Promise ? found.then(keep) : keep(found);
};

registerHooks({
    load(url, context, next) {
        if (!url.endsWith('/docs/design/surfaces.mjs')) return next(url, context);
        const own = readFileSync(new URL(url), 'utf8');
        const reader = own.includes('onceRead') ? own : readFileSync('/tmp/premier-v4/tools/surfaces.fast.mjs', 'utf8');
        const mark = createHash('sha1').update(reader).digest('hex');
        const source = Object.keys(READS).reduce((text, name) => text.replace(new RegExp(`^export (async )?function ${name}\\(root\\) \\{`, 'm'), (all, isAsync = '') => `export const ${name} = (root) => globalThis.premierKept('${name}', root, '${mark}', () => ${name}Anew(root)); ${isAsync}function ${name}Anew(root) {`), reader);

        return { format: 'module', shortCircuit: true, source };
    },
});
