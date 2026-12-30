/*
 * What each reader finds on a page, before and now. A page asks the server several questions, and a reader with half the rights has some of them
 * refused: what they could read and do then, they can read and do now.
 *
 *   node tools/screens/rights.mjs --before=8400 --after=8590 --tokens=/path/tokens.json [--readers=analyst,lawyer] [--part=1/3] /legal /finance …
 *   … --pages=FILE     addresses one a line
 *   … --now=2026-12-30T06:00:00Z   the day of the world that is shown
 *   … --workers=4      so many windows at once
 *
 * It prints one line for each reader and page where the two differ in more than their looks, and what differs: `closed` nothing but a refusal is
 * left, `opened` the other way round, `fields` nothing can be filled in or chosen any more, `acts` nothing can be done, `figures` most amounts are
 * gone, `words` most of what was said is gone, `refused` a question the server refuses now and was not asked before, `raised` a fault of the page
 * itself, by its own words, that it did not have before. The owner is not asked, whom the tour follows everywhere.
 */
import { createRequire } from 'node:module';
import { readFileSync } from 'node:fs';
import { onThatDay } from './looks/day.mjs';

const args = process.argv.slice(2);
const opt = (name, other) => args.find((one) => one.startsWith(`--${name}=`))?.slice(name.length + 3) ?? other;
const { chromium } = createRequire(opt('playwright', '/opt/node22/lib/node_modules/'))('playwright');
const tokens = JSON.parse(readFileSync(opt('tokens'), 'utf8'));
const pages = [...args.filter((one) => !one.startsWith('--')), ...(opt('pages') ? readFileSync(opt('pages'), 'utf8').split('\n').filter(Boolean) : [])];
const readers = opt('readers')?.split(',') ?? Object.keys(tokens).filter((one) => typeof tokens[one] === 'string' && one !== 'owner');
const [part, of] = opt('part', '1/1').split('/').map(Number);
const browser = await chromium.launch();

/** Runs in the browser: whether the page has come. */
const isThere = () => Boolean(document.querySelector('main, form')?.innerText.trim()) && ![...document.querySelectorAll('[aria-busy="true"]')].some((el) => el.checkVisibility());
/** Runs in the browser: what this reader finds. What a page puts into the bar above it counts as its own, and the way through a center does not, wherever it stands. */
const found = () => {
    const main = document.querySelector('main') ?? document.body;
    const ways = [...main.querySelectorAll('nav, .cnav')].filter((el, at, all) => !all.some((one) => one !== el && one.contains(el)));
    const own = [...document.querySelectorAll('input, select, textarea, button, a[href]')].filter((el) => (main.contains(el) || el.closest('#bar-acts, #row-acts, #bar-scope, #row-scope, #bar-kept')) && !ways.some((way) => way.contains(el)) && el.checkVisibility({ visibilityProperty: true }));
    const text = (el) => el.innerText.replace(/[\u2060\u2066-\u2069\u200e\u200f]/g, '');
    /** 4,461.00 and 4,461 are one amount. */
    const plain = (amount) => Number(amount.replaceAll(',', ''));
    const words = (el) => (text(el).match(/\p{L}{2,}/gu) ?? []).length;

    return {
        at: location.pathname, words: ways.reduce((sum, way) => sum - words(way), words(main)), figures: [...new Set(text(main).match(/\d[\d,]*\.\d{2,3}\b/g) ?? [])].map(plain), numbers: [...new Set((text(main).match(/\d[\d,]*(?:\.\d+)?/g) ?? []).map(plain))],
        fields: own.filter((el) => el.matches('input, select, textarea')).length, acts: own.filter((el) => el.matches('button, a[href]')).length,
    };
};

/** What the page tells the server of a fault of its own: the words of the fault. */
function saidOf(body) {
    try { const said = JSON.parse(body); return String(said.message ?? said.title ?? said.kind ?? 'a fault').split('\n')[0].slice(0, 120); } catch { return 'a fault'; }
}

