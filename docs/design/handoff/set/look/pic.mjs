// pic.mjs PORT PATH LANG W THEME OUT [SELECTOR] : one picture of a piece or of the window. AS= SCALE= FULL=1
import { createRequire } from 'node:module'; import { readFileSync } from 'node:fs';
const { chromium } = createRequire('/opt/node22/lib/node_modules/')('playwright');
const [port, path, locale, w, theme, out, sel] = process.argv.slice(2);
const tokens = JSON.parse(readFileSync('/tmp/premier-v4/tmp/design/tokens.json', 'utf8'));
const b = await chromium.launch(); const c = await b.newContext({ viewport: { width: Number(w), height: 900 }, reducedMotion: 'reduce', deviceScaleFactor: Number(process.env.SCALE ?? 1) });
await c.addInitScript(([t, l, m]) => { sessionStorage.setItem('premier.token', t); localStorage.setItem('premier.locale', l); localStorage.setItem('premier.theme', m); }, [tokens[process.env.AS ?? 'owner'], locale, theme]);
const p = await c.newPage();
await p.goto(`http://127.0.0.1:${port}${path}`, { waitUntil: 'domcontentloaded', timeout: 60000 }).catch(() => {});
if (sel) await p.locator(sel).first().waitFor({ timeout: 45000 }).catch(() => console.log('not there', sel)); await p.waitForTimeout(Number(process.env.WAIT ?? 5000));
if (sel) await p.locator(sel).first().screenshot({ path: out }); else await p.screenshot({ path: out, fullPage: Boolean(process.env.FULL) });
await b.close();
