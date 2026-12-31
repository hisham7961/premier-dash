/**
 * Go through the app on a phone, page by page, and write down what a machine can fault.
 *
 *   DB_DATABASE=pd_demo SHOT_TOKENS=/somewhere/tokens.json SHOT_DIR=/somewhere/tour-phone \
 *     node tools/screens/tour-phone.mjs --serve=8099
 *
 * `mobile/test/live_tour.dart` starts the app as it is and walks through it: its tabs, its menu, every
 * address the browser's tour begins with, and whatever can be pressed on each page. So a page that is
 * added to the app is opened by the next tour. Here its words are judged and the report is written,
 * in the same two files and with the same exit code as `tour.mjs`: 0 nothing was found, 1 something
 * was, 2 the tour could not be made.
 *
 *   --only=REGEX      stops whose address, or whose name in the menu, fits
 *   --as=NAMES        as for `tour.mjs`: `owner` unless said otherwise, `all`, or `guest`
 *   --languages=ar,en  --themes=light,dark  --widths=phone,large (somebody whose text is at one and a half)
 *   --corners=...     `ar-light-phone,en-dark-large`: these alone, in place of the three above
 *   --records=2       how many records of one kind are opened
 *   --offices=trading  as for `tour.mjs`
 *   --states=...      `loading,error,forbidden,offline`: every page once more with its answers held back
 *   --press=none      open the tabs, the menu and the addresses, and press nothing on the pages
 *   --press=pages     with --says: press only to find the pages that a press leads to, and take down each as it opens
 *   --pictures        keep a picture of every page, in each theme
 *   --workers=3       how many phones at once: each takes a processor and more than a gigabyte
 *   --serve=PORT      start the application over DB_DATABASE and stop it afterwards; without it one is
 *                     running at SHOT_BASE
 *   --says            take down what every page says and does, what each press brings and which requests it
 *                     makes, in `SHOT_DIR/says`, for `compare.mjs`; nothing is judged. With it a width is the
 *                     whole walk's, and `tablet` is one as well
 *   --like=FOLDER     with --says: open the addresses another run took down there as well, make the same choices on each page
 *                     and open the same record of what only a press leads to
 *   --go-on           with --says: leave out what stands in `SHOT_DIR/says` already, and with --go-on=all what was only looked at as well
 *   --now=TIME        the time it is, for the server and, where the machine has a C compiler, for the app
 *   --again           only the stops that had a fault the last time, read from `faults.json` in SHOT_DIR
 *   --list            say which stops there are, and end
 *
 * `FLUTTER` names the command where it is not on the path. `TOUR_TREE` names another release to walk through:
 * it is walked with the files of this one, which stand for as long in a folder of its `mobile/test` that no other walk has.
 */
