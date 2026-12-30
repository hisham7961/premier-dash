/*
 * How quickly the pages come, and how evenly they move: one release beside another over the same world, on the same machine, in turns.
 *
 *   node tools/screens/speed.mjs --before=8400 --after=8590 --tokens=/path/tokens.json --out=FOLDER [--runs=5] [--as=owner] [--corners=ar-dark-1440,ar-dark-390] / /finance /legal …
 *   … --after=8590 alone      one release by itself
 *
 * Every opening is a new browser with nothing kept, the hardest there is, and begins when the one before has ended: a page with a building
 * keeps the graphics of the machine busy for a while after it was closed, and the next one would be measured behind it. A window as narrow as a telephone's has a processor a
 * quarter as quick. It writes FOLDER/speed.md, for a person, and FOLDER/speed.json. Each number is the middle one of its runs.
 *
 *   sent      what the page took over the wire, scripts and styles as a server compresses them, in KB
 *   first     when the first thing was drawn; `largest`, when the largest was; `come`, when nothing on the page was still on its way
 *   answered  when the last answer of the server came that the page had waited for; from then to `come` is the page's own time
 *   worked    what the page took of the processor by then, whatever else ran beside it
 *   held      how long the processor could not answer a finger before the page had come: what tasks took over 50 ms
 *   moved     how far things jumped while they came (CLS; 0.1 and less is good)
 *   even      how many of a hundred frames came in time while the page opened and was scrolled, on this machine, without a graphics card
 *   paints    what is set in motion besides place and transparency, which a graphics card moves by itself
 */
import { createRequire } from 'node:module';
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { gzipSync } from 'node:zlib';
import { onThatDay } from './looks/day.mjs';

const args = process.argv.slice(2);
const opt = (name, other) => args.find((one) => one.startsWith(`--${name}=`))?.slice(name.length + 3) ?? other;
const { chromium } = createRequire(opt('playwright', process.env.PLAYWRIGHT_PATH ? `${process.env.PLAYWRIGHT_PATH}/` : '/opt/node22/lib/node_modules/'))('playwright');
const paths = args.filter((one) => !one.startsWith('--'));
const token = JSON.parse(readFileSync(opt('tokens'), 'utf8'))[opt('as', 'owner')];
const releases = Object.entries({ before: opt('before'), after: opt('after') }).filter(([, port]) => port);
const [runs, corners, OUT] = [Number(opt('runs', 5)), opt('corners', 'ar-dark-1440,ar-dark-390').split(','), opt('out', '.')];

/** Runs in the page before anything of it: takes down when things happened. */
function watcher() {
    const seen = globalThis.__speed = { largest: 0, moved: 0, held: 0, come: null, frames: [], paints: {} };
    const watch = (type, each) => { try { new PerformanceObserver((list) => list.getEntries().forEach(each)).observe({ type, buffered: true }); } catch { /* This browser does not tell it. */ } };
    watch('largest-contentful-paint', ({ startTime }) => { seen.largest = startTime; });
    watch('layout-shift', ({ value, hadRecentInput }) => { if (!hadRecentInput) seen.moved += value; });
    watch('longtask', ({ startTime, duration }) => { if (seen.come === null || startTime < seen.come) seen.held += Math.max(0, duration - 50); });
    const quiet = new Set(['transform', 'translate', 'scale', 'rotate', 'opacity', 'offset', 'easing', 'composite', 'computedOffset', 'offsetDistance']);
    const isThere = () => Boolean(document.querySelector('main, form')?.innerText.trim()) && ![...document.querySelectorAll('[aria-busy="true"]')].some((el) => el.checkVisibility());
    let last = null, still = 0;
    const each = (now) => {
        if (seen.come === null && isThere()) { still += 1; if (still === 3) seen.come = performance.now(); } else if (seen.come === null) still = 0;
        if (seen.come !== null && last !== null) seen.frames.push(now - last);
        last = now;
        for (const one of document.getAnimations?.() ?? []) {
            if (one.playState !== 'running' || !one.effect?.getKeyframes) continue;
            const frames = one.effect.getKeyframes();
            for (const what of new Set(frames.flatMap(Object.keys))) if (!quiet.has(what)) (seen.paints[what] ??= new Set()).add(`${one.animationName ?? one.transitionProperty ?? 'script'} on ${one.effect.target?.tagName?.toLowerCase()}.${String(one.effect.target?.className?.baseVal ?? one.effect.target?.className ?? '').split(' ')[0]}`);
        }
        requestAnimationFrame(each);
    };
    requestAnimationFrame(each);
}

