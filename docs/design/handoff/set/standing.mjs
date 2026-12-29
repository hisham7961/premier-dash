// standing.mjs [CENTER] : how many lines of the register have each of the five marks, by center and kind of line. Run in a tree.
import { register, standing } from '/tmp/premier-v4/wt/design/docs/design/coverage.mjs';
const all = standing(await register());
const only = process.argv[2];
const marks = ['rethought', 'seen', 'whole', 'works', 'judged'];
const rows = new Map();
for (const one of all) {
    if (only && one.center !== only) continue;
    const key = only ? `${one.id.startsWith('phone') ? 'phone' : 'web'} ${one.kind}` : `${one.center.padEnd(10)} ${/^(phone)/.test(one.id) ? 'phone' : 'web  '} ${['page', 'screen'].includes(one.kind) ? 'pages' : one.kind === 'part' ? 'parts' : 'other'}`;
    const row = rows.get(key) ?? { n: 0, open: 0, ...Object.fromEntries(marks.map((m) => [m, 0])) };
    row.n += 1; if (one.open.length) row.open += 1;
    for (const m of marks) if (!one.open.some((o) => o.startsWith(m)) && !one.open.some((o) => o.startsWith('it was there'))) row[m] += 1;
    rows.set(key, row);
}
console.log(`${'what'.padEnd(34)} lines  open  reth  seen whole works judged`);
for (const [key, r] of [...rows].sort()) console.log(`${key.padEnd(34)} ${String(r.n).padStart(5)} ${String(r.open).padStart(5)} ${marks.map((m) => String(r[m]).padStart(5)).join(' ')}`);
