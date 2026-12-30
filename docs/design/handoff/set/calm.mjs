// calm.mjs PORT WIDTH LANG LIST [OUT] : opens every address of LIST for somebody who asked for less motion, waits until the page has come, and names what still moves: animations that run, and pages that go on drawing frames.
// Env TOKENS=file, AS=reader, WORKERS=2, MOTION=no-preference (the same for everybody else: what moves for ever on a page nobody touches). A line: path, animations that run, frames asked for in a second, their names. Ends with "done N".
import { createRequire } from 'node:module'; import { appendFileSync, readFileSync, writeFileSync } from 'node:fs';
const { chromium } = createRequire('/opt/node22/lib/node_modules/')('playwright');
const [port, width, locale, list, out] = process.argv.slice(2);
const who = JSON.parse(readFileSync(process.env.TOKENS ?? '/tmp/premier-v4/tmp/design/tokens.json', 'utf8'))[process.env.AS ?? 'owner'];
const paths = readFileSync(list, 'utf8').split('\n').map((line) => line.split('\t')[0].trim()).filter((line) => line.startsWith('/'));
const isHand = Number(width) < 600;
if (out) writeFileSync(out, '');
const say = (line) => { console.log(line); if (out) appendFileSync(out, `${line}\n`); };
const browser = await chromium.launch();
let opened = 0;
await Promise.all(Array.from({ length: Number(process.env.WORKERS ?? 2) }, async () => {
    const context = await browser.newContext({ viewport: { width: Number(width), height: 900 }, isMobile: isHand, hasTouch: isHand, reducedMotion: process.env.MOTION ?? 'reduce' });
    await context.addInitScript(([token, l]) => {
        sessionStorage.setItem('premier.token', token); localStorage.setItem('premier.locale', l);
        const ask = window.requestAnimationFrame.bind(window); window.framesAsked = 0;
        window.requestAnimationFrame = (then) => { window.framesAsked++; return ask(then); };
    }, [who.token ?? who, locale]);
    for (let path = paths.shift(); path; path = paths.shift()) {
        const page = await context.newPage();
        await page.goto(`http://127.0.0.1:${port}${path}`, { waitUntil: 'networkidle', timeout: 60000 }).catch(() => {});
        await page.waitForFunction(() => (document.querySelector('main')?.innerText ?? '').length > 60 && ![...document.querySelectorAll('[aria-busy="true"]')].some((el) => el.checkVisibility()), null, { timeout: 45000 }).catch(() => {});
        await page.waitForTimeout(2500);
        const told = await page.evaluate(async () => {
            const from = window.framesAsked, at = performance.now();
            await new Promise((done) => setTimeout(done, 1500));
            const frames = Math.round((window.framesAsked - from) / ((performance.now() - at) / 1000));
            const moving = document.getAnimations().filter((one) => one.playState === 'running' && (one.effect?.getComputedTiming().duration ?? 0) > 1);
            const called = (one) => `${one.animationName ?? one.transitionProperty ?? 'script'}@${(one.effect?.target?.getAttribute?.('class') ?? one.effect?.target?.tagName ?? '?').toString().split(' ').slice(0, 2).join('.')}${one.effect?.getComputedTiming().iterations === Infinity ? '∞' : ''}`;
            const names = {}; for (const one of moving) names[called(one)] = (names[called(one)] ?? 0) + 1;
            return { frames, count: moving.length, names: Object.entries(names).map(([name, n]) => (n > 1 ? `${name}×${n}` : name)).slice(0, 8).join(' ') };
        }).catch((error) => ({ frames: -1, count: -1, names: error.message.split('\n')[0] }));
        if (told.count !== 0 || told.frames > 2) say(`${path}\t${told.count}\t${told.frames}\t${told.names}`);
        opened++; await page.close();
    }
    await context.close();
}));
say(`done ${opened}`); await browser.close();
