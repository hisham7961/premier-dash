#!/usr/bin/env node
// writes.mjs [CENTER [PAGES]] [--phone] [--words] [--now=FOLDER] : every save that a press sent in the release before and that no press sends in any walk fetched here (told.sh), numbers left out:
// a button that does nothing, a form that cannot be sent, or a press the walk did not come to. Each is pressed by hand or held by a test before a page is passed: a reason is not enough.
// --now names the `says` of a walk made on this machine, which is asked as well.
// What is there is looked for in everything that was fetched of this side (walked.mjs), for a save may be sent from a page of another centre; where nothing was fetched of the pages it is asked for, it says so and ends with 3.
import { readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import { nothingFetched, walked } from './walked.mjs';
const flags = process.argv.slice(2).filter((one) => one.startsWith('--')), [center, pattern = '.'] = process.argv.slice(2).filter((one) => !one.startsWith('--'));
const isPhone = flags.includes('--phone'), phone = isPhone ? '-phone' : '', wanted = new RegExp(pattern);
const more = flags.find((one) => one.startsWith('--now='))?.slice(6);
const bare = (text) => String(text ?? '').replace(/[\u2066-\u2069\u200e\u200f\u202a-\u202e]/g, '');
const kindOf = ({ method, to }) => `${method} ${to.split('?')[0].replace(/\/\d+(?=\/|$)/g, '/#')}`;
const isWrite = ({ method, to }) => method !== 'GET' && !/\/analytics\/query|\/locale$|\/context$/.test(to.split('?')[0]);
// Most of what was taken down sends nothing: it is looked through as text, and only what sends something is read.
const told = function* (paths) { for (const path of paths) { const text = readFileSync(path, 'utf8'); if (!/"method":"(?!GET")/.test(text)) continue; const one = JSON.parse(text); if (one.name && !one.look) yield one; } };
const now = new Set(), takeIn = (paths) => { for (const one of told(paths)) for (const { asks = [] } of [...(one.presses ?? []), one]) for (const ask of asks) if (isWrite(ask)) now.add(kindOf(ask)); };
const brought = walked({ isPhone, isWords: flags.includes('--words') });
takeIn(brought.after());
// The names of the pages that were walked on this machine: of each, whether it sends anything or not.
const here = new Set(), walkedHere = more ? readdirSync(more).filter((one) => one.endsWith('.json')).map((one) => join(more, one)) : [];
for (const path of walkedHere) here.add(JSON.parse(readFileSync(path, 'utf8')).name);
takeIn(walkedHere);
const isAsked = (name) => wanted.test(name) && (more ? here.has(name) : !center || brought.pages.get(name)?.of === center);
if (![...brought.pages.keys()].some(isAsked)) nothingFetched(center ?? 'any centre', pattern, phone);
const all = new Set(), gone = new Map();
for (const one of told(brought.before(isAsked))) {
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
