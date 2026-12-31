// sheet.mjs OUT NAME=CAPTION… : pairs of owner/before and owner/after beside each other with Arabic captions, as one picture
import { createRequire } from 'node:module'; import { readFileSync } from 'node:fs';
const { chromium } = createRequire('/opt/node22/lib/node_modules/')('playwright');
const [out, ...pairs] = process.argv.slice(2);
const data = (path) => `data:image/jpeg;base64,${readFileSync(path).toString('base64')}`;
const rows = pairs.map((one) => { const [name, caption] = one.split('='); return `<section><h2>${caption}</h2><figure><img src="${data(`before/${name}.jpg`)}"><figcaption>قبل</figcaption></figure><figure class="now"><img src="${data(`after/${name}.jpg`)}"><figcaption>بعد</figcaption></figure></section>`; }).join('');
const html = `<!doctype html><html lang="ar" dir="rtl"><meta charset="utf-8"><style>
body{margin:0;padding:36px 40px 44px;background:#dfe2e6;font-family:Alexandria,"Noto Kufi Arabic","Noto Sans Arabic",sans-serif;color:#111418}
section{display:grid;grid-template-columns:1fr 1fr;gap:10px 28px;margin-bottom:34px}h2{grid-column:1/-1;margin:0;font-size:26px;font-weight:600}
figure{margin:0}img{display:block;width:100%;border-radius:16px;box-shadow:0 0 0 1px #0002}figcaption{margin-top:8px;font-size:18px;color:#4a525c}.now figcaption{color:#111418;font-weight:600}</style><body>${rows}</body></html>`;
const b = await chromium.launch(); const p = await b.newPage({ viewport: { width: 1840, height: 1000 }, deviceScaleFactor: 1.5 });
await p.setContent(html, { waitUntil: 'load' }); await p.waitForTimeout(400); await p.screenshot({ path: out, type: 'jpeg', quality: 84, fullPage: true }); await b.close();
