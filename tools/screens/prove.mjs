/**
 * Prove a center: open every page of it as it was and as it is, and lay the two beside each other.
 *
 *   node tools/screens/prove.mjs sales                        a whole center
 *   node tools/screens/prove.mjs legal --only=legal.risks     some of its pages, by a pattern of their names
 *   node tools/screens/prove.mjs sales --quick                one window and no states, for whoever is still at work
 *   node tools/screens/prove.mjs sales --words                the same without a picture: whether anything that was said or could be done is lost, and nothing else
 *   node tools/screens/prove.mjs sales --before               only what the release before still lacks
 *   node tools/screens/prove.mjs sales --phone                the same of the app, whose release before is walked through once for all centers
 *   node tools/screens/prove.mjs --keep                       writes what the release before said into `docs/design/coverage/before`; `--phone` the app's
 *   node tools/screens/prove.mjs --self-test                  whether what is taken off a page is found
 *
 *   --steps=pressed,windows,states,readers   these alone (`outside` as well, for legal)      --go-on       keep what a run that was stopped has already
 *   --walk            with --phone --before: only walk through the release before, which says where each of its pages is, for whichever center asks
 *   --tree=FOLDER     the tree to prove, this one if none is named; its web files are built (`npm run build`)
 *   --dry             writes nothing into `docs`, as for a trial over another tree
 *   --home=FOLDER     where `proof.json` lies and the pictures go, PROOF_HOME unless said otherwise
 *
 * `proof.json` says what is outside the repository: `{ "before": the tree of the release before, "world": the
 * database with the invented world, "world_before": a copy of it for that release, "tokens": the file of its people, "letters": a folder with the letters of the
 * font server, "now": the time it is there, "playwright": where the browser's library lies }`.
 *
 * Each run looks at a copy of the world, so nothing one page does reaches another run. Written are
 *   HOME/before, HOME/after-<tree>/<center>    pictures and what the pages say, and with `-phone` those of the app
 *   HOME/sheets/<tree>/<center>                before beside after (`index.html` for a person), `whole.md`, `clothes.md`, `faults.md`
 *   docs/design/coverage/proven/<center>.json  for `coverage.mjs`; docs/design/coverage/found/<center>.json what a press met
 */
