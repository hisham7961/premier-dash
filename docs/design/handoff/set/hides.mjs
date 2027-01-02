#!/usr/bin/env node
// hides.mjs CENTER [PAGES] [--phone] [--words] [--all] : what the reasons of a centre hide that no longer stands on its page in any words. A reason is written by whoever built the page, and two of a
// hundred and twenty hid a true loss: this is what somebody else reads beside the release before. Run in the root of a tree, over the answers told.sh fetched. --all prints also what left a trace.
// For each line: `-` nothing like it stands on the page now, `~` it stands on another page of the centre alone, `/` the figure or the day stands there and what it is called does not, `?` a question to the
// server that is not asked. Under each page the reasons, with what they hide and why.
import { join } from 'node:path';
import { nothingFetched, read, walked } from './walked.mjs';

const TREE = process.env.TREE ?? process.cwd(), flags = process.argv.slice(2).filter((one) => one.startsWith('--')), [center, pattern = '.'] = process.argv.slice(2).filter((one) => !one.startsWith('--'));
const isPhone = flags.includes('--phone'), phone = isPhone ? '-phone' : '', wanted = new RegExp(pattern);
const { comparedAll, knownIn } = await import(join(TREE, 'tools/screens/compare.mjs'));
const { flat, place, poolOf } = await import(join(TREE, 'tools/screens/tour/compared.mjs'));
const brought = walked({ center, isPhone, isWords: flags.includes('--words') }), names = new Set([...brought.pages.keys()].filter((name) => wanted.test(name)));
if (names.size === 0) nothingFetched(center, pattern, phone);
const after = brought.after().map(read), before = brought.before((name) => names.has(name)).map(read);

/** What a page says now over all its windows, by language: its figures, its addresses, its words, and the names of what can be pressed. */
const now = new Map();
const DAY = /\b\d{4}-\d{2}-\d{2}\b/g;
const digits = (text) => [...(String(text ?? '').match(DAY) ?? []), ...numbers(String(text ?? '').replace(DAY, ' '))];
const numbers = (text) => text.replace(/[\u0660-\u0669]/g, (one) => one.charCodeAt(0) - 0x660).match(/\d[\d,.]*/g)?.map((one) => one.replace(/,/g, '').replace(/\.0*$|\.$/, '')) ?? [];
const open = (key) => now.get(key) ?? now.set(key, { figures: new Set(), links: new Set(), words: new Set(), acts: new Set(), lines: new Set() }).get(key);
for (const one of after) for (const key of [`${one.name} ${one.language}`, `* ${one.language}`]) {
    const its = open(key);
    for (const thing of poolOf(one)) {
        for (const text of [thing.v, thing.n, thing.in, ...(thing.also ?? [])]) { for (const n of digits(text)) its.figures.add(n); for (const word of flat(text).split(' ')) its.words.add(word); }
        if (thing.kind === 'link') its.links.add(place(thing.to).split('?')[0]);
        if (['link', 'act', 'choice', 'field'].includes(thing.kind)) its.acts.add(flat(thing.n));
        its.lines.add(flat(thing.n));
    }
}
const bare = (word) => word.replace(/^(?:وال|بال|لل|ال|و|ب|ل)(?=\p{L}{3})/u, '').replace(/(?:ات|ين|ون|ية|ها|هم|ه|ة|s|ed|ing)$/u, '');
const heard = new Map([...now].map(([key, its]) => [key, new Set([...its.words].map(bare))]));

/** What of it stands there: the same figure under nearly the same name, the same address, or more than half of its words. */
function traceOf(one, key) {
    const its = now.get(key), ear = heard.get(key), thing = one.of ?? {};
    if (!its) return null;
    if (one.kind === 'link') return its.links.has(place(thing.to ?? '').split('?')[0]) ? '=' : null;
    if (one.kind === 'figure') { const all = digits(thing.v); return all.length === 0 || !all.every((n) => its.figures.has(n)) ? null : nearly(thing.n, ear) ? '=' : '/'; }

    return nearly(thing.n ?? one.what, ear) ? '=' : null;
}
function nearly(text, ear) {
    const words = [...new Set(flat(text).split(' ').filter((word) => word.length > 2).map(bare))];

    return words.length === 0 || words.filter((word) => ear.has(word)).length / words.length > (words.length < 3 ? 0.99 : 0.6);
}

const byPage = new Map(); let hidden = 0, bareOnes = 0;
for (const page of comparedAll(before, after, { ...knownIn(join(TREE, 'docs/design/coverage/known')), fits: ({ name }) => names.has(name) })) {
    for (const one of page.told ?? []) {
        if (!['gone', 'changed', 'less', 'asks'].includes(one.found) || (one.found === 'asks' && ['added', 'later'].includes(one.kind))) continue;
        hidden += 1;
        const sign = one.found === 'asks' ? '?' : traceOf(one, `${page.page} ${page.language}`) ?? (traceOf(one, `* ${page.language}`) ? '~' : '-');
        if (sign === '=' && !flags.includes('--all')) continue;
        bareOnes += 1;
        const at = byPage.get(page.page) ?? byPage.set(page.page, new Map()).get(page.page), why = at.get(one.why) ?? at.set(one.why, new Map()).get(one.why);
        const line = `${sign} ${one.found} ${one.kind}: ${String(one.what).slice(0, 260)}${one.by?.length ? ` «after ${[one.by].flat().join(' > ').slice(0, 90)}»` : ''}`;
        why.set(line, (why.get(line) ?? new Set()).add(`${page.language}-${page.width}`));
    }
}
console.log(`${center}${phone}: ${names.size} pages; ${hidden} lines lie behind a reason, ${bareOnes} of them left no trace on their page`);
const most = Number(process.env.N ?? 12);
for (const [page, reasons] of [...byPage].sort()) {
    console.log(`\n## ${page}: ${[...reasons.values()].reduce((sum, lines) => sum + lines.size, 0)}`);
    for (const [why, lines] of reasons) {
        console.log(`  because: ${why}`);
        for (const [line, where] of [...lines].slice(0, most)) console.log(`    ${line} || ${[...where].slice(0, 2).join(' ')}`);
        if (lines.size > most) console.log(`    … and ${lines.size - most} more`);
    }
}