async function look(context, port, path) {
    const page = await context.newPage(), refused = new Set(), raised = new Set();
    page.on('response', (answer) => {
        const { pathname } = new URL(answer.url());
        if (answer.status() === 403) refused.add(pathname.replace(/\d+/g, 'N'));
        if (answer.status() >= 500) raised.add(`${answer.status()} ${pathname.replace(/\d+/g, 'N')}`);
    });
    // The page tells the server of what went wrong in it, and hears of nothing it has caught itself.
    page.on('request', (asked) => { if (asked.method() === 'POST' && asked.url().endsWith('/client-errors')) raised.add(saidOf(asked.postData())); });
    page.on('pageerror', (error) => raised.add(error.message.split('\n')[0].slice(0, 120)));
    try {
        await page.goto(`http://127.0.0.1:${port}${path}`, { waitUntil: 'networkidle', timeout: 60_000 });
        await page.waitForFunction(isThere, null, { timeout: 30_000 });

        return { ...await page.evaluate(found), refused: [...refused], raised: [...raised] };
    } catch (error) { return { failed: error.message.split('\n')[0].slice(0, 120), raised: [...raised] }; } finally { await page.close(); }
}

/** Nothing but a refusal: few words, no amount, nothing to fill in. */
const isShut = (one) => one.refused.length > 0 && one.words < 45 && one.figures.length === 0 && one.fields === 0;
function differs(was, is) {
    const all = is.raised.filter((one) => !was.raised.includes(one)).map((one) => `raised ${one}`);
    if (was.failed || is.failed) return was.failed === is.failed ? all : [`did not open: ${was.failed ?? 'before it did'} / ${is.failed ?? 'now it does'}`, ...all];
    if (was.at !== is.at) all.push(`led to ${was.at}, now to ${is.at}`);
    if (!isShut(was) && isShut(is)) all.push('closed');
    if (isShut(was) && !isShut(is) && is.figures.length > 0) all.push('opened');
    // A choice may be a press now: what counts is that there is nothing in its place.
    if (was.fields > 0 && is.fields === 0 && is.acts < was.acts + was.fields) all.push(`fields ${was.fields} → 0`);
    if (was.acts > 1 && is.acts === 0) all.push(`acts ${was.acts} → 0`);
    if (was.figures.length > 1 && was.figures.filter((one) => is.numbers.includes(one)).length < was.figures.length / 3) all.push(`figures ${was.figures.length} → ${is.figures.length}`);
    if (was.words > 60 && is.words < was.words / 4) all.push(`words ${was.words} → ${is.words}`);
    const now = is.refused.filter((one) => !was.refused.includes(one));
    if (now.length > 0) all.push(`refused ${now.join(' ')}`);

    return all;
}

const queue = readers.flatMap((reader) => pages.map((path) => [reader, path])).filter((_, place) => place % of === part - 1);
const lines = []; let looked = 0;
await Promise.all(Array.from({ length: Number(opt('workers', 2)) }, async () => {
    let context = null, whose = null;
    while (queue.length > 0) {
        const [reader, path] = queue.shift();
        if (whose !== reader) {
            await context?.close(); whose = reader;
            context = await browser.newContext({ bypassCSP: true, locale: 'en', reducedMotion: 'reduce', viewport: { width: 1440, height: 900 } });
            if (opt('now')) await context.addInitScript({ content: onThatDay(opt('now')) });
            await context.addInitScript((token) => { sessionStorage.setItem('premier.token', token); localStorage.setItem('premier.locale', 'en'); localStorage.setItem('premier.theme', 'light'); }, tokens[reader]);
            await context.route(/\.woff2$/, (route) => route.abort());
        }
        const [was, is] = [await look(context, opt('before'), path), await look(context, opt('after'), path)];
        looked += 1;
        const said = differs(was, is);
        if (said.length > 0) lines.push(`${reader}\t${path}\t${said.join('; ')}`);
        if (args.includes('--all')) console.log(`${reader}\t${path}\t${JSON.stringify({ was: { ...was, numbers: undefined, figures: was.figures?.length }, is: { ...is, numbers: undefined, figures: is.figures?.length } })}`);
    }
    await context?.close();
}));
await browser.close();
console.log(`${looked} pages looked at by ${readers.length} readers, ${lines.length} differ in more than their looks.\n`);
for (const line of lines.sort()) console.log(line);
