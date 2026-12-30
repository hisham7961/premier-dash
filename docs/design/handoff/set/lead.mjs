#!/usr/bin/env node
// lead.mjs PORT /address … | lead.mjs PORT FILE-OF-ADDRESSES : what leads the first window of each page at 1440 (English, light): how much of it is ink and how much is colour,
// how many pieces stand in it, how much is drawn, and the largest figure or word. A page with neither ink nor colour wears new clothes over the old build, unless it is empty.
import { createRequire } from 'node:module';
import { existsSync, readFileSync } from 'node:fs';
const { chromium } = createRequire('/opt/node22/lib/node_modules/')('playwright');
const token = JSON.parse(readFileSync(process.env.TOKENS ?? '/tmp/premier-v4/tmp/design/tokens.json', 'utf8')).owner;
const [port, ...rest] = process.argv.slice(2);
const queue = rest.length === 1 && existsSync(rest[0]) ? readFileSync(rest[0], 'utf8').split('\n').map((one) => one.trim()).filter((one) => one.startsWith('/')) : rest;
const browser = await chromium.launch();
const window_ = await browser.newContext({ viewport: { width: 1440, height: 900 }, locale: 'en', reducedMotion: 'reduce', bypassCSP: true });
await window_.addInitScript((t) => { sessionStorage.setItem('premier.token', t); localStorage.setItem('premier.locale', 'en'); localStorage.setItem('premier.theme', 'light'); }, token);
const look = () => {
    const main = document.querySelector('main') ?? document.body;
    const part = (el) => { const r = el.getBoundingClientRect(); return Math.max(0, Math.min(1440, r.right) - Math.max(0, r.left)) * Math.max(0, Math.min(900, r.bottom) - Math.max(0, r.top)); };
    const seen = (what, least = 2000) => [...main.querySelectorAll(what)].filter((el) => el.checkVisibility() && part(el) > least);
    const outer = (all) => all.filter((el) => !all.some((other) => other !== el && other.contains(el)));
    const share = (all) => Math.round((outer(all).reduce((sum, el) => sum + part(el), 0) / (1440 * 900)) * 1000) / 10;
    const words = [...main.querySelectorAll('*')].filter((el) => el.checkVisibility() && part(el) > 0 && [...el.childNodes].some((one) => one.nodeType === 3 && one.data.trim()));
    const largest = words.map((el) => [parseFloat(getComputedStyle(el).fontSize), (el.innerText ?? el.textContent ?? '').trim()]).sort((a, b) => b[0] - a[0])[0] ?? [0, ''];
    return [share(seen('.ink')), share(seen('.block, .on-signal')), seen('.piece, .sheet').length, share(seen('svg, canvas', 6000)), `${Math.round(largest[0])}px "${largest[1].replace(/\s+/g, ' ').slice(0, 40)}"`];
};
console.log('address\tink%\tcolour%\tpieces\tdrawn%\tthe largest');
const lane = async () => {
    const page = await window_.newPage();
    for (let path = queue.shift(); path; path = queue.shift()) {
        await page.goto(`http://127.0.0.1:${port}${path}`, { waitUntil: 'networkidle', timeout: 25000 }).catch(() => {});
        await page.waitForTimeout(400);
        console.log([path, ...await page.evaluate(look).catch((error) => [error.message.slice(0, 80)])].join('\t'));
    }
};
await Promise.all([lane(), lane()]);
await browser.close();
