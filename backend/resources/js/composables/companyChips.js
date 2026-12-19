/*
 * The company label: which colour it is drawn in, and when it is drawn at all.
 *
 * The owner picked a colour per company a long time ago — `companies.accent_color` has been a
 * stored, validated, editable field since the first migration, and `CompanySummaryResource`
 * has been serving it to both clients. Nothing drew it. So a reader looking at a list that
 * spans two companies had the company's identity nowhere on the row, which is the complaint:
 * "numbers, and we do not know which company they belong to".
 *
 * Two decisions live here rather than in the components, and both are here because they have
 * to be the same answer everywhere:
 *
 *  1. **Which colours a chip uses.** An owner may pick any `#rrggbb`, including one that is
 *     unreadable as text on the surface it lands on, and there are two themes to land on.
 *     Painting the name in the raw accent would have shipped #fde047 on white. The derivation
 *     below takes the colour the owner chose and moves it as little as it can until it passes,
 *     which means a well-chosen colour is used exactly as picked.
 *  2. **Whether a chip is drawn.** A chip on every row of a list that covers one company is
 *     the same word fifty times — noise that costs a column. The rule is one function so that
 *     fifteen templates cannot each hold a slightly different version of it, and so that it is
 *     testable without a DOM (the web suite is `node --test`).
 */

import { computed } from 'vue';
import { useAuthStore } from '../stores/auth.js';
import { useFilterStore } from '../stores/filters.js';

/** An owner-chosen accent, as `CompanyAdminController` validates it before storing. */
const HEX = /^#[0-9a-fA-F]{6}$/;

/**
 * The surfaces a chip is drawn on, per theme, as `css/app.css` declares them.
 *
 * `--surface` and `--surface-sunken` in the light theme; all three in the dark one, where a
 * card, a raised card and a sunken panel are three different values. The ink below is checked
 * against every one of them rather than against "the" surface, because the same chip appears
 * in a table on a card, in a page header and inside a sheet, and a ratio that holds on one of
 * those is not a ratio that holds on the others.
 *
 * Copied values, and `companyChips.test.mjs` asserts they are still what the stylesheet says.
 * They cannot be read from CSS here: this module runs before any stylesheet is parsed in the
 * browser, and in the test runner there is no document at all.
 */
export const CHIP_SURFACES = {
    light: ['#ffffff', '#f1f5f9'],
    dark: ['#111a2e', '#16203a', '#0e1627'],
};

/**
 * How much of the chip's background is the company's colour.
 *
 * The background is mixed from the *derived ink* rather than from the raw accent, which is
 * what makes one share work for both themes: the ink is always well separated from the
 * surface, so a 14% pull towards it is always a visible tint. Mixing from the raw accent
 * instead left a dark navy accent invisible against the dark theme's navy card — a chip the
 * owner had chosen a colour for that rendered as a plain grey pill.
 */
export const CHIP_TINT = 0.14;

/** WCAG 2.2 for body text, the bar `lib/contrast.test.mjs` holds the rest of the palette to. */
const TARGET_RATIO = 4.5;

/**
 * Fallback accents for a company the owner has not coloured yet.
 *
 * Note 6 asks for these in as many words: "a fixed fallback colour derived from the company's
 * name for one that has had no colour chosen, so it is not left without a mark". They are
 * mid-dark and spread around the wheel so that adjacent entries do not read as one another;
 * each still goes through the derivation below, so none of them is trusted to be readable
 * merely because it was chosen here.
 *
 * A fallback is never written to the database. A company the owner later picks a colour for
 * simply stops using one, and nothing has to be migrated.
 */
export const FALLBACK_ACCENTS = [
    '#1d4ed8', // blue
    '#b45309', // amber
    '#047857', // green
    '#9d174d', // rose
    '#4338ca', // indigo
    '#0e7490', // cyan
    '#7c2d12', // brown
    '#6d28d9', // violet
];

/**
 * FNV-1a over the seed, so the same company is always the same colour.
 *
 * Deterministic and stateless on purpose: a colour that depended on the order companies
 * arrived in, or on a counter, would move between one page and the next, and the whole point
 * of the mark is that the reader learns it.
 */
function hash(seed) {
    let value = 0x811c9dc5;
    const text = String(seed ?? '');
    for (let index = 0; index < text.length; index += 1) {
        value ^= text.charCodeAt(index);
        value = Math.imul(value, 0x01000193) >>> 0;
    }
    return value;
}

