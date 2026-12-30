/*
 * The pictures of the user guide, taken anew from a server that shows the invented world: `guide.json` says which page each of them shows,
 * and its name says the language and whether it is a telephone's window (`tower-ar-phone`).
 *
 *   node tools/screens/guide.mjs --port=8590 --tokens=/path/tokens.json [--out=docs/v7/pictures] [--theme=dark] [--as=owner] [--now=ISO] [NAME…]
 *
 * It ends with a list of what stood wrong with a page while its picture was taken: a fault of the program, an answer that was refused,
 * something that had not come. A picture is only written of a page with nothing of the kind.
 */
import { createRequire } from 'node:module';
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { onThatDay } from './looks/day.mjs';

const here = dirname(fileURLToPath(import.meta.url));
const args = process.argv.slice(2);
const opt = (name, other) => args.find((one) => one.startsWith(`--${name}=`))?.slice(name.length + 3) ?? other;
const only = args.filter((one) => !one.startsWith('--'));
const { chromium } = createRequire(opt('playwright', process.env.PLAYWRIGHT_PATH ? `${process.env.PLAYWRIGHT_PATH}/` : '/opt/node22/lib/node_modules/'))('playwright');
const token = JSON.parse(readFileSync(opt('tokens'), 'utf8'))[opt('as', 'owner')];
const base = `http://127.0.0.1:${opt('port', '8590')}`;
const out = opt('out', join(here, '../../docs/v7/pictures'));
const theme = opt('theme', 'dark');
const pictures = JSON.parse(readFileSync(join(here, 'guide.json'), 'utf8')).filter(({ name }) => only.length === 0 || only.includes(name));

mkdirSync(out, { recursive: true });
const browser = await chromium.launch();
/** The browser writes the smaller kind of file itself, so nothing else is needed for it. */
const press = await browser.newPage();
const small = (picture) => press.evaluate(async (from) => {
    const image = Object.assign(new Image(), { src: `data:image/png;base64,${from}` });
    await image.decode();
    const sheet = Object.assign(document.createElement('canvas'), { width: image.naturalWidth, height: image.naturalHeight });
    sheet.getContext('2d').drawImage(image, 0, 0);

    return sheet.toDataURL('image/webp', 0.86).split(',')[1];
}, picture.toString('base64'));

let wrong = 0;
for (const { name, at } of pictures) {
    const [locale, isPhone] = [/-ar(-|$)/.test(name) ? 'ar' : 'en', name.endsWith('-phone')];
    const context = await browser.newContext({
        locale, colorScheme: theme, reducedMotion: 'reduce', deviceScaleFactor: 2,
        viewport: isPhone ? { width: 390, height: 844 } : { width: 1280, height: 860 }, isMobile: isPhone, hasTouch: isPhone,
    });
    await context.addInitScript(({ is, language, ground }) => { sessionStorage.setItem('premier.token', is); localStorage.setItem('premier.locale', language); localStorage.setItem('premier.theme', ground); }, { is: token, language: locale, ground: theme });
    await context.addInitScript(onThatDay(opt('now')));
    const page = await context.newPage();
    const said = [];
    page.on('pageerror', (error) => said.push(String(error).slice(0, 160)));
    page.on('response', (answer) => { if (answer.status() >= 400) said.push(`${answer.status()} ${new URL(answer.url()).pathname}`); });
    await page.goto(base + at, { waitUntil: 'domcontentloaded' });
    await page.waitForFunction(() => Boolean(document.querySelector('main')?.innerText.trim())
        && ![...document.querySelectorAll('[aria-busy="true"]')].some((el) => el.checkVisibility()), null, { timeout: 60_000 }).catch(() => said.push('has not come'));
    await page.waitForLoadState('networkidle').catch(() => {});
    await page.evaluate(() => document.fonts.ready);
    await page.waitForTimeout(700);
    if (said.length === 0) writeFileSync(join(out, `${name}.webp`), Buffer.from(await small(await page.screenshot()), 'base64'));
    else wrong += 1;
    console.log(`${said.length === 0 ? 'taken' : 'left '} ${name.padEnd(20)} ${at}${said.length > 0 ? `: ${[...new Set(said)].join('; ')}` : ''}`);
    await context.close();
}
await browser.close();
process.exit(wrong > 0 ? 1 : 0);
