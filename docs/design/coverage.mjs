/*
 * The register of the redesign: every surface there is, and what is proven of it.
 *
 *   node docs/design/coverage.mjs                 writes coverage/web.md, phone.md, parts.md, borrowed.md and register.json
 *   node docs/design/coverage.mjs --counts        how much there is of everything, and how much is done
 *   node docs/design/coverage.mjs --open legal    what is open in a center, and what each line still needs
 *   node docs/design/coverage.mjs --check         fails while a line is open, or closed without its proof
 *   node docs/design/coverage.mjs --borrowed=CENTER  which surfaces still have something of the directions not chosen (`borrowed.mjs`)
 *   node docs/design/coverage.mjs --found=FOLDER  takes in what a tour met (`tour.mjs --says`); `prove.mjs` does it for its center
 *   node docs/design/coverage.mjs --before=TREE   takes in which surfaces another release had
 *
 * The surfaces come out of the source (`surfaces.mjs`). What a press opens and what no press reached come from the
 * tour (`coverage/found/<center>.json`). People write `coverage/done/<center>.json`, a machine `coverage/proven/<center>.json`
 * (`tools/screens/prove.mjs`), so that nobody's word stands for a picture or a comparison that was not made.
 */
import { createHash } from 'node:crypto';
import { existsSync, mkdirSync, readdirSync, readFileSync, writeFileSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { BORROWED, borrowedIn } from './borrowed.mjs';
import { CENTERS, HERE, nameOf, papers, phone, web } from './surfaces.mjs';

const ROOT = resolve(HERE, '../..');
const HOME = join(HERE, 'coverage');

/* ── What is asked of a line ─────────────────────────────────────────────────────────────── */

export const CORNERS = {
    web: ['ar', 'en'].flatMap((language) => ['light', 'dark'].flatMap((theme) => ['desktop', 'narrow'].map((width) => `${language} ${theme} ${width}`))),
    phone: [...['ar', 'en'].flatMap((language) => ['light', 'dark'].map((theme) => `${language} ${theme} phone`)), 'ar light tablet', 'ar light large'],
};
/** The states a picture is made of by holding the answers back. The others are met in the world or written about. */
const HELD = ['loading', 'error', 'forbidden', 'offline'];
/** What a machine opens and proves by itself. Whatever is seen on pages is proven with them, and the rest a person says how they tried. */
const PROVEN = new Set(['page', 'screen']);
const isPart = ({ id }) => /^(part|phonepart):/.test(id);
const ISO = /^20\d\d-\d\d-\d\d$/;
/** So long is the shortest sentence that says something. */
const ENOUGH = 24;

const plain = (text) => String(text ?? '').toLowerCase().replace(/[^\p{L}\p{N}]+/gu, ' ').trim();
const isSigned = (one) => typeof one?.by === 'string' && one.by.trim() !== '' && ISO.test(one?.on ?? '');

/**
 * What a line still needs, in words. Nothing means that it is done.
 *
 * @param {object} line a surface that has a line of its own
 * @param {object} by `borrowed` what it has of the directions that were not chosen, `done` what people wrote for it, `proven` what the machine found, `hash` of its source now, `within` the
 *   surfaces that are seen only in it, `met` the names of those a press reached, `pages` what is proven of the pages it is on
 */
export function needs(line, { done = {}, proven = {}, hash = null, within = [], met = new Set(), pages = [], borrowed = [] } = {}) {
    if (line.gone) return done.joined?.into && String(done.joined.why ?? '').length >= ENOUGH ? [] : ['it was there before the redesign and is not there now: say in `joined` where it went and why'];
    const open = [];

    /*
     * The look the owner settled on 28 December at 21:43 takes in the best shapes of the other two directions: the current
     * of the money is drawn, a statement may be ruled like a ledger, a heading may say the finding, each where it serves its
     * page. So none of the three holds a line open by itself. They are still counted (`borrowed`, `coverage/borrowed.md`),
     * for whoever judges: one that serves the page stays, one that was merely left over goes back with the page.
     */

    const excused = (what) => (done.exceptions ?? []).some((one) => plain(one.what) === plain(what) && String(one.why ?? '').length >= ENOUGH);

    /* 1. Rethought: by whom, and in words that say something. */
    const { rethought } = done;
    if (!isSigned(rethought)) open.push('rethought: by whom and when');
    else {
        const asked = isPart(line) ? ['why'] : ['question', 'leads', 'why'];
        for (const one of asked) if (String(rethought[one] ?? '').length < (one === 'why' ? ENOUGH : 6)) open.push(`rethought: ${{ question: 'the question it answers', leads: 'what leads', why: 'what was moved, joined, folded or drawn, and why' }[one]}`);
    }

    /* 2. Seen: the pictures were made, and somebody looked at them. */
    if (!isSigned(done.seen)) open.push('seen: who looked at the pictures and when');
    if (PROVEN.has(line.kind)) {
        const made = new Set(proven.pictures ?? []);
        const corners = CORNERS[line.id.startsWith('web:') ? 'web' : 'phone'].filter((one) => !made.has(one) && !excused(one));
        if (corners.length > 0) open.push(`seen: no pictures of ${corners.length === CORNERS.web.length ? 'it' : corners.join(', ')}`);
        const states = (line.states ?? []).filter((one) => HELD.includes(one) && !(proven.states ?? []).includes(one) && !excused(one));
        if (states.length > 0) open.push(`seen: no pictures while ${states.join(', ')}`);
    }

    /* 3 and 4. Whole and working: the machine says it, and for what this source is now. */
    for (const one of ['whole', 'works']) {
        const is = proven[one];
        if (PROVEN.has(line.kind)) {
            if (!is) { if (!excused(one)) open.push(`${one}: not proven yet`); } else if (is.open > 0) open.push(`${one}: ${is.open} found and not explained`);
            else if (hash && is.of !== hash) open.push(`${one}: it was changed after it was proven`);
        } else if (line.on?.length > 0) {
            const those = pages.map((page) => page?.[one]).filter(Boolean);
            if (those.length === 0) open.push(`${one}: none of the ${line.on.length} pages it is on is proven`);
            else if (those.some((each) => each.open > 0)) open.push(`${one}: not on ${those.filter((each) => each.open > 0).length} of its pages`);
        } else if (!isSigned(done[one]) || String(done[one].words ?? '').length < ENOUGH) open.push(`${one}: by whom, when, and how it was tried`);
    }
    if (proven.clothes > 0 && !excused('old clothes')) open.push(`seen: ${proven.clothes} marks of the old clothes`);

    /* What is seen only in it is said in its line: each with words of its own, and with who opened it where no press of the machine did. */
    const said = done.with ?? {};
    const silent = within.filter(({ id }) => String(said[id]?.words ?? said[id] ?? '').length < 12);
    if (silent.length > 0) open.push(`rethought: ${silent.length} of its ${within.length} parts, dialogs and tabs are not spoken of: ${silent.slice(0, 4).map(({ id }) => id).join(', ')}${silent.length > 4 ? ' …' : ''}`);
    const unseen = within.filter(({ id, kind }) => kind !== 'part' && !met.has(id) && String(said[id]?.words ?? said[id] ?? '').length >= 12 && String(said[id]?.looked ?? '').length < 12);
    if (unseen.length > 0) open.push(`seen: ${unseen.length} that no press of the tour reached, say in \`looked\` who opened them and how: ${unseen.slice(0, 4).map(({ id }) => id).join(', ')}${unseen.length > 4 ? ' …' : ''}`);

    /* 5. Judged, by another. */
    if (!isSigned(done.judged) || String(done.judged.words ?? '').length < ENOUGH) open.push('judged: by whom, when, and what they saw');
    else if (plain(done.judged.by) === plain(rethought?.by)) open.push('judged: by the one who made it');

    for (const one of done.exceptions ?? []) if (String(one.why ?? '').length < ENOUGH) open.push(`an exception without its reason: ${one.what}`);

    return open;
}

/** Sentences that close many lines at once: one stands for at most three. */
export function repeated(done) {
    const where = new Map();
    for (const [id, one] of Object.entries(done)) {
        const said = [one.rethought?.why, one.rethought?.question, one.judged?.words, one.whole?.words, one.works?.words, ...Object.values(one.with ?? {}).map((each) => each?.words ?? each)];
        for (const text of new Set(said.map(plain).filter((words) => words.length >= 12))) where.set(text, [...(where.get(text) ?? []), id]);
    }

    return [...where].filter(([, ids]) => ids.length > 3).map(([text, ids]) => ({ text, ids }));
}

/* ── Read and written ────────────────────────────────────────────────────────────────────── */

const json = (file, or = {}) => (existsSync(file) ? JSON.parse(readFileSync(file, 'utf8')) : or);

/** Every file of a folder as one, and a name in two of them is a mistake that is said. */
export function together(folder) {
    const all = {};
    for (const name of existsSync(folder) ? readdirSync(folder).filter((one) => one.endsWith('.json')).sort() : []) for (const [id, one] of Object.entries(json(join(folder, name)))) {
        if (all[id]) throw new Error(`${id} stands in ${name} and in another file of ${folder}: a line lies in the file of its center.`);
        all[id] = one;
    }

    return all;
}

/** What the source of a page or a screen is now: itself, and what is seen nowhere else. */
export function hashes(lines) {
    const read = (file) => { for (const start of ['backend/resources/js/', 'mobile/lib/ui/', '']) if (existsSync(join(ROOT, start, file))) return readFileSync(join(ROOT, start, file), 'utf8'); return ''; };
    const texts = new Map();
    const text = (file) => { if (!texts.has(file)) texts.set(file, read(file)); return texts.get(file); };
    const inside = Map.groupBy(lines.filter(({ within }) => within), ({ within }) => within);

    return new Map(lines.filter(({ within, file }) => !within && file).map((line) => [line.id, createHash('sha256').update([...new Set([line.file, ...(inside.get(line.id) ?? []).map(({ file }) => file)])].sort().map(text).join('\n')).digest('hex').slice(0, 12)]));
}

/** Every surface of a tree in one list, with what the tour met. */
export async function register(root = ROOT, { found = together(join(HOME, 'found')), before = json(join(HOME, 'before/surfaces.json'), null) } = {}) {
    const [there, mobile] = [await web(root), phone(root)];
    // A screen of the app that answers for a page of the web is made with it, and what is seen only in it as well.
    const bare = (name) => name.replace(/Screen$/, '').replace(/[^A-Za-z]/g, '').toLowerCase().replace(/s$/, '');
    const whose = new Map(there.pages.map(({ name, center }) => [bare(name), center]));
    for (const one of mobile.screens) if (/^screens\/[^/]+$/.test(one.file) && one.kind === 'screen') one.center = whose.get(bare(one.name.split('/').at(-1))) ?? one.center;
    const screened = new Map(mobile.screens.map(({ id, center }) => [id, center]));
    for (const one of [...mobile.opens, ...mobile.within, ...mobile.parts]) one.center = screened.get(one.within) ?? one.center;
    const lines = [...there.pages, ...there.tabs, ...there.opens, ...there.within, ...there.outside, ...papers(root), ...there.parts, ...mobile.screens, ...mobile.opens, ...mobile.within, ...mobile.parts];
    const known = new Set(lines.map(({ id }) => id));
    for (const one of before?.lines ?? []) if (!known.has(one.id)) lines.push({ ...one, on: [], states: [], gone: true });
    if (found && Object.keys(found).length > 0) await reach(root, lines, found);

    return lines;
}

/** Whether a press of the tour met a surface, by the words it is called by, and why not where none did. */
async function reach(root, lines, pages) {
    const words = {};
    for (const language of ['ar', 'en']) {
        const flat = (node, path = '') => Object.entries(node).flatMap(([key, value]) => (typeof value === 'string' ? [[path + key, value]] : value && typeof value === 'object' ? flat(value, `${path}${key}.`) : []));
        words[language] = new Map(flat((await import(pathToFileURL(join(root, `backend/resources/js/i18n/${language}.js`)).href)).default));
    }
    const opened = new Set(Object.values(pages).flatMap(({ dialogs }) => dialogs.map(([title]) => plain(title))));
    const files = new Set(Object.values(pages).flatMap(({ parts }) => parts));
    const isCalled = (key) => { for (const language of ['ar', 'en']) { const text = words[language].get(key); if (!text) continue; const fits = new RegExp(`^${text.split(/\{[^}]*\}/).map((one) => plain(one)).filter(Boolean).join('.*').replace(/[.*+?^${}()|[\]\\]/g, (sign) => (sign === '.' || sign === '*' ? sign : `\\${sign}`))}`, 'u'); if ([...opened].some((title) => fits.test(title))) return true; } return false; };
    /** Of the app the tour names what is drawn by its class, so a surface is met where its class is, or one that is written beside it. */
    const phoned = Object.values(pages).some(({ parts }) => parts.some((one) => /^[A-Z]\w+$/.test(one)));
    const beside = Map.groupBy(lines.filter(({ id }) => /^phone(part)?:/.test(id)), ({ file }) => file);
    for (const line of phoned ? lines.filter((one) => isPhone(one) && !one.gone) : []) {
        const at = pages[line.name];
        line.met = /^phone(part)?:/.test(line.id) ? files.has(line.name) || Boolean(at?.opened) : (beside.get(line.file) ?? []).some(({ name }) => files.has(name));
        if (!line.met) line.why = line.kind === 'screen' ? at?.why ?? 'no address and no press led to it' : line.on?.length === 0 ? 'it is on no screen that is known' : line.on?.every((name) => !files.has(name)) ? 'its screen was not opened' : 'no press led to it';
        if (at?.left > 0) line.left = at.left;
    }
    for (const line of lines) {
        const at = pages[line.name];
        if (line.kind === 'page') { line.met = Boolean(at?.opened); if (!line.met) line.why = at?.why ?? 'no address is known that leads to it'; else if (at.left > 0) line.left = at.left; continue; }
        if (!line.on || line.gone || /^(phone|file|paper|letter|view|outside|error)/.test(line.id)) continue;
        const own = files.has(line.file);
        line.met = ['dialog', 'question'].includes(line.kind) ? (line.name ?? '').split(' or ').some((key) => key && isCalled(key)) || (own && line.id === `dialog:${line.file.split('/').at(-1).replace(/\.\w+$/, '')}`) : own;
        if (!line.met) { const mine = line.on.map((name) => pages[name]).filter(Boolean); line.why = line.on.length === 0 ? 'it is no part of a page' : mine.every(({ opened: is }) => !is) ? 'its page was not opened' : mine.some(({ left }) => left > 0) ? 'its page has more to press than one visit presses' : !line.name && line.kind !== 'part' ? 'it is called by a name the source does not say' : 'no press led to it'; }
    }
}

/** What the register keeps of a tour: for each page, what was opened, met and left. */
export function takeIn(records) {
    const pages = {};
    for (const one of records) {
        const page = pages[one.name] ??= { opened: false, addresses: [], tabs: [], dialogs: [], parts: [], states: [], left: 0 };
        page.opened ||= Boolean(one.opening?.opened);
        if (!one.opening?.opened) page.why ??= `it led to ${one.opening?.led}`;
        page.addresses = [...new Set([...page.addresses, one.address])];
        page.left += one.left ?? 0;
        const add = (list, value) => { if (!list.some((other) => JSON.stringify(other) === JSON.stringify(value))) list.push(value); };
        for (const { n, tabs } of one.surfaces?.tabs ?? []) add(page.tabs, [n, tabs]);
        for (const { n, by } of one.surfaces?.dialogs ?? []) if (!page.dialogs.some(([title]) => title === n)) page.dialogs.push([n, by]);
        page.parts = [...new Set([...page.parts, ...(one.parts ?? [])])].sort();
        page.states = [...new Set([...page.states, ...(one.presses ?? []).flatMap(({ failed }) => (failed ? ['a press that did not go'] : []))])];
    }
    for (const page of Object.values(pages)) if (page.opened) delete page.why;

    return pages;
}

/** Writes what was met into the file of each page's center, and takes it out of any other. */
export async function keepFound(pages, { lines = null, folder = join(HOME, 'found') } = {}) {
    const whose = new Map((lines ?? await register(ROOT, { found: null, before: null })).filter(({ kind }) => ['page', 'screen'].includes(kind)).map(({ name, center }) => [name, center]));
    const files = new Map((existsSync(folder) ? readdirSync(folder) : []).filter((name) => name.endsWith('.json')).map((name) => [name.slice(0, -5), json(join(folder, name))]));
    const changed = new Set();
    for (const [name, one] of Object.entries(pages)) {
        const center = whose.get(name) ?? 'entrance';
        for (const [other, all] of files) if (other !== center && all[name]) { delete all[name]; changed.add(other); }
        if (!files.has(center)) files.set(center, {});
        files.get(center)[name] = one;
        changed.add(center);
    }
    mkdirSync(folder, { recursive: true });
    for (const center of changed) {
        const all = files.get(center);
        writeFileSync(join(folder, `${center}.json`), `{\n${Object.keys(all).sort().map((name) => `${JSON.stringify(name)}:${JSON.stringify(all[name])}`).join(',\n')}\n}\n`);
    }
}

/* ── Said ────────────────────────────────────────────────────────────────────────────────── */

const KINDS = {
    page: 'Pages', tabs: 'Rows of tabs', dialog: 'Dialogs and forms over a page', question: 'Questions before an act', form: 'Forms in a page', filter: 'Filters and searches', panel: 'Side panels', steps: 'Steps and wizards',
    outside: 'Outside pages', error: 'Pages of an error', file: 'Files made by an act', paper: 'Kinds of file', letter: 'Letters and notices', screen: 'Phone screens', sheet: 'Phone sheets', picker: 'Phone pickers',
    part: 'Parts', table: 'Tables', drawing: 'Drawings',
};
const isPhone = ({ id }) => id.startsWith('phone');
const MARKS = [['r', 'rethought'], ['s', 'seen'], ['w', 'whole'], ['k', 'works'], ['j', 'judged']];
const marksOf = (open) => MARKS.map(([mark, word]) => (open.some((one) => one.startsWith(word)) || open.some((one) => one.startsWith('it was there')) ? '·' : mark)).join('');

/** Every line of its own with what it needs, and with each the surfaces that are seen only in it. */
export function standing(lines, { done = together(join(HOME, 'done')), proven = together(join(HOME, 'proven')), carried = null } = {}) {
    const now = hashes(lines);
    const inside = Map.groupBy(lines.filter(({ within }) => within), ({ within }) => within);
    const own = lines.filter(({ within }) => !within);
    const met = new Set(lines.filter((line) => line.met !== false).map(({ id }) => id));
    const twice = new Map(repeated(done).flatMap(({ text, ids }) => ids.map((id) => [id, text])));

    return own.map((line) => {
        const within = inside.get(line.id) ?? [];
        const borrowed = [...new Map([line, ...within].flatMap((one) => carried?.of(one) ?? []).map((one) => [`${one.what} ${one.at}`, one])).values()];
        const open = needs(line, { borrowed, done: done[line.id], proven: proven[line.id], hash: now.get(line.id), within, met, pages: PROVEN.has(line.kind) ? [] : (line.on ?? []).map((name) => proven[`${isPhone(line) ? 'phone' : 'web'}:${name}`]) });
        if (twice.has(line.id)) open.push(`rethought: the same words close more than three lines: "${twice.get(line.id).slice(0, 60)}"`);

        return { ...line, holds: within, open, borrowed, isRebuilt: carried?.isRebuilt(line) ?? false };
    });
}

const cell = (text) => String(text ?? '').replaceAll('|', '\\|').replace(/\s+/g, ' ');

function written(title, all, said) {
    const rows = [`# ${title}`, '', 'Written by `node docs/design/coverage.mjs`; nothing here is typed by hand. The marks of a line: r rethought, s seen, w whole, k works, j judged by another; a dot is open. What stands under a line is seen only there and is spoken of in it.', '', said, ''];
    for (const [center, name] of CENTERS) {
        const mine = all.filter((one) => one.center === center);
        if (mine.length === 0) continue;
        rows.push(`## ${name} (${mine.length} lines, ${mine.reduce((sum, { holds }) => sum + holds.length, 0)} surfaces within them)`, '', '| | Surface | Kind | Where | States |', '|---|---|---|---|---|');
        for (const line of mine) {
            rows.push(`| ${marksOf(line.open)} | \`${line.id}\` | ${line.gone ? 'gone' : line.template ?? line.kind} | ${cell(line.address ? `\`${line.address}\`` : line.file)}${line.on?.length > 1 && line.kind !== 'page' ? `, on ${line.on.length} pages` : ''}${line.met === false ? `, not reached: ${line.why}` : ''} | ${cell(line.kind === 'letter' ? `${line.states.length} kinds` : (line.states ?? []).join(', '))} |`);
            for (const [kind, some] of Map.groupBy(line.holds, ({ kind }) => kind)) rows.push(`| | ${some.map((one) => `\`${one.id}\`${one.met === false ? '*' : ''}`).join(', ')} | ${kind} | in it | |`);
        }
        rows.push('');
    }

    return `${rows.join('\n').trimEnd()}\n`;
}

function counts(lines, all) {
    const rows = [['| Kind | Web | Phone | A line of its own | Done |', '|---|--:|--:|--:|--:|']];
    const open = new Map(all.map((one) => [one.id, one.open.length]));
    for (const [kind, name] of Object.entries(KINDS)) {
        const mine = lines.filter((one) => one.kind === kind && !one.gone);
        if (mine.length > 0) rows.push([`| ${name} | ${mine.filter((one) => !isPhone(one)).length} | ${mine.filter(isPhone).length} | ${mine.filter(({ within }) => !within).length} | ${mine.filter(({ id }) => open.get(id) === 0).length} |`]);
    }
    const gone = lines.filter((one) => one.gone).length;
    rows.push([`| All | ${lines.filter((one) => !isPhone(one) && !one.gone).length} | ${lines.filter((one) => isPhone(one) && !one.gone).length} | ${all.filter((one) => !one.gone).length} | ${all.filter((one) => one.open.length === 0).length} |`, '', ...(gone > 0 ? [`${gone} that the release before had and this one has not.`, ''] : [])], ['| Center | Web | Phone | Parts | Open lines |', '|---|--:|--:|--:|--:|']);
    for (const [center, name] of CENTERS) {
        const mine = lines.filter((one) => one.center === center && !one.gone);
        rows.push([`| ${name} (\`${center}\`) | ${mine.filter((one) => !isPhone(one) && !isPart(one)).length} | ${mine.filter((one) => isPhone(one) && !isPart(one)).length} | ${mine.filter(isPart).length} | ${all.filter((one) => one.center === center && one.open.length > 0).length} |`]);
    }

    return rows.flat().join('\n');
}

