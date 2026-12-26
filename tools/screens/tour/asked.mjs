/*
 * What a tour was asked for, read the same way for the browser and for the phone.
 */
import { mkdirSync, readFileSync } from 'node:fs';
import { join, resolve } from 'node:path';

/** Those who read the application differently: who may do everything, who may do little, who may only sell, who runs the platform and is no owner, who is let in from outside, and who has nothing recorded yet. */
const READERS = [
    'owner', 'reader', 'few', 'administrator', 'adviser', 'newcomer',
    // In the AI Workforce Center: who leads one department, a colleague who only reads, who holds one company of the group, and who has no right to it.
    'workforce_manager', 'workforce_colleague', 'workforce_half', 'workforce_without',
];
const HELD_BACK = ['loading', 'error', 'forbidden', 'offline'];

export const stop = (why) => { console.error(why); process.exit(2); };

/**
 * @param {string[]} sizes every width there is; the first two are looked at unless others are asked for
 * @param {number} most how many are at work at once unless another number is asked for
 */
export function asked(sizes, most = 4) {
    const flags = Object.fromEntries(process.argv.slice(2).map((one) => /^--([\w-]+)(?:=(.*))?$/s.exec(one)?.slice(1)).filter(Boolean).map(([key, value]) => [key, value ?? true]));
    const listed = (key, otherwise) => (typeof flags[key] === 'string' ? flags[key].split(',').filter(Boolean) : otherwise);

    const corners = listed('corners', listed('languages', ['ar', 'en']).flatMap((language) => listed('widths', sizes.slice(0, 2)).flatMap((width) => listed('themes', ['light', 'dark']).map((theme) => [language, theme, width].join('-')))))
        .map((corner) => { const [language, theme, width] = corner.split('-'); return ['ar', 'en'].includes(language) && ['light', 'dark'].includes(theme) && sizes.includes(width) ? { language, theme, width } : stop(`There is no corner "${corner}".`); });
    const states = listed('states', []);
    for (const state of states) if (!HELD_BACK.includes(state)) stop(`There is no state "${state}": ${HELD_BACK.join(', ')}.`);

    const file = process.env.SHOT_TOKENS ? resolve(process.env.SHOT_TOKENS) : stop('SHOT_TOKENS names no file of tokens: tools/screens/demo/legal.php writes one.');
    const tokens = JSON.parse(readFileSync(file, 'utf8'));
    const people = Object.keys(tokens).filter((key) => typeof tokens[key] === 'string');
    const readers = flags.as === 'all' ? READERS.filter((one) => people.includes(one)) : listed('as', ['owner']);
    for (const reader of readers) if (reader !== 'guest' && !people.includes(reader)) stop(`The file of tokens has nobody called ${reader}: ${people.join(', ')}.`);

    // Which offices of the AI Workforce Center its pages are opened in, by the names the file gives them.
    const known = tokens.offices ?? {};
    const named = flags.offices === 'all' ? Object.keys(known) : listed('offices', Object.keys(known).slice(0, 1));
    for (const office of named) if (known[office] === undefined) stop(`The file of tokens has no office called ${office}: ${Object.keys(known).join(', ')}.`);

    const only = typeof flags.only === 'string' ? new RegExp(flags.only) : null;
    const out = resolve(process.env.SHOT_DIR ?? join(process.cwd(), 'tour-report'));
    mkdirSync(join(out, 'pictures'), { recursive: true });

    return {
        flags, corners, states, file, tokens, people, readers, only, out, offices: named.map((office) => known[office]),
        records: Number(flags.records ?? 2),
        workers: Number(flags.workers ?? most),
        base: flags.serve ? `http://127.0.0.1:${flags.serve}` : (process.env.SHOT_BASE ?? 'http://127.0.0.1:8099').replace(/\/+$/, ''),
        fits: ({ name, address }) => only === null || only.test(address ?? '') || only.test(name),
    };
}
