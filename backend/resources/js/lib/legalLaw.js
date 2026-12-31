/*
 * What the pages about places, packs and rules say, from what the server sends.
 *
 * Every word for a state comes from the server in both languages. This file holds their colors, their
 * order and the forms.
 */
import { asWritten, inLocale } from './bilingual.js';
import { formatDate, formatDateTime, formatList } from './format.js';
import { daysCovered } from './legalSources.js';
import { UNCHOSEN } from './formFields.js';
import { daysIn } from './intl.js';
import { inOneLine, said } from './legalDuty.js';
import { formatPercent } from './money.js';

/** How far a place is supported. Only a signature that still covers everything is green. */
export const SUPPORT_TONES = { certified: 'positive', rules_approved: 'info' };

/** Where one subject of a place's law has got to. */
export const SUBJECT_TONES = { in_force: 'positive', starts_later: 'info', reviewed: 'warning', verified: 'warning', no_longer: 'warning' };

/** Where one version of a pack or of a rule has got to. */
export const VERSION_TONES = { active: 'positive', reviewed: 'warning', verified: 'warning', draft: 'info', researched: 'info' };

/** How a model's reading of a place's texts ended. */
export const DRAFTING_TONES = { stopped: 'warning', waiting: 'info', running: 'info' };

/** What became of a page or a body a search brought up. */
export const FOUND_TONES = { proposed: 'info', taken_up: 'positive' };

export const ANSWER_TONES = { yes: 'positive', no: 'neutral', unknown: 'warning' };
export const CHANGE_TONES = { added: 'info', changed: 'warning', removed: 'danger' };

/** `[{ code, en, ar }]` as the choices of a menu. */
export const offered = (words, locale) => (words ?? []).map((one) => ({ value: one.code, label: said(one, locale) }));

/**
 * The places in the order a reader looks for them: each country by name, and what lies in it under it.
 *
 * @param {Array<{id: number, parent_id: ?number}>} places
 * @returns {Array<object>} the same rows, each with how `deep` it lies and the names it lies `within`
 */
export function inTree(places, locale) {
    const byId = new Set(places.map(({ id }) => id));
    const inside = new Map();
    const rows = [];

    for (const place of places) {
        // One whose country is not on the list stands by itself, or it would never be drawn.
        const above = byId.has(place.parent_id) ? place.parent_id : null;
        inside.set(above, [...(inside.get(above) ?? []), place]);
    }

    const add = (above, deep, within) => (inside.get(above) ?? [])
        .sort((a, b) => String(inLocale(a, 'name', locale)).localeCompare(String(inLocale(b, 'name', locale)), locale))
        .forEach((place) => {
            rows.push({ ...place, deep, within });
            add(place.id, deep + 1, [...within, inLocale(place, 'name', locale)]);
        });

    add(null, 0, []);

    return rows;
}

/** A place by its name, its code or the country it lies in, whatever case it was typed in. */
export function matches(place, words, locale) {
    const looked = words.trim().toLocaleLowerCase(locale);

    return looked === '' || [place.name, place.name_ar, place.code, ...place.within].some((text) => String(text ?? '').toLocaleLowerCase(locale).includes(looked));
}

/** The steps a version takes to force, as lines with a mark: who did each one, and when. */
export const stepsOf = (path, { t, locale }) => path.steps.map((step) => ({
    key: step.step,
    name: said(step.name, locale),
    state: { done: 'done', now: 'now', open: 'unknown' }[step.state] ?? 'ahead',
    when: step.state === 'done' && step.at ? formatDateTime(step.at, locale) : null,
    stateName: step.state === 'now' ? t('legal.law.now') : null,
    spoken: t(step.state === 'done' ? 'legal.frame.done' : 'legal.frame.notDone'),
    note: step.state === 'done' ? step.by && asWritten(step.by) : step.state === 'open' ? said(step.note, locale) : null,
}));

