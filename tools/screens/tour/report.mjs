/*
 * What was found, once for whoever mends it and once for a machine.
 *
 * `faults.json` has every fault of every opening. `faults.md` says each once, under the file it is
 * thought to be in, with where it was seen: twenty pages that share a component share a line.
 *
 * What somebody looked at and found right as it is stands in `known.json`, each with why. It is told
 * at the end, and is no fault.
 */
import { readFileSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';

/** What each kind of fault is, in the order in which they matter to a reader. */
export const KINDS = {
    closed: 'A page that was not opened',
    broken: 'A page that broke',
    answer: 'An answer of the server that refused or failed',
    waits: 'A page that went on waiting',
    state: 'A page that says something else than what is so',
    link: 'A link that leads nowhere, or to a closed door',
    nothing: 'Nothing, where something was to be said',
    dictionary: 'A word that is in no dictionary',
    language: 'Words in the other language',
    code: 'A code where a person reads',
    blank: 'A sentence with an empty place in it',
    markup: 'Markup where a person reads',
    time: 'A day or a time as a machine writes it',
    digits: 'Digits that are not the Western ones',
    plural: 'A number and a noun that do not agree',
    width: 'A page wider than its window',
    cut: 'Words that cannot be read where they stand',
    contrast: 'Text too faint to read',
    name: 'A part without a name',
    keyboard: 'What no key opens',
    hand: 'Too small for a finger',
    heading: 'The heading of the page',
    theme: 'The theme',
    picture: 'A picture that is not there',
    dead: 'A button that does nothing',
    title: 'The title of the window',
    style: 'How it is written',
};

const KNOWN = JSON.parse(readFileSync(new URL('./known.json', import.meta.url), 'utf8')).map((one) => ({ ...one, what: new RegExp(one.what, 'u') }));

/** Why what was found is right as it is, or null where nobody has said so. */
export const whyRight = ({ kind, what, file }) => KNOWN.find((one) => one.kinds.includes(kind) && (file ?? '').endsWith(one.file) && one.what.test(what))?.why ?? null;

/** From how many points on a page is told to be long. */
const LONG = { desktop: 4000, phone: 8000 };

/** The kinds whose fault is in how something is drawn or written, whatever it says. */
const SAYS_WHICH = ['width', 'contrast', 'keyboard', 'hand', 'cut', 'time', 'code', 'digits', 'style', 'plural'];

/** The same fault on two pages: figures, days and names differ, and it is one fault still. */
export const alike = ({ kind, what, file, at }) => {
    const said = SAYS_WHICH.includes(kind) ? what.replace(/"[^"]*"/g, '"…"').replace(/[\d.]+px|\d+ by \d+ (?:pixels|points)|[\d.]+ points/, '') : kind === 'answer' ? what.replace(/\/\d+(?=\/|\?|:| )/g, '/1').replace(/\?[^:]*/, '') : what;

    return JSON.stringify([kind, said, file, ['answer', 'closed', 'language', 'dictionary', 'link'].includes(kind) ? null : at?.split(' > ').at(-1).replace(/\.[\w-]+--[\w-]+/g, '')]);
};

/** Where a fault was seen, of all that was looked at: nothing where it is everywhere, `ar, phone` where it is not. */
function narrowed(found, corners) {
    const parts = ['language', 'theme', 'width'].map((part) => ({ seen: new Set(found.map((fault) => fault[part])), of: new Set(corners.map((corner) => corner[part])) }));

    // What does not hang on the theme was looked for in one of them and has none.
    return parts.filter(({ seen, of }) => !seen.has(null) && seen.size < of.size).map(({ seen }) => [...seen].join(' and ')).join(', ') || null;
}

/** Each fault once, with where it was seen, those on the most pages first. */
export function gathered(faults) {
    const groups = new Map();
    for (const fault of faults) {
        const key = alike(fault);
        if (!groups.has(key)) groups.set(key, { ...fault, found: [] });
        groups.get(key).found.push(fault);
    }
    const order = Object.keys(KINDS);

    return [...groups.values()].sort((a, b) => order.indexOf(a.kind) - order.indexOf(b.kind)
        || new Set(b.found.map(({ address }) => address)).size - new Set(a.found.map(({ address }) => address)).size);
}

/** Writes the two files, and hands back what is a fault: each once, with every place it was `found` at. */
export function write(folder, { faults: found, views, pageless = [], awaited = [], corners, minutes, command, cut = false }) {
    const faults = found.filter((fault) => whyRight(fault) === null);
    const right = Map.groupBy(found.filter((fault) => !faults.includes(fault)), (fault) => `${whyRight(fault)}\n${fault.file}`);
    const groups = gathered(faults);
    const files = new Map();
    for (const group of groups) {
        const file = group.file ?? (group.kind === 'closed' ? 'Pages that were not opened' : 'No file is known');
        if (!files.has(file)) files.set(file, []);
        files.get(file).push(group);
    }

    const readers = [...new Set(views.map(({ reader }) => reader))];
    const pages = new Set(views.filter(({ opened }) => opened).map(({ page }) => page));
    const called = corners.map(({ language, theme, width }) => [language, theme, width].join('-'));
    const lines = [
        '# What a machine found on the pages', '',
        `\`${command}\``, '',
        `${pages.size} pages were opened at ${new Set(views.map(({ address }) => address)).size} addresses, ${views.length} times in all, as ${readers.join(', ')}, in ${called.join(', ')}, in ${minutes} minutes.`,
        ...(cut ? ['The tour was stopped before its end: what is missing here was not looked at.'] : []),
        faults.length === 0 ? 'Nothing was found.' : `${groups.length} different faults, seen ${faults.length} times. Each is under the file it is thought to be in.`, '',
        ...(faults.length === 0 ? [] : ['| What | Different | Seen |', '| --- | ---: | ---: |', ...Object.entries(KINDS).map(([kind, called]) => {
            const mine = groups.filter((group) => group.kind === kind);
            return mine.length === 0 ? null : `| ${called} | ${mine.length} | ${mine.reduce((sum, { found }) => sum + found.length, 0)} |`;
        }).filter(Boolean), '']),
    ];

    for (const [file, mine] of [...files].sort(([, a], [, b]) => b.length - a.length)) {
        lines.push(`## ${file}`, '');
        for (const { kind, what, at, found } of mine) {
            const addresses = [...new Set(found.map(({ address }) => address))];
            const where = [
                addresses.slice(0, 3).map((address) => `\`${address}\``).join(', ') + (addresses.length > 3 ? ` and ${addresses.length - 3} more` : ''),
                readers.length > 1 ? `as ${[...new Set(found.map(({ reader }) => reader))].join(', ')}` : null,
                narrowed(found, corners),
                [...new Set(found.map(({ state }) => state))].filter((state) => state && state !== 'ordinary').join(', ') || null,
                found.find(({ pressed }) => pressed)?.pressed ? `after pressing "${found.find(({ pressed }) => pressed).pressed}"` : null,
            ].filter(Boolean).join('; ');
            lines.push(`- **${kind}** ${what.replaceAll('|', '\\|')}${at ? ` at \`${at}\`` : ''}. ${where}`);
        }
        lines.push('');
    }

    const long = [...Map.groupBy(views.filter(({ tall, width }) => tall > (LONG[width] ?? LONG.phone)), ({ page, width }) => `${page} ${width}`).values()]
        .map((mine) => mine.reduce((most, one) => (one.tall > most.tall ? one : most))).sort((a, b) => b.tall - a.tall);
    if (long.length > 0) {
        lines.push('## The longest pages', '', `Above ${LONG.desktop} points at a desk and ${LONG.phone} on a phone, which is no fault by itself.`, '');
        for (const { address, width, tall, from } of long) lines.push(`- ${tall} at \`${address}\`${width ? `, ${width}` : ''}${from && width === null ? `, after pressing "${from}"` : ''}`);
        lines.push('');
    }
    if (right.size > 0) {
        lines.push('## Looked at before, and right as it is', '');
        for (const [key, mine] of right) lines.push(`- ${key.split('\n')[0]} \`${key.split('\n')[1]}\`, ${mine.length === 1 ? 'once' : `${mine.length} times`}.`);
        lines.push('');
    }
    if (awaited.length > 0) lines.push('## Pages of the workforce center the app is still to be given', '', ...awaited.map(([page, addresses]) => `- \`${page}\`, ${addresses.length === 1 ? 'one address' : `${addresses.length} addresses`} of the web: \`${addresses[0]}\``), '');
    if (pageless.length > 0) lines.push('## Addresses the app has no page for', '', pageless.map((address) => `\`${address}\``).join(', '), '');

    writeFileSync(join(folder, 'faults.md'), lines.join('\n'));
    writeFileSync(join(folder, 'faults.json'), `${JSON.stringify({ command, corners: called, minutes, whole: !cut, pageless, awaited, views, faults, right: [...right.values()].flat() }, null, 1)}\n`);

    return groups;
}
