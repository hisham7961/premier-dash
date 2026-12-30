// marks.mjs PORT PATH… [--corners=ar-dark-1440,en-light-390] : what the proof will call "old clothes" on these pages (tools/screens/tour/clothes.mjs),
// with the element each mark is on, so that it is mended before the proof is asked for. `late`: the first figure stands under 45 % of the window; see BRIEF.md.
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
const args = process.argv.slice(2);
const [port, ...paths] = args.filter((one) => !one.startsWith('--'));
const corners = (args.find((one) => one.startsWith('--corners='))?.slice(10) ?? 'ar-dark-1440,en-light-390').split(',');
const S = '/tmp/premier-v4', TREE = args.find((one) => one.startsWith('--tree='))?.slice(7) ?? `${S}/wt/design`;
const { clothes } = await import(`${TREE}/tools/screens/tour/clothes.mjs`);
const { BORROWED } = await import(`${TREE}/docs/design/borrowed.mjs`);
const tokens = JSON.parse(readFileSync(`${TREE}/design/tokens.json`, 'utf8'));
const { chromium } = createRequire('/opt/node22/lib/node_modules/')('playwright');
await (await import('./turn.mjs')).turn('look', 3);
const base = `http://127.0.0.1:${port}`;
const token = JSON.parse(readFileSync(`${S}/tmp/design/tokens.json`, 'utf8'));
const dev = await fetch(`${base}/`).then((r) => r.text()).then((t) => t.includes('/@vite/client')).catch(() => false);
const browser = await chromium.launch();
for (const corner of corners) {
    const [locale, theme, w] = corner.split('-'), width = Number(w), phone = width < 700;
    const context = await browser.newContext({ bypassCSP: dev, viewport: { width, height: phone ? 844 : 900 }, locale, hasTouch: phone, isMobile: phone, reducedMotion: 'reduce' });
    await context.addInitScript(({ t, l, th }) => {
        localStorage.clear(); sessionStorage.setItem('premier.token', t); localStorage.setItem('premier.locale', l); localStorage.setItem('premier.theme', th);
        globalThis.__whereOf = (el) => { const own = []; for (let at = el, i = 0; at && i < 4; i++, at = at.parentElement) own.push(at.tagName.toLowerCase() + (typeof at.className === 'string' && at.className ? `.${at.className.trim().split(/\s+/).slice(0, 3).join('.')}` : '')); return { file: `${el.closest('main, [role="dialog"]') ? '' : 'FRAME '}${own.join(' < ')}` }; };
    }, { t: token.owner ?? Object.values(token)[0], l: locale, th: theme });
    for (const path of paths) {
        const page = await context.newPage();
        await page.goto(base + path, { waitUntil: 'networkidle', timeout: 60000 }).catch(() => {});
        await page.waitForTimeout(700);
        const all = await page.evaluate(clothes, { tokens, theme, phone });
        // What stands round every page is not the page's, and what is right as it is stands in tour/clothes-known.json.
        const found = all.filter(({ kind, file }) => kind !== 'heading' && !(kind in BORROWED) && !/^FRAME /.test(file ?? '') && !(kind === 'size' && /\.fig[_ .]|fig__/.test(file ?? '')) && !(kind === 'colour' && /company|\.stage|who-?face/i.test(file ?? '')));
        console.log(`${corner} ${path}: ${found.length === 0 ? 'nothing' : found.length}`);
        for (const { kind, what, file, times } of found) console.log(`  ${kind}: ${what}${times > 1 ? ` (${times} times)` : ''}${file ? ` | ${file}` : ''}`.slice(0, 250));
        await page.close();
    }
    await context.close();
}
await browser.close();
