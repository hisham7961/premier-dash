/*
 * Every file that another one takes in is there. A page whose part has another name or place cannot be opened, and nothing of the whole can be built.
 */
import assert from 'node:assert/strict';
import { existsSync, readFileSync, readdirSync, statSync } from 'node:fs';
import { dirname, join, relative } from 'node:path';
import test from 'node:test';
import { fileURLToPath } from 'node:url';

const ROOT = fileURLToPath(new URL('..', import.meta.url));
const TAKES = /(?:^|[\s;}])(?:import|export)\s[^'"`;]*?from\s*['"](\.{1,2}\/[^'"]+)['"]|(?:^|[\s;(=>:])import\s*\(?\s*['"](\.{1,2}\/[^'"]+)['"]/g;
const filesIn = (folder) => readdirSync(folder, { withFileTypes: true }).flatMap((one) => (one.isDirectory() ? filesIn(join(folder, one.name)) : /\.(vue|js)$/.test(one.name) ? [join(folder, one.name)] : []));
/** What a comment says of an address is no import. */
const bare = (text) => text.replace(/\/\*[^]*?\*\//g, (all) => all.replace(/[^\n]/g, ' '));
const isThere = (path) => existsSync(path) && statSync(path).isFile();

test('every part a page takes in is there, by its name and in its place', () => {
    const files = filesIn(ROOT);
    let some = 0;
    const lost = files.flatMap((file) => [...bare(readFileSync(file, 'utf8')).matchAll(TAKES)].flatMap(([, from, called]) => {
        const path = (from ?? called).replace(/\?.*$/, '');
        some += 1;

        return [path, `${path}.js`, `${path}/index.js`].some((one) => isThere(join(dirname(file), one))) ? [] : [`${relative(ROOT, file)} takes ${path}`];
    }));
    assert.ok(some > 5000, `only ${some} were found`);
    assert.deepEqual(lost, []);
});
