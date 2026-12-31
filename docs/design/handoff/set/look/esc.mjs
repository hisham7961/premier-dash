// esc.mjs PORT PATH LANG W 'NAME REGEX' : presses what is called so, then Escape, and says which windows stand after each
import { createRequire } from 'node:module'; import { readFileSync } from 'node:fs';
const { chromium } = createRequire('/opt/node22/lib/node_modules/')('playwright');
const [port, path, locale, w, name] = process.argv.slice(2);
const tokens = JSON.parse(readFileSync('/tmp/premier-v4/tmp/design/tokens.json', 'utf8'));
const b = await chromium.launch(); const c = await b.newContext({ viewport: { width: Number(w), height: 900 } });
await c.addInitScript(([t, l]) => { sessionStorage.setItem('premier.token', t); localStorage.setItem('premier.locale', l); localStorage.setItem('premier.theme', 'light'); }, [tokens[process.env.AS ?? 'owner'], locale]);
const p = await c.newPage();
await p.goto(`http://127.0.0.1:${port}${path}`, { waitUntil: 'domcontentloaded', timeout: 60000 }).catch(() => {});
const at = p.getByRole('button', { name: new RegExp(name) });
await at.first().waitFor({ timeout: 45000 }); await p.waitForTimeout(1500);
const say = () => p.evaluate(() => [...document.querySelectorAll('[role=dialog], dialog[open], [role=alertdialog]')].map((n) => `«${(n.getAttribute('aria-label') ?? '') + ' ' + n.innerText.replace(/\s+/g, ' ').slice(0, 170)}»`).join('\n   ') + ' | focus: ' + (document.activeElement?.outerHTML ?? '').slice(0, 120));
const names = await at.evaluateAll((all) => all.map((n) => n.getAttribute('aria-label') ?? n.innerText));
console.log(names.length, 'called so:', names.slice(0, 12).join(' | '));
for (const i of (process.env.ONLY ? process.env.ONLY.split(',').map(Number) : [0])) {
  await at.nth(i).click(); await p.waitForTimeout(2500); console.log(`\n== ${names[i]}\nopened: ${await say()}`);
  await p.keyboard.press('Escape'); await p.waitForTimeout(900); console.log(`after Escape: ${await say()}`);
  await p.keyboard.press('Escape'); await p.waitForTimeout(900); console.log(`after a second: ${await say()}`);
}
await b.close();
