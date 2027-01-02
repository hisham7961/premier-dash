#!/usr/bin/env node
// still.mjs CENTER [PAGES] [--phone] : what no reason of the tree it is run in explains, over the pages fetched for a centre (told.sh), so that no proof is asked again only to try a reason.
// PAGES is a pattern for the names ("^strategy\.(brands|research)$"). Without it all of them, and the frame around them. TREE names another tree. AWAY another folder of answers (both.sh); --words is short for the one where the proofs of the first window alone lie.
import { closeSync, existsSync, openSync, readFileSync, readSync, readdirSync, statSync } from 'node:fs';
import { join } from 'node:path';
const TREE = process.env.TREE ?? process.cwd();
const { comparedAll, knownIn } = await import(join(TREE, 'tools/screens/compare.mjs'));
const phone = process.argv.includes('--phone') ? '-phone' : '';
const [center, pattern = '.'] = process.argv.slice(2).filter((one) => !one.startsWith('--')), wanted = new RegExp(pattern);
// Where the walks lie: AWAY says it; else what away.sh brought, and where that holds nothing of this centre, what unexplained.sh fetched whole (tmp/design/all, a folder for each centre, the small ones in `rest`).
const D = '/tmp/premier-v4/tmp/design', side = process.argv.includes('--phone') ? 'app' : 'web', walked = (at) => existsSync(join(at, `after-design${phone}/${center}/says`));
const A = process.env.AWAY ?? [`${D}/${process.argv.includes('--words') ? 'words' : 'away'}`, `${D}/all/${side}-${center}`, `${D}/all/${side}-rest`].find(walked);
if (!A || !walked(A)) { console.error(`NOTHING WAS FETCHED of ${center}${phone}: unexplained/README.md says how (told.sh, unexplained.sh). This is no "nothing is open".`); process.exit(3); }
// The name of a page stands in the first line of what was taken down: of the release before only the files of the pages asked for are read whole.
const headOf = (path) => { const at = openSync(path, 'r'), some = Buffer.alloc(600); try { return some.toString('utf8', 0, readSync(at, some, 0, 600, 0)); } finally { closeSync(at); } };
const told = (at, isWanted) => readdirSync(at).filter((one) => one.endsWith('.json')).sort().filter((one) => { const name = /"name":"([^"]+)"/.exec(headOf(join(at, one)))?.[1]; return name === undefined || isWanted(name); }).map((one) => JSON.parse(readFileSync(join(at, one), 'utf8')));
// A form that a page opens may have been gone through on any other page of the same walk.
const after = told(join(A, `after-design${phone}/${center}/says`), () => true), names = new Set(after.map(({ name }) => name).filter((name) => wanted.test(name)));
const before = told(join(A, `before${phone}/says`), (name) => names.has(name)).filter(({ name }) => names.has(name));
const pages = comparedAll(before, after, { ...knownIn(join(TREE, 'docs/design/coverage/known')), fits: ({ name }) => names.has(name) });
// When each page was last fetched: what was mended since stands here still.
const seenOn = new Map(), folder = join(A, `after-design${phone}/${center}/says`);
for (const file of readdirSync(folder).filter((one) => one.endsWith('.json'))) {
    const name = /"name":"([^"]+)"/.exec(headOf(join(folder, file)))?.[1], on = new Date(statSync(join(folder, file)).mtimeMs).toISOString().slice(5, 16).replace('T', ' ');
    if (name && on > (seenOn.get(name) ?? '')) seenOn.set(name, on);
}
const byPage = new Map();
for (const page of pages) for (const part of ['gone', 'changed', 'less', 'asks', 'code', 'forms']) for (const one of page[part] ?? []) {
    if (part === 'asks' && ['added', 'later'].includes(one.kind)) continue;
    const lines = byPage.get(page.page) ?? byPage.set(page.page, new Map()).get(page.page);
    const key = `${part} ${one.kind}: ${String(one.what).slice(0, 600)}${one.under ? `, under «${one.under}»` : ''}${one.by ? ` «after ${[one.by].flat().join(' > ').slice(0, 90)}»` : ''}`;
    lines.set(key, [...(lines.get(key) ?? []), `${page.reader}-${page.language}-${page.width}`]);
}
console.log(`${center}: ${names.size} pages, ${pages.length} compared, ${pages.filter(({ whole }) => whole).length} whole`);
// What stands around every page is seen by its own round: over a few pages alone it says nothing.
if (pattern !== '.') byPage.delete('frame');
for (const [page, lines] of [...byPage].sort()) {
    const when = seenOn.get(page) ?? '';
    console.log(`\n## ${page}: ${lines.size}${when ? `, as it was fetched ${when}` : ''}`);
    for (const [key, who] of [...lines].sort((a, b) => b[1].length - a[1].length).slice(0, Number(process.env.N ?? 25))) console.log(`  ${key} || ${[...new Set(who)].slice(0, 3).join(' ')}`);
}
