// who-types.mjs PORT PATH LANG W 'NAME REGEX' [INDEX] : which box says "input" or "change" while the window opens and nobody has touched it
import { createRequire } from 'node:module'; import { readFileSync } from 'node:fs';
const { chromium } = createRequire('/opt/node22/lib/node_modules/')('playwright');
const [port, path, locale, w, name, at = '0'] = process.argv.slice(2);
const tokens = JSON.parse(readFileSync('/tmp/premier-v4/tmp/design/tokens.json', 'utf8'));
const b = await chromium.launch(); const c = await b.newContext({ viewport: { width: Number(w), height: 900 } });
await c.addInitScript(([t, l]) => { sessionStorage.setItem('premier.token', t); localStorage.setItem('premier.locale', l); localStorage.setItem('premier.theme', 'light');
  window.__heard = []; for (const kind of ['input', 'change']) window.addEventListener(kind, (e) => window.__heard.push(`${kind} trusted=${e.isTrusted} ${e.target.outerHTML?.slice(0, 160)} :: ${new Error().stack.split('\n').slice(2, 5).map((x) => x.trim().slice(0, 90)).join(' < ')}`), true); }, [tokens[process.env.AS ?? 'owner'], locale]);
const p = await c.newPage();
await p.goto(`http://127.0.0.1:${port}${path}`, { waitUntil: 'domcontentloaded', timeout: 60000 }).catch(() => {});
const button = p.getByRole('button', { name: new RegExp(name) }).nth(Number(at));
await button.waitFor({ timeout: 45000 }); await p.waitForTimeout(1500); await p.evaluate(() => { window.__heard.length = 0; });
await button.click(); await p.waitForTimeout(2500); console.log('on opening:', JSON.stringify(await p.evaluate(() => window.__heard), null, 1));
await p.keyboard.press('Escape'); await p.waitForTimeout(700); console.log('windows after Escape:', await p.evaluate(() => [...document.querySelectorAll('[role=dialog]')].map((n) => n.getAttribute('aria-label')).join(' + ') || 'none'));
await b.close();
