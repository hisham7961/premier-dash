#!/usr/bin/env node
// writes.mjs [CENTER [PAGES]] [--phone] [--words] [--now=FOLDER] : every save that a press sent in the release before and that no press sends in any walk fetched here (told.sh), numbers left out:
// a button that does nothing, a form that cannot be sent, or a press the walk did not come to. Each is pressed by hand or held by a test before a page is passed: a reason is not enough.
// --now names the `says` of a walk made on this machine, which is asked as well.
import { readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
const flags = process.argv.slice(2).filter((one) => one.startsWith('--')), [center, pattern = '.'] = process.argv.slice(2).filter((one) => !one.startsWith('--'));
const A = process.env.AWAY ?? `/tmp/premier-v4/tmp/design/${flags.includes('--words') ? 'words' : 'away'}`, phone = flags.includes('--phone') ? '-phone' : '', wanted = new RegExp(pattern);
const more = flags.find((one) => one.startsWith('--now='))?.slice(6);
const bare = (text) => String(text ?? '').replace(/[\u2066-\u2069\u200e\u200f\u202a-\u202e]/g, '');
const kindOf = ({ method, to }) => `${method} ${to.split('?')[0].replace(/\/\d+(?=\/|$)/g, '/#')}`;
const isWrite = ({ method, to }) => method !== 'GET' && !/\/analytics\/query|\/locale$|\/context$/.test(to.split('?')[0]);
const told = function* (folder) { for (const file of readdirSync(folder)) if (file.endsWith('.json')) { const one = JSON.parse(readFileSync(join(folder, file), 'utf8')); if (one.name && !one.look) yield one; } };
const now = new Set(), centers = new Map(), here = new Set();
const takeIn = (folder, of) => { for (const one of told(folder)) { if (!centers.has(one.name)) centers.set(one.name, of); if (of === '') here.add(one.name); for (const { asks = [] } of [...(one.presses ?? []), one]) for (const ask of asks) if (isWrite(ask)) now.add(kindOf(ask)); } };
for (const of of readdirSync(join(A, `after-design${phone}`))) takeIn(join(A, `after-design${phone}`, of, 'says'), of);
if (more) takeIn(more, '');
const all = new Set(), gone = new Map();
for (const one of told(join(A, `before${phone}/says`))) {
    const of = centers.get(one.name);
    if (of === undefined || !wanted.test(one.name) || (more ? !here.has(one.name) : center && of !== center)) continue;
    for (const press of one.presses ?? []) for (const ask of press.asks ?? []) {
        if (!isWrite(ask)) continue;
        all.add(kindOf(ask));
        if (now.has(kindOf(ask))) continue;
        const its = gone.get(kindOf(ask)) ?? gone.set(kindOf(ask), { pages: new Set(), by: new Set() }).get(kindOf(ask));
        its.pages.add(one.name); its.by.add((press.path ?? []).map(bare).join(' > ').slice(0, 160));
    }
}
console.log(`${all.size} kinds of saves before, ${gone.size} that no press sends now`);
for (const [kind, { pages, by }] of [...gone].sort((a, b) => [...a[1].pages][0].localeCompare([...b[1].pages][0]))) console.log(`${kind}\n     ${[...pages].join(', ')}: ${[...by].slice(0, 2).join(' | ')}`);
process.exitCode = gone.size > 0 ? 1 : 0;
