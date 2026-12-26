#!/usr/bin/env node
/**
 * How heavy and how quick the picture of an office is, by how many work in it.
 *
 *     node tools/office/measure.mjs --json OUT.json [--people 10,30,60,150,300] [--every 60,300] [--seconds 5] [--size 1440x900]
 *     node tools/office/measure.mjs --table OUT.json                     the tables out of what was measured
 *
 * The engine is built as the product is, smaller and packed, and opened in the browser with the houses the planner of the
 * product gives to so many people (`houses.php`), everybody at a desk; the picture shows the first floor, as the page does. For each number of people it says what was fetched, when the first
 * picture stood and when the whole one did, how many pictures a second while they work and while they walk, what one
 * picture asks of the card, what it takes in memory, and that in the middle quality;
 * for the numbers named with --every in the lowest and the highest as well. Then it looks whether anything is drawn while the
 * page is hidden and while nothing moves, and whether a card that was lost brings the same office back.
 * After that the light plan and the management view are laid out with 300 people, by the components of the page itself.
 *
 * THIS CONTAINER HAS NO GRAPHICS CARD. The processor paints, so pictures a second and milliseconds here are those of a machine
 * without a card and say nothing about a computer or a telephone that has one. No real telephone and no real card was
 * measured. What is fetched, how much is drawn and what is held do not depend on that.
 *
 * It ends with 1 where something broke, was drawn that nobody sees, or did not come back.
 */
