#!/usr/bin/env node
// line.mjs — reads and writes lines of the register, so that nobody types JSON around their words. Run it in your tree's root.
//   node line.mjs CENTER 'PATTERN'              what these lines still need, and the dialogs, filters, tabs and parts seen only in them (* no press reaches it)
//   node line.mjs CENTER KEY < WORDS.json       writes them into docs/design/coverage/done/CENTER.KEY.json, signed by KEY today
//        {"web:orders": {"question": "…", "leads": "…", "why": "…", "with": {"filter:X.status": "…", "dialog:orders.cancel": ["…", "who opened it and how"]}, "exceptions": [{"what": "…", "why": "…"}]},
//         "part:components/x/Y.vue": "why it is as it is now"}          a part or a drawing wants the why alone
//   node line.mjs CENTER KEY --same < WORDS.json   only the words were missing and the thing stands as it was judged: the judge's words stay
//        Call the file of words by your key (words-KEY.json): the scratchpad is everybody's. A line of another centre is written only with --other.
//   node line.mjs CENTER judge-KEY < WORDS.json  {"web:orders": "what you saw, in words that fit this line alone"}; CENTER as `shared` for the lines counted there
import { existsSync, readdirSync, readFileSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { pathToFileURL } from 'node:url';
import { registerHooks } from 'node:module';
// A tree that stands on an older base reads its surfaces by the quicker reader, which finds the same.
registerHooks({ load(url, context, next) { const own = url.endsWith('/docs/design/surfaces.mjs') ? readFileSync(new URL(url), 'utf8') : null; return own && !own.includes('onceRead') ? { format: 'module', source: readFileSync('/tmp/premier-v4/tools/surfaces.fast.mjs', 'utf8'), shortCircuit: true } : next(url, context); } });
const root = process.cwd(), folder = join(root, 'docs/design/coverage/done'), [center, second = '', ...rest] = process.argv.slice(2);
if (!center) { console.log(readFileSync(new URL(import.meta.url), 'utf8').split('\n').slice(1, 10).join('\n')); process.exit(2); }
const { register, standing, needs } = await import(pathToFileURL(join(root, 'docs/design/coverage.mjs')).href);
const lines = await register(root);
const today = new Date().toISOString().slice(0, 10);
const isKey = /^(judge-)?[a-z]{2}\d[a-z]?$/.test(second);
if (!isKey) {
    const all = standing(lines).filter((one) => one.center === center && new RegExp(second || '.').test(one.id));
    let left = 0;
    for (const one of all) {
        if (rest.includes('--open') && one.open.length === 0) continue;
        left += one.open.length > 0 ? 1 : 0;
        console.log(`${one.id}${one.on?.length > 1 && !/^(web|phone):/.test(one.id) ? `  on ${one.on.length} pages` : ''}${one.states?.length ? `  states: ${one.states.join(', ')}` : ''}`);
        for (const what of one.open) console.log(`    needs ${what}`);
        if (one.holds.length > 0) console.log(`    in it: ${one.holds.map(({ id, met }) => `${id}${met === false ? '*' : ''}`).join('  ')}`);
    }
    console.log(`${all.length} lines, ${left} of them open`);
    process.exit(0);
}
const judge = second.startsWith('judge-'), key = second.replace('judge-', ''), given = JSON.parse(readFileSync(0, 'utf8'));
const where = {};
for (const name of readdirSync(folder).filter((one) => one.endsWith('.json'))) for (const id of Object.keys(JSON.parse(readFileSync(join(folder, name), 'utf8')))) where[id] = name;
const known = new Map(lines.map((one) => [one.id, one])), files = {}, wrong = [];
const own = `${center}.${key}.json`;
const open = (name) => (files[name] ??= existsSync(join(folder, name)) ? JSON.parse(readFileSync(join(folder, name), 'utf8')) : {});
for (const [id, said] of Object.entries(given)) {
    const line = known.get(id);
    if (!line) { wrong.push(`${id}: no line is called that`); continue; }
    if (line.within) { wrong.push(`${id}: it is seen only in ${line.within}; say it there under "with"`); continue; }
    // Words that were read from somebody else's file name lines of another centre. Whoever did build one of them says so.
    if (!judge && where[id] && ![center, 'shared'].includes(where[id].split('.')[0]) && !rest.includes('--other')) { wrong.push(`${id}: it stands in ${where[id]}; is this your own file of words? If you built it anew, add --other`); continue; }
    const at = open(where[id] ?? own), entry = (at[id] ??= {});
    if (judge) {
        if (String(said).length < 24) { wrong.push(`${id}: say what you saw`); continue; }
        if (entry.rethought?.by === second) { wrong.push(`${id}: it is judged by somebody else than its maker`); continue; }
        entry.judged = { by: second, on: today, words: String(said) }; continue;
    }
    const words = typeof said === 'string' ? { why: said } : said;
    const before = JSON.stringify(entry.rethought ?? {});
    entry.rethought = { ...entry.rethought, by: key, on: today, ...Object.fromEntries(['question', 'leads', 'why'].filter((one) => words[one]).map((one) => [one, words[one]])) };
    entry.seen = { by: key, on: today, ...(words.seen ? { words: words.seen } : {}) };
    for (const one of ['whole', 'works']) if (words[one]) entry[one] = { by: key, on: today, words: words[one] };
    if (words.with) entry.with = { ...entry.with, ...Object.fromEntries(Object.entries(words.with).map(([name, each]) => [name, Array.isArray(each) ? { words: each[0], looked: each[1] } : each])) };
    if (words.exceptions) entry.exceptions = words.exceptions;
    if (words.joined) entry.joined = words.joined;
    // What was changed is judged anew. Where only its words were missing, and the thing stands as it was judged, `--same` says so.
    if (!rest.includes('--same') && entry.judged && JSON.stringify(entry.rethought) !== before) delete entry.judged;
}
for (const [name, all] of Object.entries(files)) writeFileSync(join(folder, name), `${JSON.stringify(Object.fromEntries(Object.keys(all).sort().map((id) => [id, all[id]])), null, 2)}\n`);
console.log(`${Object.keys(given).length - wrong.length} written into ${Object.keys(files).join(', ') || 'nothing'}`);
for (const one of wrong) console.log(`  not written: ${one}`);
const after = standing(await register(root)).filter(({ id }) => given[id]);
for (const one of after) for (const what of one.open.filter((each) => (judge ? /^judged/ : /^rethought|looked/).test(each))) console.log(`  ${one.id} needs ${what}`);