import { spawn, spawnSync } from 'node:child_process';
import { copyFileSync, existsSync, mkdirSync, readFileSync, readdirSync, renameSync, rmSync, statSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { basename, delimiter, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { asked, stop } from './tour/asked.mjs';
import { failure, heldBack } from './tour/opening.mjs';
import { fileName, keptBefore, toldIn } from './tour/kept.mjs';
import { BACKEND, firstAddresses, theRouter, theServer } from './tour/pages.mjs';
import { recordOf } from './tour/phone-says.mjs';
import { alike, write } from './tour/report.mjs';
import { served } from './tour/server.mjs';
import { A_NAME, LETTERS, SIGNS } from './tour/signs.mjs';
import { phoneNames } from '../../docs/design/surfaces.mjs';
import { faultOf, isSaid, READ_IN, textsOf, vocabulary } from './tour/words.mjs';

const MOBILE = join(BACKEND, '../mobile');
const FLUTTER = process.env.FLUTTER ?? [...(process.env.PATH ?? '').split(delimiter), '/opt/flutter/bin'].map((folder) => join(folder, 'flutter')).find(existsSync) ?? stop('No flutter is on the path. FLUTTER says where it is.');
/** A page that nothing more is heard of for this long is given up: longer than the walk stays on one by itself (`TOUR_MINUTES` in `live_says.dart`), or all that was told of it would be lost. */
const PATIENCE = Math.max(5, Number(process.env.TOUR_MINUTES ?? 12) + 3) * 60_000;

const order = asked(['phone', 'large', 'tablet'], 3);
const { flags, corners, states, workers, only, out, base, tokens, people, readers, fits } = order;
const LOOKS = join(out, 'looks');
const SAYS = Boolean(flags.says);
/** The window and the size of the letters, where a walk is made for one width alone. */
const WINDOWS = { phone: { TOUR_WIDE: '390', TOUR_HIGH: '844' }, large: { TOUR_WIDE: '390', TOUR_HIGH: '844', TOUR_SCALE: '1.5' }, tablet: { TOUR_WIDE: '1024', TOUR_HIGH: '1366' } };
if (!SAYS && corners.some(({ width }) => width === 'tablet')) stop('A tablet is walked through with --says.');
const OWN = join(fileURLToPath(new URL('../../mobile/test', import.meta.url)));
/** Another release is walked with the files of this one. */
const VISITING = resolve(MOBILE, 'test') === resolve(OWN) ? null : join(MOBILE, `test/from_elsewhere_${process.pid}`);
if (VISITING) {
    mkdirSync(VISITING, { recursive: true });
    for (const file of ['live_tour.dart', 'live_says.dart', 'live_app.dart']) copyFileSync(join(OWN, file), join(VISITING, file));
    // The letters are those it is drawn with itself.
    writeFileSync(join(VISITING, 'fonts.dart'), "export '../fonts.dart';\n");
    process.on('exit', () => rmSync(VISITING, { recursive: true, force: true }));
}
/** The clock of the app is the machine's, so it is set where that can be done: `tour/clock.c` is built with the C compiler of the machine. */
const CLOCK = typeof flags.now === 'string' ? join(tmpdir(), `tour-clock-${process.pid}.so`) : null;
const isSet = CLOCK !== null && spawnSync('cc', ['-shared', '-fPIC', '-O1', '-o', CLOCK, join(OWN, '../../tools/screens/tour/clock.c')], { stdio: 'ignore' }).status === 0;
if (CLOCK) process.on('exit', () => rmSync(CLOCK, { force: true }));
if (typeof flags.now === 'string') process.env.TOUR_NOW = flags.now;
const clock = () => (isSet ? { LD_PRELOAD: CLOCK, NOW: String(Math.round(Date.parse(flags.now) / 1000)), TZ: 'UTC' } : {});
const [faults, views] = [[], []];
/** The addresses of the browser's tour that the app has no page for: no fault, and worth knowing. */
const pageless = new Set();
let router = null;
/** Pages of the workforce center the app is still to be given, by the list its own tests keep (`tools/v5/phone_waits.py`). */
const STILL_TO_COME = new Set(/workforceStillToCome = <String>\{([^}]*)\}/.exec(readFileSync(join(MOBILE, 'test/workforce_still_to_come.dart'), 'utf8'))?.[1].match(/[\w.]+(?=')/g) ?? []);

/* ── The phone's own words, and its pages ──────────────────────────────────────────────── */

/** The dictionaries in a file of the app's source, by language: names and sentences between quotes, one after the other. */
function dictionariesOf(source) {
    const read = (from) => {
        const words = {};
        let [parts, key] = [[], null];
        for (const [token, single, double] of source.slice(from).matchAll(/\/\/[^\n]*|'((?:[^'\\]|\\.)*)'|"((?:[^"\\]|\\.)*)"|[:,}]/g)) {
            if (single !== undefined || double !== undefined) parts.push((single ?? double).replace(/\\u\{?([0-9a-fA-F]+)\}?|\\(.)/g, (_, code, plain) => (code ? String.fromCodePoint(parseInt(code, 16)) : plain === 'n' ? '\n' : plain)));
            else if (token === ':') [key, parts] = [parts.join(''), []];
            else if (token === ',' || token === '}') {
                if (key !== null) words[key] = parts.join('');
                [parts, key] = [[], null];
                if (token === '}') break;
            }
        }

        return words;
    };

    const both = { ar: {}, en: {} };
    for (const { index, 1: language } of source.matchAll(/^const Map<String, String> \w*(ar|en) = \{/gim)) Object.assign(both[language.toLowerCase()], read(index));

    return both;
}

/** Every page and every form of the app, by the name of its class, with the file it is in. */
const nameOf = phoneNames(join(MOBILE, '..'), [fileURLToPath(new URL('../..', import.meta.url))]);
const CLASSES = new Map(readdirSync(join(MOBILE, 'lib/ui'), { recursive: true }).filter((file) => file.endsWith('.dart'))
    .flatMap((file) => [...readFileSync(join(MOBILE, 'lib/ui', file), 'utf8').matchAll(/^class (\w+(?:Screen|Sheet|Dialog)) extends State(?:less|ful)Widget/gm)].map(([, name]) => [nameOf(name, file), `mobile/lib/ui/${file}`])));

/** Every class the app has, by which it is known what of it was drawn. */
const WRITTEN = new Set(readdirSync(join(MOBILE, 'lib/ui'), { recursive: true }).filter((file) => file.endsWith('.dart')).flatMap((file) => [...readFileSync(join(MOBILE, 'lib/ui', file), 'utf8').matchAll(/^(?:\w+ )*class (\w+)/gm)].flatMap(([, name]) => [name, nameOf(name, file)])));
/** The names of what the app draws with a brush of its own. */
const PAINTERS = readdirSync(join(MOBILE, 'lib/ui'), { recursive: true }).filter((file) => file.endsWith('.dart')).flatMap((file) => [...readFileSync(join(MOBILE, 'lib/ui', file), 'utf8').matchAll(/class (\w+) extends (?:CustomPainter|\w+Painter)\b/g)].map(([, name]) => name));

/* ── Walking ───────────────────────────────────────────────────────────────────────────── */

const running = new Set();

/** Starts the app once, and waits until the walk ends or is heard of no more. */
function walk({ folder, reader, language, themes, widths, part, addresses, words, pattern, list, done, went }, from) {
    const child = spawn(FLUTTER, ['test', '--no-pub', VISITING ? `test/${basename(VISITING)}/live_tour.dart` : 'test/live_tour.dart'], {
        cwd: MOBILE, detached: true, stdio: ['ignore', 'pipe', 'pipe'],
        env: {
            ...process.env, SHOT_BASE: base, SHOT_TOKENS: order.file, SHOT_AS: reader, TOUR_DIR: folder, TOUR_LANGUAGE: language, TOUR_THEMES: themes.join(','),
            TOUR_WIDTHS: widths.join(','), TOUR_PART: part, TOUR_FROM: String(from), TOUR_ADDRESSES: addresses, TOUR_WORDS: words, TOUR_STATES: states.join(','),
            ...(flags.press === 'none' ? { TOUR_PRESS: '0' } : flags.press === 'pages' ? { TOUR_PRESS: 'pages' } : {}), ...(pattern ? { TOUR_ONLY: pattern } : {}), ...(list ? { TOUR_LIST: '1' } : {}), ...(flags.pictures ? { TOUR_PICTURES: join(out, 'pictures') } : {}),
            ...(SAYS ? { TOUR_SAYS: '1', TOUR_TWICE: join(LOOKS, 'twice.json'), TOUR_PAINTERS: PAINTERS.join(','), ...WINDOWS[widths[0]], ...(went ? { TOUR_WENT: went } : {}), ...(done ? { TOUR_DONE: done.stops, TOUR_TOLD: done.forms, TOUR_LATER: done.later } : {}) } : {}), ...clock(),
        },
    });
    running.add(child);
    let said = '';
    for (const stream of [child.stdout, child.stderr]) stream.on('data', (more) => { said = (said + more).slice(-6000); });

    return new Promise((done) => {
        let heard = Date.now();
        const watch = setInterval(() => {
            heard = Math.max(heard, statSync(folder).mtimeMs, ...[progressOf(folder, part), aliveOf(folder, part)].filter(existsSync).map((file) => statSync(file).mtimeMs));
            if (Date.now() - heard < PATIENCE) return;
            said = `nothing more was heard of it for ${PATIENCE / 60_000} minutes`;
            kill(child);
        }, 5000);
        child.on('close', () => { clearInterval(watch); running.delete(child); done(said); });
    });
}

/** What was pressed on each page, by its name and by its address; and what was asked for by the press that led to one that has no address of its own. */
function wentBy(records) {
    const plain = (words) => String(words).replace(/[\u200e\u200f\u2066-\u2069]/g, '').replace(/…$/, '').trim();
    const went = new Map();
    const of = (key) => went.get(key) ?? went.set(key, { words: new Set(), asked: new Set() }).get(key);
    for (const { name, address, page, reader, from, presses = [] } of records) {
        for (const key of new Set([name, address])) for (const { path } of presses) for (const one of path) if (plain(one).length > 1) of(key).words.add(plain(one));
        const before = from && records.find((one) => one.reader === reader && one.stop === from);
        const steps = before?.later?.find((one) => one.page === page)?.steps.map(({ words }) => plain(words)).join(' > ');
        for (const { to } of before?.presses?.find(({ path }) => path.map(plain).join(' > ') === steps)?.asks ?? []) of(name).asked.add(asksFor(to));
    }

    return Object.fromEntries([...went].map(([key, { words, asked }]) => [key, { words: [...words], asks: [...asked] }]));
}

/** An address that was asked, without for whom, since when, and how many of what comes: `_asksFor` in `live_says.dart`. */
function asksFor(to) {
    const [path, ...rest] = String(to).split('?');
    const asked = rest.join('?').split('&').filter(Boolean).map((one) => decodeURIComponent(one.replace(/\+/g, ' ')));

    return [path, ...asked.filter((one) => !/^(?:entity|office|companies(?:\[\])?|currency|range|start|end|tax|tax_basis|limit|direction|sort|page|per_page)=/.test(one)).sort()].join(' ');
}

const kill = (child) => { try { process.kill(-child.pid, 'SIGKILL'); } catch { /* It is gone already. */ } };
const progressOf = (folder, part) => join(folder, `progress-${part.split('/')[0]}`);
/** Written anew at every press: a long page is told of once it was gone through. */
const aliveOf = (folder, part) => join(folder, `alive-${part.split('/')[0]}`);
const progress = ({ folder, part }) => (existsSync(progressOf(folder, part)) ? readFileSync(progressOf(folder, part), 'utf8').trim().split('\n') : []);

/** Walks one share of the stops to its end: where a page ended the app, it is taken down and the walk goes on behind it. */
async function share(job) {
    for (let from = 0; ;) {
        const said = await walk(job, from);
        if (/ done$/.test(progress(job).at(-1) ?? '')) return;
        const [, at, name] = / at (\d+) (.*)$/.exec(progress(job).findLast((line) => / at \d+ /.test(line)) ?? '') ?? [];
        if (at === undefined || Number(at) < from) throw new Error(`The app did not start for ${job.reader}: ${said.trim().split('\n').slice(-12).join('\n')}`);
        const why = /The following [^\n]*:\n([^\n]+)/.exec(said)?.[1] ?? said.trim().split('\n').at(-1);
        faults.push({ kind: 'broken', what: `the app ended here: ${why.replace(/\s+/g, ' ').slice(0, 260)}`, file: null, at: null, theme: null, address: name, page: null, name, reader: job.reader, language: job.language, width: null, state: 'ordinary' });
        from = Number(at) + 1;
    }
}

/* ── Judging ───────────────────────────────────────────────────────────────────────────── */

const clean = (text) => text.replace(/[\u200b\u200e\u200f\u202a-\u202e\u2066-\u2069]/g, '').replace(/\s+/g, ' ').trim();

/** The name of a field that asks for the words of one language. */
const IN_A_LANGUAGE = /\b(?:Arabic|English)\b|العربي|بالعربي|الإنجليزي|بالإنجليزي/i;

/** Whoever may open every record there is. */
const owners = new Set();

/** Takes down what one look found, with whose the words are that it read. */
function judged(look, { answers, page, known, themes, book, fileOf }) {
    const { name, address, pressed, by, reader, language, state } = look;
    const mark = faults.length;
    const file = (look.classes.some((one) => CLASSES.has(one)) ? null : /^(mobile\/lib\/[^:]+):/.exec(by ?? '')?.[1]) ?? CLASSES.get(page) ?? null;
    const add = (fault) => faults.push({
        file, at: null, theme: null, width: null, ...fault,
        address: address ?? name, page: page ?? name, name, reader, language, state, ...(pressed.length > 0 ? { pressed: pressed.map((one) => one || 'a part without a name').join('", "') } : {}),
    });
    const note = (kind, what, { file: where, at } = {}) => add({ kind, what, ...(where ? { file: where, at } : {}) });

    for (const fault of look.faults) add({ ...fault, file: fault.file ?? file });
    for (const one of look.refused.filter(() => state === 'ordinary')) {
        const [, status, asked] = /^(\d+) (.*)$/.exec(one);
        // An address out of the list of records, which no page of this reader's led to: it is theirs or not.
        if (/^40[34]$/.test(status) && !owners.has(reader) && address?.startsWith('/') && pressed.length === 0) continue;
        const why = failure(answers.get(asked) ?? {});
        const path = asked.split('?')[0];
        note('answer', `${status} GET ${decodeURIComponent(asked).slice(0, 150)}: ${why?.what ?? String(answers.get(asked)?.message ?? '').slice(0, 160)}`, { file: why?.file ?? (Number(status) >= 500 ? fileOf(path) : null) ?? file, at: null });
    }

    if (state !== 'ordinary') {
        // A page that asked for nothing has nothing to say of it.
        if (look.held.length > 0) heldBack(state, { said: look.said, waits: look.waits }, note, look.held.map((path) => path.replace('/api/v1', '')));
    } else {
        if (look.waits) note('waits', 'the page goes on waiting, and every answer has come');
        // What would have been sent was not, so that the page says it failed is the walk's own doing.
        for (const { state: said, words, file: where, at } of look.wrote?.length > 0 ? [] : look.said) if (['error', 'offline'].includes(said)) note('state', `the page says that something went wrong: "${clean(words)}"`, { file: where, at });

        const texts = textsOf([...answers].map(([path, body]) => [path.replace('/api/v1', '').split('?')[0], body]));
        const read = new Set();
        const chose = pressed.some((one) => READ_IN.test(clean(one ?? '')));
        for (const { text: whole, drawn, of, file: where, at } of look.texts) {
            const text = clean(whole);
            if (text === '' || read.has(`${where} ${at} ${text}`)) continue;
            read.add(`${where} ${at} ${text}`);
            const found = SIGNS.find(([kind, sign]) => sign.test(text) && !(['dictionary', 'code'].includes(kind) && A_NAME.test(text)) && !(kind === 'style' && drawn));
            if (found) {
                // What looks like a key and came with an answer is the server's code, and no word that is missing here.
                const [kind, , what] = found[0] === 'dictionary' && isSaid(found[1].exec(text)[0], texts) ? ['code', null, 'a code where a person reads'] : found;
                note(kind, `${what}: "${text.length > 110 ? `${text.slice(0, 110)}…` : text}"`, { file: where, at });
            }
            if (chose || IN_A_LANGUAGE.test(of ?? '')) continue;
            for (const [run] of text.matchAll(LETTERS[language].foreign)) {
                const fault = /\p{L}{2,}/u.test(run) ? faultOf({ text: clean(run), within: text, alone: !LETTERS[language].mine.test(text) }, language, texts, book) : null;
                if (fault) note(fault.kind, fault.what, { file: fault.file ?? where ?? file, at: fault.at ?? at });
            }
        }
    }

    // What was so before a press was said before it.
    const fresh = faults.splice(mark).filter((fault) => pressed.length === 0 || !known.has(alike(fault)));
    for (const fault of fresh) known.add(alike(fault));
    faults.push(...fresh);
    views.push({ address: address ?? name, page: page ?? name, name, reader, language, width: null, themes, state, from: pressed.at(-1) ?? null, opened: true, classes: look.classes, tall: look.tall, faults: faults.length - mark });
}

/** Reads what one share wrote, look by look: an answer is told once, and holds for every look at that page. */
function read(job) {
    if (SAYS) { for (const line of progress(job)) if (/ none /.test(line)) pageless.add(line.replace(/^.* none /, '')); take(job); return; }
    const start = join(job.folder, `start-${job.part.split('/')[0]}.json`);
    const atStart = Object.entries((existsSync(start) ? parsed(readFileSync(start, 'utf8')) : null) ?? {}).map(([path, body]) => [path, parsed(body)]);
    let [answers, page, known] = [new Map(atStart), null, new Set()];
    const number = (file) => Number(/-(\d+)\.json$/.exec(file)[1]);
    const mine = readdirSync(job.folder).filter((file) => file.startsWith(`look-${job.part.split('/')[0]}-`)).sort((a, b) => number(a) - number(b));
    for (const file of mine) {
        const look = parsed(readFileSync(join(job.folder, file), 'utf8'));
        if (look === null) continue; // The app was stopped while it wrote this one.
        if (look.anew) answers = new Map(atStart);
        for (const [path, body] of Object.entries(look.answers)) answers.set(path, parsed(body));
        const own = look.classes.find((one) => CLASSES.has(one)) ?? null;
        if (look.pressed.length === 0) [page, known] = [own, new Set()];
        judged(look, { ...world, answers, known, page: own ?? page, themes: job.themes });
    }
    for (const line of progress(job)) if (/ none /.test(line)) pageless.add(line.replace(/^.* none /, ''));
}

/** What is written of one stop with --says, under the name a page of the browser's tour is written under. */
function take(job) {
    const [width] = job.widths;
    const part = job.part.split('/')[0];
    // A page that broke while it was told says so itself.
    for (const file of readdirSync(job.folder).filter((name) => name.startsWith(`look-${part}-`) && name.endsWith('.json'))) {
        const look = parsed(readFileSync(join(job.folder, file), 'utf8'));
        if (look === null) continue;
        for (const fault of look.faults) faults.push({ ...fault, address: look.address ?? look.name, page: null, name: look.name, reader: job.reader, language: job.language, width, state: 'ordinary', from: null });
        rmSync(join(job.folder, file));
    }
    for (const file of readdirSync(job.folder).filter((name) => name.startsWith(`told-${part}-`) && name.endsWith('.json'))) {
        const told = parsed(readFileSync(join(job.folder, file), 'utf8'));
        if (told === null) continue; // It is being written.
        const record = recordOf(told, width, WRITTEN);
        const name = CLASSES.get(record.page.split(' ').at(-1)) ?? null;
        for (const sight of told.sights) for (const [theme, picture] of Object.entries(sight.pictures ?? {})) {
            const kept = join(out, 'pictures', `${fileName({ ...record, state: sight.state }, theme, sight.path)}.png`);
            if (existsSync(join(job.folder, picture))) renameSync(join(job.folder, picture), kept);
        }
        for (const { state, layer, said, waits, asks } of told.sights.filter((one) => (one.state ?? 'ordinary') !== 'ordinary')) writeFileSync(join(out, 'held', `${fileName({ ...record, state })}.json`), JSON.stringify({ name: record.name, address: record.address, reader: record.reader, language: record.language, width, state, layer, waits, asked: asks.length, says: said.map(({ state: which, words }) => ({ state: which, words })) }));
        if (!told.led) writeFileSync(join(out, 'says', `${fileName(record)}.json`), JSON.stringify({ ...record, file: name, ...(['none', 'pages'].includes(flags.press) ? { look: flags.press } : {}) }));
        else writeFileSync(join(out, 'says', `${fileName({ ...record, address: `menu ${told.name}` })}.json`), JSON.stringify({ stop: told.name, led: record.page, reader: record.reader, language: record.language, width }));
        rmSync(join(job.folder, file));
        views.push({ address: record.address, page: record.name, name: record.name, reader: record.reader, language: record.language, width, themes: job.themes, state: 'ordinary', from: null, opened: true, classes: told.sights.flatMap(({ classes }) => classes ?? []), faults: 0 });
    }
}

const parsed = (body) => { try { return JSON.parse(body); } catch { return null; } };

/* ── The tour ──────────────────────────────────────────────────────────────────────────── */

const stopServer = await served(order);
const began = Date.now();
const minutes = () => Math.round((Date.now() - began) / 6000) / 10;

const me = async (reader) => {
    const answer = await fetch(`${base}/api/v1/auth/me`, { headers: { Accept: 'application/json', Authorization: `Bearer ${tokens[reader]}` } });

    return answer.ok ? (await answer.json()).user : null;
};

/** What the app has no page for: the pages it is still to be given, and the addresses for a person to judge. */
const apart = (addresses) => {
    const { yes = [], no = [] } = Object.groupBy(addresses, (address) => (STILL_TO_COME.has(router?.placeOf(address)?.name) ? 'yes' : 'no'));

    return { pageless: no, awaited: Object.entries(Object.groupBy(yes, (address) => router.placeOf(address).name)) };
};

/** Writes what was found, and says with a number whether anything was. */
function finish(cut = false) {
    const groups = write(out, { faults, views, ...apart([...pageless]), cut, corners, minutes: minutes(), command: `node tools/screens/tour-phone.mjs ${process.argv.slice(2).join(' ')}`.trim() });
    console.log(`${views.length} looks at ${new Set(views.map(({ page }) => page)).size} pages and forms in ${minutes()} minutes. ${groups.length} different faults, seen ${groups.reduce((sum, { found }) => sum + found.length, 0)} times: ${join(out, 'faults.md')}`);

    return cut ? 2 : Number(groups.length > 0);
}

/** What a sentence is judged by, and the shares that are being walked. */
let world = null;
const underWay = new Set();

const stopAll = () => { for (const child of running) kill(child); };
process.on('exit', stopAll);
for (const signal of ['SIGINT', 'SIGTERM', 'SIGHUP']) {
    process.on(signal, () => {
        stopAll();
        console.log('Stopped. What was seen until now is being read, which can take a minute.');
        for (const job of underWay) read(job);
        process.exit(finish(true));
    });
}

async function tour() {
    router = await theRouter();
    const { fileOf } = await theServer();
    const ownWords = dictionariesOf(readFileSync(join(MOBILE, 'lib/l10n/strings.dart'), 'utf8'));
    world = { fileOf, book: await vocabulary(ownWords) };
    const again = flags.again ? JSON.parse(readFileSync(join(out, 'faults.json'), 'utf8')).views.filter((view) => view.faults > 0 && fits(view)) : null;
    rmSync(LOOKS, { recursive: true, force: true });

    mkdirSync(LOOKS, { recursive: true });
    writeFileSync(join(LOOKS, 'twice.json'), JSON.stringify(nameOf.twice));
    if (SAYS) for (const folder of ['says', 'held']) mkdirSync(join(out, folder), { recursive: true });
    const like = flags.like === 'kept' ? keptBefore('phone') : typeof flags.like === 'string' ? toldIn(flags.like) : [];
    // A page that was only looked at is still to be pressed.
    const before = SAYS && flags['go-on'] ? toldIn(out).filter(({ look }) => !look || flags['go-on'] === 'all' || flags.press === 'none' || look === flags.press) : [];
    const wordsOf = (language) => join(LOOKS, `words-${language}.json`);
    const wentOf = (language) => join(LOOKS, `went-${language}.json`);
    for (const language of new Set(like.map((one) => one.language))) writeFileSync(wentOf(language), JSON.stringify(wentBy(like.filter((one) => one.language === language))));
    // A center has a dictionary of its own beside that of the whole app, and its words are the app's all the same: an act is known by them, and so is a form.
    const every = readdirSync(join(MOBILE, 'lib/l10n'), { recursive: true }).filter((file) => file.endsWith('.dart')).map((file) => dictionariesOf(readFileSync(join(MOBILE, 'lib/l10n', file), 'utf8')));
    for (const language of Object.keys(ownWords)) writeFileSync(wordsOf(language), JSON.stringify([...new Set(every.flatMap((one) => Object.values(one[language])))]));

    const jobs = [];
    const add = async (reader) => {
        const addresses = join(LOOKS, `${reader}.json`);
        const lost = (fault) => faults.push({ ...fault, language: corners[0].language, width: null, state: 'ordinary' });
        const who = reader === 'guest' ? null : await me(reader);
        if (who?.is_owner === true) owners.add(reader);
        const theirs = [];
        // No link and no notice sends somebody to a page that is closed to them.
        for (const { address } of (await firstAddresses(router, order, reader, lost)).all()) if (who === null || (await router.leadsTo(address, who)) !== 'forbidden') theirs.push(address);
        for (const one of like) if (one.reader === reader && !one.led && !/Screen/.test(one.address) && !theirs.includes(one.address)) theirs.push(one.address);
        writeFileSync(addresses, JSON.stringify(theirs));
        for (const [at, [key, mine]] of [...Map.groupBy(corners, ({ language, width }) => (SAYS ? `${language} ${width}` : language))].entries()) {
            const [language, size = ''] = key.split(' ');
            const names = again === null ? null : [...new Set(again.filter((view) => view.reader === reader && view.language === language).map(({ address }) => address))];
            if (names?.length === 0) continue;
            const parts = flags.list || names?.length < 6 ? 1 : workers;
            // What a press opens is judged in one theme: in another for each language, so that both are seen.
            const themes = [...new Set(mine.map(({ theme }) => theme))];
            if (!SAYS) themes.push(...themes.splice(0, at % themes.length));
            const mineBefore = before.filter((one) => one.reader === reader && one.language === language && one.width === size);
            // A page that only a press leads to is opened the way it was found, in whatever window that was.
            const later = [...new Map(before.filter((one) => one.reader === reader || one.reader === 'owner').flatMap((one) => one.later ?? []).sort((a, b) => Number(a.same ?? false) - Number(b.same ?? false)).map((one) => [one.page, one])).values()];
            const done = mineBefore.length + later.length === 0 ? null : { stops: join(LOOKS, `done-${reader}-${language}-${size}.json`), forms: join(LOOKS, `forms-${reader}-${language}-${size}.json`), later: join(LOOKS, `later-${reader}-${language}-${size}.json`) };
            if (done) { writeFileSync(done.stops, JSON.stringify(mineBefore.map(({ stop: one }) => one))); writeFileSync(done.forms, JSON.stringify(mineBefore.flatMap(({ forms = [] }) => forms))); writeFileSync(done.later, JSON.stringify(later)); }
            for (let part = 0; part < parts; part++) {
                const folder = join(LOOKS, [reader, language, size].filter(Boolean).join('-'));
                mkdirSync(folder, { recursive: true });
                jobs.push({ done, went: existsSync(wentOf(language)) ? wentOf(language) : null, folder, reader, language, addresses, words: wordsOf(language), part: `${part}/${parts}`, themes, widths: [...new Set(mine.map(({ width }) => width))], list: Boolean(flags.list), pattern: names ? `^(?:${names.map((one) => one.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).join('|')})$` : only?.source });
            }
        }
    };

    for (const reader of readers) {
        if (reader !== 'guest' && (await me(reader)) === null) stop(`${reader} is not signed in to this database.`);
        await add(reader);
    }
    // Who is not in yet stands before pages of their own: signing in, and choosing a password.
    const whole = readers.includes('owner') && only === null && again === null && !flags.list && !(SAYS && flags.press === 'none');
    if (whole) for (const reader of ['guest', ...people].filter((one) => !readers.includes(one))) if (reader === 'guest' || (await me(reader))?.must_change_password) await add(reader);

    // The first builds the app for all, so the rest wait for it.
    const queue = [...jobs];
    let isBuilt = () => {};
    const built = new Promise((done) => { isBuilt = done; });
    const tell = setInterval(() => {
        const at = jobs.map((job) => progress(job).filter((line) => / at \d+ /.test(line)).length).reduce((sum, one) => sum + one, 0);
        if (at > 0) isBuilt();
        if (SAYS) for (const job of underWay) take(job);
        if (at !== tell.at) console.log(`${tell.at = at} stops opened, ${queue.length} shares to begin, ${minutes()} minutes`);
    }, 30_000);
    const soon = setInterval(() => { if (progress(jobs[0]).length > 0) isBuilt(); }, 1000);
    await Promise.all(Array.from({ length: Math.min(workers, jobs.length) }, async (_, lane) => {
        if (lane > 0) await built;
        for (let job = queue.shift(); job; job = queue.shift()) {
            underWay.add(job);
            try { await share(job); } finally { isBuilt(); }
            underWay.delete(job);
            read(job);
        }
    })).finally(() => { clearInterval(tell); clearInterval(soon); });

    if (flags.list) {
        for (const { reader, language, folder } of jobs) for (const { name, address } of JSON.parse(readFileSync(join(folder, 'stops.json'), 'utf8'))) console.log([reader, language, address ?? '', name].join('\t'));
        return;
    }

    const seen = new Set(views.flatMap(({ classes }) => classes));
    if (whole && flags.press !== 'none' && !flags['go-on']) for (const [name, file] of CLASSES) if (name.endsWith('Screen') && !seen.has(name)) faults.push({ kind: 'closed', what: `nothing led to ${name}: the demonstration has no record of this kind, or no page and no address opens it`, file, at: null, theme: null, address: name, page: name, name, reader: readers[0], language: corners[0].language, width: null, state: 'ordinary' });
    rmSync(LOOKS, { recursive: true, force: true });
}

let code = 2;
try {
    await tour();
    code = flags.list ? 0 : finish();
} catch (error) {
    code = finish(true);
    console.error(error);
}
stopServer();
process.exit(code);