import { createRequire } from 'node:module';
import { existsSync, mkdtempSync, readFileSync, readdirSync, rmSync, writeFileSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import { createServer } from 'node:http';
import { tmpdir } from 'node:os';
import { dirname, extname, join, resolve } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { gzipSync } from 'node:zlib';

const backend = resolve(dirname(fileURLToPath(import.meta.url)), '../../backend');
const need = createRequire(join(backend, 'package.json'));
const flag = (name, otherwise) => { const n = process.argv.indexOf(`--${name}`); return n < 0 ? otherwise : process.argv[n + 1]; };
const number = (n, digits = 0) => (n === null || n === undefined ? '–' : n.toLocaleString('en-US', { minimumFractionDigits: digits, maximumFractionDigits: digits }));

function tables({ people, plan, holds, size, seconds }) {
    const rows = people.map((o) => `| ${o.people} on ${o.floors} | ${o.quality} | ${number(o.first_mb, 1)} / ${number(o.whole_mb, 1)} | ${number(o.first_s, 1)} / ${number(o.whole_s, 1)} | ${number(o.working, 1)} / ${number(o.walking, 1)} | ${number(o.draws)} | ${number(o.triangles)} | ${number(o.heap_mb)} | ${o.textures} / ${o.geometries} |`);
    return [
        `A window of ${size}. The processor painted: the columns marked with * are those of a machine without a graphics card. A real card and a real telephone were not measured.`, '',
        '| People, floors | Quality | Fetched for the first picture / the whole one, MB | First picture / whole one, s * | Pictures a second, at work / walking * | Draws a picture | Triangles | Memory of the page, MB | Textures / shapes held |',
        '|---|---|---:|---:|---:|---:|---:|---:|---:|', ...rows, '',
        `- Hidden: ${holds.hidden} pictures in ${seconds} seconds, and ${holds.asked_while_hidden} requests. Nothing moves and nothing changed: ${holds.still} pictures. Looked at again: ${holds.again}.`,
        `- The graphics card is lost: the page is ${holds.lost ? 'told' : 'NOT told'}, ${holds.while_lost} pictures are drawn without it, and ${holds.back ? `the same office stands again ${number(holds.back_ms)} ms after it came back` : 'IT DID NOT COME BACK'}.`, '',
        '| With 300 people | Laid out and painted, ms * | One of ten changes painted, ms * | Elements |', '|---|---:|---:|---:|',
        ...plan.map((o) => `| ${o.name} | ${number(o.first_ms)} | ${number(o.change_ms)} | ${number(o.elements)} |`),
    ].join('\n');
}

if (flag('table')) {
    console.log(tables(JSON.parse(readFileSync(flag('table'), 'utf8'))));
    process.exit(0);
}

const [out, seconds] = [flag('json'), Number(flag('seconds', 5))];
const [width, height] = flag('size', '1440x900').split('x').map(Number);
const crowds = flag('people', '10,30,60,150,300').split(',').map(Number);
const every = flag('every', '60,300').split(',').map(Number); // these in the lowest and the highest quality as well
if (!out) { console.error('--json has to be named.'); process.exit(1); }

// ---- built as the product is
const at = mkdtempSync(join(tmpdir(), 'premier-measure-'));
const houses = JSON.parse(execFileSync('php', [join(backend, '../tools/office/houses.php'), ...new Set([...crowds, 30, 300])].map(String), { maxBuffer: 1e8 }));
// Two pages that stand nowhere: they are written here and given to the build.
const [PICTURE, PLAN] = ['picture', 'plan'].map((name) => join(backend, `resources/js/measured-${name}.js`));
const LOOKS = `
import cast from '../office/cast.json' with { type: 'json' };
const names = Object.keys(cast.cast);
const dressed = (figures) => figures.map((one, n) => { const [cloth, accent] = cast.cast[names[(n * 4) % names.length]].usual; return { ...one, look: { cast: names[(n * 4) % names.length], cloth, accent } }; });
`;
const OPENS = `${LOOKS}
import { openOffice } from './office/engine.js';
const canvas = Object.assign(document.createElement('canvas'), { style: 'display:block;width:100vw;height:100vh' });
document.body.style.margin = 0;
document.body.append(canvas);
const asked = new URLSearchParams(location.search);
const { layout, figures } = window.house;
window.people = dressed(figures);
window.office = openOffice(canvas, { quality: asked.get('quality'), motion: 'full', light: 'light', sign: { name: 'Premier' }, onReady() { window.isReady = true; }, onTrouble(what) { window.trouble = what; } });
window.office.setLayout(layout);
window.office.setFigures(window.people);
window.office.setGatherings([]);
`;
const PAGE = `${LOOKS}
import { createApp, h, nextTick, shallowRef } from 'vue';
import { createPinia } from 'pinia';
import { createMemoryHistory, createRouter } from 'vue-router';
import '../css/app.css';
import FlatPlan from './components/workforce/office/FlatPlan.vue';
import ManagementList from './components/workforce/office/ManagementList.vue';
import { i18nPlugin } from './i18n/index.js';
const { layout, figures: sitting } = window.house;
const STATES = ['working', 'working', 'reviewing', 'waiting_answer', 'available', 'working', 'meeting', 'queued'];
const figures = dressed(sitting).map((one, n) => ({
    ...one, name: 'Invented ' + n, name_ar: 'مبتكر ' + n, title: 'Financial Analyst', title_ar: 'محلل مالي', department: { id: 1 + (n % 9), name: 'Finance', name_ar: 'المالية' }, role: 'financial_analyst',
    state: STATES[n % STATES.length], said: { en: 'Works on a result', ar: 'يعمل على نتيجة' }, doing: n % 3 ? { title: 'Invented work ' + n } : null, is_at_work: true, is_withheld: false, waiting: 0, since: '2026-06-08T07:00:00Z', desk: { room: one.room, seat: one.seat },
}));
const count = (key) => Object.fromEntries([...new Set(figures.map(key))].map((id) => [id, { at_work: figures.filter((one) => key(one) === id).length, of: figures.filter((one) => key(one) === id).length }]));
const floorOf = new Map(layout.floors.flatMap((floor) => floor.rooms.map((room) => [room.id, floor.id])));
const picture = shallowRef({ layout, figures, gatherings: [], counts: { floors: count((one) => floorOf.get(one.room)), rooms: count((one) => one.room), at_work: 300 }, office: { zone: 'Asia/Kuwait' } });
const painted = () => new Promise((done) => { requestAnimationFrame(() => { const door = new MessageChannel(); door.port1.onmessage = done; door.port2.postMessage(0); }); });
window.lay = async (which) => {
    const place = Object.assign(document.createElement('div'), { style: 'height:100vh' });
    document.body.append(place);
    const app = createApp({ render: () => (which === 'list'
        ? h(ManagementList, { figures: picture.value.figures, layout, zone: 'Asia/Kuwait' })
        : h(FlatPlan, { picture: picture.value, place: which === 'house' ? { building: true, floor: layout.floors[0].id } : { building: false, floor: layout.floors[0].id } })) });
    app.use(createPinia());
    app.use(i18nPlugin);
    app.use(createRouter({ history: createMemoryHistory(), routes: [{ path: '/:any(.*)*', component: { render: () => null } }] }));
    app.config.errorHandler = (e) => { throw e; };
    app.config.warnHandler = () => {};
    let from = performance.now();
    app.mount(place);
    await painted();
    const first = performance.now() - from;
    const changes = [];
    for (let n = 0; n < 5; n++) {
        picture.value = { ...picture.value, figures: picture.value.figures.map((one, i) => (i % 30 === n ? { ...one, state: 'waiting_answer', mark: 'waits', doing: { title: 'Another ' + n } } : one)) };
        from = performance.now();
        await nextTick();
        await painted();
        changes.push(performance.now() - from);
    }
    const elements = place.querySelectorAll('*').length;
    app.unmount();
    place.remove();
    return { first_ms: first, change_ms: changes.sort((a, b) => a - b)[2], elements };
};
window.isReady = true;
`;
const { build } = await import(pathToFileURL(need.resolve('vite').replace(/index\.cjs$/, 'dist/node/index.js')).href);
const plugin = async (name) => (await import(pathToFileURL(need.resolve(name)).href)).default;
let server, browser;
const wrong = [];

try {
    for (const [name, file, code] of [['picture', PICTURE, OPENS], ['plan', PLAN, PAGE]]) {
        await build({
            configFile: false, logLevel: 'error', base: './', root: backend,
            plugins: [(await plugin('@vitejs/plugin-vue'))(), (await plugin('@tailwindcss/vite'))(), { name: 'premier:measured', enforce: 'pre', resolveId: (id) => (id === file ? id : null), load: (id) => (id === file ? code : null) }],
            build: { outDir: join(at, name), cssCodeSplit: false, copyPublicDir: false, rollupOptions: { input: { page: file }, output: { entryFileNames: 'page.js' } } },
        });
        const styles = readdirSync(join(at, name, 'assets')).filter((one) => one.endsWith('.css')).map((one) => `<link rel="stylesheet" href="assets/${one}">`).join('');
        writeFileSync(join(at, name, 'index.html'), `<!doctype html><html lang="ar" dir="rtl"><head><meta charset="utf-8">${styles}</head><body><script type="module" src="page.js"></script></body></html>`);
    }

    // Texts go packed, as the server of the product sends them.
    const KINDS = { '.html': 'text/html', '.js': 'text/javascript', '.css': 'text/css', '.json': 'application/json', '.webp': 'image/webp', '.jpg': 'image/jpeg', '.svg': 'image/svg+xml' };
    server = createServer((request, answer) => {
        const file = join(at, decodeURIComponent(new URL(request.url, 'http://x').pathname));
        if (!file.startsWith(at) || !existsSync(file)) { answer.writeHead(404).end(); return; }
        const kind = KINDS[extname(file)] ?? 'application/octet-stream';
        const body = readFileSync(file);
        const packed = /text|json|svg/.test(kind);
        answer.writeHead(200, { 'Content-Type': kind, ...(packed ? { 'Content-Encoding': 'gzip' } : {}) }).end(packed ? gzipSync(body) : body);
    });
    await new Promise((done) => { server.listen(0, '127.0.0.1', done); });
    const address = `http://127.0.0.1:${server.address().port}`;
    const { chromium } = createRequire('/')('playwright');
    browser = await chromium.launch({ args: ['--use-gl=angle', '--use-angle=swiftshader', '--enable-unsafe-swiftshader', '--enable-precise-memory-info', '--js-flags=--expose-gc'] });

    const opened = async (where, many, quality = 'middle') => {
        const page = await browser.newPage({ viewport: { width, height }, deviceScaleFactor: 1 });
        page.setDefaultTimeout(180_000);
        page.on('console', (m) => { if (m.type() === 'error') console.error(m.text().slice(0, 300)); });
        page.on('pageerror', (e) => { wrong.push(e.message.slice(0, 200)); });
        page.on('response', (r) => { if (r.status() >= 400) wrong.push(`${r.status()} ${new URL(r.url()).pathname}`); });
        await page.addInitScript(({ house }) => { performance.setResourceTimingBufferSize(5000); window.house = house; }, { house: houses[many] });
        await page.goto(`${address}/${where}/index.html?quality=${quality}`);
        await page.waitForFunction('window.isReady || window.trouble', null, { timeout: Number(flag("patience", 180)) * 1000, polling: 20 }).catch((e) => { throw new Error(`${where}, ${many} people: ${e.message.split('\n')[0]} ${wrong.join('; ').slice(0, 600)}`); });
        return page;
    };
    const fetched = () => ({ now: performance.now(), bytes: performance.getEntriesByType('resource').reduce((sum, one) => sum + one.transferSize, 0) });
    const drawn = (ms) => new Promise((done) => { const before = window.office.stats().frames; setTimeout(() => done(window.office.stats().frames - before), ms); });

    /** Once nothing more was fetched for a while: when the last file came. */
    const settles = (page) => page.evaluate(() => new Promise((done) => {
        const files = () => performance.getEntriesByType('resource');
        const last = () => Math.max(...files().map((one) => one.responseEnd));
        const look = () => { if (performance.now() - last() < 3000) { setTimeout(look, 200); return; } done({ now: last(), bytes: files().reduce((sum, one) => sum + one.transferSize, 0) }); };
        look();
    }));

    const people = [];
    for (const [count, quality] of crowds.flatMap((n) => (every.includes(n) ? ['low', 'middle', 'high'] : ['middle']).map((q) => [n, q]))) {
        const floors = houses[count].layout.floors.length;
        const page = await opened('picture', count, quality);
        const first = await page.evaluate(fetched);
        const whole = await settles(page);
        const working = await page.evaluate(drawn, seconds * 1000);
        const stats = await page.evaluate('office.stats()');
        if (stats.figures !== count) wrong.push(`${count} were asked for and ${stats.figures} are there`);
        // A third of them change their places with each other.
        await page.evaluate(() => { const figures = window.people; const n = Math.max(2, Math.floor(figures.length / 3)); window.office.setFigures(figures.map((one, i) => (i < n ? { ...one, room: figures[(i + 1) % n].room, seat: figures[(i + 1) % n].seat, posture: 'works_at_desk' } : one))); });
        const walking = await page.evaluate(drawn, seconds * 1000);
        const heap = await page.evaluate(() => { window.gc?.(); return performance.memory.usedJSHeapSize; });
        people.push({
            people: count, floors, quality, first_mb: first.bytes / 1e6, whole_mb: Math.max(whole.bytes, first.bytes) / 1e6, first_s: first.now / 1000, whole_s: Math.max(whole.now, first.now) / 1000,
            working: working / seconds, walking: walking / seconds, draws: stats.draws, triangles: stats.triangles, heap_mb: heap / 1e6, textures: stats.textures, geometries: stats.geometries, frame_ms: stats.frame_ms,
        });
        await page.close();
        console.log(`${count} people, ${quality}: first picture ${number(first.now / 1000, 1)} s, ${number(working / seconds, 1)} pictures a second, ${stats.draws} draws, ${number(stats.triangles)} triangles`);
    }

    // ---- nobody looks, nothing moves, the card is lost
    const page = await opened('picture', 30);
    await settles(page);
    const holds = await page.evaluate(async (ms) => {
        const wait = (time) => new Promise((done) => { setTimeout(done, time); });
        const { office } = window;
        const frames = () => office.stats().frames;
        const during = async (time) => { const before = frames(); await wait(time); return frames() - before; };
        const until = async (what, most) => { for (const end = performance.now() + most; performance.now() < end; await wait(20)) if (what()) return true; return false; };
        let hides = true;
        Object.defineProperty(document, 'hidden', { configurable: true, get: () => hides });
        document.dispatchEvent(new Event('visibilitychange'));
        await wait(500);
        const files = performance.getEntriesByType('resource').length;
        const hidden = await during(ms);
        const asked = performance.getEntriesByType('resource').length - files;
        hides = false;
        document.dispatchEvent(new Event('visibilitychange'));
        const again = await during(ms);
        const card = document.querySelector('canvas').getContext('webgl2').getExtension('WEBGL_lose_context');
        card.loseContext();
        const lost = await until(() => window.trouble === 'lost', 5000);
        const whileLost = await during(1500);
        const [before, from] = [office.stats(), performance.now()];
        card.restoreContext();
        const back = await until(() => window.trouble === 'back' && frames() > before.frames, 60_000);
        const took = performance.now() - from;
        await wait(3000);
        const same = office.stats().figures === before.figures && office.stats().draws > 0;
        window.trouble = null;
        office.setMotion('still');
        await wait(2000);
        return { hidden, asked_while_hidden: asked, again, lost, while_lost: whileLost, back: back && same, back_ms: took, still: await during(ms) };
    }, seconds * 1000);
    await page.close();
    if (holds.hidden || holds.asked_while_hidden) wrong.push('something is done while the page is hidden');
    if (holds.still) wrong.push('something is drawn while nothing moves');
    if (!holds.again) wrong.push('nothing is drawn once the page is seen again');
    if (!holds.lost || !holds.back || holds.while_lost) wrong.push('the card that was lost');

    // ---- the same office without a picture
    const flat = await opened('plan', 300);
    const plan = [];
    for (const [which, name] of [['floor', 'The light plan, one floor'], ['house', 'The light plan, the whole house'], ['list', 'The management view']]) {
        await flat.evaluate(`lay('${which}')`); // once for the code
        plan.push({ name, ...(await flat.evaluate(`lay('${which}')`)) });
    }
    if (plan.some((one) => one.elements < 100)) wrong.push('the plan is empty');

    const said = { size: `${width}x${height}`, seconds, painted_by: 'the processor (SwiftShader); no graphics card and no telephone was measured', people, holds, plan, wrong };
    writeFileSync(out, `${JSON.stringify(said, null, 2)}\n`);
    if (wrong.length) console.error('wrong:', wrong.join('; '));
    console.log(`Written to ${out}`);
} finally {
    await browser?.close();
    server?.close();
    rmSync(at, { recursive: true, force: true });
}
process.exit(wrong.length ? 1 : 0);
