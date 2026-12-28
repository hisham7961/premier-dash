/*
 * What is left of the old clothes on a page that is drawn: whatever its style sheet says, this looks at
 * what came out. The rules are those of `docs/design/SYSTEM.md`, and the sizes, spaces, corners and
 * colours are read from `design/tokens.json` of the tree that is looked at.
 *
 * It counts and names; it does not say whether a page is good. What is right as it is stands in
 * `clothes-known.json` with its reason.
 */
import { existsSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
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
        if (one) { one.times++; return; }
        found.set(key, { kind, what, file: where.file ?? null, at: where.at ?? null, times: 1 });
    };
    const brush = Object.assign(document.createElement('canvas'), { width: 1, height: 1 }).getContext('2d', { willReadFrequently: true });
    const seen = new Map();
    /** A colour as red, green, blue and how much it covers. */
    const colour = (css) => {
        if (!seen.has(css)) {
            const plain = /^rgba?\((\d+), (\d+), (\d+)(?:, ([\d.]+))?\)$/.exec(css);
            if (plain) seen.set(css, [Number(plain[1]), Number(plain[2]), Number(plain[3]), Number(plain[4] ?? 1)]);
            else { brush.clearRect(0, 0, 1, 1); brush.fillStyle = css; brush.fillRect(0, 0, 1, 1); const [r, g, b, a] = brush.getImageData(0, 0, 1, 1).data; seen.set(css, [r, g, b, a / 255]); }
        }
        return seen.get(css);
    };
    const hex = ([r, g, b]) => `#${[r, g, b].map((one) => one.toString(16).padStart(2, '0')).join('')}`;
    // A tile that leads keeps the dark colours in the light theme.
    const ours = new Set(Object.values(tokens.colour).flatMap((one) => (theme === 'light' ? [one.light, one.dark] : [one.dark])).map((one) => one.slice(0, 7).toLowerCase()));
    const isOurs = (css) => { const one = colour(css); return one[3] < 0.02 || ours.has(hex(one)); };
    // Letters and grounds that are mixed out of two of ours are ours as well, as a ground a row takes under the hand.
    const mixes = [...ours].map((one) => [1, 3, 5].map((at) => parseInt(one.slice(at, at + 2), 16)));
    const isMixed = (css) => { const [r, g, b] = colour(css); return mixes.some((a) => mixes.some((c) => { const span = [0, 1, 2].map((i) => c[i] - a[i]); const longest = span.findIndex((one) => Math.abs(one) === Math.max(...span.map(Math.abs))); if (span[longest] === 0) return false; const part = ([r, g, b][longest] - a[longest]) / span[longest]; return part >= 0 && part <= 1 && [r, g, b].every((one, i) => Math.abs(a[i] + span[i] * part - one) <= 1.5); })); };
    const mixed = new Map();
    const isGiven = (css) => { if (isOurs(css)) return true; const key = hex(colour(css)); if (!mixed.has(key)) mixed.set(key, isMixed(css)); return mixed.get(key); };

    const sizes = new Set(Object.values(tokens.type).map(Number));
    const corners = Object.values(tokens.corner).map(Number);
    const spaces = new Set([0, 1, 2, ...Object.values(tokens.space).map(Number)]);
    const px = (css) => parseFloat(css) || 0;
    const boxes = [];
    const figures = [];

    for (const el of document.body.querySelectorAll('*')) {
        if (['SCRIPT', 'STYLE', 'TEMPLATE', 'OPTION', 'BR'].includes(el.tagName) || !shown(el)) continue;
        const box = el.getBoundingClientRect();
        if (box.width <= 1 || box.height <= 1) continue;
        const style = getComputedStyle(el);
        const isInSvg = el.ownerSVGElement !== null && el.ownerSVGElement !== undefined;
        const isCode = el.closest('code, pre, kbd, samp, [data-code], .mono') !== null;
        const text = [...el.childNodes].filter((one) => one.nodeType === 3).map((one) => one.textContent).join('').trim();
        if (text !== '') {
            const face = style.fontFamily.split(',')[0].replace(/["']/g, '').trim();
            if (face !== tokens.font.face && !(isCode && face === tokens.font.mono)) say('face', `written in ${face}`, el);
            const high = Math.round(px(style.fontSize) * 10) / 10;
            if (high < 12) say('small', `${high}px high`, el); else if (!isInSvg && !sizes.has(high)) say('size', `${high}px is no size of the scale`, el);
            if (!isGiven(isInSvg ? style.fill : style.color)) say('colour', `letters in ${hex(colour(isInSvg ? style.fill : style.color))}`, el);
            if (/\p{Extended_Pictographic}|[\u2630\u2715\u00d7\u25cb\u25cf\u2713\u2714\u2717\u203a\u2039\u2026]$/u.test(text) && text.length <= 3 && !/^[©®™\d]/.test(text)) say('emoji', `"${text}" typed where a mark stands`, el);
            if (/\d/.test(text) && px(style.fontSize) >= 17 && root.contains(el) && !el.closest('h1, h2, h3, button, a')) figures.push(box.top + scrollY);
        }
        if (isInSvg) { for (const one of ['fill', 'stroke']) if (style[one] !== 'none' && !/^url/.test(style[one]) && !isGiven(style[one])) say('colour', `${one === 'fill' ? 'a shape' : 'a line'} in ${hex(colour(style[one]))}`, el); continue; }
        const ground = colour(style.backgroundColor);
        if (ground[3] > 0.02 && !isGiven(style.backgroundColor)) say('colour', `a ground in ${hex(ground)}`, el);
        const isLined = ['Top', 'Right', 'Bottom', 'Left'].filter((side) => px(style[`border${side}Width`]) > 0 && style[`border${side}Style`] !== 'none' && colour(style[`border${side}Color`])[3] > 0.02);
        for (const side of isLined.slice(0, 1)) if (!isGiven(style[`border${side}Color`])) say('colour', `an edge in ${hex(colour(style[`border${side}Color`]))}`, el);
        if (/gradient/.test(style.backgroundImage) && !/repeating/.test(style.backgroundImage)) say('gradient', 'a ground that runs from one colour to another', el);
        const isFloating = el.closest('[role="dialog"], [role="menu"], [role="listbox"], [role="tooltip"], [popover]') !== null;
        if (style.boxShadow !== 'none' && !isFloating && !/inset/.test(style.boxShadow)) say('shadow', 'a shadow under what does not float', el);
        const round = px(style.borderTopLeftRadius);
        if (round > 0 && !/%/.test(style.borderTopLeftRadius) && !corners.includes(round) && round < Math.min(box.width, box.height) / 2) say('corner', `a corner of ${round}px`, el);
        for (const side of ['paddingTop', 'paddingInlineStart', 'rowGap', 'columnGap']) { const wide = px(style[side]); if (wide > 0 && !spaces.has(Math.round(wide * 10) / 10)) say('space', `${/Gap/.test(side) ? 'a gap' : 'a space'} of ${Math.round(wide * 10) / 10}px`, el); }

        const parent = el.parentElement ? getComputedStyle(el.parentElement).backgroundColor : null;
        const isBox = box.width > 160 && box.height > 56 && !el.matches('button, a, input, select, textarea, tr, td, th, table, main, body, html, nav, header, [role="dialog"]') && round >= 4 && (isLined.length === 4 || (ground[3] > 0.5 && style.backgroundColor !== parent));
        if (isBox && root.contains(el)) boxes.push({ el, box });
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

/** Looks at pages of the tree that is asked for: with its own tokens, or with ours where it has none yet. */
export function dressed() {
    const file = [join(TREE, 'design/tokens.json'), new URL('../../../design/tokens.json', import.meta.url)].find((one) => existsSync(one));
    const tokens = JSON.parse(readFileSync(file, 'utf8'));
    const known = JSON.parse(readFileSync(new URL('clothes-known.json', import.meta.url), 'utf8'));

    return async (page, { theme, width }) => (await page.evaluate(clothes, { tokens, theme, phone: /phone|narrow/.test(width) }))
        .filter((one) => !known.some(({ kind, file: of, what }) => kind === one.kind && (!of || new RegExp(of).test(one.file ?? '')) && (!what || new RegExp(what).test(one.what))))
        .map((one) => ({ ...one, theme }));
}
