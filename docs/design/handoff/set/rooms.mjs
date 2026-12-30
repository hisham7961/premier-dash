#!/usr/bin/env node
// rooms.mjs FILE.tsv [KEY…] — whose are the pieces with too much room that `look/room` found: by piece, the page, the piece and how much of it is empty.
// Run it in your tree's root. Without a key, one row for each piece; with one, its list, the emptiest first.
import { execFileSync } from 'node:child_process';
import { readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
const root = process.cwd(), [file, ...keys] = process.argv.slice(2);
const whose = JSON.parse(execFileSync(process.execPath, [new URL('./mine.mjs', import.meta.url).pathname, '--map'], { cwd: root, maxBuffer: 1 << 26 }).toString());
const said = readFileSync(join(root, 'backend/resources/js/router.js'), 'utf8');
const BACK = String.fromCharCode(92);
const pattern = (path) => new RegExp('^' + path.replace(/:[a-zA-Z]+(\((?:[^()]|\([^()]*\))*\))?([?*+])?/g, (all, inner, many) => '(?:' + (inner ? inner.slice(1, -1).replaceAll(BACK + BACK, BACK) : '[^/]+') + ')' + (many ?? '')) + '/?$');
const centres = ['strategy', 'workforce', 'enterprise'].flatMap((centre) => { const folder = join(root, `backend/resources/js/lib/${centre}/pages`); return readdirSync(folder).map((one) => readFileSync(join(folder, one), 'utf8')); }).join('\n');
const HOME = Object.fromEntries(['strategy', 'workforce', 'enterprise'].map((centre) => [`${centre.toUpperCase()}_HOME`, `/${centre}`]));
const named = new Map([...centres.matchAll(/const ([a-zA-Z]+) = '([a-z]+\.[A-Za-z.]+)'/g)].map(([, short, id]) => [short, id]));
const pairs = [...[...centres.matchAll(/id: (?:'([^']+)'|([a-zA-Z]+)),\s*to: (?:'([^']+)'|([A-Z_]+))/g)].map(([, id, short, to, home]) => [null, to ?? HOME[home] ?? '/', id ?? named.get(short)]), ...said.matchAll(/path: '([^']+)'(?:[^\n]*?|,\s*)name: '([^']+)'/g)];
const routes = pairs.flatMap(([, path, name]) => { try { return [{ name, at: pattern(path) }]; } catch { return []; } });
const nameOf = (path) => routes.find(({ name, at }) => name !== 'not-found' && at.test(path.split('?')[0]))?.name ?? null;
const rows = readFileSync(file, 'utf8').split('\n').map((line) => line.split('\t')).filter((row) => row.length >= 6 && row[0].startsWith('/') && row[5].trim());
const byPiece = new Map();
for (const [path, corner, , , , room] of rows) {
    const name = nameOf(path), piece = whose['web:' + name] ?? '?';
    for (const one of room.split(' | ')) {
        const [, share, wide, high, hue, title] = /^(\d+)% of (\d+)×(\d+) (\S+) "([^"]*)"/.exec(one.trim()) ?? []; if (!share) continue;
        const list = byPiece.get(piece) ?? byPiece.set(piece, new Map()).get(piece);
        const key = (name ?? path) + '|' + title, had = list.get(key);
        if (!had || +share > had.share) list.set(key, { name: name ?? path, path, title, hue, share: +share, wide, high, corners: new Set([...(had?.corners ?? []), corner]) }); else had.corners.add(corner);
    }
}
if (keys.length === 0) for (const [piece, list] of [...byPiece].sort()) console.log([piece, `${list.size} pieces`, `${new Set([...list.values()].map((one) => one.name)).size} pages`].join('\t'));
for (const key of keys) for (const one of [...byPiece.get(key)?.values() ?? []].sort((a, b) => b.share - a.share)) console.log([key, `${one.share}%`, `${one.wide}×${one.high}`, one.hue, one.name, `"${one.title}"`, [...one.corners].join(' ')].join('\t'));
