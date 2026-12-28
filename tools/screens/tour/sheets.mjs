/*
 * Pictures of two releases beside each other, on sheets a person can read.
 *
 * A page as it opens is shown whole, cut into parts where it is long; a dialog and a tab by the first of its
 * height; a window of 375 points at its own size, two pairs in a row. Beside the sheets lies `index.html`, where
 * every picture opens at its own size. Before stands first, whichever way the page is read.
 */
import { existsSync, mkdirSync, readdirSync, rmSync, statSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { pathToFileURL } from 'node:url';

const WIDE = 1600;
const TALL = 2000;

/** Whose picture a file is: `owner.legal-risks.way.is-error.ar.dark.desktop.jpg`. */
export function read(name) {
    const parts = name.replace(/\.(?:jpg|png)$/, '').split('.');
    const [language, theme, width] = parts.splice(-3);
    const state = parts.at(-1)?.startsWith('is-') ? parts.pop().slice(3) : null;
    const [reader, page, ...way] = parts;

    return { reader, page, way: way.join('.') || null, state, language, theme, width };
}

/**
 * The pictures of two folders put together: the same view of the same page is a pair. What a press opened may have
 * another name after, so what is left over on both sides is put beside each other in the order it was met.
 */
export function paired(before, after, fits = () => true) {
    const list = (folder) => (existsSync(folder) ? readdirSync(folder).filter((name) => /\.(?:jpg|png)$/.test(name) && fits(read(name))) : []);
    const [was, is] = [list(before), new Set(list(after))];
    const pairs = was.map((name) => ({ ...read(name), before: join(before, name), after: is.delete(name) ? join(after, name) : null }));
    pairs.push(...[...is].map((name) => ({ ...read(name), before: null, after: join(after, name) })));
    const time = (file) => statSync(file).mtimeMs;
    for (const mine of Map.groupBy(pairs.filter(({ way }) => way), ({ reader, page, state, language, theme, width }) => [reader, page, state, language, theme, width].join(' ')).values()) {
        const lost = mine.filter((one) => one.after === null).sort((a, b) => time(a.before) - time(b.before));
        const fresh = mine.filter((one) => one.before === null).sort((a, b) => time(a.after) - time(b.after));
        for (const [at, one] of lost.entries()) if (fresh[at]) { [one.after, one.now] = [fresh[at].after, fresh[at].way]; pairs.splice(pairs.indexOf(fresh[at]), 1); }
    }

    return pairs;
}

const safe = (text) => String(text ?? '').replace(/[&<>"]/g, (one) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[one]);
const STYLE = `*{box-sizing:border-box;margin:0}body{width:${WIDE}px;padding:12px;background:#d8dadd;font:13px/1.4 sans-serif;color:#111}h1{font-size:17px;margin-bottom:8px}.row{display:flex;gap:12px;margin-bottom:12px}.pair{flex:1;min-width:0}.pair p{margin-bottom:3px;direction:ltr;overflow:hidden;white-space:nowrap}.two{display:flex;gap:6px}.half{flex:1;min-width:0;background:#fff;outline:1px solid #888;overflow:hidden;position:relative}.half i{position:absolute;inset:auto auto 0 0;background:#111;color:#fff;font-style:normal;padding:1px 6px;z-index:1}.half img{display:block;width:100%}.none{display:grid;place-items:center;color:#777;min-height:120px}`;

const half = (file, called, { high, from = 0 }) => (file ? `<div class="half" style="height:${high}px"><i>${called}</i><img src="${pathToFileURL(file)}" style="margin-top:-${from}px"></div>` : `<div class="half none" style="height:${Math.min(high, 160)}px"><i>${called}</i>nothing of this name</div>`);
const pairOf = (one, { high, from = 0, said }) => `<div class="pair"><p>${safe(said)}</p><div class="two">${half(one.before, 'before', { high, from })}${half(one.after, 'after', { high, from })}</div></div>`;

/**
 * Draws the sheets of one center.
 *
 * @param {object} browser the browser that is open
 * @param {string} out the folder of the sheets
 * @param {object[]} pairs what `paired` handed back
 * @param {(file: string) => {width: number, height: number}} sizeOf the size of a picture
 */
export async function draw(browser, out, pairs, sizeOf) {
    rmSync(out, { recursive: true, force: true });
    mkdirSync(out, { recursive: true });
    const page = await browser.newPage({ viewport: { width: WIDE, height: 900 }, deviceScaleFactor: 1 });
    const files = [];
    const sheet = async (name, title, rows) => {
        const html = join(out, 'sheet.html');
        writeFileSync(html, `<!doctype html><meta charset="utf-8"><style>${STYLE}</style><h1>${safe(title)}</h1>${rows.join('')}`);
        await page.goto(pathToFileURL(html).href, { waitUntil: 'load' });
        await page.screenshot({ path: join(out, `${name}.jpg`), type: 'jpeg', quality: 78, fullPage: true });
        rmSync(html);
        files.push(`${name}.jpg`);
    };
    /** Rows of known heights, on as many sheets as they need. */
    const lay = async (name, title, rows) => {
        const sheets = [[]];
        let sum = 0;
        for (const row of rows) { if (sum + row.high > TALL && sheets.at(-1).length > 0) { sheets.push([]); sum = 0; } sheets.at(-1).push(row.html); sum += row.high + 34; }
        for (const [at, mine] of sheets.entries()) if (mine.length > 0) await sheet(`${name}.${String(at + 1).padStart(2, '0')}`, `${title}${sheets.length > 1 ? `, ${at + 1} of ${sheets.length}` : ''}`, mine);
    };
    const inRows = (all, across, make) => { const rows = []; for (let at = 0; at < all.length; at += across) { const mine = all.slice(at, at + across); const high = Math.max(...mine.map((one) => make(one).high)); rows.push({ high, html: `<div class="row">${mine.map((one) => pairOf(one, { ...make(one), high })).join('')}${'<div class="pair"></div>'.repeat(across - mine.length)}</div>` }); } return rows; };
    const tall = (one, wide) => Math.max(...[one.before, one.after].filter(Boolean).map((file) => { const { width, height } = sizeOf(file); return Math.round((height / width) * wide); }));
    const corner = ({ language, theme, width, state, way, now }) => [language, theme, width, state, way && `"${way.replaceAll('-', ' ')}"`, now && `is "${now.replaceAll('-', ' ')}"`].filter(Boolean).join(', ');

    // All of a center at a glance: each page by its first screen.
    const first = pairs.filter((one) => !one.way && !one.state && one.language === 'ar' && one.theme === 'light' && ['desktop', 'phone'].includes(one.width));
    await lay('00-all', 'Every page, Arabic, light', inRows(first, 2, (one) => ({ high: 274, said: `${one.page} (${one.reader})` })));

    for (const [name, mine] of Map.groupBy(pairs, ({ reader, page: of }) => `${of}.${reader}`)) {
        const rows = [];
        const plain = mine.filter((one) => !one.way && !one.state);
        const wide = (WIDE - 36) / 2;
        for (const one of plain.filter(({ width, theme, language }) => width === 'desktop' && theme === 'light' && language === 'ar')) {
            const whole = Math.min(tall(one, wide), 7200);
            for (let from = 0; from < whole; from += 1800) rows.push({ high: Math.min(1800, whole - from), html: `<div class="row">${pairOf(one, { high: Math.min(1800, whole - from), from, said: `${corner(one)}${from > 0 ? ', further down' : ''}` })}</div>` });
        }
        rows.push(...inRows(plain.filter(({ width, theme, language }) => width === 'desktop' && !(theme === 'light' && language === 'ar')), 1, (one) => ({ high: Math.min(tall(one, wide), 900), said: corner(one) })));
        rows.push(...inRows(plain.filter(({ width }) => width !== 'desktop'), 2, (one) => ({ high: Math.min(tall(one, (WIDE - 48) / 4), 1700), said: corner(one) })));
        rows.push(...inRows(mine.filter((one) => one.state && !one.way), 2, (one) => ({ high: Math.min(tall(one, (WIDE - 48) / 4), 420), said: corner(one) })));
        rows.push(...inRows(mine.filter((one) => one.way && one.theme === 'light'), 1, (one) => ({ high: Math.min(tall(one, wide), 640), said: corner(one) })));
        rows.push(...inRows(mine.filter((one) => one.way && one.theme !== 'light'), 2, (one) => ({ high: Math.min(tall(one, (WIDE - 48) / 4), 320), said: corner(one) })));
        await lay(name, name, rows);
    }
    await page.close();

    const link = (file, called) => (file ? `<a href="${pathToFileURL(file)}"><img loading="lazy" src="${pathToFileURL(file)}" alt="${called}"></a>` : '<span>nothing of this name</span>');
    writeFileSync(join(out, 'index.html'), `<!doctype html><meta charset="utf-8"><title>Before and after</title><style>body{font:14px/1.5 sans-serif;margin:16px;background:#e6e7e9}h2{position:sticky;top:0;background:#e6e7e9;padding:6px 0}.p{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:16px;align-items:start}.p p{grid-column:1/-1;margin:0}img{width:100%;outline:1px solid #999}</style>${[...Map.groupBy(pairs, ({ page: of, reader }) => `${of} (${reader})`)].map(([name, mine]) => `<details><summary><b>${safe(name)}</b> ${mine.length}</summary>${mine.map((one) => `<div class="p"><p>${safe(corner(one))}</p>${link(one.before, 'before')}${link(one.after, 'after')}</div>`).join('')}</details>`).join('')}`);

    return files;
}

/** The size of a JPEG or a PNG, out of its first bytes. */
export function sizeIn(bytes) {
    if (bytes.readUInt32BE(0) === 0x89504e47) return { width: bytes.readUInt32BE(16), height: bytes.readUInt32BE(20) };
    for (let at = 2; at < bytes.length - 9;) {
        if (bytes[at] !== 0xff) { at++; continue; }
        const mark = bytes[at + 1];
        if (mark >= 0xc0 && mark <= 0xcf && ![0xc4, 0xc8, 0xcc].includes(mark)) return { height: bytes.readUInt16BE(at + 5), width: bytes.readUInt16BE(at + 7) };
        at += 2 + bytes.readUInt16BE(at + 2);
    }

    return { width: 1440, height: 1000 };
}