/**
 * The colour a company's chip is built from: the owner's choice, or a stable stand-in.
 *
 * The id is preferred as the seed over the name, so renaming a company — which the owner may
 * do for display without touching Odoo — does not change the colour of a company they have
 * already learned to recognise. The name is the fallback seed for a caller that holds a name
 * and no id.
 *
 * @param {?{id?: ?number, accent_color?: ?string, name?: ?string, display_name?: ?string}} company
 * @returns {string} a `#rrggbb` colour
 */
export function companyAccent(company) {
    const chosen = company?.accent_color;
    if (typeof chosen === 'string' && HEX.test(chosen.trim())) return chosen.trim().toLowerCase();

    const seed = company?.id ?? company?.name ?? company?.display_name ?? '';

    return FALLBACK_ACCENTS[hash(seed) % FALLBACK_ACCENTS.length];
}

/** `#rrggbb` to three 0–255 channels. */
function channels(hex) {
    const clean = hex.replace('#', '');
    return [0, 2, 4].map((at) => parseInt(clean.slice(at, at + 2), 16));
}

function toHex([r, g, b]) {
    return `#${[r, g, b].map((value) => Math.round(value).toString(16).padStart(2, '0')).join('')}`;
}

/**
 * Two colours mixed in sRGB, which is what `color-mix(in srgb, …)` does in the stylesheet.
 *
 * The same arithmetic on both sides of the line is the point: the background is mixed by the
 * browser and the ink is chosen here, so if this mixed in a different space from the one CSS
 * mixes in, every ratio measured below would be a ratio of a pair that never renders.
 */
function mix(from, to, share) {
    const a = channels(from);
    const b = channels(to);
    return toHex(a.map((value, index) => value + (b[index] - value) * share));
}

/** WCAG 2.1 relative luminance. */
function luminance(hex) {
    const linear = channels(hex)
        .map((value) => value / 255)
        .map((unit) => (unit <= 0.03928 ? unit / 12.92 : ((unit + 0.055) / 1.055) ** 2.4));

    return 0.2126 * linear[0] + 0.7152 * linear[1] + 0.0722 * linear[2];
}

function ratio(foreground, background) {
    const a = luminance(foreground);
    const b = luminance(background);
    const [hi, lo] = a > b ? [a, b] : [b, a];

    return (hi + 0.05) / (lo + 0.05);
}

/**
 * How many steps the search below may take, and therefore how fine it is.
 *
 * Twenty steps of five per cent: fine enough that a colour is never darkened further than it
 * has to be, coarse enough that the whole search is twenty luminance calculations per company
 * per theme — done once, in a computed, not per row.
 */
const STEPS = 20;

/**
 * The ink for one accent in one theme: the owner's colour, moved only as far as it must be.
 *
 * The chip's background is itself mixed from the ink, so each candidate is measured against
 * the background *that candidate* would produce — not against a fixed one. That is not
 * circular: the predicate is evaluated per candidate, and the candidates are a fixed sequence
 * from the accent towards black (light theme) or white (dark theme).
 *
 * The search always terminates with something readable, which is why there is no "give up"
 * branch: pure black on the lightest tint it can produce measures about 13:1, and pure white
 * on the darkest about 10:1, so the last candidate passes whatever the accent was. Returning
 * the accent unchanged when nothing passed — the obvious-looking fallback — would have been
 * the one branch that ships an unreadable chip.
 *
 * Moving towards black multiplies the channels, which preserves the hue exactly. Moving
 * towards white desaturates as it lightens; a dark accent has to lose some saturation to be
 * legible on a dark card, and keeping the hue recognisable is what matters for recognition.
 *
 * @param {string} accent `#rrggbb`
 * @param {'light'|'dark'} theme
 * @returns {string} `#rrggbb`
 */
function inkFor(accent, theme) {
    const towards = theme === 'dark' ? '#ffffff' : '#000000';
    const surfaces = CHIP_SURFACES[theme];

    for (let step = 0; step <= STEPS; step += 1) {
        const candidate = mix(accent, towards, step / STEPS);
        const readable = surfaces.every(
            (surface) => ratio(candidate, mix(surface, candidate, CHIP_TINT)) >= TARGET_RATIO,
        );

        if (readable) return candidate;
    }

    return towards;
}

