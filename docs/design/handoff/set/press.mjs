// node press.mjs PORT PATH locale-width OUT.png WORD[|WORD…]: press buttons by their words (or fill=LABEL=VALUE), nothing is written to the server; prints the words of the open dialog
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
const { chromium } = createRequire('/opt/node22/lib/node_modules/')('playwright');
const [port, path, corner, out, steps] = process.argv.slice(2); const [locale, width] = corner.split('-');
const tokens = JSON.parse(readFileSync('/tmp/premier-v4/tmp/design/tokens.json', 'utf8'));
const b = await chromium.launch(); const p = await (await b.newContext({ viewport: { width: Number(width), height: 900 }, bypassCSP: true })).newPage();
await p.addInitScript(({ t, l }) => { localStorage.clear(); sessionStorage.setItem('premier.token', t); localStorage.setItem('premier.locale', l); localStorage.setItem('premier.theme', 'light'); }, { t: tokens.owner, l: locale });
await p.route((u) => u.pathname.startsWith('/api/'), (r) => { if (r.request().method() === 'GET') return r.continue(); console.log('ASKS', r.request().method(), new URL(r.request().url()).pathname, (r.request().postData() ?? '').slice(0, 300)); return r.abort(); });
await p.goto(`http://127.0.0.1:${port}${path}`, { waitUntil: 'networkidle', timeout: 60000 }).catch(() => {}); await p.waitForTimeout(500);
for (const step of (steps ?? '').split('|').filter(Boolean)) {
    if (step.startsWith('fill=')) { const [, label, value] = step.split('='); await p.getByLabel(label).first().fill(value).catch((e) => console.log('no field', label, e.message.slice(0, 80))); }
    else await p.getByRole('button', { name: step }).last().click({ timeout: 4000 }).catch(() => p.getByText(step).last().click({ timeout: 4000 }).catch((e) => console.log('no press', step, e.message.slice(0, 80))));
    await p.waitForTimeout(600);
}
console.log((await p.evaluate(() => (document.querySelector('[role=dialog],dialog[open]') ?? document.querySelector('main') ?? document.body).innerText)).replace(/\s*\n\s*/g, ' · ').slice(0, 900));
if (out !== '-') await p.screenshot({ path: out });
await b.close();