async function main() {
    const flags = Object.fromEntries(process.argv.slice(2).filter((one) => one.startsWith('--')).map((one) => { const [key, ...rest] = one.slice(2).split('='); return [key, rest.length > 0 ? rest.join('=') : true]; }));
    const wanted = process.argv.slice(2).find((one) => !one.startsWith('--'));

    if (flags.before) {
        const lines = (await register(resolve(flags.before), { found: null, before: null })).filter((one) => !one.within && !isPart(one) && !['dialog', 'question', 'filter', 'tabs', 'form', 'panel', 'steps', 'picker'].includes(one.kind));
        writeFileSync(join(HOME, 'before/surfaces.json'), `{"lines":[\n${lines.map(({ id, kind, name, center, file }) => JSON.stringify({ id, kind, name, center, file })).join(',\n')}\n]}\n`);
        console.log(`${lines.length} surfaces of the release before.`);
        return 0;
    }
    if (flags.found) {
        const { toldIn } = await import('../../tools/screens/tour/kept.mjs');
        // What is for whoever is let in from outside is told by an adviser, and by its owner only that it is none of theirs.
        const pages = takeIn(toldIn(flags.found).filter(({ reader, name }) => (/^(?:legal\.portal(?:\.|$)|Portal\w*Screen$)/.test(name) ? reader === 'adviser' : reader === 'owner' || reader === 'guest')));
        await keepFound(pages);
        console.log(`${Object.keys(pages).length} pages were taken in.`);
    }

    const lines = await register();
    const carried = await borrowedIn(ROOT, { known: json(join(HOME, 'known/borrowed.json'), []) });
    const all = standing(lines, { carried });
    const total = counts(lines, all);
    if (flags.counts) { console.log(total); return 0; }
    if (flags.borrowed) { console.log(stillBorrowed(all, typeof flags.borrowed === 'string' ? flags.borrowed : wanted)); return all.some(({ borrowed }) => borrowed.length > 0) ? 1 : 0; }
    if (flags.open) {
        const center = typeof flags.open === 'string' ? flags.open : wanted;
        if (!CENTERS.some(([key]) => key === center)) { console.error(`Which center: ${CENTERS.map(([key]) => key).join(', ')}`); return 2; }
        const mine = all.filter((one) => one.center === center && one.open.length > 0);
        const most = flags.all ? mine.length : 40;
        console.log([`${nameOf(center)}: ${mine.length} lines are open of ${all.filter((one) => one.center === center).length}.`, ...mine.slice(0, most).map((one) => `${one.id}\n${one.open.map((what) => `    ${what}`).join('\n')}`), ...(mine.length > most ? [`and ${mine.length - most} more (--all lists them)`] : [])].join('\n'));
        return mine.length > 0 ? 1 : 0;
    }
    const strangers = Object.keys({ ...together(join(HOME, 'done')), ...together(join(HOME, 'proven')) }).filter((id) => !all.some((one) => one.id === id));
    if (flags.check) {
        const open = all.filter((one) => one.open.length > 0);
        for (const [center, name] of CENTERS) { const mine = open.filter((one) => one.center === center); if (mine.length > 0) console.log(`${name}: ${mine.length} open, first ${mine[0].id}: ${mine[0].open[0]}`); }
        if (strangers.length > 0) console.log(`Written about and no line of the register: ${strangers.slice(0, 10).join(', ')}`);
        console.log(open.length + strangers.length === 0 ? `All ${all.length} lines are done.` : `${open.length} of ${all.length} lines are open.`);
        return open.length + strangers.length === 0 ? 0 : 1;
    }

    const short = (list) => all.filter(list);
    writeFileSync(join(HOME, 'web.md'), written('Every surface of the web', short((one) => !isPhone(one) && !isPart(one)), total));
    writeFileSync(join(HOME, 'phone.md'), written('Every surface of the phone', short((one) => isPhone(one) && !isPart(one)), 'Counts of everything are in `web.md`.'));
    writeFileSync(join(HOME, 'parts.md'), written('Every shared part, drawing and table', short(isPart), 'A part that only one page uses stands in the line of that page.'));
    writeFileSync(join(HOME, 'unreached.md'), unreached(lines));
    writeFileSync(join(HOME, 'borrowed.md'), stillBorrowed(all));
    writeFileSync(join(HOME, 'register.json'), `[\n${lines.map(({ holds, address, shared, charts, frame, parts, folds, states, on, used, met, ...one }) => JSON.stringify({ ...one, ...(address ? { address } : {}), ...(met === false ? { met } : {}), ...(states?.length > 0 && one.kind !== 'letter' ? { states } : {}), ...(on?.length > 0 && one.kind !== 'page' ? (on.length > 6 ? { onPages: on.length } : { on }) : {}) })).join(',\n')}\n]\n`);
    console.log(`${lines.length} surfaces, ${all.length} lines of their own, ${all.filter((one) => one.open.length === 0).length} done.`);

    return 0;
}

