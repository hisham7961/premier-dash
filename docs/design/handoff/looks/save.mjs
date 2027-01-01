// save.mjs LOCALE WIDTH [refused|real] : writes a procedure by hand and saves it
import { createRequire } from 'node:module'; import { readFileSync } from 'node:fs';
const [loc, w, how] = process.argv.slice(2), { chromium } = createRequire('/opt/node22/lib/node_modules/')('playwright');
const t = JSON.parse(readFileSync('/tmp/premier-v4/tmp/design/tokens.json')).owner, O = '/tmp/premier-v4/tmp/shots/dn3/now/';
const b = await chromium.launch(), c = await b.newContext({ bypassCSP: true, viewport: { width: +w, height: +w < 600 ? 844 : 900 }, locale: loc, reducedMotion: 'reduce' }), p = await c.newPage();
p.on('console', (m) => m.type() === 'error' && console.log(m.text().slice(0, 160)));
if (how === 'refused') await p.route((u) => /\/procedures$/.test(u.pathname), (r) => r.request().method() === 'POST' ? r.fulfill({ status: 422, contentType: 'application/json', body: JSON.stringify({ message: 'x', errors: { because: ['Say why.'], title: ['There is one of this name.'] } }) }) : r.continue());
await p.addInitScript(({ t, loc }) => { sessionStorage.setItem('premier.token', t); localStorage.setItem('premier.locale', loc); localStorage.setItem('premier.theme', 'light'); }, { t, loc });
await p.goto('http://127.0.0.1:8520/enterprise/excellence/procedures/new?entity=1'); await p.waitForTimeout(4000);
const fields = await p.locator('main :is(input[type=text], input:not([type]), textarea):visible').all();
for (const [i, f] of fields.entries()) { const id = await f.getAttribute('id'); console.log(i, id); if (!/search|date/.test(id ?? '')) await f.fill(['How a late parcel is told of', 'The customer hears it from us first.', 'The carrier tells it, and we write to the customer the same day.', 'Three customers asked before we knew.'][i] ?? 'x').catch(() => null); }
for (const s of await p.locator('main select:visible').all()) await s.selectOption({ index: 1 }).catch(() => null);
await p.screenshot({ path: `${O}save-${how}-1.png` });
await p.getByRole('button', { name: /حفظ المسودة|Save the draft/ }).first().click(); await p.waitForTimeout(3500);
console.log(p.url()); await p.screenshot({ path: `${O}save-${how}-2.png` }); await b.close();
