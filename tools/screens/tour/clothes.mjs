/*
 * What is left of the old clothes on a page that is drawn: whatever its style sheet says, this looks at
 * what came out. The rules are those of `docs/design/SYSTEM.md`, and the sizes, spaces, corners and
 * colours are read from `design/tokens.json` of the tree that is looked at.
 *
 * It counts and names; it does not say whether a page is good. What is right as it is stands in
 * `clothes-known.json` with its reason.
 *
 * Three of its kinds are no clothes but another direction: `paper`, `flow` and `finding`, by the names that
 * `docs/design/borrowed.mjs` has for them. It reads the source, and this looks at what a page came out as. No reason
 * excuses them.
 */
import { existsSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import { pathToFileURL } from 'node:url';
import { BORROWED, hasFigure, saysMore } from '../../../docs/design/borrowed.mjs';
import { TREE } from './pages.mjs';

/** Runs in the browser, on the page as it stands. */
export function clothes({ tokens, theme, phone }) {
    const shown = (el) => el.checkVisibility({ opacityProperty: true, visibilityProperty: true });
    const root = document.querySelector('[role="dialog"]') ?? document.querySelector('main') ?? document.body;
    const found = new Map();
    const say = (kind, what, el = null) => {
        const where = el ? globalThis.__whereOf?.(el) ?? {} : {};
        const key = `${kind} ${what} ${where.file ?? ''}`;
        const one = found.get(key);
        if (one) { one.times++; return one; }
        found.set(key, { kind, what, file: where.file ?? null, at: where.at ?? null, times: 1 });

        return found.get(key);
    };
    const brush = Object.assign(document.createElement('canvas'), { width: 1, height: 1 }).getContext('2d', { willReadFrequently: true });
    const seen = new Map();
    /** A colour as red, green, blue and how much it covers. */
    const colour = (css) => {
        if (!seen.has(css)) {
            const plain = /^rgba?\((\d+), (\d+), (\d+)(?:, ([\d.]+))?\)$/.exec(css);
            // What is mixed is said in parts of one. A canvas would round what covers little to a colour of its own.
            const mixture = /^color\(srgb ([-\d.e]+) ([-\d.e]+) ([-\d.e]+)(?: \/ ([\d.e-]+))?\)$/.exec(css);
            if (plain) seen.set(css, [Number(plain[1]), Number(plain[2]), Number(plain[3]), Number(plain[4] ?? 1)]);
            else if (mixture) seen.set(css, [...mixture.slice(1, 4).map((one) => Math.round(Math.min(1, Math.max(0, Number(one))) * 255)), Number(mixture[4] ?? 1)]);
            else { brush.clearRect(0, 0, 1, 1); brush.fillStyle = css; brush.fillRect(0, 0, 1, 1); const [r, g, b, a] = brush.getImageData(0, 0, 1, 1).data; seen.set(css, [r, g, b, a / 255]); }
        }
        return seen.get(css);
    };
    // The shade a piece throws on the chalk is a token too, and stands under pieces that do not float.
    const probe = Object.assign(document.body.appendChild(document.createElement('i')), { hidden: true });
    probe.style.boxShadow = tokens.light['sheet-shade'].light;
    const shade = getComputedStyle(probe).boxShadow;
    probe.remove();
    const hex = ([r, g, b]) => `#${[r, g, b].map((one) => one.toString(16).padStart(2, '0')).join('')}`;
    // Every colour the tokens name, wherever they name it: the grounds and the letters, each hue with its blocks and what is written on them, the light of
    // a piece. What is said for the dark and for the ink holds in both themes, as a tile that leads keeps the dark colours in the light one; what is
    // said for the light theme holds there alone.
    const named = { dark: [], light: [] };
    const take = (one, side) => { if (typeof one === 'string') { if (/^#[0-9a-f]{6}/i.test(one)) named[side].push(one.slice(0, 7).toLowerCase()); } else for (const [key, each] of Object.entries(one)) take(each, key === 'light' ? 'light' : side); };
    for (const part of ['colour', 'hue', 'light']) take(tokens[part] ?? {}, 'dark');
    const ours = new Set(theme === 'light' ? [...named.dark, ...named.light] : named.dark);
    const plainly = Object.values(tokens.colour).flatMap((one) => (theme === 'light' ? [one.light, one.dark] : [one.dark])).map((one) => one.slice(0, 7).toLowerCase());
    const isOurs = (css) => { const one = colour(css); return one[3] < 0.02 || ours.has(hex(one)); };
    // Letters and grounds that are mixed out of two of ours are ours as well, as a ground a row takes under the hand.
    const parts = (some) => [...new Set(some)].map((one) => [1, 3, 5].map((at) => parseInt(one.slice(at, at + 2), 16)));
    const [mixes, grounds] = [parts(ours), parts(plainly)];
    const isBetween = ([r, g, b], a, c) => {
        const span = [0, 1, 2].map((i) => c[i] - a[i]);
        const longest = span.findIndex((one) => Math.abs(one) === Math.max(...span.map(Math.abs)));
        if (span[longest] === 0) return false;
        const part = ([r, g, b][longest] - a[longest]) / span[longest];

        return part >= 0 && part <= 1 && [r, g, b].every((one, i) => Math.abs(a[i] + span[i] * part - one) <= 1.5);
    };
    // What is quiet on a block of a hue lies between what is written on it and the block.
    const onBlocks = Object.values(tokens.hue).filter(({ on, block }) => typeof on === 'string' && Array.isArray(block)).flatMap(({ on, block }) => block.map((one) => parts([on, one]))).filter((one) => one.length === 2);
    const isMixed = (css) => { const one = colour(css); return mixes.some((a) => grounds.some((c) => isBetween(one, a, c))) || onBlocks.some(([a, c]) => isBetween(one, a, c)); };
    const mixed = new Map();
    const isGiven = (css) => { if (isOurs(css)) return true; const key = hex(colour(css)); if (!mixed.has(key)) mixed.set(key, isMixed(css)); return mixed.get(key); };

    const sizes = new Set([...Object.values(tokens.type), ...Object.values(tokens.figure ?? {})].map(Number));
    const corners = Object.values(tokens.corner).map(Number);
    const spaces = new Set([0, 1, 2, ...Object.values(tokens.space), ...Object.values(tokens.frame ?? {})].map(Number));
    const px = (css) => parseFloat(css) || 0;
    /** The rows that lie over one another in one place, each with a line above or beneath it. */
    const lined = new Map();
    const boxes = [];
    const figures = [];

    for (const el of document.body.querySelectorAll('*')) {
        if (['SCRIPT', 'STYLE', 'TEMPLATE', 'OPTION', 'BR'].includes(el.tagName) || !shown(el)) continue;
        const box = el.getBoundingClientRect();
        const style = getComputedStyle(el);
        // Something as thin as a line between two of its kind is one, whatever it is made of.
        if (box.height > 0 && box.height <= 2 && box.width > 160 && colour(style.backgroundColor)[3] > 0.02 && el.parentElement) { const all = lined.get(el.parentElement) ?? new Map(); all.set(el, 'thin'); lined.set(el.parentElement, all); }
        if (box.width <= 1 || box.height <= 1) continue;
        const isInSvg = el.ownerSVGElement !== null && el.ownerSVGElement !== undefined;
        const isCode = el.closest('code, pre, kbd, samp, [data-code], .mono') !== null;
        const text = [...el.childNodes].filter((one) => one.nodeType === 3).map((one) => one.textContent).join('').trim();
        if (text !== '') {
            const face = style.fontFamily.split(',')[0].replace(/["']/g, '').trim();
            if (![tokens.font.face, tokens.font.latin].includes(face) && !(isCode && face === tokens.font.mono)) say('face', `written in ${face}`, el);
            const high = Math.round(px(style.fontSize) * 10) / 10;
            if (high < 12) say('small', `${high}px high`, el); else if (!isInSvg && !sizes.has(high)) say('size', `${high}px is no size of the scale`, el);
            if (!isGiven(isInSvg ? style.fill : style.color)) say('colour', `letters in ${hex(colour(isInSvg ? style.fill : style.color))}`, el);
            if (/\p{Extended_Pictographic}|[\u2630\u2715\u00d7\u25cb\u25cf\u2713\u2714\u2717\u203a\u2039\u2026]$/u.test(text) && text.length <= 3 && !/^[©®™\d]/.test(text)) say('emoji', `"${text}" typed where a mark stands`, el);
            if (/\d/.test(text) && px(style.fontSize) >= 17 && root.contains(el) && !el.closest('h1, h2, h3, button, a')) figures.push(box.top + scrollY);
        }
        if (isInSvg) { for (const one of ['fill', 'stroke']) if (style[one] !== 'none' && !/^url/.test(style[one]) && !isGiven(style[one])) say('colour', `${one === 'fill' ? 'a shape' : 'a line'} in ${hex(colour(style[one]))}`, el); continue; }
        const ground = colour(style.backgroundColor);
        if (ground[3] > 0.02 && !isGiven(style.backgroundColor)) say('colour', `a ground in ${hex(ground)}`, el);
        if (/repeating-linear-gradient\((?:0deg|90deg|180deg|to \w+|rgb|color|oklch|oklab)/.test(style.backgroundImage) && box.width > 160 && box.height > 80) say('paper', 'a ground of ruled paper', el);
        const isLined = ['Top', 'Right', 'Bottom', 'Left'].filter((side) => px(style[`border${side}Width`]) > 0 && style[`border${side}Style`] !== 'none' && colour(style[`border${side}Color`])[3] > 0.02);
        const inset = /inset/.test(style.boxShadow) ? /\b0px (-?)1px 0px 0px inset|inset 0px (-?)1px 0px/.exec(style.boxShadow) : null;
        const over = isLined.includes('Top') || inset && !(inset[1] || inset[2]);
        const beneath = isLined.includes('Bottom') || inset && Boolean(inset[1] || inset[2]);
        if (over !== beneath && !(isLined.length > 2) && !isInSvg) {
            const row = el.closest('tr') ?? el;
            const all = lined.get(row.parentElement) ?? new Map();
            all.set(row, over ? 'over' : 'beneath');
            lined.set(row.parentElement, all);
        }
        for (const side of isLined.slice(0, 1)) if (!isGiven(style[`border${side}Color`])) say('colour', `an edge in ${hex(colour(style[`border${side}Color`]))}`, el);
        // A piece is lit from above by two colours of its own (`light`, `hue`), and a drawing fades into its ground. A ground that runs between others is of no page here.
        if (/gradient/.test(style.backgroundImage) && !/repeating/.test(style.backgroundImage) && (style.backgroundImage.match(/(?:rgba?|color|oklch|oklab)\([^()]*\)/g) ?? []).some((one) => !isGiven(one))) say('gradient', 'a ground that runs from one colour to another', el);
        const isFloating = el.closest('[role="dialog"], [role="menu"], [role="listbox"], [role="tooltip"], [popover]') !== null;
        // A ring, or one round another, is an edge and throws nothing.
        if (style.boxShadow !== 'none' && !isFloating && style.boxShadow.split(/,\s*(?![^(]*\))/).some((one) => !/inset/.test(one) && one.trim() !== shade && !/ 0px 0px 0px -?[\d.]+px$/.test(one.trim()) && colour(/^\w*\([^()]*\)/.exec(one.trim())?.[0] ?? '#000')[3] > 0.02)) say('shadow', 'a shadow under what does not float', el);
        const round = px(style.borderTopLeftRadius);
        if (round > 0 && !/%/.test(style.borderTopLeftRadius) && !corners.includes(round) && round < Math.min(box.width, box.height) / 2) say('corner', `a corner of ${round}px`, el);
        for (const side of ['paddingTop', 'paddingInlineStart', 'rowGap', 'columnGap']) { const wide = px(style[side]); if (wide > 0 && !spaces.has(Math.round(wide * 10) / 10)) say('space', `${/Gap/.test(side) ? 'a gap' : 'a space'} of ${Math.round(wide * 10) / 10}px`, el); }

        const parent = el.parentElement ? getComputedStyle(el.parentElement).backgroundColor : null;
        const isBox = box.width > 160 && box.height > 56 && !el.matches('button, a, input, select, textarea, tr, td, th, table, main, body, html, nav, header, [role="dialog"]') && round >= 4 && (isLined.length === 4 || (ground[3] > 0.5 && style.backgroundColor !== parent));
        if (isBox && root.contains(el)) boxes.push({ el, box });
    }

    // One line stays under the head and one over the total, so what counts are the lines between the rows themselves.
    for (const [group, all] of lined) {
        if (group.matches?.('thead, tfoot')) continue;
        const rows = [...group.children].filter((one) => shown(one) && !all.get(one)?.startsWith('thin') && one.getBoundingClientRect().height > 2);
        const high = (el) => el.getBoundingClientRect().top;
        const inOrder = rows.filter((one, at) => at === 0 || high(one) > high(rows[at - 1]) + 4);
        if (inOrder.length < 3 || inOrder.length < rows.length) continue;
        const thin = [...all].filter(([, how]) => how === 'thin').length;
        // The filters over a list and the pager under it are no rows of it.
        const isAlike = (one, other) => one.tagName === other.tagName && (one.classList.length === 0 || other.classList.length === 0 || [...one.classList].some((name) => other.classList.contains(name)));
        const between = inOrder.slice(0, -2).filter((one, at) => isAlike(one, inOrder[at + 1])).filter((one) => { const at = inOrder.indexOf(one); return all.get(one) === 'beneath' || all.get(inOrder[at + 1]) === 'over'; }).length + Math.max(0, thin - 1);
        if (between >= (group.matches('tbody, table') ? 1 : 2)) say('paper', 'a line between one row and the next', inOrder[1]);
    }
    for (const svg of document.querySelectorAll('svg')) {
        const curved = [...svg.querySelectorAll('path')].filter((one) => shown(one) && /[CcSsQq]/.test(one.getAttribute('d') ?? '') && one.getBoundingClientRect().width > 60).map((one) => ({ one, style: getComputedStyle(one) }));
        const isBand = curved.some(({ one, style }) => style.fill !== 'none' && colour(style.fill)[3] > 0.02 && /z\s*$/i.test(one.getAttribute('d')));
        const thick = curved.filter(({ style }) => style.stroke !== 'none').map(({ style }) => px(style.strokeWidth));
        if (isBand || Math.max(...thick, 0) - Math.min(...thick, Infinity) > 1.5) say('flow', 'bands as thick as what they carry', svg);
    }
    /** The headings, with whether a figure or a drawing leads under them, for whoever knows the words. */
    for (const one of root.querySelectorAll('h1, h2, h3, h4, h5, h6, [role="heading"]')) {
        if (!shown(one) || one.closest('[role="dialog"]')) continue;
        let panel = one.parentElement;
        while (panel && panel !== root && !(px(getComputedStyle(panel).borderTopLeftRadius) >= 8 && panel.getBoundingClientRect().width > 160)) panel = panel.parentElement;
        const leads = panel && panel !== root && [...panel.querySelectorAll('*')].some((el) => !one.contains(el) && (el.tagName === 'svg' ? el.getBoundingClientRect().width > 160 : /\d/.test([...el.childNodes].filter((each) => each.nodeType === 3).map((each) => each.textContent).join('')) && px(getComputedStyle(el).fontSize) >= 28));
        const plain = (text) => text.replace(/[\u200b\u200e\u200f\u202a-\u202e\u2066-\u2069]/g, '').replace(/\s+/g, ' ').trim();
        const mine = say('heading', plain(one.textContent), one);
        // The period stands in the head beside the words.
        mine.apart = [...one.childNodes].map((each) => plain(each.textContent)).filter(Boolean);
        if (leads) mine.leads = true;
    }

    const within = boxes.filter(({ el }) => boxes.some((other) => other.el !== el && other.el.contains(el)));
    for (const { el } of within) say('box', 'a box in a box', el);
    const outer = boxes.filter((one) => !within.includes(one) && one.box.top < innerHeight && one.box.bottom > 0);
    if (outer.length > 6) say('tiles', `${outer.length} tiles in the first screen, where six are the most`);
    const firstFigure = Math.round(Math.min(...figures, Infinity));
    if (Number.isFinite(firstFigure) && firstFigure > innerHeight * 0.45 && document.querySelector('[role="dialog"]') === null) say('late', `the first figure stands at ${firstFigure}px of a window of ${innerHeight}`);
    const columns = [...document.querySelectorAll('nav, aside, [role="navigation"]')].filter((el) => { const box = el.getBoundingClientRect(); return shown(el) && box.width > 40 && box.width < innerWidth / 3 && box.height > innerHeight * 0.5 && el.querySelectorAll('a[href]').length > 3; });
    const apart = columns.filter((el) => !columns.some((other) => other !== el && other.contains(el)));
    if (!phone && apart.length > 1) say('columns', `${apart.length} columns of navigation`, apart[1]);
    const wide = document.documentElement.scrollWidth - innerWidth;
    if (wide > 1) say('width', `the page is ${wide}px wider than the window`);

    return [...found.values()].sort((a, b) => b.times - a.times);
}

const flat = (node, path = '') => Object.entries(node).flatMap(([key, one]) => (typeof one === 'string' ? [[path + key, one]] : one && typeof one === 'object' ? flat(one, `${path}${key}.`) : []));
/** Says of a heading whether it states a finding, by the English words of what the application wrote there. Null where it did not write it. */
export function headingsBy(dictionaries) {
    const english = new Map(flat(dictionaries.en));
    const plain = new Map();
    const open = [];
    for (const words of Object.values(dictionaries)) for (const [key, text] of flat(words)) {
        const said = english.get(key) ?? text;
        if (!text.includes('{')) { plain.set(text, plain.has(text) && !saysMore(plain.get(text)) ? plain.get(text) : said); continue; }
        const own = text.replace(/\{\w+\}/g, '').replace(/[^\p{L}]/gu, '').length;
        if (own >= 6) open.push({ own, said, fits: new RegExp(`^${text.split(/(\{\w+\})/).map((one, at) => (at % 2 === 0 ? one.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') : hasFigure(one) ? '\\P{L}*\\p{N}.*?' : '.+?')).join('')}$`, 'u') });
    }
    open.sort((a, b) => b.own - a.own);

    return (text, leads) => {
        const said = plain.get(text) ?? open.find(({ fits }) => fits.test(text))?.said ?? null;

        return said !== null && (hasFigure(said) || leads && saysMore(said));
    };
}

/** All that the tree that is asked for has words for, by language. */
export async function wordsOf() {
    const words = {};
    for (const language of ['ar', 'en']) words[language] = (await import(pathToFileURL(join(TREE, `backend/resources/js/i18n/${language}.js`)).href)).default;

    return words;
}

/** Looks at pages of the tree that is asked for: with its own tokens, or with ours where it has none yet. */
export async function dressed() {
    const file = [join(TREE, 'design/tokens.json'), new URL('../../../design/tokens.json', import.meta.url)].find((one) => existsSync(one));
    const tokens = JSON.parse(readFileSync(file, 'utf8'));
    const known = JSON.parse(readFileSync(new URL('clothes-known.json', import.meta.url), 'utf8'));

    const states = headingsBy(await wordsOf());

    return async (page, { theme, width }) => (await page.evaluate(clothes, { tokens, theme, phone: /phone|narrow/.test(width) }))
        .flatMap(({ leads, apart = [], ...one }) => (one.kind !== 'heading' ? [one] : [one.what, ...apart].some((text) => states(text, leads)) ? [{ ...one, kind: 'finding', what: `a heading that states the finding: "${one.what}"` }] : []))
        .filter((one) => one.kind in BORROWED || !known.some(({ kind, file: of, what }) => kind === one.kind && (!of || new RegExp(of).test(one.file ?? '')) && (!what || new RegExp(what).test(one.what))))
        .map((one) => ({ ...one, theme }));
}