/** A version by its name and the days it covers. */
export const versionLine = (version, { t, locale }) => inOneLine([
    asWritten(version.version_label),
    version.effective_from ? daysCovered(version.effective_from, version.effective_to, { t, locale }) : t('legal.law.noDay'),
], locale);

/**
 * The form that says how far a version has come where no step of its way does. One whose law could not
 * be had, or cannot be held here, says what was looked for.
 *
 * @param {{status: string}} version
 * @param {Array<{code: string}>} marks the states the server offers for it
 */
export const markForm = (version, marks, { t, locale }) => ({
    title: t('legal.law.mark'),
    action: t('app.save'),
    body: t('legal.law.markBody'),
    fields: [
        { key: 'status', type: 'choice', label: t('legal.place.standing'), required: true, options: marks.filter(({ code }) => code !== version.status).map((mark) => ({ value: mark.code, label: said(mark, locale) })) },
        { key: 'note', type: 'long', label: t('legal.law.markNote'), required: true, when: ({ status }) => ['unavailable', 'unsupported'].includes(status) },
    ],
});

/** How sure a model said it was of its own proposal, out of a hundred. */
export const sureness = (confidence, locale) => formatPercent(Number(confidence) * 100, { locale, decimals: 0 });

/**
 * The figures of a rule that the passage it stands on does not have in digits. They can be written out
 * in words there, so it says what to look for and not that anything is wrong.
 */
export const toCompare = (stands, { t, locale }) => (stands.to_compare.length > 0
    ? { text: t('legal.drafting.compare', { figures: formatList(stands.to_compare, locale) }), tone: 'danger' }
    : null);

/** The days of a rule that its passage does not name, or that nobody has written down yet. */
export const daysToSettle = (stands, locale) => (stands.days_to_settle ?? []).map((one) => ({ text: said(one, locale), tone: 'danger' }));

/** What was one and is now another, field by field: "28 days", "20 days". */
export const beside = (words, locale) => inOneLine(words.map((one) => said(one, locale)), locale);

/** When a text was last read against the official one. The most neglected of them speaks for all. */
export function lastRead(subject, { t, tn, locale }) {
    if (subject.sources.length === 0) return subject.rules.length === 0 ? null : t('legal.place.noSource');
    if (subject.not_verified > 0) return tn('legal.place.notRead', subject.not_verified);

    return t('legal.place.readOn', { date: formatDate(subject.last_verified_on, locale) });
}

/* ── A place that is switched off, and its tax year ────────────────────────────────────── */

/**
 * Who switched a place off and when, why, and which place it was where this one only lies in it. One
 * that was off before anybody had to say why has neither.
 *
 * @param {?object} off a place's `switched_off`
 * @returns {string[]} nothing for a place that is in use
 */
export function howSwitchedOff(off, { t, locale }) {
    if (!off) return [];

    const date = off.at && formatDate(off.at, locale);

    return [
        off.with && t('legal.place.off.with', { place: asWritten(inLocale(off.with, 'name', locale)) }),
        date ? (off.by ? t('legal.place.off.by', { name: asWritten(off.by), date }) : t('legal.place.off.on', { date })) : t('legal.place.off.unsaid'),
        off.because && asWritten(off.because),
        t('legal.place.off.means'),
    ].filter(Boolean);
}

/** The months of a year as the choices of a menu, by their numbers. */
export const months = (locale) => Array.from({ length: 12 }, (_, at) => ({
    value: String(at + 1),
    label: daysIn(locale === 'ar' ? 'ar-u-nu-latn' : 'en', { month: 'long', timeZone: 'UTC' }).format(new Date(Date.UTC(2000, at, 1))),
}));

/** The day a place's tax year opens, as "6 April", or null where nobody has recorded it. */
export const yearOpens = ({ fiscal_year_start_month: month, fiscal_year_start_day: day }, locale) => (month && day
    ? daysIn(locale === 'ar' ? 'ar-u-nu-latn' : 'en-GB', { day: 'numeric', month: 'long', timeZone: 'UTC' }).format(new Date(Date.UTC(2001, month - 1, day)))
    : null);

