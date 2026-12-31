#!/usr/bin/env node
// mine.mjs — whose is every line of the register. Run it in your tree's root.
//   node mine.mjs                 one row for each piece: its lines, and how many of them still want words, a look, a judge
//   node mine.mjs KEY             the lines of KEY that still want something, by file; * where no press of the tour reached it
//                                 (rh0 rl0 rs0 rw0 rn0 rp0: what is left of the closed pieces of the house, the law, the strategy, the workforce, the companies, the app)
//   node mine.mjs KEY --words     the same as a sheet to be filled in: JSON for `line.mjs CENTER KEY` (one block a centre)
// A page belongs to the piece that wrote its line, else to the one whose sheet in handoff/pieces names it. What stands on pages of up to
// three pieces belongs to the one that has most of them; what a whole centre shares belongs to one piece of it; what the house shares, to
// dp0 on the web and to mb0 in the app.
import { existsSync, readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import { pathToFileURL } from 'node:url';
import { registerHooks } from 'node:module';
registerHooks({ load(url, context, next) { const own = url.endsWith('/docs/design/surfaces.mjs') ? readFileSync(new URL(url), 'utf8') : null; return own && !own.includes('onceRead') ? { format: 'module', shortCircuit: true, source: readFileSync('/tmp/premier-v4/tools/surfaces.fast.mjs', 'utf8') } : next(url, context); } });
const root = process.cwd(), [key, ...flags] = process.argv.slice(2);
const { register, standing } = await import(pathToFileURL(join(root, 'docs/design/coverage.mjs')).href);
const lines = standing(await register(root));
const folder = join(root, 'docs/design/coverage/done'), wrote = new Map();
for (const name of readdirSync(folder).filter((one) => one.endsWith('.json'))) for (const id of Object.keys(JSON.parse(readFileSync(join(folder, name), 'utf8')))) wrote.set(id, name.split('.').at(-2));
const ORDER = ['dc0', 'df0', 'dl0', 'dl1', 'dl2', 'dl3', 'dl4', 'ds0', 'ds1', 'ds2', 'dw0', 'dw1', 'dw2', 'dn1', 'dn2', 'dn3', 'dg0', 'dt0', 'de0', 'dp0', 'ma0', 'mb0', 'mc0', 'ml0', 'ml1', 'ml2', 'ml3', 'ml4', 'ms0', 'ms1', 'ms2', 'mw0', 'mw1', 'mw2', 'mn0', 'mn1'];
const CENTRES = { l: 'legal', s: 'strategy', w: 'workforce', n: 'enterprise' };
const isPage = (one) => ['page', 'screen'].includes(one.kind);
const plain = (id) => id.replace(/^(web|phone):/, '');
const pages = new Map(), named = new Map(), alike = new Map();
// A class of the app by its name alone: two centres can have one of the same name, and then it is the one of the page's own centre.
const byClass = (one, last) => { const some = alike.get(plain(one.id).split('/').slice(-2).join('/')) ?? alike.get(last) ?? []; return some.find((piece) => CENTRES[piece[1]] === one.center) ?? some.find((piece) => !CENTRES[piece[1]]); };
const pieces = join(root, 'docs/design/handoff/pieces');
for (const piece of ORDER) {
    const at = join(pieces, `${piece}.md`); if (!existsSync(at)) continue;
    const said = readFileSync(at, 'utf8');
    if (piece[0] === 'm') for (const [name] of said.split('\n').slice(0, 5).join('\n').matchAll(/(?:[a-z]+\/)*[A-Z][A-Za-z]+(?:Screen|Page)\b/g)) { named.set(`phone:${name}`, piece); (alike.get(name) ?? alike.set(name, []).get(name)).push(piece); }
    else if (CENTRES[piece[1]]) for (const [, name] of said.matchAll(/`([a-z][A-Za-z_.-]+)`/g)) { const id = `web:${CENTRES[piece[1]]}.${name.replace(`${CENTRES[piece[1]]}.`, '')}`; if (!named.has(id)) named.set(id, piece); }
}
const REST = { 'sales web': 'dg0', 'customers web': 'dg0', 'stock web': 'dg0', 'supply web': 'dg0', 'forecasts web': 'dg0', 'settings web': 'dt0', 'entrance web': 'de0', 'assistant web': 'de0', 'dashboard web': 'dc0', 'closing web': 'dc0', 'finance web': 'df0', 'treasury web': 'df0', 'workforce web': 'dw0', 'enterprise web': 'dn3', 'legal web': 'dl4', 'strategy web': 'ds2', 'settings phone': 'mc0', 'closing phone': 'mc0', 'dashboard phone': 'ma0', 'finance phone': 'ma0', 'treasury phone': 'ma0', 'sales phone': 'mb0', 'customers phone': 'mb0', 'stock phone': 'mb0', 'supply phone': 'mb0', 'forecasts phone': 'mb0', 'assistant phone': 'mb0', 'entrance phone': 'mb0' };
const without = [];
for (const one of lines.filter(isPage)) {
    const last = one.id.split('/').at(-1);
    const whose = wrote.get(one.id) ?? named.get(one.id) ?? byClass(one, last) ?? REST[`${one.center} ${one.id.split(':')[0]}`];
    if (!wrote.has(one.id) && !named.has(one.id) && !byClass(one, last)) without.push(`${one.id} → ${whose}`);
    pages.set(one.id, whose ?? '?');
}
// What no page is known for belongs to the piece that has a page in the same file; what a whole centre shares, to one piece of that centre.
const byFile = new Map();
for (const one of lines.filter(isPage)) if (one.file && !byFile.has(one.file)) byFile.set(one.file, pages.get(one.id));
const FRONTS = ['legal', 'strategy', 'workforce', 'enterprise'];
const HOUSE = { legal: ['dl4', 'ml0'], strategy: ['ds2', 'ms0'], workforce: ['dw2', 'mw0'], enterprise: ['dn3', 'mn0'] };
export const whose = (one) => {
    if (isPage(one)) return pages.get(one.id);
    if (wrote.has(one.id)) return wrote.get(one.id);
    const file = one.file ?? '', phone = one.id.startsWith('phone') || /\.dart$/.test(file);
    // The front of a centre leads on to any of its pages, so it is no page of its own here where there is another.
    const others = (one.on ?? []).filter((page) => page !== 'not-found' && !FRONTS.includes(plain(page)));
    const on = (others.length > 0 ? others : one.on ?? []).map((page) => pages.get(page) ?? pages.get(`${phone ? 'phone' : 'web'}:${plain(page)}`)).filter(Boolean);
    const count = {}; for (const piece of on) count[piece] = (count[piece] ?? 0) + 1;
    // As many pages of two pieces: on the web it goes to the one that comes later, in the app to the one that lays the ground for the others.
    const some = Object.entries(count).sort((a, b) => b[1] - a[1] || (a[0] === 'dp0') - (b[0] === 'dp0') || (ORDER.indexOf(a[0]) - ORDER.indexOf(b[0])) * (phone ? 1 : -1));
    if (some.length > 0 && some.length < 4) return some[0][0];
    if (['paper', 'letter', 'file'].includes(one.kind)) return 'dp0';
    if (some.length === 0 && byFile.has(file)) return byFile.get(file);
    const house = Object.keys(HOUSE).find((name) => new RegExp(`/${name}/`).test(file));
    if (house && (some.length === 0 || some.every(([piece]) => CENTRES[piece[1]] === house || phone))) return HOUSE[house][phone ? 1 : 0];
    return phone ? 'mb0' : some.length === 0 && one.center !== 'shared' ? REST[`${one.center} web`] ?? 'dp0' : 'dp0';
};
// What is left of the pieces that are closed belongs to one piece a centre in the last round.
const LAST = { rh0: ['dc0', 'df0', 'dt0', 'de0', 'dg0'], rl0: ['dl0', 'dl1', 'dl2', 'dl3', 'dl4'], rs0: ['ds0', 'ds1', 'ds2'], rw0: ['dw0', 'dw1', 'dw2'], rn0: ['dn1', 'dn2', 'dn3'], rp0: ORDER.filter((one) => one[0] === 'm') };
const isOf = (one, piece) => whose(one) === piece || (LAST[piece]?.includes(whose(one)) ?? false);
// Pictures that are not there are brought by the proof and not by a look.
const wants = (one, what) => one.open.some((said) => said.startsWith(what) && !said.startsWith('seen: no pictures'));
if (key === '--map') { console.log(JSON.stringify(Object.fromEntries(lines.map((one) => [one.id, whose(one)])))); process.exit(0); } // for other tools
if (!key) {
    const rows = new Map();
    for (const one of lines) {
        const piece = whose(one), row = rows.get(piece) ?? { lines: 0, words: 0, look: 0, proof: 0, judge: 0, open: 0 };
        row.lines += 1; row.open += one.open.length ? 1 : 0; row.words += wants(one, 'rethought') || wants(one, 'question') || wants(one, 'with') ? 1 : 0;
        row.look += wants(one, 'seen') ? 1 : 0; row.judge += wants(one, 'judged') ? 1 : 0; row.proof += wants(one, 'whole') || wants(one, 'works') ? 1 : 0; rows.set(piece, row);
    }
    console.log('piece  lines  open  want words  a look  a proof  a judge');
    for (const [piece, r] of [...rows].sort((a, b) => ORDER.indexOf(a[0]) - ORDER.indexOf(b[0]))) console.log(`${piece.padEnd(6)} ${String(r.lines).padStart(5)} ${String(r.open).padStart(5)} ${String(r.words).padStart(11)} ${String(r.look).padStart(7)} ${String(r.proof).padStart(8)} ${String(r.judge).padStart(8)}`);
    if (without.length) console.log(`pages that no sheet names: ${without.join('  ')}`);
    process.exit(0);
}
const own = lines.filter((one) => isOf(one, key) && (wants(one, 'rethought') || wants(one, 'seen') || wants(one, 'judged') || flags.includes('--all')));
if (flags.includes('--words')) {
    const some = own.filter((one) => wants(one, 'rethought')), by = {};
    for (const one of some) (by[one.center] ??= {})[one.id] = isPage(one) ? { question: '', leads: '', why: '', with: Object.fromEntries(one.holds.map(({ id, met }) => [id, met === false ? ['', 'who opened it and how'] : ''])) } : '';
    for (const [centre, words] of Object.entries(by)) console.log(`// ${centre}\n${JSON.stringify(words, null, 1)}`);
    process.exit(0);
}
const files = new Map();
for (const one of own) { const at = (one.file ?? one.id).replace(/^backend\/resources\/js\/|^mobile\/lib\/(ui\/)?/, ''); files.set(at, [...(files.get(at) ?? []), one]); }
for (const [at, some] of [...files].sort((a, b) => a[0].localeCompare(b[0]))) {
    console.log(at);
    for (const one of some) console.log(`    ${one.id}${one.met === false ? '*' : ''}  wants ${['rethought', 'seen', 'judged'].filter((what) => wants(one, what)).map((what) => ({ rethought: 'words', seen: 'a look', judged: 'a judge' })[what]).join(', ')}${!isPage(one) && one.on?.length > 1 ? `  on ${one.on.length} pages` : ''}`);
}
console.log(`${own.length} lines of ${key} want words, a look or a judge`);
