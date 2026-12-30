// every.mjs CENTER PAGE PATH [LANG] [W] : opens every row, tab, fold and «show all» of one page and says which of its gone lines stand nowhere
// What lines.mjs CENTER --out=/tmp/premier-v4/tmp/left/CENTER.json wrote is what it looks for (LINES=FILE for another). env PORT=8590 AS=owner PRESS='css of what is pressed besides' SKIP='regex of names not pressed' MOST=400
import { createRequire } from 'node:module'; import { readFileSync, existsSync } from 'node:fs';
const { chromium } = createRequire('/opt/node22/lib/node_modules/')('playwright'); const tokens = JSON.parse(readFileSync('/tmp/premier-v4/tmp/design/tokens.json', 'utf8'));
const [center, pageName, path, L = 'ar', W = 1440] = process.argv.slice(2); const port = process.env.PORT ?? 8590;
const file = process.env.LINES ?? `/tmp/premier-v4/tmp/left/${center}.json`;
const lines = existsSync(file) ? (JSON.parse(readFileSync(file, 'utf8'))[pageName] ?? []).filter((l) => l.window.includes(` ${L} `) && (process.env.ANY || l.window.split(' ')[0] === path || (l.at ?? l.address ?? path) === path)) : [];
const b = await chromium.launch(); const c = await b.newContext({ viewport: { width: +W, height: 900 }, reducedMotion: 'reduce' });
await c.addInitScript(([t, l]) => { sessionStorage.setItem('premier.token', t); localStorage.setItem('premier.locale', l); }, [tokens[process.env.AS ?? 'owner'], L]); const p = await c.newPage();
const settle = async (ms = 150) => { await p.waitForLoadState('networkidle').catch(() => {}); await p.waitForTimeout(ms); };
await p.goto(`http://127.0.0.1:${port}${path}`); await settle(2500);
const pool = new Set();
const read = async () => { for (const s of await p.evaluate(() => { for (const d of document.querySelectorAll('details:not([open])')) d.open = true; const out = []; const say = (n) => n.textContent.replace(/[\u200e\u200f\u2066-\u2069\u00a0]/g, (m) => (m === '\u00a0' ? ' ' : '')).replace(/\s+/g, ' ').trim(); for (const r of [...document.querySelectorAll('main, [role=dialog], dialog, #row-acts, #row-scope, #bar-acts, #bar-scope')]) { for (const n of r.querySelectorAll('*')) { if (n.children.length <= 12) { const t = say(n); if (t && t.length < 1200) out.push(t); } const to = n.getAttribute('href'); if (to) out.push(`to ${decodeURIComponent(to)}`); for (const a of ['aria-label', 'title', 'alt', 'placeholder']) { const t = n.getAttribute(a); if (t) out.push(t.replace(/[\u200e\u200f\u2066-\u2069]/g, '').replace(/\u00a0/g, ' ')); } } } return out; })) pool.add(s); };
await read(); { const why = p.getByRole('button', { name: /^(ما الغرض من هذه الصفحة|What this page is for)/ }).first(); if (await why.isVisible().catch(() => false)) { await why.click({ timeout: 2000 }).catch(() => {}); await settle(250); await read(); await p.keyboard.press('Escape'); await settle(100); } } let pressed = 0; const most = +(process.env.MOST ?? 400);
const skip = new RegExp(process.env.SKIP ?? '^$');
const kinds = async (css) => p.locator(css);
async function rows() { const n = await p.locator('main [data-row]').count(); for (let i = 0; i < n && pressed < most; i++) { const one = p.locator('main [data-row]').nth(i); if (await one.isVisible().catch(() => false)) { await one.click({ timeout: 2500 }).catch(() => {}); pressed++; await settle(40); await read(); if (+W < 900) await p.locator('.both__back').first().click({ timeout: 800 }).catch(() => {}); } } }
async function all() { for (let i = 0; i < 12; i++) { const m = p.locator('main button').filter({ hasText: /^(عرض|اعرض) (الكل|كل )|^Show (all|every)|^See all|^المزيد|^Show more/ }); const n = await m.count(); let did = false; for (let j = 0; j < n; j++) if (await m.nth(j).isVisible().catch(() => false)) { await m.nth(j).click({ timeout: 2000 }).then(() => { did = true; }).catch(() => {}); pressed++; await settle(60); } await read(); if (!did) break; } }
await all(); await rows();
const tabsCss = process.env.PRESS ?? 'main [role=tab], main [role=radio], main [aria-pressed]';
const names = await p.locator(tabsCss).evaluateAll((els) => els.filter((e) => e.checkVisibility()).map((e) => (e.getAttribute('aria-label') ?? e.innerText).trim().replace(/\s+/g, ' ')));
const did = [];
const press = (css, name) => p.evaluate(([css, name]) => { const one = [...document.querySelectorAll(css)].filter((e) => e.checkVisibility()).find((e) => (e.getAttribute('aria-label') ?? e.innerText).trim().replace(/\s+/g, ' ').replace(/[\d.,]+/g, '#') === name.replace(/[\d.,]+/g, '#')); one?.click(); return Boolean(one); }, [css, name]);
for (const name of names) { if (pressed >= most) break; if (skip.test(name)) continue; const ok = await press(tabsCss, name); did.push(`${ok ? '' : 'NOT '}${name.slice(0, 24)}`); if (!ok) continue; pressed++; await settle(250); await all(); await read(); await rows(); }
if (process.env.SAY) console.log(did.join(' | '));
const text = [...pool].join('\n'); const plain = (s) => s.replace(/[\u200e\u200f\u2066-\u2069]/g, '').replace(/\u00a0/g, ' ').trim();
const asWritten = (v) => { const n = Number(v); if (!Number.isFinite(n)) return [v]; return [String(v), n.toLocaleString('en-US'), n.toLocaleString('en-US', { minimumFractionDigits: 1 }), n.toLocaleString('en-US', { minimumFractionDigits: 2 }), n.toLocaleString('en-US', { minimumFractionDigits: 3 }), `${n}%`]; };
const seen = new Map();
for (const l of lines) { const key = `${l.kind}: ${l.what}`; if (seen.has(key)) continue; let ok;
  if (/figure/.test(l.kind)) { const m = l.what.match(/^(\S+) "(.*?)"/); if (!m) ok = null; else { const words = plain(m[2]).split(/\s+/).filter((w) => w.length > 2).slice(0, 3); ok = [...pool].some((s) => asWritten(m[1]).some((v) => new RegExp(`(^|[^\\d.,])${v.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}([^\\d]|$)`).test(s)) && words.every((w) => s.includes(w))) ? 'both' : text.includes(plain(m[2]).slice(0, 25)) ? 'name only' : asWritten(m[1]).some((v) => text.includes(v)) ? 'figure only' : false; } }
  else if (/link/.test(l.kind)) { const to = l.what.match(/ to (\S+)$/)?.[1]; ok = !to ? null : [...pool].some((s) => s === `to ${to}`) ? 'yes' : [...pool].some((s) => s.startsWith('to ') && s.split(/[?#]/)[0] === `to ${to}`.split(/[?#]/)[0]) ? 'link with other words' : false; }
  else { const parts = plain(l.what.replace(/^"|"( \(.*\))?$/g, '').replace(/…$/, '').slice(0, 220)).split('#').map((s) => s.trim().replace(/^[،,.·\s]+|[،,·\s]+$/g, '')).filter((s) => s.length > 1); const halves = parts.flatMap((s) => s.split(/: | \((?=[^)]*\)$)/).map((h) => h.replace(/\)$/, '').trim())).filter((h) => h.length > 1); ok = parts.every((s) => text.includes(s)) ? 'yes' : halves.length > parts.length && halves.every((h) => text.includes(h)) ? 'in two parts' : parts.some((s) => text.includes(s)) ? 'part' : false; }
  seen.set(key, ok); }
const count = {}; for (const v of seen.values()) count[v] = (count[v] ?? 0) + 1;
console.log(`${pressed} pressed, ${pool.size} texts; lines ${seen.size}:`, JSON.stringify(count)); for (const [k, v] of seen) if (!['yes', 'both', 'in two parts'].includes(v)) console.log(`  ${v}: ${k.slice(0, 170)}`);
await b.close();