/** Which surfaces still have something of the two directions that were not chosen, and where it lies. */
function stillBorrowed(all, center = null) {
    const isWorked = ({ isRebuilt }) => isRebuilt;
    const has = all.filter(({ borrowed }) => borrowed.length > 0);
    const kinds = (borrowed) => [...Map.groupBy(borrowed, ({ what }) => what)].map(([what, some]) => `${what} ×${some.length}`).join(', ');
    const line = (one) => `- \`${one.id}\`: ${kinds(one.borrowed)}; first ${one.borrowed[0].at}`;
    if (center) {
        const mine = has.filter((one) => one.center === center);
        return [`${nameOf(center)}: ${mine.length} of ${all.filter((one) => one.center === center && !one.gone).length} lines.`, ...mine.sort((a, b) => isWorked(b) - isWorked(a)).map((one) => `${isWorked(one) ? '*' : ' '} ${one.id}\n${one.borrowed.map(({ what, at, says }) => `      ${what}  ${at}  ${says}`).join('\n')}`), '', '* it is built of the parts of the new system, and is not finished'].join('\n');
    }
    const places = new Map();
    for (const { borrowed } of has) for (const one of borrowed) { const key = `${one.what} ${one.at}`; places.set(key, { ...one, lines: (places.get(key)?.lines ?? 0) + 1 }); }
    const rows = ['# Where the shapes of the other two directions stand', '', 'Written by `node docs/design/coverage.mjs`. The look the owner settled (`SYSTEM.md`, 28 December, 21:43) takes these three in where they serve a page, so none of them keeps a line open. They are listed for whoever judges: on each surface that has one, see that it serves what the page is asked, and send back what was merely left over. `node docs/design/coverage.mjs --borrowed=CENTER` says for each surface every place.', '',
        '| What | Places in the source | Lines of the register that have it | Of these, built of the new parts already |', '|---|--:|--:|--:|',
        ...Object.entries(BORROWED).map(([what, name]) => { const mine = has.filter(({ borrowed }) => borrowed.some((one) => one.what === what)); return `| ${name[0].toUpperCase()}${name.slice(1)} (\`${what}\`) | ${[...places.values()].filter((one) => one.what === what).length} | ${mine.length} | ${mine.filter(isWorked).length} |`; }),
        `| Any of the three | ${places.size} | ${has.length} of ${all.filter((one) => !one.gone).length} | ${has.filter(isWorked).length} |`, '',
        '## Where mending reaches furthest', '', 'A place in a shared part goes from every surface at once.', '', ...[...places.values()].sort((a, b) => b.lines - a.lines || a.at.localeCompare(b.at)).slice(0, 40).map(({ what, at, says, lines }) => `- ${what}, \`${at}\`: ${says.replace(/\s+/g, ' ')} (${lines} lines)`), '',
        '## A flow, or a heading that states the finding', '', ...[...places.values()].filter(({ what }) => what !== 'paper').sort((a, b) => a.at.localeCompare(b.at)).map(({ what, at, says, lines }) => `- ${what}, \`${at}\`: ${says} (${lines} lines)`), ''];
    for (const [key, name] of CENTERS) {
        const mine = has.filter((one) => one.center === key);
        if (mine.length === 0) continue;
        const [done, rest] = [mine.filter(isWorked), mine.filter((one) => !isWorked(one))];
        rows.push(`## ${name} (${mine.length} of ${all.filter((one) => one.center === key && !one.gone).length} lines)`, '', ...(done.length > 0 ? ['Built of the new parts, and not finished:', '', ...done.map(line), ''] : []), ...(rest.length > 0 ? [`${done.length > 0 ? 'And ' : ''}${rest.length} that wait for their redesign.`, ''] : []));
    }

    return `${rows.join('\n').trimEnd()}\n`;
}

