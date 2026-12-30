// pairs.mjs OUT.jpg --title='…' [--wide=1500] [--tall=900] [--cols=1] 'words|BEFORE.jpg|AFTER.jpg' …  : before and after beside each other, for the owner.
import { createRequire } from 'node:module';
import { readFileSync } from 'node:fs';
const { chromium } = createRequire(import.meta.url)('playwright');
const [out, ...rest] = process.argv.slice(2);
const flag = (name, fallback) => rest.find((one) => one.startsWith(`--${name}=`))?.slice(name.length + 3) ?? fallback;
const pairs = rest.filter((one) => !one.startsWith('--')).map((one) => one.split('|'));
const wide = Number(flag('wide', 760)), tall = Number(flag('tall', 560));
const src = (path) => `data:image/${path.endsWith(".png") ? "png" : "jpeg"};base64,${readFileSync(path).toString('base64')}`;
const page = `<!doctype html><html lang="ar" dir="rtl"><meta charset="utf-8"><style>
body{margin:0;background:#0b0b0d;color:#f5f5f6;font:600 19px "Noto Sans Arabic","Noto Kufi Arabic",sans-serif;padding:28px;width:max-content}
h1{font-size:28px;margin:0 0 18px} h2{font-size:21px;margin:24px 0 10px} .all{display:grid;grid-template-columns:repeat(${flag('cols', 1)},max-content);gap:0 44px} .row{display:flex;gap:18px}
figure{margin:0;width:${wide}px} figcaption{font-size:16px;margin:0 0 7px;color:#b9b9c0} .now figcaption{color:#c8f31d}
.pic{height:${tall}px;overflow:hidden;border-radius:16px;background:#000;border:1px solid #2a2a30} img{width:100%;display:block}
</style><body><h1>${flag('title', '')}</h1><div class="all">${pairs.map(([words, before, after]) => `<section><h2>${words}</h2><div class="row">
<figure><figcaption>قبل</figcaption><div class="pic"><img src="${src(before)}"></div></figure>
<figure class="now"><figcaption>بعد</figcaption><div class="pic"><img src="${src(after)}"></div></figure></div></section>`).join('')}</div></body></html>`;
const browser = await chromium.launch();
const tab = await browser.newPage({ deviceScaleFactor: Number(flag('scale', 1.5)), viewport: { width: (wide * 2 + 80) * Number(flag('cols', 1)) + 60, height: 800 } });
await tab.setContent(page, { waitUntil: 'load' });
await tab.screenshot({ path: out, type: 'jpeg', quality: 86, fullPage: true });
await browser.close();
console.log(out);
