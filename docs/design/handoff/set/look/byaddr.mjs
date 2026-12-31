// byaddr.mjs CENTER PATTERN [--phone] : what is still without a reason, by address and window, with how many presses each tour made and left
import { join } from 'node:path';
const TREE = process.cwd(), A = '/tmp/premier-v4/tmp/design/away';
const { comparedAll, knownIn } = await import(join(TREE, 'tools/screens/compare.mjs')); const { toldIn } = await import(join(TREE, 'tools/screens/tour/kept.mjs'));
const phone = process.argv.includes('--phone') ? '-phone' : ''; const [center, pattern] = process.argv.slice(2).filter((o) => !o.startsWith('--')), wanted = new RegExp(pattern);
const after = toldIn(join(A, `after-design${phone}/${center}/says`)).filter(({ name }) => wanted.test(name)), names = new Set(after.map(({ name }) => name));
const before = toldIn(join(A, `before${phone}/says`)).filter(({ name }) => names.has(name));
const pages = comparedAll(before, after, { ...knownIn(join(TREE, 'docs/design/coverage/known')), fits: ({ name }) => names.has(name) });
const of = (list, p) => list.find((o) => o.address === p.address && o.reader === p.reader && o.language === p.language && o.width === p.width && o.name === p.page);
const lines = (p) => ['gone', 'changed', 'less', 'asks', 'code', 'forms'].reduce((n, k) => n + (p[k] ?? []).filter((o) => k !== 'asks' || !['added', 'later'].includes(o.kind)).length, 0);
for (const p of pages.sort((a, b) => a.page.localeCompare(b.page) || String(a.address).localeCompare(b.address))) { const n = lines(p); if (!n && !process.env.ALL) continue; const b = of(before, p), a = of(after, p);
  console.log(`${String(n).padStart(4)} ${p.page} ${p.address} ${p.reader}-${p.language}-${p.width}  presses ${b?.presses?.length ?? '-'}>${a?.presses?.length ?? '-'} left ${b?.left ?? '-'}>${a?.left ?? '-'} things ${b?.things?.length}>${a?.things?.length} tall ${b?.tall}>${a?.tall} ${a ? '' : 'NOT OPENED'}`); }