const sizes = new Map(); // of each script and style sheet, compressed
async function opened(port, path, corner) {
    const browser = await chromium.launch();
    try {
        // Something is drawn once before, so that no page pays for the start of the browser itself.
        const first = await browser.newPage();
        await first.setContent('<p>…</p>');
        await first.waitForTimeout(400);

        return await openedIn(browser, port, path, corner);
    } finally {
        await browser.close();
    }
}

async function openedIn(browser, port, path, [locale, theme, width]) {
    const isNarrow = Number(width) < 600;
    const context = await browser.newContext({ locale, bypassCSP: true, viewport: { width: Number(width), height: isNarrow ? 844 : 900 }, isMobile: isNarrow, hasTouch: isNarrow });
    await context.addInitScript(({ is, language, ground }) => { sessionStorage.setItem('premier.token', is); localStorage.setItem('premier.locale', language); localStorage.setItem('premier.theme', ground); }, { is: token, language: locale, ground: theme });
    if (opt('now')) await context.addInitScript({ content: onThatDay(opt('now')) });
    await context.addInitScript(watcher);
    const page = await context.newPage();
    const more = await context.newCDPSession(page);
    await more.send('Performance.enable', { timeDomain: 'threadTicks' });
    if (isNarrow) await more.send('Emulation.setCPUThrottlingRate', { rate: 4 });
    const parts = { script: 0, style: 0, font: 0, image: 0, answer: 0, asked: 0 };
    const reads = [];
    page.on('response', (answer) => {
        const url = answer.url(), type = answer.request().resourceType();
        parts.asked += 1;
        const kind = { script: 'script', stylesheet: 'style', font: 'font', image: 'image', fetch: 'answer', xhr: 'answer' }[type];
        if (!kind) return;
        reads.push((async () => {
            if (!sizes.has(`${url}`) || kind === 'answer') { const body = await answer.body().catch(() => Buffer.alloc(0)); sizes.set(url, kind === 'font' || kind === 'image' ? body.length : gzipSync(body).length); }
            parts[kind] += sizes.get(url);
        })());
    });
    await page.goto(`http://127.0.0.1:${port}${path}`, { waitUntil: 'commit' });
    await page.waitForFunction(() => globalThis.__speed.come !== null, null, { timeout: 90_000 });
    const worked = (await more.send('Performance.getMetrics')).metrics.find(({ name }) => name === 'TaskDuration').value * 1000;
    await page.waitForTimeout(1500); // while it opens
    for (let one = 0; one < 12; one++) { await page.mouse.wheel(0, 160); await page.waitForTimeout(60); }
    await page.waitForLoadState('networkidle', { timeout: 20_000 }).catch(() => {});
    await Promise.all(reads);
    const told = await page.evaluate(() => {
        const { largest, moved, held, come, frames, paints } = globalThis.__speed;

        const answers = performance.getEntriesByType('resource').filter(({ name, responseEnd }) => name.includes('/api/') && responseEnd <= come).map(({ responseEnd }) => responseEnd);

        return { first: performance.getEntriesByName('first-contentful-paint')[0]?.startTime ?? null, answered: answers.length === 0 ? null : Math.max(...answers), largest, come, held, moved, frames, paints: Object.fromEntries(Object.entries(paints).map(([what, on]) => [what, [...on].slice(0, 6)])), nodes: document.querySelectorAll('*').length };
    });
    await context.close();
    const kilo = (bytes) => bytes / 1024;

    return { sent: kilo(parts.script + parts.style + parts.font + parts.image + parts.answer), script: kilo(parts.script), style: kilo(parts.style), font: kilo(parts.font), asked: parts.asked, worked, ...told, even: told.frames.length === 0 ? null : (100 * told.frames.filter((time) => time < 25).length) / told.frames.length };
}

