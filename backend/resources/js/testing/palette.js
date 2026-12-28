/*
 * What every colour of the stylesheet comes to in one theme: `tokens.css` holds them, `app.css` gives them the names
 * the pages were written in, and this follows each name to its colour as a browser does.
 */
import { readFileSync } from 'node:fs';

const read = (name) => readFileSync(new URL(`../../css/${name}`, import.meta.url), 'utf8')
    .replace(/^@(import|source) .*$/gm, '') // a pattern of files holds the sign that opens a comment
    .replace(/\/\*[\s\S]*?\*\//g, '');
const SHEETS = [read('tokens.css'), read('app.css')];

/** The selectors that hold for a page in this theme, in the order in which one outranks the other. */
const HOLDS = {
    dark: [':root', ":root[data-theme='dark']"],
    light: [':root', ":root[data-theme='light']"],
    ink: [':root', ":root[data-theme='light']", '.ink', ":root[data-theme='light'] .ink"],
};

function declared(theme) {
    const out = {};
    for (const wanted of HOLDS[theme]) {
        for (const sheet of SHEETS) {
            for (const [, selectors, body] of sheet.matchAll(/(?<=^|[{};])\s*([^{};@]+?)\s*\{([^{}]*)\}/g)) {
                if (!selectors.split(',').map((one) => one.trim()).includes(wanted)) continue;
                for (const [, name, value] of body.matchAll(/(--[a-z0-9-]+)\s*:\s*([^;]+);/g)) out[name] = value.trim();
            }
        }
    }

    return out;
}

/** `#rrggbb`, `#rrggbbaa`, `rgb(0 0 0 / 0.5)` and `rgba(0, 0, 0, 0.5)` as three channels and how much of them there is. */
function channels(colour) {
    if (colour === 'transparent') return [0, 0, 0, 0];
    const hex = /^#([0-9a-f]{6})([0-9a-f]{2})?$/i.exec(colour);
    if (hex) return [...[0, 2, 4].map((at) => parseInt(hex[1].slice(at, at + 2), 16)), hex[2] ? parseInt(hex[2], 16) / 255 : 1];
    const parts = /^rgba?\(([^)]+)\)$/.exec(colour)?.[1].split(/[\s,/]+/).map(Number);
    if (!parts || parts.some(Number.isNaN)) throw new Error(`${colour} is no colour this can measure`);

    return [...parts.slice(0, 3), parts[3] ?? 1];
}

const written = ([r, g, b, a]) => (a >= 1 ? `#${[r, g, b].map((one) => Math.round(one).toString(16).padStart(2, '0')).join('')}` : `rgba(${[r, g, b].map(Math.round).join(', ')}, ${Number(a.toFixed(4))})`);

/** Two colours mixed as `color-mix(in srgb, …)` mixes them: what is transparent takes the other's hue. */
function mixed([one, share], [other]) {
    const [a, b] = [channels(one), channels(other)];
    const alpha = a[3] * share + b[3] * (1 - share);
    const channel = (at) => (alpha === 0 ? 0 : (a[at] * a[3] * share + b[at] * b[3] * (1 - share)) / alpha);

    return written([channel(0), channel(1), channel(2), alpha]);
}

/**
 * @param {'dark'|'light'|'ink'} theme `ink` is the tile that keeps graphite on a light page
 * @returns {Record<string, string>} every custom property, with every name in it followed to the end
 */
export function palette(theme) {
    const all = declared(theme);
    const follow = (value, seen = []) => {
        const flat = value.replace(/var\((--[a-z0-9-]+)\)/g, (_, name) => {
            if (seen.includes(name) || all[name] === undefined) throw new Error(`${name} leads nowhere in ${theme}`);

            return follow(all[name], [...seen, name]);
        });

        return flat.replace(/color-mix\(in srgb, (#[0-9a-f]{6,8}|rgba?\([^)]*\)) (\d+)%, (#[0-9a-f]{6,8}|rgba?\([^)]*\)|transparent)\)/gi, (_, one, share, other) => mixed([one, Number(share) / 100], [other]));
    };

    return Object.fromEntries(Object.entries(all).map(([name, value]) => [name, follow(value)]));
}

/** A colour that lets some of its ground through, as it stands on that ground. */
export function over(colour, ground) {
    const [front, back] = [channels(colour), channels(ground)];

    return written([0, 1, 2].map((at) => front[at] * front[3] + back[at] * (1 - front[3])).concat(1));
}

/** The contrast of two colours that let nothing through, as WCAG 2.2 measures it. */
export function ratio(one, other) {
    const light = (colour) => {
        const [r, g, b, a] = channels(colour);
        if (a < 1) throw new Error(`${colour} lets its ground through: lay it over that first`);
        const [x, y, z] = [r, g, b].map((channel) => channel / 255).map((u) => (u <= 0.03928 ? u / 12.92 : ((u + 0.055) / 1.055) ** 2.4));

        return 0.2126 * x + 0.7152 * y + 0.0722 * z;
    };
    const [hi, lo] = [light(one), light(other)].sort((a, b) => b - a);

    return (hi + 0.05) / (lo + 0.05);
}

/** The name behind an alias, `--tile` for `--surface`, or null where it is worked out. */
export const aliasOf = (name) => /^var\((--[a-z0-9-]+)\)$/.exec(declared('dark')[name] ?? '')?.[1] ?? null;
