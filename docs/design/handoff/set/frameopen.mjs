// frameopen.mjs CENTER…   what of the frame no reason explains, with the reasons of the tree it stands in (TREE), over the pages fetched for a center (told.sh)
import { join } from 'node:path';
const TREE = process.env.TREE ?? process.cwd(), A = process.env.AWAY ?? '/tmp/premier-v4/tmp/design/away';
const { comparedAll, knownIn } = await import(join(TREE, 'tools/screens/compare.mjs'));
const { toldIn } = await import(join(TREE, 'tools/screens/tour/kept.mjs'));
const phone = process.argv.includes('--phone') ? '-phone' : '';
const before = toldIn(join(A, `before${phone}/says`));
for (const center of process.argv.slice(2).filter((one) => !one.startsWith('--'))) {
    const after = toldIn(join(A, `after-design${phone}/${center}/says`)), names = new Set(after.map(({ name }) => name));
    const round = process.argv.includes('--all') ? () => true : ({ presses = [] }) => presses.some(({ frame }) => frame);
    const pages = comparedAll(before.filter((one) => names.has(one.name) && round(one)), after.filter(round), { ...knownIn(join(TREE, 'docs/design/coverage/known')), fits: ({ name }) => names.has(name) });
    const lines = new Map();
    for (const page of pages.filter(({ page }) => page === 'frame')) for (const part of ['gone', 'changed', 'less', 'asks', 'code', 'forms']) for (const one of page[part] ?? []) {
        if (part === 'asks' && ['added', 'later'].includes(one.kind)) continue;
        const key = `${part} ${one.kind}: ${one.what.slice(0, 170)}${one.by ? ` «after ${one.by.join(' > ')}»` : ''}`;
        lines.set(key, [...(lines.get(key) ?? []), `${page.reader}-${page.language}-${page.width}`]);
    }
    console.log(`${center}: ${pages.length} compared, ${pages.filter(({ whole }) => whole).length} whole; the frame has ${lines.size} open`);
    for (const [key, who] of [...lines].sort((a, b) => b[1].length - a[1].length).slice(0, Number(process.env.N ?? 40))) console.log(`  ${key} || ${who.join(' ')}`);
}
