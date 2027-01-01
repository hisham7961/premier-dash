/*
 * How the room of a page is used: how far down its first piece begins, and which of its pieces are more than half empty. What a judge
 * sees at once and nobody sees on two hundred pages.
 *
 *   node tools/screens/room.mjs --port=8590 --tokens=/path/tokens.json [--as=owner] [--corners=ar-dark-1440,en-light-390] /legal /finance …
 *   … --pages=FILE     addresses one a line
 *   … --now=2026-12-30T06:00:00Z   the day of the world that is shown
 *   … --empty=45       from how many of a hundred on the greatest empty place of a piece is told
 *
 * A line for each page and corner: where the command bar ends, where the first piece begins, where the first large figure stands. Under it the
 * pieces with too much room: the share of the piece that its greatest empty rectangle takes, how large the piece is and what it is called.
 */
import { createRequire } from 'node:module';
import { readFileSync } from 'node:fs';
import { onThatDay } from './looks/day.mjs';

const args = process.argv.slice(2);
const opt = (name, other) => args.find((one) => one.startsWith(`--${name}=`))?.slice(name.length + 3) ?? other;
const { chromium } = createRequire(opt('playwright', '/opt/node22/lib/node_modules/'))('playwright');
const tokens = JSON.parse(readFileSync(opt('tokens'), 'utf8'));
const pages = [...args.filter((one) => !one.startsWith('--')), ...(opt('pages') ? readFileSync(opt('pages'), 'utf8').split('\n').filter(Boolean) : [])];
const base = `http://127.0.0.1:${opt('port', '8590')}`, empty = Number(opt('empty', 45));

/** Runs in the browser: whether the page has come. */
const isThere = () => Boolean(document.querySelector('main, form')?.innerText.trim()) && ![...document.querySelectorAll('[aria-busy="true"]')].some((el) => el.checkVisibility());

/** Runs in the browser. */
function look() {
    const CELL = 12, EDGE = 20, LEAST = 60_000;
    const main = document.querySelector('main') ?? document.body;
    const boxOf = (el) => el.getBoundingClientRect(), top = (el) => Math.round(boxOf(el).top + scrollY);
    const isClear = (colour) => colour === 'transparent' || /[,/] ?0\)$/.test(colour);
    const isSeen = (el) => el.checkVisibility({ opacityProperty: true, visibilityProperty: true });
    const isPainted = (style) => !isClear(style.backgroundColor) || style.backgroundImage !== 'none';
    const pieces = [...main.querySelectorAll('.piece, .tile, .needs, .sheet')].filter((el) => isSeen(el) && boxOf(el).width * boxOf(el).height > LEAST);

    /** The rectangles that what stands in a piece takes. */
    function filled(piece) {
        const whole = boxOf(piece), found = [];
        const take = (box) => { if (box.width > 1 && box.height > 1 && box.width * box.height < 0.9 * whole.width * whole.height) found.push(box); };
        for (const other of pieces) if (other !== piece && !other.contains(piece) && !piece.contains(other)) take(boxOf(other));
        const words = document.createTreeWalker(piece, NodeFilter.SHOW_TEXT);
        for (let node = words.nextNode(); node; node = words.nextNode()) {
            if (!node.nodeValue.trim() || !node.parentElement || !isSeen(node.parentElement)) continue;
            const range = document.createRange(); range.selectNodeContents(node); [...range.getClientRects()].forEach(take);
        }
        for (const el of piece.querySelectorAll('*')) {
            if (!isSeen(el)) continue;
            const style = getComputedStyle(el);
            if (el.closest('svg') && el.localName !== 'svg') {
                if ((style.fill !== 'none' && !isClear(style.fill)) || (style.stroke !== 'none' && !isClear(style.stroke))) if (typeof el.getBBox === 'function' && !['g', 'defs', 'clippath', 'mask'].includes(el.localName.toLowerCase())) take(boxOf(el));
            } else if (['canvas', 'img', 'video', 'input', 'select', 'textarea'].includes(el.localName) || isPainted(style)) take(boxOf(el));
        }

        return found;
    }

    /** The share of a piece that its greatest empty rectangle takes, of a hundred. */
    function roomIn(piece) {
        const box = boxOf(piece), left = box.left + EDGE, up = box.top + EDGE;
        const across = Math.floor((box.width - 2 * EDGE) / CELL), down = Math.floor((box.height - 2 * EDGE) / CELL);
        const taken = Array.from({ length: down }, () => new Uint8Array(across));
        for (const one of filled(piece)) {
            const [from, to] = [Math.max(0, Math.floor((one.left - left) / CELL)), Math.min(across - 1, Math.floor((one.right - left) / CELL))];
            for (let row = Math.max(0, Math.floor((one.top - up) / CELL)); row <= Math.min(down - 1, Math.floor((one.bottom - up) / CELL)); row += 1) for (let at = from; at <= to; at += 1) taken[row][at] = 1;
        }
        const high = new Int32Array(across + 1); let most = 0, where = null;
        for (let row = 0; row < down; row += 1) {
            const open = [];
            for (let at = 0; at <= across; at += 1) {
                high[at] = at < across && !taken[row][at] ? high[at] + 1 : 0;
                let from = at;
                while (open.length > 0 && open.at(-1)[1] >= high[at]) {
                    const [start, tall] = open.pop();
                    if (tall * (at - start) > most) { most = tall * (at - start); where = [(at - start) * CELL, tall * CELL]; }
                    from = start;
                }
                open.push([from, high[at]]);
            }
        }

        return { share: Math.round((most * CELL * CELL * 100) / (box.width * box.height)), where };
    }

    const blocks = [...main.querySelectorAll('*')].filter((el) => { const { width, height } = boxOf(el); return height >= 90 && width >= 200 && isSeen(el) && isPainted(getComputedStyle(el)); });
    // What a drawing that is cut off holds above its own frame stands on no page.
    const first = [...pieces, ...blocks].map(top).filter((at) => at >= 0).sort((a, b) => a - b)[0] ?? null;
    const large = [...main.querySelectorAll('*')].filter((el) => [...el.childNodes].some((node) => node.nodeType === 3 && node.nodeValue.trim()) && Number.parseFloat(getComputedStyle(el).fontSize) >= 26 && isSeen(el)).map(top).sort((a, b) => a - b)[0] ?? null;
    const bar = document.querySelector('header.bar');

    return {
        bar: bar ? Math.round(boxOf(bar).bottom) : null, first, large, long: document.documentElement.scrollHeight,
        pieces: pieces.map((el) => {
            const { width, height } = boxOf(el), kind = el.className.toString();

            return {
                name: (el.querySelector('h1, h2, h3, h4')?.innerText ?? el.innerText).trim().split('\n')[0].slice(0, 60),
                look: /\bink\b/.test(kind) ? 'ink' : (/block--(\w+)/.exec(kind)?.[1] ?? (el.matches('.sheet') ? 'sheet' : 'plain')),
                top: top(el), wide: Math.round(width), high: Math.round(height), ...roomIn(el),
            };
        }),
    };
}

