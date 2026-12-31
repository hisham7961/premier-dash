import { createRequire } from 'node:module'; import { readFileSync } from 'node:fs';
const { chromium } = createRequire('/opt/node22/lib/node_modules/')('playwright');
const [port, path, ...names] = process.argv.slice(2); const tokens = JSON.parse(readFileSync('/tmp/premier-v4/tmp/design/tokens.json', 'utf8'));
const b = await chromium.launch(); const c = await b.newContext({ viewport: { width: 1440, height: 900 } });
await c.addInitScript((t) => { sessionStorage.setItem('premier.token', t); localStorage.setItem('premier.locale', 'ar'); }, tokens.owner.token ?? tokens.owner);
const p = await c.newPage(); const asked = []; p.on('request', (r) => { if (r.url().includes('/api/')) asked.push(decodeURIComponent(r.url().split('/api/v1')[1])); });
await p.goto(`http://127.0.0.1:${port}${path}`); await p.waitForSelector('table, .grid, .heat', { timeout: 60000 }).catch(() => {}); await p.waitForTimeout(6000);
for (const n of names) { asked.length = 0; const at = p.locator('main').getByRole('button', { name: n, exact: true }); console.log(n, 'found', await at.count(), (await p.locator('main button').evaluateAll((l) => l.map((x) => x.getAttribute('aria-label') ?? x.textContent.trim()).filter((x) => /مرجّح|ممكن/.test(x)).slice(0, 8))).join(' | ')); if (await at.count()) { await at.first().click(); await p.waitForTimeout(5000); console.log(' url', decodeURIComponent(p.url()), '\n asked', asked.join('\n   ')); } }
await b.close();