/**
 * The two inks a chip needs, one per theme.
 *
 * Both are computed and both are handed to the element, because the theme is a document
 * attribute the stylesheet switches on — reading it here would mean recomputing every chip on
 * the page when the owner flips the theme, and getting it wrong on the first paint.
 *
 * @param {string} accent `#rrggbb`
 * @returns {{accent: string, inkLight: string, inkDark: string}}
 */
export function companyChipColours(accent) {
    const base = HEX.test(String(accent ?? '').trim())
        ? String(accent).trim().toLowerCase()
        : FALLBACK_ACCENTS[0];

    return { accent: base, inkLight: inkFor(base, 'light'), inkDark: inkFor(base, 'dark') };
}

/**
 * The custom properties a chip element carries, ready for a `:style` binding.
 *
 * The derived inks only. The accent the owner picked is deliberately not passed through:
 * nothing in the stylesheet reads it, and a custom property that is set and never read is the
 * kind of thing the next person hangs a border on without noticing that this one was never
 * measured against anything.
 *
 * @param {?object} company a company as `CompanySummaryResource` sends it
 * @returns {Record<string, string>}
 */
export function companyChipStyle(company) {
    const { inkLight, inkDark } = companyChipColours(companyAccent(company));

    return {
        '--company-ink-light': inkLight,
        '--company-ink-dark': inkDark,
    };
}

/**
 * Whether a company label earns its place on the screen in front of this reader.
 *
 * True only when what is on the screen can span more than one company, which is the whole of
 * the owner's reason for wanting it: "so that when I am showing all the companies I know
 * which company this customer is under". A reader granted one company, or one who has narrowed
 * the switcher to a single company, would get the same chip on every row, carrying no
 * information and costing a column.
 *
 * The empty selection is this store's "every company I may see" — not "none" — so it is read
 * as the grant. That convention differs from `meta.companies` on a server answer, where empty
 * means nothing was asked; see `scopeSummary` below.
 *
 * @param {?Array<object>} granted every company the reader may see, as `auth.companies`
 * @param {?Array<number>} selected the switcher's selection, as `filters.companies`
 * @returns {boolean}
 */
export function companyChipsVisible(granted, selected) {
    const grantedCount = Array.isArray(granted) ? granted.length : 0;

    // One company is one company however it is selected, and nothing can disambiguate it.
    if (grantedCount < 2) return false;

    const selectedCount = Array.isArray(selected) ? selected.length : 0;

    return (selectedCount === 0 ? grantedCount : selectedCount) > 1;
}

/**
 * What the figures currently cover, for the control that says so.
 *
 * Deliberately not `scopeNaming` from `lib/scope.js`, which answers the same-shaped question
 * about a different thing. That one reads `meta.companies` off a server answer, where an empty
 * list means no company was asked for and the page must say so rather than claim "all"; this
 * one reads the switcher, where an empty selection is the store's own spelling of "every
 * company I may see". Sharing one function between the two would mean one of the two callers
 * printing the opposite of the truth, which is the bug `lib/scope.js` was written for.
 *
 * @param {?Array<object>} granted every company the reader may see
 * @param {?Array<number>} selected the switcher's selection; empty means all
 * @returns {{kind: 'all'|'one'|'several', id: ?number, count: number}}
 */
export function scopeSummary(granted, selected) {
    const available = Array.isArray(granted) ? granted : [];
    const chosen = Array.isArray(selected) ? selected : [];

    if (chosen.length === 0) return { kind: 'all', id: null, count: available.length };

    // Every company, ticked one by one, is still every company. Guarded on the grant being
    // known: a reader whose grant has not arrived yet has none, and a selection is not "all"
    // of nothing.
    if (available.length > 0 && chosen.length === available.length) {
        return { kind: 'all', id: null, count: chosen.length };
    }

    if (chosen.length === 1) return { kind: 'one', id: chosen[0], count: 1 };

    return { kind: 'several', id: null, count: chosen.length };
}

/**
 * The chip decision and the scope naming, bound to the stores, for a component to read.
 *
 * Every caller reads `showCompanyChips` and none of them re-derives it, so a change to the
 * rule is a change in one place. `companies` is handed back as well because a chip given only
 * an id has to resolve its name and colour from somewhere, and the grant is the only list on
 * the client that holds both.
 */
export function useCompanyChips() {
    const auth = useAuthStore();
    const filters = useFilterStore();

    return {
        companies: computed(() => auth.companies),
        showCompanyChips: computed(() => companyChipsVisible(auth.companies, filters.companies)),
        scope: computed(() => scopeSummary(auth.companies, filters.companies)),
    };
}
