// node send.mjs PORT PATH locale-width ACT SUBMIT: opens a window by its act, fills every field of it with something, presses its button; the request is held back and printed.
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
const { chromium } = createRequire('/opt/node22/lib/node_modules/')('playwright');
const [port, path, corner, act, submit] = process.argv.slice(2); const [locale, width] = corner.split('-');
const tokens = JSON.parse(readFileSync('/tmp/premier-v4/tmp/design/tokens.json', 'utf8'));
const b = await chromium.launch(); const p = await (await b.newContext({ viewport: { width: Number(width), height: 1000 }, bypassCSP: true })).newPage();
await p.addInitScript(({ t, l }) => { localStorage.clear(); sessionStorage.setItem('premier.token', t); localStorage.setItem('premier.locale', l); }, { t: tokens.owner, l: locale });
await p.route((u) => u.pathname.startsWith('/api/'), (r) => { if (r.request().method() === 'GET') return r.continue(); console.log('ASKS', r.request().method(), new URL(r.request().url()).pathname, (r.request().postData() ?? '').slice(0, 500)); return r.fulfill({ status: 422, contentType: 'application/json', body: '{"message":"held back"}' }); });
await p.goto(`http://127.0.0.1:${port}${path}`, { waitUntil: 'networkidle', timeout: 60000 }).catch(() => {}); await p.waitForTimeout(400);
await p.getByRole('button', { name: act }).first().click({ timeout: 5000 }).catch((e) => console.log('no act', e.message.slice(0, 80))); await p.waitForTimeout(900);
const box = p.locator('[role=dialog],dialog[open]').last();
for (let round = 0; round < 2; round++) {
    for (const s of await box.locator('select').all()) if (!(await s.inputValue().catch(() => 'x'))) { const v = await s.evaluate((e) => [...e.options].map((o) => o.value).filter(Boolean)[0]); if (v) await s.selectOption(v).catch(() => {}); }
    for (const i of await box.locator('input:not([type=checkbox]):not([type=radio]):not([type=file]),textarea').all()) if (await i.isVisible() && !(await i.inputValue())) { const type = await i.getAttribute('type'), mode = await i.getAttribute('inputmode'); await i.fill(type === 'date' ? '2026-12-29' : type === 'number' || ['decimal', 'numeric'].includes(mode) ? '7' : 'Written to be compared').catch(() => {}); }
    await p.waitForTimeout(300);
}
const names = (await box.getByRole('button').allInnerTexts()).map((s) => s.trim()).filter(Boolean); console.log('BUTTONS', names.join(' | ').slice(0, 300)); await box.getByRole('button', { name: submit === '-' ? names.at(-1) : submit }).last().click({ timeout: 4000 }).catch((e) => console.log('no submit', e.message.slice(0, 120))); await p.waitForTimeout(900);
console.log((await box.innerText().catch(() => '(closed)')).replace(/\s*\n\s*/g, ' · ').slice(0, 700));
await b.close();
