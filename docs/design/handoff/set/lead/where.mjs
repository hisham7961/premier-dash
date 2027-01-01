// where.mjs PAGE PATTERN [FOLDER_NOW] : in which openings and after which presses something is said, in both releases
import { readdirSync, readFileSync } from 'node:fs'; import { join } from 'node:path';
const [page, pattern, now = '/tmp/premier-v4/tmp/here/back/after-design-phone'] = process.argv.slice(2), wanted = new RegExp(pattern);
const folders = [['BEFORE', process.env.BEFORE ?? '/tmp/premier-v4/tmp/here/before-phone/says']];
for (const c of (() => { try { return readdirSync(now); } catch { return []; } })()) folders.push(['NOW', join(now, c, 'says')]);
for (const [lab, d] of folders) { let files; try { files = readdirSync(d); } catch { continue; } for (const f of files) { if (!f.endsWith('.json')) continue; const r = JSON.parse(readFileSync(join(d, f), 'utf8')); if (r.name !== page) continue;
  const at = (things) => (things ?? []).filter((t) => wanted.test(`${t.v ?? ''} ${t.n}`)).map((t) => `${t.kind[0]}:${t.v ?? ''} ${t.n}`);
  const own = at(r.things); if (own.length) console.log(`${lab} ${r.address} page: ${own.join(' | ').slice(0, 300)}`);
  for (const p of r.presses ?? []) { const some = at(p.things); if (some.length) console.log(`${lab} ${r.address} > ${p.path.join(' > ').slice(0, 130)}: ${some.join(' | ').slice(0, 260)}`); } } }