import { execFileSync, spawn } from 'node:child_process';
import { existsSync, mkdirSync, readFileSync, readdirSync, rmSync, writeFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { createServer } from 'node:net';
import { basename, dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { BORROWED } from '../../docs/design/borrowed.mjs';
import { hashes, keepFound, register, takeIn } from '../../docs/design/coverage.mjs';
import { CENTERS } from '../../docs/design/surfaces.mjs';
import { comparedAll, knownIn, reasonFor, written } from './compare.mjs';
import { lookAfter } from './standstill.mjs';
import { lost } from './tour/compared.mjs';
import { fileName, filesOf, keep, keptBefore, toldIn } from './tour/kept.mjs';
import { draw, paired, sizeIn } from './tour/sheets.mjs';

const OWN = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
const flags = Object.fromEntries(process.argv.slice(2).filter((one) => one.startsWith('--')).map((one) => { const [key, ...rest] = one.slice(2).split('='); return [key, rest.length > 0 ? rest.join('=') : true]; }));
const center = process.argv.slice(2).find((one) => !one.startsWith('--')) ?? null;
const stop = (why) => { console.error(why); process.exit(2); };
if (!flags['self-test'] && !flags.keep && !CENTERS.some(([key]) => key === center)) stop(`Which center: ${CENTERS.map(([key]) => key).join(', ')}`);

const HOME = resolve(String(flags.home ?? process.env.PROOF_HOME ?? stop('Where is proof.json? Say it with --home or PROOF_HOME.')));
const set = JSON.parse(readFileSync(join(HOME, 'proof.json'), 'utf8'));
const TREE = resolve(typeof flags.tree === 'string' ? flags.tree : OWN);
const NAME = basename(TREE);
const DESIGN = join(OWN, 'docs/design/coverage');
const PSQL = ['-U', set.superuser ?? 'postgres', '-h', '127.0.0.1', '-qAt'];

/** Whoever opens a center besides the owner: somebody of another company, and somebody who may not. */
const OTHERS = { workforce: ['workforce_half', 'workforce_without'], enterprise: ['enterprise_marketing', 'enterprise_without'] };
const readersOf = (name) => OTHERS[name] ?? ['reader', 'few'];

/** How a center is gone through: once with everything pressed, then in every other window, held back, and as somebody else. */
const STEPS = {
    pressed: { corners: 'ar-light-desktop,ar-dark-desktop', more: ['--press'] },
    windows: { corners: 'en-light-desktop,en-dark-desktop,ar-light-narrow,ar-dark-narrow,en-light-narrow,en-dark-narrow', more: [] },
    states: { corners: 'ar-light-desktop,ar-dark-narrow', more: ['--states=loading,error,forbidden,offline'] },
    readers: { corners: 'ar-light-desktop', more: [`--as=${readersOf(center).join(',')}`] },
};
const PHONE = Boolean(flags.phone);
const WORDS = Boolean(flags.words);
const QUICK = Boolean(flags.quick) || WORDS;
/** The app is walked at once in both themes, and what it says while an answer is held back is met on the same way. */
const STEPS_OF_THE_PHONE = {
    pressed: { corners: 'ar-light-phone,ar-dark-phone', more: ['--states=loading,error,forbidden,offline'] },
    windows: { corners: 'en-light-phone,en-dark-phone,ar-light-tablet,ar-light-large', more: ['--press=none'] },
    readers: { corners: 'ar-light-phone', more: ['--press=none', `--as=${readersOf(center).join(',')}`] },
};
if (PHONE) { for (const one of Object.keys(STEPS)) delete STEPS[one]; Object.assign(STEPS, STEPS_OF_THE_PHONE); }
const IT = PHONE ? { script: 'tour-phone.mjs', more: [], folder: '-phone', kind: 'screen', first: 'owner ar phone', picture: 'png' } : { script: 'tour.mjs', more: [...(set.letters ? [`--letters=${set.letters}`] : [])], folder: '', kind: 'page', first: 'owner ar desktop', picture: 'jpg' };
/** What is for whoever is let in from outside is opened as an adviser, and tells its owner only that it is none of theirs. */
const OUTSIDE = /^(?:legal\.portal(?:\.|$)|Portal\w*Screen$)/;
if (center === 'legal') STEPS.outside = { corners: PHONE ? 'ar-light-phone,ar-dark-phone' : 'ar-light-desktop,ar-dark-desktop', more: [PHONE ? '--press=pages' : '--press', '--as=adviser'] };
// Where only the words are asked for, each page is pressed through once, on the light ground: what it says there it says on the dark one.
if (WORDS) for (const [one, more] of [['pressed', []], ['outside', ['--as=adviser']]]) if (STEPS[one]) STEPS[one] = { corners: PHONE ? 'ar-light-phone' : 'ar-light-desktop', more: [...(PHONE ? [] : ['--press']), ...more] };
const steps = WORDS ? ['pressed', 'outside'].filter((one) => STEPS[one]) : flags.quick ? ['pressed'] : typeof flags.steps === 'string' ? flags.steps.split(',') : Object.keys(STEPS);
for (const one of steps) if (!STEPS[one]) stop(`Which steps: ${Object.keys(STEPS).join(', ')}`);

/* ── Its own copy of the world, and a free door ──────────────────────────────────────────── */

const copies = new Set();
/**
 * A copy of the world to be looked at. Whoever reads a record is written down in it, and a page that shows that log would say
 * something else each time: in a copy that is made for looking, what the looking itself writes there is taken away at once.
 */
const LOGS = ['audit_logs', 'workforce_knowledge_reads'];
const LEAVES_NO_TRACE = `create function looking_leaves_no_trace() returns trigger language plpgsql as $$ begin execute format('delete from %I where id = $1', tg_table_name) using new.id; return null; end $$; ${LOGS.map((log) => `alter table ${log} disable trigger user; create trigger looking_leaves_no_trace after insert on ${log} for each row execute function looking_leaves_no_trace();`).join(' ')}`;
function copyOf(name) {
    const run = (sql, more = []) => execFileSync('psql', [...PSQL, ...more, '-v', 'ON_ERROR_STOP=1', '-c', sql], { stdio: ['ignore', 'pipe', 'pipe'] }).toString().trim();
    if (run(`select 1 from pg_database where datname = '${name}'`) === '1') return name;
    try { run(`create database ${name} template ${set.world} owner ${set.owner ?? 'premier'}`); run(LEAVES_NO_TRACE, ['-d', name]); } catch (error) { stop(`No copy of ${set.world} could be made: ${error.stderr ?? error.message}`); }

    return name;
}
const drop = (name) => { try { execFileSync('psql', [...PSQL, '-c', `drop database if exists ${name}`], { stdio: 'ignore' }); } catch { /* Somebody still looks at it; the next run takes it. */ } };
const freePort = () => new Promise((done) => { const server = createServer().listen(0, '127.0.0.1', () => { const { port } = server.address(); server.close(() => done(port)); }); });

let child = null;
const minutes = () => Math.round((performance.now() - began) / 6000) / 10;
const began = performance.now();
async function tour(out, tree, database, only, { corners, more, pictures = !WORDS }, extra = []) {
    mkdirSync(out, { recursive: true });
    const port = await freePort();
    child = spawn('nice', ['-n', '5', 'node', join(OWN, 'tools/screens', IT.script), `--serve=${port}`, '--says', ...(pictures ? ['--pictures'] : []), '--go-on', `--workers=${flags.workers ?? 2}`, ...(only ? [`--only=${only}`] : []), `--corners=${corners}`, ...(set.now ? [`--now=${set.now}`] : []), ...IT.more, ...more, ...extra], {
        stdio: ['ignore', 'pipe', 'pipe'], detached: true,
        env: { ...process.env, TOUR_TREE: tree, DB_DATABASE: database, SHOT_TOKENS: set.tokens, SHOT_DIR: out, ...(set.playwright ? { PLAYWRIGHT_PATH: set.playwright } : {}) },
    });
    let said = '';
    const care = lookAfter({ pid: child.pid, folder: out });
    for (const pipe of [child.stdout, child.stderr]) pipe.on('data', (text) => { care.heard(); said = `${said}${text}`.slice(-2000); });
    const code = await new Promise((done) => { child.on('close', done); });
    care.end();
    child = null;
    if (code !== 0 && code !== 1) stop(`The tour could not be made:\n${said}`);
}
for (const signal of ['SIGINT', 'SIGTERM', 'SIGHUP']) process.on(signal, () => { if (child) try { process.kill(-child.pid, 'SIGINT'); } catch { /* It is gone. */ } setTimeout(() => { for (const one of copies) drop(one); process.exit(2); }, 4000); });

if (flags['self-test']) { const { selfTest } = await import('./tour/taken-out.mjs'); process.exit(await selfTest({ set, tree: TREE, port: await freePort(), copyOf, drop, addresses: typeof flags['self-test'] === 'string' ? flags['self-test'].split(',') : undefined })); }

/* ── Which pages, and what both releases say of them ─────────────────────────────────────── */

const lines = await register(OWN);
if (flags.keep) {
    const whose = new Map(lines.filter(({ kind }) => kind === IT.kind).map(({ name, center: of }) => [name, of]));
    const records = toldIn(join(HOME, `before${IT.folder}`)).filter(({ things }) => things);
    console.log(`${records.length} openings are kept in ${Math.round(keep(records, PHONE ? 'phone' : 'web', ({ name }) => whose.get(name) ?? 'entrance') / 1024)} KB.`);
    process.exit(0);
}
const wanted = typeof flags.only === 'string' ? new RegExp(flags.only) : null;
const mine = lines.filter((line) => line.kind === IT.kind && !line.gone && line.center === center && (!wanted || wanted.test(line.name)));
if (mine.length === 0) stop('No page of this center is called so.');
const names = new Set(mine.map(({ name }) => name));
const literal = (text) => text.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
const anyOf = (all) => `^(?:${[...new Set(all)].map(literal).join('|')})$`;

const BEFORE = join(HOME, `before${IT.folder}`);
const AFTER = join(HOME, `after-${NAME}${IT.folder}`, center);
/** What a tour is asked to open: pages by their names, and those of the app by the addresses and the rows of the menu that led to them. */
const waysTo = (records) => (PHONE ? anyOf(records.flatMap(({ stop: way, from }) => [way, from].filter(Boolean))) : anyOf(records.map(({ name }) => name)));
/** Without the release before at hand, what the repository keeps of it is held against. */
const HAS_BEFORE = Boolean(set.before) && existsSync(set.before);
if (!flags.after && HAS_BEFORE) {
    const base = copyOf(set.world_before ?? `${set.world}_before`);
    // What was gone through once is not opened again, whether something was found there or not.
    const list = join(BEFORE, 'gone-through.json');
    const through = () => (existsSync(list) ? JSON.parse(readFileSync(list, 'utf8')) : {});
    const wentThrough = (step, some) => { const had = through(); mkdirSync(BEFORE, { recursive: true }); writeFileSync(list, JSON.stringify({ ...had, [step]: [...new Set([...(had[step] ?? []), ...some])].sort() })); };
    // Which addresses and which rows lead to a page of the app is known once all of it was walked through. That is the same for every center, and a page is
    // seen when it is asked for: the walk keeps no pictures.
    if (PHONE && !through().walked) { await tour(BEFORE, set.before, base, null, { corners: STEPS.pressed.corners, more: ['--press=pages'], pictures: false }); wentThrough('walked', ['the whole app']); }
    if (flags.walk) { console.log(`The app as it was is walked through, ${minutes()} minutes.`); process.exit(0); }
    for (const one of steps) {
        const told = existsSync(join(BEFORE, 'says')) ? toldIn(BEFORE) : [];
        const own = one === 'pressed' ? new Set(told.filter((record) => !record.look && `${record.reader} ${record.language} ${record.width}` === IT.first).map(({ name }) => name)) : new Set();
        const lacking = [...names].filter((name) => (one !== 'outside' || OUTSIDE.test(name)) && !own.has(name) && !through()[one]?.includes(name));
        if (lacking.length === 0) continue;
        // Of two records of a kind the walk goes through one whole, and which one is chance. What only the other leads to is found where the repository knows it.
        const met = new Set(told.map(({ name }) => name));
        const known = PHONE ? [...told, ...keptBefore('phone').filter(({ name }) => !met.has(name))].filter(({ name }) => lacking.includes(name)) : [];
        if (!PHONE || known.length > 0) await tour(BEFORE, set.before, base, PHONE ? waysTo(known) : anyOf(lacking), STEPS[one]);
        wentThrough(one, lacking);
    }
    console.log(`${mine.length} pages as they were, ${minutes()} minutes.`);
}
if (flags.before) process.exit(0);

const LIKE = existsSync(join(BEFORE, 'says')) ? BEFORE : 'kept';
const inCenter = (one) => names.has(one.name);
const before = (HAS_BEFORE || existsSync(join(BEFORE, 'says')) ? toldIn(BEFORE) : keptBefore(PHONE ? 'phone' : 'web')).filter(inCenter);
if (!flags['go-on'] && !flags.compare) for (const folder of ['says', 'held', 'pictures']) for (const file of existsSync(join(AFTER, folder)) ? readdirSync(join(AFTER, folder)) : []) if (!wanted || before.some((one) => file.startsWith(`${fileName(one).split('.').slice(0, 2).join('.')}.`))) rmSync(join(AFTER, folder, file));
if (!flags.compare) {
    const copy = copyOf(`${set.world}_${NAME.replace(/\W/g, '_')}_${center}`);
    copies.add(copy);
    const extra = PHONE ? [`--like=${LIKE}`] : [`--like=${LIKE}`, '--clothes', '--round'];
    const isFor = (one) => (name) => one !== 'outside' || OUTSIDE.test(name);
    for (const one of steps.filter((step) => [...names].some(isFor(step)))) await tour(AFTER, TREE, copy, PHONE ? waysTo(before.filter(({ name }) => isFor(one)(name))) : anyOf([...names].filter(isFor(one))), STEPS[one], [...extra, ...(one === 'windows' && !PHONE ? ['--judged'] : [])]);
    if (!QUICK) {
        // What stood there at first sight may lie behind a press now. A window where something is not found is pressed through as well.
        const { renamed, reasons } = knownIn();
        const now = toldIn(AFTER).filter(({ reader, language, width }) => `${reader} ${language} ${width}` !== IT.first);
        const open = comparedAll(before, now, { renamed, reasons, fits: (one) => names.has(one.name) && now.some((other) => other.reader === one.reader && other.language === one.language && other.width === one.width && other.address === one.address) })
            .filter(({ gone, changed, less }) => gone.length + changed.length + less.length > 0);
        // The windows of one reader are gone through together, so that a page that takes long keeps no machine waiting. Nothing else of them is opened.
        for (const [reader, some] of Map.groupBy(open, (one) => one.reader)) {
            const windows = Map.groupBy(some, ({ language, width }) => `${language}-light-${width}`);
            const again = [...windows.values()].flatMap((mine) => {
                const [{ language, width }] = mine;

                return now.filter((one) => one.reader === reader && one.language === language && one.width === width)
                    .filter((one, at) => mine.some(({ address, page }) => address === one.address || (page === 'frame' && at === 0)));
            });
            for (const file of filesOf(toldIn(AFTER), again)) rmSync(join(AFTER, 'says', file), { force: true });
            await tour(AFTER, TREE, copy, waysTo(again), { corners: [...windows.keys()].join(','), more: [...(PHONE ? [] : ['--press', '--judged']), '--go-on=all', `--as=${reader}`] }, extra);
        }
    }
    drop(copy);
    console.log(`${mine.length} pages as they are, ${minutes()} minutes.`);
}
// A form that many pages share may have been gone through on one that is not asked for now.
const whole = toldIn(AFTER);
const after = whole.filter(inCenter);

/* ── Whole, working, and in the new clothes ──────────────────────────────────────────────── */

const SHEETS = join(HOME, 'sheets', `${NAME}${IT.folder}`, center);
const { renamed, reasons, faults: explained, tongues } = knownIn();
// Where only some steps were gone through, what the others would have opened is no loss.
const windowsOf = new Set(whole.map(({ reader, language, width }) => `${reader} ${language} ${width}`));
const isWhole = steps.length === Object.keys(STEPS).length;
const pages = comparedAll(isWhole ? before : before.filter(({ reader, language, width }) => windowsOf.has(`${reader} ${language} ${width}`)), whole, { renamed, reasons, tongues, fits: ({ name }) => names.has(name) });
const kindsOfFaults = new Set(['broken', 'answer', 'waits', 'closed']);
const faultsOf = (records) => new Set(records.flatMap(({ opening }) => (opening?.faults ?? []).map(({ kind, what }) => `${kind}: ${what}`)));
const held = (folder) => (existsSync(join(folder, 'held')) ? readdirSync(join(folder, 'held')).map((name) => JSON.parse(readFileSync(join(folder, 'held', name), 'utf8'))).filter(inCenter) : []);
const heldAfter = held(AFTER);
const hash = hashes(lines);
const today = new Date(performance.timeOrigin + performance.now()).toISOString().slice(0, 10);
const proven = existsSync(join(DESIGN, `proven/${center}.json`)) ? JSON.parse(readFileSync(join(DESIGN, `proven/${center}.json`), 'utf8')) : {};
const clothes = [];
const broken = [];
const meant = [];
for (const line of mine) {
    const [was, is] = [before, after].map((all) => all.filter((one) => one.name === line.name));
    const found = pages.filter(({ page }) => page === line.name);
    const old = faultsOf(was);
    const others = readersOf(center);
    // Whoever may not open a page is refused, before as after.
    const fresh = is.flatMap(({ reader, address, language, width, opening }) => (opening?.faults ?? []).filter(({ kind, what }) => !old.has(`${kind}: ${what}`) && !(others.includes(reader) && kind === 'answer' && /^40[34] /.test(what))).map((fault) => ({ ...fault, address, reader, language, width })));
    const left = fresh.filter((one) => reasonFor(line.name, one, explained) === null);
    broken.push(...left);
    meant.push(...fresh.filter((one) => !left.includes(one)).map((one) => ({ ...one, why: reasonFor(line.name, one, explained).why })));
    const marks = [...Map.groupBy(is.flatMap((one) => (one.clothes ?? []).map((mark) => ({ ...mark, page: line.name, address: one.address, width: one.width }))), ({ kind, what, file }) => `${kind} ${what} ${file}`).values()].map(([one]) => one);
    clothes.push(...marks);
    const made = new Set();
    for (const one of is) for (const theme of ['light', 'dark']) if (one.reader === (OUTSIDE.test(line.name) ? 'adviser' : 'owner') && existsSync(join(AFTER, 'pictures', `${fileName(one, theme)}.${IT.picture}`)) && (was.length === 0 || existsSync(join(BEFORE, 'pictures', `${fileName(one, theme)}.${IT.picture}`)))) made.add(`${one.language} ${theme} ${one.width}`);
    if (is.length === 0 && was.length === 0) continue;
    const states = [...new Set(heldAfter.filter((one) => one.name === line.name).map(({ state }) => state))].sort();
    const kept = QUICK || steps.length < Object.keys(STEPS).length ? proven[line.id] ?? {} : {};
    proven[line.id] = {
        ...kept, on: today,
        pictures: [...new Set([...(kept.pictures ?? []), ...made])].sort(), states: [...new Set([...(kept.states ?? []), ...states])].sort(),
        whole: { of: hash.get(line.id), open: found.reduce((sum, one) => sum + lost(one), 0) + (was.length > 0 && is.length === 0 ? 1 : 0), said: found.reduce((sum, one) => sum + one.told.length, 0), windows: found.length, ...(found.some(({ left }) => left) ? { left: Math.max(...found.map(({ left }) => left ?? 0)) } : {}) },
        works: { of: hash.get(line.id), open: left.length, ...(left.length < fresh.length ? { said: fresh.length - left.length } : {}), readers: [...new Set(is.map(({ reader }) => reader))].sort(), pressed: is.reduce((sum, { presses = [] }) => sum + presses.length, 0) },
        clothes: marks.filter(({ kind }) => !(kind in BORROWED)).length,
        borrowed: Object.fromEntries(Object.keys(BORROWED).map((kind) => [kind, marks.filter((one) => one.kind === kind).reduce((sum, { times }) => sum + times, 0)]).filter(([, times]) => times > 0)),
    };
}
mkdirSync(SHEETS, { recursive: true });
const byLine = (all) => `{\n${Object.keys(all).sort().map((id) => `${JSON.stringify(id)}:${JSON.stringify(all[id])}`).join(',\n')}\n}\n`;
if (!flags.dry) {
    mkdirSync(join(DESIGN, 'proven'), { recursive: true });
    writeFileSync(join(DESIGN, `proven/${center}.json`), byLine(proven));
    await keepFound(takeIn(after.filter(({ reader, name }) => reader === (OUTSIDE.test(name) ? 'adviser' : 'owner'))), { lines });
}

if (!QUICK || flags.sheets) {
    const { chromium } = createRequire(import.meta.url)(set.playwright ?? 'playwright');
    const browser = await chromium.launch();
    const those = new Set([...before, ...after].map((one) => fileName(one).split('.').slice(0, 2).join('.')));
    const sizes = new Map();
    const sizeOf = (file) => { if (!sizes.has(file)) sizes.set(file, sizeIn(readFileSync(file))); return sizes.get(file); };
    const sheets = await draw(browser, SHEETS, paired(join(BEFORE, 'pictures'), join(AFTER, 'pictures'), ({ reader, page }) => those.has(`${reader}.${page}`)), sizeOf);
    await browser.close();
    console.log(`${sheets.length} sheets in ${SHEETS}`);
}
writeFileSync(join(SHEETS, 'whole.md'), written(pages, { all: Boolean(flags.all) }));
writeFileSync(join(SHEETS, 'faults.md'), ['# What does not work', '', ...[...Map.groupBy(broken, ({ kind, what, file }) => `${kind}: ${what}${file ? ` (${file})` : ''}`)].map(([what, all]) => `- ${what}; ${all.length} times, first at ${all[0].address} (${all[0].reader}, ${all[0].language}, ${all[0].width})`), ...(meant.length > 0 ? ['', '## Said why', '', ...[...Map.groupBy(meant, ({ kind, what, why }) => `${kind}: ${what}: ${why}`)].map(([what, all]) => `* ${what} (${all.length} times)`)] : []), ''].join('\n'));
writeFileSync(join(SHEETS, 'clothes.md'), ['# What is left of the old clothes', '', ...[...Map.groupBy(clothes, ({ kind }) => kind)].sort(([one, a], [other, b]) => (other in BORROWED) - (one in BORROWED) || b.length - a.length).flatMap(([kind, all]) => [`## ${BORROWED[kind] ? `${BORROWED[kind]}, which is not of the Control Room` : kind} (${all.length})`, '', ...[...Map.groupBy(all, ({ what, file }) => `${what}${file ? ` in ${file.replace('backend/resources/js/', '')}` : ''}`)].map(([what, some]) => `- ${what}: ${[...new Set(some.map(({ page }) => page))].slice(0, 6).join(', ')}${some.length > 6 ? ' …' : ''}`), ''])].join('\n'));

const sum = (of) => pages.reduce((all, one) => all + one[of].length, 0);
const worst = broken.filter(({ kind }) => kindsOfFaults.has(kind)).length;
console.log(`${pages.filter(({ whole }) => whole).length} of ${pages.length} openings are whole: gone ${sum('gone')}, changed ${sum('changed')}, fewer ${sum('less')}, explained ${sum('told')}. ${broken.length} faults that were not there before, ${worst} of them break something. ${clothes.filter(({ kind }) => !(kind in BORROWED)).length} marks of the old clothes, ${clothes.filter(({ kind }) => kind in BORROWED).length} of another direction. ${minutes()} minutes. ${SHEETS}/whole.md, faults.md, clothes.md`);
process.exit(pages.every(({ whole }) => whole) && broken.length === 0 && clothes.every(({ kind }) => !(kind in BORROWED)) ? 0 : 1);