/** What no press of the tour came to, so that a person looks there. */
function unreached(lines) {
    const missed = lines.filter((one) => one.met === false && !isPart(one) && one.kind !== 'part');
    const pressed = lines.filter((one) => one.left > 0);
    const rows = ['# What the tour did not reach', '', 'Written by `node docs/design/coverage.mjs` from `found/`. A person opens these, and says in `looked` how.', '', `${missed.length} surfaces. On ${pressed.length} pages there was more to press than one visit presses.`, ''];
    for (const [why, some] of [...Map.groupBy(missed, (one) => one.why)].sort(([, a], [, b]) => b.length - a.length)) {
        rows.push(`## ${why[0].toUpperCase()}${why.slice(1)} (${some.length})`, '');
        for (const [center, mine] of Map.groupBy(some, (one) => one.center)) rows.push(`- ${nameOf(center)}: ${mine.map((one) => `\`${one.id}\``).join(', ')}`);
        rows.push('');
    }
    if (pressed.length > 0) rows.push('## Pages with more to press', '', ...pressed.map((one) => `- \`${one.id}\`: ${one.left}`), '');

    return `${rows.join('\n').trimEnd()}\n`;
}

if (process.argv[1] && resolve(process.argv[1]) === fileURLToPath(import.meta.url)) process.exit(await main());
