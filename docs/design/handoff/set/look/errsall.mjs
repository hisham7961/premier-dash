// errsall.mjs PORT WIDTH LANG LIST [OUT] : opens every address of LIST and names those where a fault was raised (FIRST=1: the house of the first day; AS=reader; WORKERS=2)
import { createRequire } from 'node:module'; import { readFileSync, appendFileSync, writeFileSync } from 'node:fs';
const { chromium } = createRequire('/opt/node22/lib/node_modules/')('playwright');
const [port, w, locale, list, out] = process.argv.slice(2);
const tokens = JSON.parse(readFileSync(process.env.FIRST ? '/tmp/premier-v4/tmp/design/tokens-first.json' : '/tmp/premier-v4/tmp/design/tokens.json', 'utf8')), who = tokens[process.env.AS ?? 'owner'];
const paths = readFileSync(list, 'utf8').split('\n').map((l) => l.split('\t')[0].trim()).filter((l) => l.startsWith('/')); if (out) writeFileSync(out, '');
const b = await chromium.launch(); const say = (line) => { console.log(line); if (out) appendFileSync(out, line + '\n'); };
const next = () => paths.shift(); let n = 0;
await Promise.all(Array.from({ length: Number(process.env.WORKERS ?? 2) }, async () => {
  const c = await b.newContext({ viewport: { width: Number(w), height: 900 }, isMobile: Number(w) < 600, hasTouch: Number(w) < 600 });
  await c.addInitScript(([t, l]) => { sessionStorage.setItem('premier.token', t); localStorage.setItem('premier.locale', l); }, [who.token ?? who, locale]);
  for (let path = next(); path; path = next()) {
    const p = await c.newPage(), said = new Set(); p.on('pageerror', (e) => said.add(e.message.slice(0, 160)));
    p.on('console', (m) => { if (m.type() === 'error' && !/Permissions-Policy|Failed to load resource/.test(m.text())) said.add(m.text().split('\n')[0].slice(0, 160)); });
    p.on('response', (r) => { if (r.status() >= 500) said.add(`${r.status()} ${new URL(r.url()).pathname}`); });
    await p.goto(`http://127.0.0.1:${port}${path}`, { waitUntil: 'networkidle', timeout: 60000 }).catch((e) => said.add(e.message.split('\n')[0])); await p.waitForFunction(() => (document.querySelector('main')?.innerText ?? '').length > 60 && ![...document.querySelectorAll('[aria-busy="true"]')].some((el) => el.checkVisibility()), null, { timeout: 45000 }).catch(() => said.add('did not come in 45 s')); await p.waitForTimeout(500);
    const words = await p.evaluate(() => (document.querySelector('main')?.innerText ?? '').length).catch(() => 0);
    if (said.size || words < 40) say(`${path}\t${words}\t${[...said].join(' || ')}`); n++; await p.close();
  }
  await c.close();
}));
say(`done ${n}`); await b.close();
