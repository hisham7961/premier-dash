// refusal.mjs READER PATH [PORT] : what the server says where it refuses while the page opens
import { createRequire } from 'node:module'; import { readFileSync } from 'node:fs';
const { chromium } = createRequire('/opt/node22/lib/node_modules/')('playwright'); const tokens = JSON.parse(readFileSync('/tmp/premier-v4/tmp/design/tokens.json', 'utf8'));
const [who, path, port = '8590'] = process.argv.slice(2);
const b = await chromium.launch(); const c = await b.newContext({ viewport: { width: 1440, height: 900 } }); await c.addInitScript(([t]) => { sessionStorage.setItem('premier.token', t); localStorage.setItem('premier.locale', 'ar'); }, [tokens[who]]); const p = await c.newPage();
p.on('response', async (r) => { if (r.url().includes('/api/') && r.status() >= 400) console.log(r.status(), decodeURIComponent(r.url().split('/api/v1')[1]), (await r.text()).slice(0, 700).replace(/\\u([0-9a-f]{4})/g, (_, h) => String.fromCharCode(parseInt(h, 16)))); });
await p.goto(`http://127.0.0.1:${port}${path}`); await p.waitForTimeout(7000); await b.close();
