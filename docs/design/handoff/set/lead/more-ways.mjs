// more-ways.mjs FOLDER… : gives set/ways-phone.json the ways to pages of the app it does not know yet, from what walks of the release before took down.
import { existsSync, readFileSync, readdirSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
const file = 'docs/design/handoff/set/ways-phone.json', all = JSON.parse(readFileSync(file, 'utf8')), had = new Set(Object.keys(all));
for (const folder of process.argv.slice(2)) for (const f of existsSync(folder) ? readdirSync(folder) : []) {
    if (!f.endsWith('.json')) continue;
    const r = JSON.parse(readFileSync(join(folder, f), 'utf8'));
    if (!r.name || r.reader !== 'owner' || had.has(r.name)) continue;
    const ways = (all[r.name] ??= []);
    for (const one of [r.stop, r.from]) if (one && !ways.includes(one)) ways.push(one);
}
// Where a press leads on from a page that itself has no address, the way there is needed as well.
for (let isMore = true; isMore;) {
    isMore = false;
    for (const [name, ways] of Object.entries(all)) if (!had.has(name)) for (const one of [...ways]) for (const far of one !== name ? all[one] ?? [] : []) if (!ways.includes(far)) { ways.push(far); isMore = true; }
}
const names = Object.keys(all).sort();
writeFileSync(file, `{\n${names.map((n) => `${JSON.stringify(n)}: ${JSON.stringify(all[n])}`).join(',\n')}\n}\n`);
console.log(names.filter((n) => !had.has(n)).map((n) => `${n} ${JSON.stringify(all[n])}`).join('\n'), '\n', names.length);
