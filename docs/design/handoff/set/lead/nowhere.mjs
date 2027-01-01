// nowhere.mjs CENTER PAGE [FOLDER] : of what a page is said to have lost, what no record of today says anywhere, and where the rest is said. Run in a tree.
import { readdirSync, readFileSync, existsSync } from 'node:fs'; import { join } from 'node:path';
const TREE = process.cwd(), [center, page, now = '/tmp/premier-v4/tmp/here/back/after-design-phone'] = process.argv.slice(2), BEFORE = process.env.BEFORE ?? '/tmp/premier-v4/tmp/here/before-phone/says';
const { comparedAll, knownIn } = await import(join(TREE, 'tools/screens/compare.mjs'));
const read = (d) => existsSync(d) ? readdirSync(d).filter((f) => f.endsWith('.json')).map((f) => JSON.parse(readFileSync(join(d, f), 'utf8'))) : [];
const before = read(BEFORE).filter((r) => r.name === page), all = readdirSync(now).flatMap((c) => read(join(now, c, 'says')));
const { renamed, reasons } = knownIn();
const pages = comparedAll(before, all, { renamed, reasons, fits: ({ name }) => name === page });
const bare = (t) => String(t ?? '').replace(/[\u2066-\u2069\u200e\u200f\u202a-\u202e]/g, '').replace(/\s+/g, ' ').trim();
const said = new Map(); const note = (t, where) => { const k = bare(t); if (k && !said.has(k)) said.set(k, where); };
for (const r of all) { const at = `${r.name} ${r.address ?? ''}`; for (const t of r.things ?? []) { note(t.n, at); if (t.v) note(`${t.v}`, at); } for (const p of r.presses ?? []) for (const t of p.things ?? []) { note(t.n, `${at} > ${p.path.join(' > ').slice(0, 80)}`); if (t.v) note(`${t.v}`, `${at} > ${p.path.join(' > ').slice(0, 80)}`); } }
const keys = [...said.keys()];
const none = new Map(), there = new Map();
for (const one of pages) for (const kind of ['gone', 'changed', 'less']) for (const x of one[kind]) {
  const text = bare(x.what), inner = /"([^"]*)"/.exec(text)?.[1] ?? text, value = /^(-?[\d.*%-]+)(?: [A-Z]{3})? "/.exec(text)?.[1];
  const hit = value ? said.get(value) : said.get(inner) ?? (() => { const k = keys.find((k) => k.includes(inner)); return k && said.get(k); })();
  const under = (x.after ?? x.under ?? '').toString().slice(0, 90), line = `${kind} ${x.kind}: ${text.slice(0, 150)}`;
  (hit ? there : none).set(`${line} «${under}»`, hit);
}
console.log(`${page}: ${none.size} said nowhere today, ${there.size} said somewhere`);
for (const [l] of none) console.log(`  NOWHERE ${l}`);
if (process.env.ALL) for (const [l, w] of there) console.log(`  there   ${l} → ${w}`);
