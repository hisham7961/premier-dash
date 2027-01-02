// dots.mjs CENTER FILE… : what each reason that matches everything still hides over the newest answers, and how many lines there are without any reason (the control)
import { closeSync, openSync, readFileSync, readSync, readdirSync, existsSync } from 'node:fs';
import { join } from 'node:path';
const TREE = process.cwd(), A = process.env.AWAY ?? '/tmp/premier-v4/tmp/design/away', K = join(TREE, 'docs/design/coverage/known');
const { comparedAll, knownIn } = await import(join(TREE, 'tools/screens/compare.mjs'));
const [center, ...files] = process.argv.slice(2);
const any = (r) => ['.', '.*', '^'].includes(r.what), same = (a, b) => JSON.stringify(a) === JSON.stringify(b);
const dots = files.flatMap((f) => (JSON.parse(readFileSync(join(K, `${f}.json`), 'utf8')).reasons ?? []).filter(any).map((r) => ({ from: f, r })));
const headOf = (path) => { const at = openSync(path, 'r'), some = Buffer.alloc(600); try { return some.toString('utf8', 0, readSync(at, some, 0, 600, 0)); } finally { closeSync(at); } };
const told = (at, isWanted) => !existsSync(at) ? [] : readdirSync(at).filter((one) => one.endsWith('.json')).sort().filter((one) => { const name = /"name":"([^"]+)"/.exec(headOf(join(at, one)))?.[1]; return name === undefined || isWanted(name); }).map((one) => JSON.parse(readFileSync(join(at, one), 'utf8')));
const after = told(join(A, `after-design/${center}/says`), () => true), known = knownIn(K);
// What every page of the centre says now, in one string: a line behind a way back, or in a record with an address of its own, is found here.
const plain = (text) => String(text).replace(/[\u2066-\u2069\u200e\u200f]/g, '').replace(/[0-9\u0660-\u0669][0-9\u0660-\u0669.,:]*/g, '#').replace(/\s+/g, ' ').trim();
const words = new Set(); let pool = ''; const take = (x) => { if (typeof x === 'string') words.add(plain(x)); else if (x && typeof x === 'object') for (const y of Object.values(x)) take(y); }; take(after); pool = [...words].join('\n');
const linesOf = (before, names, reasons) => { const all = new Set(); for (const page of comparedAll(before, after, { ...known, reasons, fits: ({ name }) => names.has(name) })) for (const part of ['gone', 'changed', 'less', 'asks', 'code', 'forms']) for (const one of page[part] ?? []) { if (part === 'asks' && ['added', 'later'].includes(one.kind)) continue; all.add(`${page.page} ${part} ${one.kind}: ${String(one.what).slice(0, 220)}${one.under ? `, under «${one.under}»` : ''}${one.by ? ` «after ${[one.by].flat().join(' > ').slice(0, 90)}»` : ''}`); } return all; };
for (const { from, r } of dots) {
  const wanted = new RegExp(r.page), names = new Set(after.map(({ name }) => name).filter((name) => wanted.test(name)));
  const before = told(join(A, 'before/says'), (name) => names.has(name)).filter(({ name }) => names.has(name));
  const head = `## ${from} ${r.page} after ${r.after ?? ''} under ${r.under ?? ''}`.slice(0, 150);
  if (!before.length) { console.log(`${head}: NO ANSWERS HERE`); continue; }
  const [full, less, none] = [linesOf(before, names, known.reasons), linesOf(before, names, known.reasons.filter((x) => !same(x, r))), linesOf(before, names, [])];
  const hidden = [...less].filter((l) => !full.has(l));
  console.log(`${head}: ${names.size} pages, open ${full.size}, without this one ${less.size} (${hidden.length} hidden), without any ${none.size}`);
  // The names between quotes, or the words themselves, as they stand on any page of the centre.
  const nowhere = hidden.filter((l) => { const what = l.replace(/^\S+ \S+ [^:]+: /, '').replace(/ «after .*$/, '').replace(/, under «.*$/, ''), named = /^"([^"]+)"/.exec(what)?.[1] ?? /the column "([^"]+)"/.exec(what)?.[1]; return !pool.includes(plain(named ?? what).slice(0, 120)); });
  console.log(`   said on no page of the centre now: ${nowhere.length}`);
  for (const l of nowhere.slice(0, Number(process.env.N ?? 12))) console.log('   ', l.slice(0, 260));
}