const browser = await chromium.launch();
let looked = 0; const told = [];
for (const corner of opt('corners', 'ar-dark-1440').split(',')) {
    const [locale, theme, width] = corner.split('-');
    const context = await browser.newContext({ bypassCSP: true, locale, reducedMotion: 'reduce', viewport: { width: Number(width), height: Number(width) < 600 ? 844 : 900 }, hasTouch: Number(width) < 600 });
    if (opt('now')) await context.addInitScript({ content: onThatDay(opt('now')) });
    await context.addInitScript(({ token, locale: language, theme: ground }) => {
        sessionStorage.setItem('premier.token', token); localStorage.setItem('premier.locale', language); localStorage.setItem('premier.theme', ground);
    }, { token: tokens[opt('as', 'owner')], locale, theme });
    const queue = [...pages];
    await Promise.all(Array.from({ length: Number(opt('workers', 2)) }, async () => {
        while (queue.length > 0) {
            const path = queue.shift(), page = await context.newPage();
            try {
                await page.goto(base + path, { waitUntil: 'networkidle', timeout: 60_000 });
                await page.waitForFunction(isThere, null, { timeout: 30_000 });
                await page.waitForTimeout(400);
                told.push({ path, corner, ...await page.evaluate(look) }); looked += 1;
            } catch (error) { console.log(`${path} (${corner}): ${error.message.split('\n')[0].slice(0, 140)}`); }
            await page.close();
        }
    }));
    await context.close();
}
await browser.close();
console.log(`${looked} pages looked at.\n\npage\tcorner\tbar\tfirst piece\tfirst large figure\tpieces with too much room`);
for (const { path, corner, bar, first, large, pieces } of told.sort((a, b) => a.corner.localeCompare(b.corner) || pages.indexOf(a.path) - pages.indexOf(b.path))) {
    const loose = pieces.filter(({ share }) => share >= empty).sort((a, b) => b.share * b.wide * b.high - a.share * a.wide * a.high);
    console.log([path, corner, bar, first, large, loose.map(({ share, wide, high, look: kind, name, where }) => `${share}% of ${wide}×${high} ${kind} "${name}" (${where?.join('×')})`).join(' | ')].join('\t'));
}
