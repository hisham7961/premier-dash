// versus.mjs FOLDER : what each page of a walk here was pressed for and sends, beside the same page in all proofs of GitHub.
import { readdirSync, readFileSync, existsSync } from 'node:fs'; import { join } from 'node:path';
const [d, of = 'before'] = process.argv.slice(2), A = '/tmp/premier-v4/tmp/design/all';
const load = (d) => readdirSync(d).filter((f) => f.endsWith('.json')).map((f) => JSON.parse(readFileSync(join(d, f), 'utf8'))).filter((r) => r.name && !r.look);
const old = of === 'before' ? load(join(A, 'before-phone/says')) : readdirSync(join(A, 'after-design-phone')).flatMap((c) => load(join(A, 'after-design-phone', c, 'says')));
const kind = ({ method, to }) => `${method} ${to.split('?')[0].replace(/\/\d+(?=\/|$)/g, '/#')}`;
const sum = (r) => { const p = r.presses ?? []; const w = new Set(p.flatMap((one) => one.asks ?? []).filter((a) => a.method !== 'GET' && !/\/analytics\/query|\/locale$|\/context$/.test(a.to.split('?')[0])).map(kind)); return { presses: r.pressed ?? p.length, told: p.length, left: r.left, seconds: r.seconds, forms: p.filter((one) => one.form && one.told !== 'elsewhere' && !one.form.startsWith('page ')).length, elsewhere: p.filter((one) => one.told === 'elsewhere' && !(one.form ?? '').startsWith('page ')).length, filled: p.filter((one) => one.path.includes('filled in')).length, writes: w }; };
for (const r of load(d)) {
    const mine = sum(r), theirs = old.filter((o) => o.name === r.name && o.reader === r.reader && o.language === r.language && o.width === r.width && o.address === r.address).map(sum);
    const say = (s) => `presses ${s.told} left ${s.left} s ${s.seconds} forms ${s.forms}+${s.elsewhere} filled ${s.filled} writes ${s.writes.size}`;
    console.log(`${r.name} ${r.address}\n   here   ${say(mine)}`);
    for (const t of theirs.slice(-1)) { console.log(`   GitHub ${say(t)}`); const more = [...mine.writes].filter((w) => !t.writes.has(w)), less = [...t.writes].filter((w) => !mine.writes.has(w)); if (more.length) console.log(`   more: ${more.join(', ')}`); if (less.length) console.log(`   LESS: ${less.join(', ')}`); }
}
