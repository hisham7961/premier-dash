#!/usr/bin/env node
// still.mjs CENTER [PAGES] [--phone] : what no reason of the tree it is run in explains, over the pages fetched for a centre (told.sh), so that no proof is asked again only to try a reason.
// PAGES is a pattern for the names ("^strategy\.(brands|research)$"). Without it all of them, and the frame around them. TREE names another tree.
import { join } from 'node:path';
const TREE = process.env.TREE ?? process.cwd(), A = '/tmp/premier-v4/tmp/design/away';
const { comparedAll, knownIn } = await import(join(TREE, 'tools/screens/compare.mjs'));
const { toldIn } = await import(join(TREE, 'tools/screens/tour/kept.mjs'));
const phone = process.argv.includes('--phone') ? '-phone' : '';
const [center, pattern = '.'] = process.argv.slice(2).filter((one) => !one.startsWith('--')), wanted = new RegExp(pattern);
const after = toldIn(join(A, `after-design${phone}/${center}/says`)).filter(({ name }) => wanted.test(name)), names = new Set(after.map(({ name }) => name));
const before = toldIn(join(A, `before${phone}/says`)).filter(({ name }) => names.has(name));
const pages = comparedAll(before, after, { ...knownIn(join(TREE, 'docs/design/coverage/known')), fits: ({ name }) => names.has(name) });
const byPage = new Map();
for (const page of pages) for (const part of ['gone', 'changed', 'less', 'asks', 'code', 'forms']) for (const one of page[part] ?? []) {
    if (part === 'asks' && ['added', 'later'].includes(one.kind)) continue;
    const lines = byPage.get(page.page) ?? byPage.set(page.page, new Map()).get(page.page);
    const key = `${part} ${one.kind}: ${String(one.what).slice(0, 200)}${one.under ? `, under «${one.under}»` : ''}${one.by ? ` «after ${[one.by].flat().join(' > ').slice(0, 90)}»` : ''}`;
    lines.set(key, [...(lines.get(key) ?? []), `${page.reader}-${page.language}-${page.width}`]);
}
console.log(`${center}: ${names.size} pages, ${pages.length} compared, ${pages.filter(({ whole }) => whole).length} whole`);
// What stands around every page is seen by its own round: over a few pages alone it says nothing.
if (pattern !== '.') byPage.delete('frame');
for (const [page, lines] of [...byPage].sort()) {
    console.log(`\n## ${page}: ${lines.size}`);
    for (const [key, who] of [...lines].sort((a, b) => b[1].length - a[1].length).slice(0, Number(process.env.N ?? 25))) console.log(`  ${key} || ${[...new Set(who)].slice(0, 3).join(' ')}`);
}
