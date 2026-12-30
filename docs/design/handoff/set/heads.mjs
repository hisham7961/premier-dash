// How far down a page begins: node heads.mjs PORT W PATH… → tsv: path, height of the bar, choices with a line of their own, head under the bar (has a subtitle / acts), other rows before the first block, top of the first block, top of the first big figure
import { readFileSync } from 'node:fs'; import { createRequire } from 'node:module';
const { chromium } = createRequire('/opt/node22/lib/node_modules/')('playwright');
const [port, w, ...paths] = process.argv.slice(2); const token = JSON.parse(readFileSync('/tmp/premier-v4/tmp/design/tokens.json', 'utf8')).owner;
const isThere = () => { const main = document.querySelector('main'); return Boolean(main?.innerText.trim()) && ![...document.querySelectorAll('[aria-busy="true"]')].some((el) => el.checkVisibility()); };
const browser = await chromium.launch(); const context = await browser.newContext({ bypassCSP: true, viewport: { width: Number(w), height: 900 }, locale: 'ar', reducedMotion: 'reduce' });
await context.addInitScript((t) => { sessionStorage.setItem('premier.token', t); localStorage.setItem('premier.locale', 'ar'); localStorage.setItem('premier.theme', 'dark'); }, token);
const queue = [...paths];
await Promise.all([0, 1].map(async () => { const page = await context.newPage(); for (let path = queue.shift(); path; path = queue.shift()) { try {
    await page.goto(`http://127.0.0.1:${port}${path}`, { waitUntil: 'networkidle', timeout: 60000 }); await page.waitForFunction(isThere, null, { timeout: 40000 }).catch(() => {}); await page.waitForTimeout(400);
    const r = await page.evaluate(() => {
        const seen = (el) => el && el.checkVisibility() && el.getBoundingClientRect().height > 0, top = (el) => Math.round(el.getBoundingClientRect().top + scrollY), high = (el) => Math.round(el.getBoundingClientRect().height);
        const bar = document.querySelector('header.bar'), head = document.querySelector('main .head'), scope = document.querySelector('.bar__scope');
        const main = document.querySelector('main'); const clear = (c) => c === 'transparent' || /, 0\)$/.test(c);
        const blocks = [...main.querySelectorAll('*')].filter((el) => { const b = el.getBoundingClientRect(); if (b.height < 90 || b.width < 200 || !el.checkVisibility()) return false; const s = getComputedStyle(el); return !clear(s.backgroundColor) || s.backgroundImage !== 'none' || (el.matches('.piece, .tile, .sheet, table')); });
        const big = [...main.querySelectorAll('*')].filter((el) => [...el.childNodes].some((n) => n.nodeType === 3 && n.nodeValue.trim()) && parseFloat(getComputedStyle(el).fontSize) >= 26 && seen(el) && !el.closest('header.bar') && !el.matches('h1, h1 *'));
        const h = seen(head) ? head : null;
        return { bar: high(bar), own: scope && scope.children.length >= 3 ? 'own' : '-', head: h ? `${high(h)}${h.querySelector('.head__subtitle') ? ' says' : ''}${h.querySelector('.head__side button, .head__side a') ? ' acts' : ''}` : '-', block: blocks.length ? Math.min(...blocks.map(top)) : null, figure: big.length ? Math.min(...big.map(top)) : null, at: location.pathname };
    });
    console.log([path, r.bar, r.own, r.head, r.block, r.figure].join('\t')); } catch (e) { console.log(`${path}\t${e.message.split('\n')[0].slice(0, 80)}`); } } }));
await browser.close();
