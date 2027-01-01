// form.mjs HASH : every page of all proofs (and of FOLDERs in NOW) that met this form, and where it was told in full.
import { readdirSync, readFileSync, existsSync } from 'node:fs'; import { join } from 'node:path';
const A = process.env.A ?? '/tmp/premier-v4/tmp/design/all', [hash] = process.argv.slice(2);
const folders = [['BEFORE', join(A, 'before-phone/says')], ...readdirSync(join(A, 'after-design-phone')).map((c) => [c, join(A, 'after-design-phone', c, 'says')]), ...(process.env.NOW ?? '').split(',').filter(Boolean).map((f) => [f, f])];
for (const [of, d] of folders) if (existsSync(d)) for (const f of readdirSync(d)) { if (!f.endsWith('.json')) continue; const r = JSON.parse(readFileSync(join(d, f), 'utf8')); for (const p of r.presses ?? []) if ((p.form ?? '').includes(hash)) console.log(of, r.name, f.slice(0, 60), (p.path ?? []).join(' > ').slice(0, 120), p.told ?? 'TOLD', (p.things ?? []).slice(0, 14).map((t) => t.n ?? t.v).join(' | ').slice(0, 260)); }
