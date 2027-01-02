#!/usr/bin/env node
// still.mjs CENTER [PAGES] [--phone] : what no reason of the tree it is run in explains, over the pages fetched for a centre (told.sh), so that no proof is asked again only to try a reason.
// PAGES is a pattern for the names ("^strategy\.(brands|research)$"). Without it all of them, and the frame around them. TREE names another tree. AWAY another folder of answers (both.sh); --words is short for the one where the proofs of the first window alone lie.
import { join } from 'node:path';
import { nothingFetched, read, walked } from './walked.mjs';
const TREE = process.env.TREE ?? process.cwd();
const { comparedAll, knownIn } = await import(join(TREE, 'tools/screens/compare.mjs'));
const isPhone = process.argv.includes('--phone'), phone = isPhone ? '-phone' : '';
const [center, pattern = '.'] = process.argv.slice(2).filter((one) => !one.startsWith('--')), wanted = new RegExp(pattern);
const brought = walked({ center, isPhone, isWords: process.argv.includes('--words') }), names = new Set([...brought.pages.keys()].filter((name) => wanted.test(name)));
if (names.size === 0) nothingFetched(center, pattern, phone);
// A form that a page opens may have been gone through on any other page of the same walk.
const after = brought.after().map(read), before = brought.before((name) => names.has(name)).map(read);
const pages = comparedAll(before, after, { ...knownIn(join(TREE, 'docs/design/coverage/known')), fits: ({ name }) => names.has(name) });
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
    const when = brought.seenOn(page);
    console.log(`\n## ${page}: ${lines.size}${when ? `, as it was fetched ${when}` : ''}`);
    for (const [key, who] of [...lines].sort((a, b) => b[1].length - a[1].length).slice(0, Number(process.env.N ?? 25))) console.log(`  ${key} || ${[...new Set(who)].slice(0, 3).join(' ')}`);
}
