// empty.mjs BEFORE_PORT AFTER_PORT FILE [LANG] [READER] : what can be done on a page of a house where little is written yet, release before and now, by the names of its acts.
// Env TOKENS=file; prints every act of the release before that is nowhere on the page now (its own words, what stands in the bar for it, and what its folds and «more» hold).
import { createRequire } from 'node:module'; import { readFileSync } from 'node:fs';
const { chromium } = createRequire('/opt/node22/lib/node_modules/')('playwright');
const [before, after, file, L = 'ar', who = 'owner'] = process.argv.slice(2);
const token = JSON.parse(readFileSync(process.env.TOKENS ?? '/tmp/premier-v4/tmp/design/tokens-first.json', 'utf8'))[who];
const queue = readFileSync(file, 'utf8').split('\n').map((s) => s.trim()).filter((s) => s.startsWith('/'));
const plain = (s) => s.replace(/[⁦-⁩‎‏]/g, '').replace(/[٠-٩]/g, (d) => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)).replace(/\d[\d.,]*/g, '#').replace(/^[^\p{L}#]+|[^\p{L}#)]+$/gu, '').replace(/\s+/g, ' ').trim();
const names = async (page, isNew) => {
    if (isNew) for (const more of await page.locator('main summary, main [aria-expanded=false]').all().catch(() => [])) await more.click({ timeout: 700 }).catch(() => {});
    return page.evaluate((isNew) => {
        const roots = isNew ? [...document.querySelectorAll('main, #bar-acts, #row-acts, #bar-scope, #row-scope, #bar-kept, #row-kept, .bar, header, [role=dialog], [role=menu]')] : [document.querySelector('main') ?? document.body];
        const said = new Set();
        for (const root of roots) for (const el of root.querySelectorAll('button, a[href], summary, [role=tab], [role=menuitem], select, input, textarea')) {
            if (!el.checkVisibility()) continue;
            const kind = el.matches('select, input, textarea') ? 'field' : el.matches('a') ? 'link' : 'act';
            const name = el.getAttribute('aria-label') ?? (kind === 'field' ? (el.labels?.[0]?.innerText ?? el.placeholder ?? '') : el.innerText);
            said.add(`${kind}\t${name ?? ''}\t${kind === 'link' ? el.getAttribute('href').split('?')[0] : ''}`);
        }
        return { said: [...said], text: roots.map((r) => r.innerText).join(' \n '), at: location.pathname };
    }, isNew);
};
const browser = await chromium.launch();
const open = async () => { const c = await browser.newContext({ viewport: { width: 1440, height: 900 }, reducedMotion: 'reduce', bypassCSP: true }); await c.addInitScript(([t, l]) => { sessionStorage.setItem('premier.token', t); localStorage.setItem('premier.locale', l); }, [token, L]); return c.newPage(); };
const FRAME = /الشركات المعروضة|^آخر \d+|^آخر #|العروض المحفوظة|حفظ العرض|^الشركة$|^الشركة |Companies shown|^شركة خط|^غير شامل الضريبة|^شامل الضريبة|إعادة المحاولة/;
const lane = async () => {
    const [a, b] = [await open(), await open()];
    for (let path = queue.shift(); path; path = queue.shift()) {
        const both = await Promise.all([[a, before, false], [b, after, true]].map(async ([p, port, isNew]) => {
            await p.goto(`http://127.0.0.1:${port}${path}`, { waitUntil: 'load', timeout: 60000 }).catch(() => {});
            // It has come once its words have stood still for two seconds and nothing says that it is still waited for.
            for (let still = 0, last = -1, n = 0; still < 4 && n < 80; n++) {
                await p.waitForTimeout(500);
                const now = await p.evaluate(() => { const m = document.querySelector('main'); return !m || m.querySelector('[aria-busy=true], .skeleton, .skeletons, [data-coming]') ? -1 : m.innerText.length; }).catch(() => -1);
                still = now > 20 && now === last ? still + 1 : 0; last = now;
            }
            return names(p, isNew).catch((e) => ({ said: [], text: '', at: e.message.slice(0, 60) }));
        }));
        const [was, is] = both; const has = new Set(is.said.map((s) => plain(s.split('\t')[1]))); const ways = new Set(is.said.map((s) => s.split('\t')[2]).filter(Boolean)); const text = plain(is.text);
        const gone = was.said.map((s) => s.split('\t')).filter(([, n]) => n.trim() && !FRAME.test(plain(n))).filter(([k, n, to]) => { const p = plain(n); return p.length > 1 && !has.has(p) && !(k === 'link' && ways.has(to)) && ![...has].some((h) => h.length > 2 && (h.includes(p) || (p.length > 6 && p.includes(h) && h.length > p.length * 0.6))); });
        const acts = gone.map(([k, n, to]) => `${k} «${plain(n).slice(0, 70)}»${to ? ` → ${to}` : ''}${text.includes(plain(n)) ? ' (its words stand)' : ''}`);
        console.log(`${path}\t${was.at === is.at ? '' : `${was.at} | ${is.at}`}\t${was.said.length}/${is.said.length}\t${acts.join(' ; ')}`);
    }
};
await Promise.all(Array.from({ length: +(process.env.LANES ?? 1) }, lane)); await browser.close();
