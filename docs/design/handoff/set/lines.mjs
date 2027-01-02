#!/usr/bin/env node
// lines.mjs CENTER [PATTERN] [--phone] [--out=FILE.json] : what no reason of the tree it is run in explains, page by page over all that was fetched for a centre (told.sh).
// It holds one page at a time, so that a whole large centre takes little memory; what pages borrow from one another (forms gone through elsewhere, what stands round them,
// where else a thing is said) is taken from ALL pages of the centre, also with a PATTERN, so nothing is named that only the pattern left out.
import { readFileSync, readdirSync, statSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
const TREE = process.env.TREE ?? process.cwd(), A = process.env.AWAY ?? '/tmp/premier-v4/tmp/design/away';
const { explainedHere, knownIn } = await import(join(TREE, 'tools/screens/compare.mjs'));
const { asFirstScoped = (one) => one, compared, flat, formsOf, lost, place, poolOf } = await import(join(TREE, 'tools/screens/tour/compared.mjs'));
const flags = Object.fromEntries(process.argv.slice(2).filter((one) => one.startsWith('--')).map((one) => one.slice(2).split('=')));
const phone = 'phone' in flags ? '-phone' : '', [center, pattern = '.'] = process.argv.slice(2).filter((one) => !one.startsWith('--')), wanted = new RegExp(pattern);
const { renamed, reasons } = knownIn(join(TREE, 'docs/design/coverage/known'));
const at = join(A, `after-design${phone}/${center}/says`), was = join(A, `before${phone}/says`);
const files = readdirSync(at).filter((one) => one.endsWith('.json')).sort(), had = new Set(readdirSync(was));
const windowOf = ({ reader, language, width }) => `${reader} ${language} ${width}`;
const keyOf = (thing) => `${thing.kind} ${thing.kind === 'figure' ? thing.v : thing.kind === 'link' ? place(thing.to) : ''} ${thing.kind === 'link' ? '' : flat(thing.n)}`;
const read = (file, held) => asFirstScoped(JSON.parse(readFileSync(file, 'utf8')), held);
const around = new Map(), asks = new Map(), forms = new Map(), where = new Map(), seenOn = new Map(), mine = [];
for (const file of files) {
    const one = read(join(at, file), { isHeld: true }), key = windowOf(one), on = new Date(statSync(join(at, file)).mtimeMs).toISOString().slice(5, 16).replace('T', ' ');
    if (on > (seenOn.get(one.name) ?? '')) seenOn.set(one.name, on);
    const { things = [], presses = [] } = one, frames = presses.filter(({ frame }) => frame);
    around.set(key, [...(around.get(key) ?? []), ...poolOf({ things: [], presses: [{ path: null, things: things.filter(({ part }) => part === 'frame') }, ...frames] })]);
    asks.set(key, [...(asks.get(key) ?? []), ...frames.flatMap((press) => press.asks)]);
    const known = forms.get(key) ?? forms.set(key, new Map()).get(key);
    for (const [form, held] of formsOf([one])) if (!known.has(form)) known.set(form, held);
    // The first two pages a thing is said on: one of them is another than the page that looks for it.
    for (const thing of poolOf(one)) { const said = keyOf(thing), pages = where.get(said); if (!pages) where.set(said, [one.address]); else if (pages.length === 1 && pages[0] !== one.address) pages.push(one.address); }
    if (wanted.test(one.name) && had.has(file)) mine.push(file);
}
const byPage = new Map(); let whole = 0;
for (const file of mine) {
    const before = read(join(was, file)), after = read(join(at, file), { isHeld: true }), key = windowOf(before);
    if (!before.things) continue;
    const elsewhere = (thing) => (where.get(keyOf(thing)) ?? []).find((one) => one !== before.address) ?? null;
    const found = compared(before, after.things ? after : null, { renamed, around: around.get(key) ?? [], forms: forms.get(key), asks: asks.get(key), elsewhere }), { open } = explainedHere(found, before.name, reasons);
    if (lost(open) === 0) { whole += 1; continue; }
    const lines = byPage.get(before.name) ?? byPage.set(before.name, []).get(before.name);
    for (const part of ['gone', 'changed', 'less', 'asks']) for (const one of open[part]) if (part !== 'asks' || !['added', 'later'].includes(one.kind)) lines.push({ part, kind: one.kind, what: String(one.what), in: one.in, by: one.by, now: one.now, address: before.address, window: key });
}
console.log(`${center}: ${mine.length} openings compared, ${whole} whole`);
const N = Number(process.env.N ?? 25);
for (const [page, lines] of [...byPage].sort()) {
    const same = Map.groupBy(lines, (one) => `${one.part} ${one.kind}: ${one.what.slice(0, 200)}${one.in ? `, in «${one.in.slice(0, 50)}»` : ''}${one.by ? ` «after ${[one.by].flat().join(' > ').slice(0, 90)}»` : ''}`);
    console.log(`\n## ${page}: ${same.size}, as it was fetched ${seenOn.get(page)}`);
    for (const [key, all] of [...same].sort((a, b) => b[1].length - a[1].length).slice(0, N)) console.log(`  ${key} || ${[...new Set(all.map((one) => one.window.replaceAll(' ', '-')))].slice(0, 3).join(' ')}`);
}
if (flags.out) writeFileSync(flags.out, JSON.stringify(Object.fromEntries(byPage), null, 1));