const middle = (all) => { const known = all.filter((one) => one !== null && one !== undefined).sort((a, b) => a - b); return known.length === 0 ? null : known[Math.floor(known.length / 2)]; };
const NUMBERS = ['sent', 'script', 'style', 'font', 'asked', 'first', 'largest', 'answered', 'come', 'worked', 'held', 'moved', 'even', 'nodes'];
const all = [];
for (const corner of corners) for (const path of paths) {
    const met = Object.fromEntries(releases.map(([name]) => [name, []]));
    for (let run = 0; run < runs; run++) for (const [name, port] of run % 2 === 0 ? releases : [...releases].reverse()) {
        try { met[name].push(await opened(port, path, corner.split('-'))); } catch (error) { console.log(`${path} (${corner}, ${name}): ${error.message.split('\n')[0].slice(0, 140)}`); }
    }
    const row = { path, corner, ...Object.fromEntries(releases.map(([name]) => [name, { ...Object.fromEntries(NUMBERS.map((what) => [what, middle(met[name].map((one) => one[what]))])), paints: Object.assign({}, ...met[name].map((one) => one.paints)) }])) };
    all.push(row);
    console.log(`${path} (${corner}): ${releases.map(([name]) => `${name} come ${Math.round(row[name].come)} ms, ${Math.round(row[name].sent)} KB, even ${Math.round(row[name].even)}%`).join('; ')}`);
}

const written = { sent: (n) => Math.round(n), asked: (n) => n, first: (n) => Math.round(n), largest: (n) => Math.round(n), answered: (n) => Math.round(n), come: (n) => Math.round(n), worked: (n) => Math.round(n), held: (n) => Math.round(n), moved: (n) => n.toFixed(3), even: (n) => Math.round(n) };
const lines = ['# How quickly the pages come', '', `The middle one of ${runs} openings each, with nothing kept from before. KB and milliseconds.`, ''];
for (const corner of corners) {
    lines.push(`## ${corner}`, '', `| Page | ${Object.keys(written).join(' | ')} |`, `| --- |${Object.keys(written).map(() => ' ---: |').join('')}`);
    const mine = all.filter((one) => one.corner === corner);
    const cell = (what, values) => values.map((value) => (value === null ? 'not known' : written[what](value))).join(' → ');
    for (const row of mine) lines.push(`| ${row.path} | ${Object.keys(written).map((what) => cell(what, releases.map(([name]) => row[name][what]))).join(' | ')} |`);
    if (mine.length > 1) lines.push(`| the middle page | ${Object.keys(written).map((what) => cell(what, releases.map(([name]) => middle(mine.map((row) => row[name][what]))))).join(' | ')} |`);
    lines.push('');
}
const [latest] = releases.at(-1);
const paints = new Map();
for (const row of all) for (const [what, on] of Object.entries(row[latest].paints)) for (const one of on) { const key = `${what}: ${one}`; paints.set(key, new Set([...(paints.get(key) ?? []), row.path])); }
lines.push('## What is set in motion besides place and transparency', '', ...(paints.size === 0 ? ['Nothing.'] : [...paints].sort((a, b) => b[1].size - a[1].size).map(([what, on]) => `- ${what}, on ${on.size} pages, first ${[...on][0]}`)), '');
mkdirSync(OUT, { recursive: true });
writeFileSync(join(OUT, 'speed.md'), lines.join('\n'));
writeFileSync(join(OUT, 'speed.json'), JSON.stringify(all, null, 1));
console.log(`Written: ${join(OUT, 'speed.md')}`);
