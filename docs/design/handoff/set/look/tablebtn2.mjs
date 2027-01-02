import { createRequire } from 'node:module'; import { readFileSync } from 'node:fs';
const { chromium } = createRequire('/opt/node22/lib/node_modules/')('playwright');
const [port = '8590', lang = 'en', w = '1440'] = process.argv.slice(2);
const tokens = JSON.parse(readFileSync('/tmp/premier-v4/tmp/design/tokens.json', 'utf8'));
const b = await chromium.launch(); const c = await b.newContext({ viewport: { width: +w, height: 900 } }); const p = await c.newPage();
await p.addInitScript(([t, l]) => { sessionStorage.setItem('premier.token', t); localStorage.setItem('premier.locale', l); localStorage.setItem('premier.theme', 'dark'); }, [tokens.owner, lang]);
await p.goto(`http://127.0.0.1:${port}/statistics`); await p.waitForTimeout(9000);
const list = async () => p.evaluate(() => [...document.querySelectorAll('button,a')].filter((e) => e.checkVisibility()).map((e) => { const r = e.getBoundingClientRect(); const x = r.x + r.width / 2, y = r.y + r.height / 2; const at = document.elementFromPoint(x, y); return { n: (e.getAttribute('aria-label') || e.textContent).trim().replace(/\s+/g, ' ').slice(0, 40), in: e.closest('.ask') ? 'ask' : '', box: [r.x, r.y, r.width, r.height].map(Math.round).join(','), hit: at === e || e.contains(at) ? 'ok' : at ? at.className?.toString?.().slice(0, 40) : '-' }; }).filter((o) => /Table|Ask/i.test(o.n)));
console.log(JSON.stringify(await list(), null, 0).slice(0, 2500));
const ask = p.locator('button', { hasText: /^Ask/ }).first();
if (await ask.count()) { await ask.click(); await p.waitForTimeout(3000); console.log('after ask', JSON.stringify(await list(), null, 0).slice(0, 3000)); await p.screenshot({ path: `${readFileSync('/tmp/premier-v4/scratchpad', 'utf8').trim()}/why/tablebtn.jpg`, type: 'jpeg', quality: 60 }); }
const intents = await p.locator('.ask__intent').allTextContents(); console.log('intents', intents.map((x) => x.trim()));
for (let i = 0; i < intents.length; i++) {
  await p.locator('.ask__intent').nth(i).click({ timeout: 5000 }).catch((e) => console.log('no', e.message.slice(0, 200))); await p.waitForTimeout(6000);
  const got = (await list()).filter((o) => o.in === 'ask'); console.log(intents[i].trim(), JSON.stringify(got).slice(0, 700));
}
await p.screenshot({ path: `${readFileSync('/tmp/premier-v4/scratchpad', 'utf8').trim()}/why/tablebtn.jpg`, type: 'jpeg', quality: 60 });
await b.close();
