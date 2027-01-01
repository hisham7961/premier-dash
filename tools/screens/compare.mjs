/**
 * Hold what the pages say and do beside what they said and did in another release.
 *
 *   node tools/screens/compare.mjs BEFORE AFTER [--only=REGEX] [--out=FOLDER] [--reasons=FOLDER] [--all]
 *
 * BEFORE and AFTER are folders that `tour.mjs --says` or `tour-phone.mjs --says` wrote, or `kept` for what
 * `docs/design/coverage/before` holds of the release before the redesign. Written are `whole.md`, one part a
 * page, for whoever designs it, and `whole.json` for a machine. It ends with 0 where every page is whole, with 1
 * where something is missing and nobody wrote down why, and with 2 where nothing could be compared.
 *
 * What is missing on purpose stands in `docs/design/coverage/known/<center>.json`: `renamed` for a name that is
 * another one now, `reasons` for a thing that is not there any more. Each has a `why`.
 *
 *   --only=REGEX   pages whose address or name fits
 *   --all          list what is new and what lies behind a press now as well, and every page that is whole
 */
import { existsSync, mkdirSync, readdirSync, readFileSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { asFirstScoped, asInTheOther, compared, explained, flat, formsOf, lost, patternOf, place, poolOf } from './tour/compared.mjs';
import { keptBefore, toldIn } from './tour/kept.mjs';

const KNOWN = fileURLToPath(new URL('../../docs/design/coverage/known', import.meta.url));

/** The names and reasons somebody wrote down, of every center. */
export function knownIn(folder = KNOWN) {
    const files = existsSync(folder) ? readdirSync(folder).filter((name) => name.endsWith('.json')) : [];
    const all = files.map((name) => ({ name, ...JSON.parse(readFileSync(join(folder, name), 'utf8')) }));
    for (const { name, renamed = [], reasons = [], faults = [] } of all) for (const one of [...renamed, ...reasons, ...faults]) if (!one.why || one.why.length < 12) throw new Error(`${name}: every name and every reason says why: ${JSON.stringify(one)}`);
    for (const { name, faults = [] } of all) for (const one of faults) if (!OF_WORDS.includes(one.kind) || !one.page || !one.what) throw new Error(`${name}: a reason for a fault names its page, its words and one of the kinds ${OF_WORDS.join(', ')}: ${JSON.stringify(one)}`);

    return { renamed: all.flatMap(({ renamed = [] }) => renamed), reasons: all.flatMap(({ reasons = [] }) => reasons), faults: all.flatMap(({ faults = [] }) => faults), tongues: tonguesIn(join(folder, '../../../../mobile/lib/l10n')) };
}

/**
 * What the app says in both languages, as `asInTheOther` asks for it: `words` the English texts, each with the Arabic ones that stand for it,
 * `back` the other way, `others` every Arabic text. Null where the folder is not there.
 */
export function tonguesIn(folder) {
    if (!existsSync(folder)) return null;
    const said = { en: new Map(), ar: new Map() };
    for (const file of readdirSync(folder, { recursive: true }).filter((name) => name.endsWith('.dart'))) {
        let tongue = null;
        for (const [, map, key, text] of readFileSync(join(folder, file), 'utf8').matchAll(/^(?:const|final)[^\n]*?(?:_|[a-z\d])(en|ar|En|Ar)\b[^\n]*\{$|^ {2}'([\w.-]+)':\s*((?:'(?:[^'\\]|\\.)*'\s*)+),$/gm)) {
            if (map) tongue = map.toLowerCase();
            else if (tongue) said[tongue].set(key, flat([...text.matchAll(/'((?:[^'\\]|\\.)*)'/g)].map(([, part]) => part).join('').replace(/\\(.)/g, '$1').replace(/\{\w+\}/g, ' ')));
        }
    }
    const pairs = (from, to) => { const all = new Map(); for (const [key, text] of from) if (text !== '' && to.get(key)) all.set(text, (all.get(text) ?? new Set()).add(to.get(key))); return all; };

    return { words: pairs(said.en, said.ar), back: pairs(said.ar, said.en), others: new Set(said.ar.values()) };
}

/**
 * The kinds of faults that are about words alone. What the server wrote or somebody typed can stand in the other
 * language or look like a code, and no page may change it: `"faults": [{ "page", "kind", "what", "why" }]` says so.
 * What cannot be read, pressed, reached or opened is mended, and has no reason.
 */
const OF_WORDS = ['language', 'code', 'plural', 'blank', 'time', 'style', 'state'];

/** The reason a fault of a page has, or null. */
export const reasonFor = (page, { kind, what }, faults) => faults.find((one) => one.kind === kind && patternOf(one.page).test(page) && patternOf(one.what).test(what)) ?? null;

/**
 * What was found, less what somebody gave a reason for. A reason may be held to one part of the page: `"under": "^Figures "` speaks of what
 * stood under that heading and of nothing else, so that a wide pattern for a list of many names hides no other loss.
 */
export function explainedHere(found, page, reasons) {
    let { open, told } = explained(found, page, reasons.filter(({ under }) => !under));
    for (const { under, ...reason } of reasons.filter((one) => one.under)) {
        const isUnder = (one) => patternOf(under).test(one.in ?? '');
        const there = explained(Object.fromEntries(Object.entries(open).map(([kind, all]) => [kind, all.filter(isUnder)])), page, [reason]);
        open = Object.fromEntries(Object.entries(open).map(([kind, all]) => [kind, all.filter((one) => !isUnder(one) || there.open[kind].includes(one))]));
        told = [...told, ...there.told];
    }

    return { open, told };
}

/** The sentences of a text, or none where it is one alone or a part of it is too short to be known by itself. */
export function sentencesOf(text) {
    const all = (text ?? '').split(/(?<=[.؟?!])[\u2066-\u2069]*\s+/u).filter((one) => flat(one) !== '');

    return all.length > 1 && all.every((one) => flat(one).split(' ').length > 2) ? all : [];
}

/**
 * Two sentences that stood in one line may stand now as a heading and the line beneath it. Each is looked for by itself, in the same way as
 * the line was, and the line is told where every one of them is said: one that went keeps it open.
 */
function saidInParts({ open, told }, look) {
    const lines = open.gone.filter(({ kind, of }) => ['word', 'note'].includes(kind) && sentencesOf(of?.n).length > 0);
    if (lines.length === 0) return { open, told };
    const missing = new Set(look(lines.flatMap(({ of }) => sentencesOf(of.n).map((n) => ({ ...of, n })))).gone.map(({ of }) => of.n));
    const isSaid = new Set(lines.filter(({ of }) => sentencesOf(of.n).every((one) => !missing.has(one))));

    return { open: { ...open, gone: open.gone.filter((one) => !isSaid.has(one)) }, told: [...told, ...[...isSaid].map((one) => ({ ...one, found: 'gone', why: 'Each of its sentences is said, apart from the other.' }))] };
}

const keyOf = (one) => [one.reader, one.language, one.width, one.address].join(' ');

/** Every page of a run beside itself in another. */
export function comparedAll(wasTold, isTold, { renamed = [], reasons = [], fits = () => true, tongues = null } = {}) {
    const [before, after] = [wasTold.map((one) => asFirstScoped(one)), isTold.map((one) => asFirstScoped(one, { isHeld: true }))];
    const now = new Map(after.map((one) => [keyOf(one), one]));
    const windowOf = ({ reader, language, width }) => `${reader} ${language} ${width}`;
    // What stands round every page is held once for each reader and window, and belongs to every page after.
    const around = new Map([...Map.groupBy(after, windowOf)].map(([key, all]) => [key, poolOf({ things: [], presses: all.flatMap(({ things = [], presses = [] }) => [{ path: null, things: things.filter(({ part }) => part === 'frame') }, ...presses.filter(({ frame }) => frame)]) })]));
    const asksAround = new Map([...Map.groupBy(after, windowOf)].map(([key, all]) => [key, all.flatMap(({ presses = [] }) => presses.filter(({ frame }) => frame).flatMap(({ asks }) => asks))]));
    const where = new Map();
    for (const one of after) for (const thing of poolOf(one)) {
        const key = `${thing.kind} ${thing.kind === 'figure' ? thing.v : thing.kind === 'link' ? place(thing.to) : ''} ${thing.kind === 'link' ? '' : flat(thing.n)}`;
        if (!where.has(key)) where.set(key, new Set());
        where.get(key).add(one.address);
    }
    const elsewhere = (thing, address) => [...where.get(`${thing.kind} ${thing.kind === 'figure' ? thing.v : thing.kind === 'link' ? place(thing.to) : ''} ${thing.kind === 'link' ? '' : flat(thing.n)}`) ?? []].find((one) => one !== address) ?? null;

    const forms = new Map([...Map.groupBy(after, windowOf)].map(([key, all]) => [key, formsOf(all)]));
    const pages = [];
    for (const one of before.filter((each) => each.things && fits(each))) {
        const other = now.get(keyOf(one));
        const beside = (was) => compared(was, other?.things ? other : null, { renamed, around: around.get(windowOf(one)) ?? [], forms: forms.get(windowOf(one)), asks: asksAround.get(windowOf(one)), elsewhere: (thing) => elsewhere(thing, one.address) });
        const { open, told } = saidInParts(explainedHere(beside(one), one.name, reasons), (things) => beside({ ...one, things, presses: [], asks: [] }));
        pages.push({ page: one.name, address: one.address, reader: one.reader, language: one.language, width: one.width, whole: lost(open) === 0, ...open, told, said: one.things.length + one.presses.reduce((sum, { things }) => sum + things.length, 0), ...(one.left || other?.left ? { left: Math.max(one.left ?? 0, other?.left ?? 0) } : {}) });
    }
    // A page that was gone through in both languages is asked once for what it lost: the first is Arabic, which the app is read in.
    const was = new Map(before.map((one) => [keyOf(one), one]));
    for (const page of tongues === null ? [] : pages.filter(({ language, whole }) => language === 'en' && !whole)) {
        const [here, there] = [page, { ...page, language: 'ar' }].map(keyOf), other = pages.find((one) => keyOf(one) === there);
        // The dictionary is the app's, and so are the pages it is asked about.
        if (!other || ![was.get(here), was.get(there), now.get(here), now.get(there)].every((one) => one?.things && one.file?.startsWith('mobile/'))) continue;
        const { open, told } = asInTheOther(Object.fromEntries(['gone', 'changed', 'less', 'hidden', 'added', 'asks'].map((kind) => [kind, page[kind]])), { open: { gone: other.gone, changed: other.changed, less: other.less, asks: other.asks }, told: other.told }, { was: was.get(here), is: now.get(here), otherWas: was.get(there), otherIs: now.get(there) }, tongues);
        Object.assign(page, open, { told: [...page.told, ...told], whole: lost(open) === 0 });
    }
    for (const [key, all] of Map.groupBy(before.filter((each) => each.things && fits(each)), windowOf)) {
        const mine = all.flatMap(({ things, presses }) => [{ path: null, things: things.filter(({ part }) => part === 'frame') }, ...presses.filter(({ frame }) => frame)]);
        const others = after.filter((each) => windowOf(each) === key && each.things);
        if (others.length === 0) continue;
        const unique = (presses) => { const seen = new Set(); return presses.map((press) => ({ ...press, frame: true, asks: press.asks ?? [], things: press.things.filter((thing) => { const at = `${thing.kind} ${thing.v ?? thing.to ?? thing.role ?? ''} ${thing.n}`; if (seen.has(at)) return false; seen.add(at); return true; }) })); };
        const theirs = others.flatMap(({ things, presses }) => [{ path: null, things: things.filter(({ part }) => part === 'frame') }, ...presses.filter(({ frame }) => frame)]);
        const found = compared({ address: 'frame', things: [], presses: unique(mine), asks: [] }, { address: 'frame', things: [], presses: unique(theirs), asks: [], rounds: [] }, { renamed, elsewhere, frame: true });
        const { open, told } = explainedHere(found, 'frame', reasons);
        const [reader, language, width] = key.split(' ');
        pages.push({ page: 'frame', address: 'round every page', reader, language, width, whole: lost(open) === 0, ...open, told, said: mine.length });
    }

    return pages;
}

/** The same, for a person. */
export function written(pages, { all = false } = {}) {
    // On the way to these the walk opens others, which it only looks at: whoever keeps what it took down has to know which were asked for.
    const asked = [...new Set(pages.map(({ page }) => page))].filter((one) => one !== 'frame').sort();
    const lines = ['# What the pages say and do, before and after', '', `${pages.length} pages, ${pages.filter(({ whole }) => whole).length} of them whole.`, '', `Asked for: ${asked.join(' ')}`, ''];
    const told = new Map();
    for (const page of pages.filter(({ whole }) => !whole || all)) {
        const here = `${page.address} (${page.reader}, ${page.language}, ${page.width})`;
        // What is missing in every window is written out in the first of them.
        const fresh = (some) => {
            const first = Map.groupBy(some, (one) => { const key = [page.address, one.kind, one.what, one.by].join(' '); if (!told.has(key)) told.set(key, here); return told.get(key); });
            return [first.get(here) ?? [], [...first].filter(([where]) => where !== here).map(([where, those]) => `and ${those.length} that ${those.length === 1 ? 'is' : 'are'} missing at ${where} as well`)];
        };
        lines.push(`## ${page.page}: ${page.address} (${page.reader}, ${page.language}, ${page.width})${page.whole ? ', whole' : ''}`, '');
        const list = (title, some, say, count = some.length) => { if (some.length > 0) lines.push(`**${title}** (${count})`, '', ...some.slice(0, 80).map((one) => `- ${say(one)}`), ...(some.length > 80 ? [`- and ${some.length - 80} more`] : []), ''); };
        // A column of figures under one name is one thing to look for.
        const gathered = (some) => [...Map.groupBy(some, (one) => { const [, name] = one.kind === 'figure' ? /^\S+(?: [A-Z]{3})? ("[^]*")$/.exec(one.what) ?? [] : []; return name === undefined ? one : [name, one.in, one.by].join(' '); }).values()]
            .flatMap((those) => (those.length < 4 ? those : [{ ...those[0], what: `${those.length} figures called ${those[0].what.replace(/^[^"]*/, '')}: ${those.slice(0, 3).map(({ what }) => what.replace(/ ".*$/s, '')).join(', ')} …` }]));
        const missing = (title, some, say) => { const [mine, others] = fresh(some); list(title, [...gathered(mine).map(say), ...others], (one) => one, some.length); };
        const by = (one) => (one.by ? `, after ${one.by.map((way) => `"${way}"`).join(', ')}` : '');
        missing('Gone', page.gone, (one) => `${one.kind}: ${one.what}${one.in ? `, under "${one.in}"` : ''}${by(one)}${one.now ? `; it is on ${one.now} now` : ''}`);
        missing('Changed', page.changed, (one) => `${one.kind}: ${one.what}${one.in ? `, under "${one.in}"` : ''}${by(one)}`);
        list('Fewer', page.less, (one) => `${one.kind}: ${one.what}, ${one.before} times before and ${one.after} now`);
        list('Asked of the server', page.asks.filter(({ kind }) => all || (kind !== 'added' && kind !== 'later')), (one) => `${one.kind}: ${one.what}${one.before === undefined ? '' : `, ${one.before} times before and ${one.after} now`}`);
        list('Behind a press now', all ? page.hidden : [], (one) => `${one.kind}: ${one.what}, behind ${one.behind.map((way) => `"${way}"`).join(', ')}`);
        list('New', all ? page.added : [], (one) => `${one.kind}: ${one.what}${by(one)}`);
        list('Gone or changed, and said why', page.told, (one) => `${one.kind}: ${one.what}: ${one.why}`);
        if (!all && page.hidden.length + page.added.length > 0) lines.push(`${page.hidden.length} things lie behind a press now, ${page.added.length} are new (--all lists them).`, '');
        if (page.left) lines.push(`${page.left} things could not be pressed in the time a page is given, so what they open was not compared.`, '');
    }

    return `${lines.join('\n').trimEnd()}\n`;
}

if (process.argv[1] && fileURLToPath(import.meta.url) === process.argv[1]) {
    const [flags, folders] = [Object.fromEntries(process.argv.slice(2).filter((one) => one.startsWith('--')).map((one) => { const [key, ...rest] = one.slice(2).split('='); return [key, rest.length > 0 ? rest.join('=') : true]; })), process.argv.slice(2).filter((one) => !one.startsWith('--'))];
    if (folders.length !== 2) { console.error('Two folders are asked for: what was said before, and what is said after.'); process.exit(2); }
    const [before, after] = folders.map((folder) => (folder === 'kept' ? keptBefore() : toldIn(folder)));
    const only = typeof flags.only === 'string' ? new RegExp(flags.only) : null;
    const pages = comparedAll(before, after, { ...knownIn(typeof flags.reasons === 'string' ? flags.reasons : KNOWN), fits: ({ address, name }) => !only || only.test(address) || only.test(name) });
    if (pages.length === 0) { console.error('No page is in both.'); process.exit(2); }
    const out = typeof flags.out === 'string' ? flags.out : folders[1] === 'kept' ? process.cwd() : folders[1];
    mkdirSync(out, { recursive: true });
    writeFileSync(join(out, 'whole.md'), written(pages, { all: Boolean(flags.all) }));
    writeFileSync(join(out, 'whole.json'), JSON.stringify(pages, null, 1));
    const sum = (kind) => pages.reduce((all, page) => all + page[kind].length, 0);
    console.log(`${pages.filter(({ whole }) => whole).length} of ${pages.length} pages are whole. Gone ${sum('gone')}, changed ${sum('changed')}, fewer ${sum('less')}, explained ${sum('told')}. ${join(out, 'whole.md')}`);
    process.exit(pages.every(({ whole }) => whole) ? 0 : 1);
}