/* ── Forms ─────────────────────────────────────────────────────────────────────────────── */

/**
 * The form that adds a place and the one that corrects it.
 *
 * @param {Array} levels what a place can be
 * @param {Array} places the places it can lie in
 */
export const placeFields = (levels, places, { t, locale }) => [
    { key: 'name', type: 'both', label: t('legal.place.name'), required: true },
    { key: 'level', type: 'choice', label: t('legal.place.level'), options: offered(levels, locale), required: true },
    { key: 'parent_id', type: 'choice', label: t('legal.place.liesIn'), placeholder: t('legal.place.liesInNothing'), options: places.map((place) => ({ value: String(place.id), label: [inLocale(place, 'name', locale), ...[...(place.within ?? [])].reverse()].join(locale === 'ar' ? '، ' : ', ') })) },
    { key: 'code', type: 'text', label: t('legal.place.code'), hint: t('legal.place.codeHint'), required: true },
    { key: 'country_code', type: 'text', label: t('legal.place.countryCode'), hint: t('legal.place.countryCodeHint'), required: true, when: ({ parent_id: above }) => !above },
    { key: 'currency_code', type: 'text', label: t('legal.place.currency'), hint: t('legal.place.currencyHint') },
    { key: 'timezone', type: 'text', label: t('legal.place.timezone'), hint: t('legal.place.timezoneHint'), options: zones() },
    { key: 'fiscal_year_start_month', type: 'choice', label: t('legal.place.yearMonth'), hint: t('legal.place.yearHint'), options: months(locale) },
    { key: 'fiscal_year_start_day', type: 'number', label: t('legal.place.yearDay') },
    { key: 'notes', type: 'long', label: t('legal.place.notes') },
];

/** What that form sends. A place inside another one has the country of the place around it. */
export function placeBody(body, places) {
    const above = places.find(({ id }) => String(id) === String(body.parent_id));

    return { ...body, ...(above ? { parent_id: above.id, country_code: above.country_code } : {}) };
}

/** @param {object} text the field that picks an accepted text, from `useChoices` */
export const authorityFields = (kinds, text, { t, locale }) => [
    { key: 'name', type: 'both', label: t('legal.place.authorityName'), required: true },
    { key: 'kind', type: 'choice', label: t('legal.place.authorityKind'), options: offered(kinds, locale), required: true },
    { key: 'code', type: 'text', label: t('legal.place.code'), hint: t('legal.place.authorityCodeHint'), required: true },
    { key: 'website', type: 'text', wide: true, label: t('legal.place.website'), placeholder: 'https://' },
    text,
    {
        key: 'source_locator', type: 'text', wide: true, label: t('legal.place.whereInText'), hint: t('legal.place.whereInTextHint'),
        when: ({ [text.key]: picked }) => !['', null, undefined, UNCHOSEN].includes(picked),
    },
    { key: 'notes', type: 'long', label: t('legal.place.notes') },
];

/** What that form sends. Where in a text it is named goes with the text. */
export const authorityBody = (body) => (body.legal_source_version_id === null ? { ...body, source_locator: null } : body);

/** A version of a pack: its name, the days it covers and what it is about. */
export const versionFields = ({ t }) => [
    { key: 'version_label', type: 'text', label: t('legal.law.versionName'), hint: t('legal.law.versionNameHint'), required: true },
    { key: 'effective_from', type: 'date', label: t('legal.source.from'), required: true },
    { key: 'effective_to', type: 'date', label: t('legal.source.until'), hint: t('legal.law.untilHint') },
    { key: 'published_on', type: 'date', label: t('legal.source.publishedOn') },
    { key: 'summary', type: 'bothLong', label: t('legal.law.summary') },
];

/** The names of time zones this browser knows. */
function zones() {
    try {
        return Intl.supportedValuesOf('timeZone').map((zone) => ({ value: zone, label: zone }));
    } catch {
        return [];
    }
}
