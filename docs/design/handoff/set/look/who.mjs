// who.mjs 'READER PATH' … : what that reader finds on the page in the release before (8400) and now (8590): refusals, headings, the start of what is said. SHOT=FOLDER keeps pictures, CUT=400
import { createRequire } from 'node:module'; import { readFileSync } from 'node:fs';
const { chromium } = createRequire('/opt/node22/lib/node_modules/')('playwright');
const tokens = JSON.parse(readFileSync('/tmp/premier-v4/tmp/design/tokens.json', 'utf8')), CUT = +(process.env.CUT ?? 420), W = +(process.env.W ?? 1440);
const browser = await chromium.launch(); const ports = (process.env.PORTS ?? '8400,8590').split(',');
for (const ask of process.argv.slice(2)) { const [who, path] = ask.split(' ');
  for (const port of ports) { const ctx = await browser.newContext({ viewport: { width: W, height: W < 600 ? 844 : 900 }, locale: 'ar', reducedMotion: 'reduce', bypassCSP: port > 9000 });
    await ctx.addInitScript(([t]) => { sessionStorage.setItem('premier.token', t); localStorage.setItem('premier.locale', 'ar'); localStorage.setItem('premier.theme', 'dark'); }, [tokens[who]]);
    const page = await ctx.newPage(); const no = new Set(); let open = 0;
    page.on('request', (r) => { if (r.url().includes('/api/')) open++; }); page.on('requestfinished', (r) => { if (r.url().includes('/api/')) open--; }); page.on('requestfailed', (r) => { if (r.url().includes('/api/')) open--; });
    page.on('response', (r) => { if (r.url().includes('/api/') && r.status() >= 400) no.add(`${r.status()} ${new URL(r.url()).pathname.replace('/api/v1', '')}`); });
    await page.goto(`http://127.0.0.1:${port}${path}`, { waitUntil: 'domcontentloaded' }).catch(() => {});
    let last = '', still = 0; for (let i = 0; i < 60 && still < 4; i++) { await page.waitForTimeout(350); const now = await page.evaluate(() => (document.querySelector('main') ?? document.body).innerText); still = now === last && open <= 0 && now.trim() ? still + 1 : 0; last = now; }
    const said = await page.evaluate(() => { const m = document.querySelector('main') ?? document.body; return { at: location.pathname + location.search, words: m.innerText.split(/\s+/).length, heads: [...m.querySelectorAll('h1,h2,h3')].filter((h) => h.getClientRects().length).map((h) => h.innerText.trim().replace(/\s+/g, ' ').slice(0, 44)), states: [...m.querySelectorAll('.state__title,.stateblock,.state')].filter((h) => h.getClientRects().length).map((h) => h.innerText.trim().replace(/\s+/g, ' ').slice(0, 90)), fields: m.querySelectorAll('input:not([type=hidden]),select,textarea').length, acts: m.querySelectorAll('button').length, text: m.innerText.trim().replace(/\s+/g, ' ') }; });
    console.log(`== ${who} ${path} @${port} → ${said.at} · ${said.words} words, ${said.fields} fields, ${said.acts} buttons`); if (no.size) console.log('   refused: ' + [...no].join(' · ').slice(0, 500)); console.log('   heads: ' + said.heads.join(' | ').slice(0, 500)); if (said.states.length) console.log('   states: ' + [...new Set(said.states)].join(' | ').slice(0, 400)); if (CUT > 0) console.log('   says: ' + said.text.slice(0, CUT));
    if (process.env.SHOT) await page.screenshot({ path: `${process.env.SHOT}/${who}${path.replace(/[^\w]+/g, '-')}-${port}.jpg`, type: 'jpeg', quality: 70 });
    await ctx.close(); } }
await browser.close();
