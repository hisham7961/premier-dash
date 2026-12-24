/*
 * What the pages about official texts say, from what the server sends.
 */
import { formatDate, formatDateRange, formatList } from './format.js';
import { asWritten, inLocale } from './bilingual.js';
import { decimalsOf, formatPercent } from './money.js';
import { inOneLine, said } from './legalDuty.js';

export const HEALTH_TONES = {
    current: 'positive', overdue: 'warning', out_of_reach: 'warning', withdrawn: 'danger', never_read: 'neutral', not_watched: 'neutral',
};
/** What was found by itself, and what became of it. */
export const SEEN_TONES = { observed: 'info', taken_up: 'positive', set_aside: 'neutral' };
export const CHANGE_TONES = { open: 'warning', accepted: 'positive', refused: 'neutral' };
export const TEXT_TONES = { draft: 'info', pending_review: 'info', accepted: 'positive', rejected: 'danger', superseded: 'neutral', withdrawn: 'neutral' };

/** What asks for somebody first. */
const URGENCY = ['withdrawn', 'out_of_reach', 'overdue', 'never_read', 'not_watched', 'current'];

/** Sources with a change waiting, then those that cannot be relied on, then the rest by name. */
export const byUrgency = (sources, locale) => [...sources].sort((a, b) => (b.undecided_changes > 0) - (a.undecided_changes > 0)
    || URGENCY.indexOf(a.health.code) - URGENCY.indexOf(b.health.code)
    || String(inLocale(a, 'name', locale)).localeCompare(String(inLocale(b, 'name', locale)), locale));

/** "2 passages changed, 1 passage added". Where only fingerprints were compared, that they differ. */
export function howItDiffers(size, { t, tn, locale }) {
    const parts = ['changed', 'added', 'removed'].filter((what) => size?.[what] > 0).map((what) => tn(`legal.change.${what}`, size[what]));

    return parts.length > 0 ? formatList(parts, locale) : t('legal.change.differs');
}

/** A rate as a rule states it: no more decimals than it was written with. */
export const rateText = (rate, locale) => formatPercent(rate, { locale, decimals: decimalsOf(rate, 0) });

/** The days a text or a rule covers. One with no last day still applies. */
export function daysCovered(from, to, { t, locale }) {
    if (!from) return t('legal.source.noDay');

    return to ? formatDateRange(from, to, locale) : t('legal.source.appliesFrom', { date: formatDate(from, locale) });
}

/**
 * Who held a text beside the original, which one that was, and what they found.
 *
 * @param {{outcome: string, compared_with: ?string, compared_on: string, by: ?string}} comparison
 */
export const howCompared = ({ outcome, compared_with: place, compared_on: day, by }, { t, locale }) => t(
    `legal.source.${outcome === 'differs' ? 'foundDifferent' : 'comparedBy'}${place ? '' : 'Itself'}`,
    { name: by ? asWritten(by) : t('legal.source.somebody'), what: asWritten(place ?? ''), date: formatDate(day, locale) },
);

/** How far a text was checked: who compared it and when, or that nobody has. */
export const howChecked = (text, { t, locale }) => (text.comparison && (text.is_verified || text.comparison.outcome === 'differs')
    ? howCompared(text.comparison, { t, locale })
    : said(text.worded.verification_state, locale));

/** Which pages of a text are pictures, as nothing on them is among its words. Null where none is. */
export const picturesIn = ({ picture_pages: pages }, { tn, locale }) => (pages?.length > 0
    ? tn('legal.source.picturePages', pages.length, { pages: formatList(pages, locale) })
    : null);

/** The place a source speaks for, or its country where nobody named a place. */
export const placeName = (source, locale) => inLocale(source.jurisdiction, 'name', locale) ?? nameOfCode('region', source.country_code, locale);

/** `[{ code, en, ar }]` as choices for a menu. */
export const choicesOf = (worded, locale) => (worded ?? []).map((one) => ({ value: one.code, label: said(one, locale) }));

/** Languages the law of a country here is likely to be published in, Arabic first. */
export const LANGUAGES = ['ar', 'en', 'fr', 'tr', 'fa', 'ur', 'hi', 'zh', 'de', 'es'];

export const languageName = (code, locale) => nameOfCode('language', code, locale);

/** A language or a country by its code. A code nobody knows stands as it is. */
function nameOfCode(type, code, locale) {
    try {
        return new Intl.DisplayNames([locale], { type }).of(code) ?? code;
    } catch {
        return code;
    }
}

/**
 * The authorities that can publish the law of a place, as the choices of a menu: those of its country,
 * and those of a union it belongs to. One that is of another place than this names it.
 */
export const authoritiesFor = (place, authorities, locale) => (place ? authorities : [])
    .filter(({ jurisdiction: of }) => of.level === 'economic_bloc' || of.country_code === place.country_code)
    .map((one) => ({
        value: String(one.id),
        label: inOneLine([inLocale(one, 'name', locale), one.jurisdiction.id !== place.id && inLocale(one.jurisdiction, 'name', locale)], locale),
    }));

/**
 * The form that adds a source, and the one that corrects it.
 *
 * @param {object} worded what a source can be: `{ kinds, trust_tiers }`
 * @param {Array<{id: number, code: string}>} places the jurisdictions it may speak for
 * @param {Array} authorities every authority on record, from `GET /legal/authorities`
 */
export const sourceFields = (worded, places, authorities, { t, locale }) => [
    { key: 'name', type: 'both', label: t('legal.source.itsName'), required: 'english' },
    { key: 'jurisdiction_id', type: 'choice', label: t('legal.source.place'), required: true, options: places.map((place) => ({ value: String(place.id), label: inLocale(place, 'name', locale) })) },
    { key: 'authority_id', type: 'choice', label: t('legal.source.authority'), hint: t('legal.source.authorityHint'), options: ({ jurisdiction_id: place }) => authoritiesFor(places.find(({ id }) => String(id) === String(place)), authorities, locale) },
    { key: 'kind', type: 'choice', label: t('legal.source.kind'), required: true, options: choicesOf(worded.kinds, locale) },
    { key: 'url', type: 'text', wide: true, label: t('legal.source.address'), hint: t('legal.source.addressHint'), placeholder: 'https://' },
    { key: 'document_identifier', type: 'text', label: t('legal.source.document') },
    { key: 'original_language', type: 'choice', label: t('legal.source.language'), required: true, options: LANGUAGES.map((code) => ({ value: code, label: languageName(code, locale) })) },
    { key: 'trust_tier', type: 'choice', label: t('legal.source.weight'), required: true, options: choicesOf(worded.trust_tiers, locale) },
    { key: 'staleness_days', type: 'number', label: t('legal.source.every'), hint: t('legal.source.everyHint') },
    { key: 'text_is_permitted', type: 'yes_no', label: t('legal.source.mayCopy'), hint: t('legal.source.mayCopyHint') },
    { key: 'terms_note', type: 'long', label: t('legal.source.terms') },
];

/** The same form for a page that was found by itself: its address and its place are known already. */
export const takeUpFields = (worded, place, authorities, { t, locale }) => sourceFields(worded, [place], authorities, { t, locale })
    .filter(({ key }) => !['url', 'jurisdiction_id'].includes(key))
    .map((field) => (field.key === 'authority_id' ? { ...field, options: authoritiesFor(place, authorities, locale) } : field));

/** What that form sends: a place brings its country with it. */
export function sourceBody(body, places) {
    const place = places.find(({ id }) => String(id) === String(body.jurisdiction_id));

    return {
        ...body,
        ...(place && { jurisdiction_id: place.id, country_code: place.country_code }),
        ...(body.authority_id && { authority_id: Number(body.authority_id) }),
    };
}

/**
 * A name to begin with for what a search brought up: the one a model gave it, or the title of the page
 * in whichever of the two languages it is written.
 */
export function heldFromFind({ name, name_ar: arabic, title }) {
    if (name || arabic || !title) return { name, name_ar: arabic };

    return /\p{Script=Arabic}/u.test(title) ? { name_ar: title } : { name: title };
}

/** A translation is a copy in other words, so it is asked for only where a copy may be kept. */
const translationFields = ({ t, locale }) => [
    { key: 'translation', type: 'long', label: t('legal.source.translation'), hint: t('legal.source.translationHint') },
    { key: 'translation_language', type: 'choice', label: t('legal.source.translationLanguage'), required: true, options: LANGUAGES.map((code) => ({ value: code, label: languageName(code, locale) })), when: ({ translation }) => String(translation ?? '').trim() !== '' },
];

/**
 * Which original a text was held beside, and when. Where its source is not itself the original, the
 * official text is named, or nobody could look it up again.
 */
const comparedWith = (authoritative, t, when = undefined) => [
    { key: 'compared_with', type: 'text', wide: true, label: t('legal.source.comparedWith'), hint: t(authoritative ? 'legal.source.comparedWithHint' : 'legal.source.comparedWithNeeded'), required: !authoritative, when },
    { key: 'compared_with_url', type: 'text', wide: true, label: t('legal.source.comparedWithUrl'), placeholder: 'https://', when },
    { key: 'compared_on', type: 'date', label: t('legal.source.comparedOn'), hint: t('legal.source.comparedOnHint'), when },
];

/**
 * The form that records a text.
 *
 * @param {object} about
 * @param {boolean} about.mayCopy whether the source lets its words be kept
 * @param {boolean} about.authoritative whether the source is itself where the law is published
 * @param {Array} about.states how far a text can have been checked
 * @param {Array} [about.kinds] what sort of text it can be, unless a change has said so already
 * @param {Array} [about.earlier] the texts it can replace
 * @param {boolean} [about.wordsKept] the words are on record already and are not asked for again
 */
export const textFields = ({ mayCopy, authoritative, states, kinds = null, earlier = [], wordsKept = false }, { t, locale }) => [
    { key: 'version_label', type: 'text', wide: true, label: t('legal.source.textName'), hint: t('legal.source.textNameHint'), required: true },
    kinds && { key: 'change_kind', type: 'choice', label: t('legal.change.kind'), options: kinds, start: kinds[0]?.value, required: true },
    earlier.length > 0 && { key: 'supersedes_id', type: 'choice', label: t('legal.source.replaces'), placeholder: t('legal.source.replacesNone'), options: earlier },
    !wordsKept && (mayCopy
        ? { key: 'original_text', type: 'long', label: t('legal.source.words'), required: true }
        : { key: 'evidence_reference', type: 'text', wide: true, label: t('legal.source.whereFound'), hint: t('legal.source.whereFoundHint'), required: true }),
    { key: 'effective_from', type: 'date', label: t('legal.source.from') },
    { key: 'effective_to', type: 'date', label: t('legal.source.until') },
    { key: 'published_on', type: 'date', label: t('legal.source.publishedOn') },
    { key: 'article_section', type: 'text', label: t('legal.source.article') },
    { key: 'verification_state', type: 'choice', wide: true, label: t('legal.source.comparedState'), options: states, start: states[0]?.value },
    ...comparedWith(authoritative, t, ({ verification_state: checked }) => checked === 'human_verified'),
    { key: 'confidence', type: 'share', label: t('legal.source.confidence'), hint: t('legal.source.confidenceHint'), when: ({ verification_state: checked }) => checked === 'machine_checked' },
    { key: 'applicability_note', type: 'long', label: t('legal.source.conditions'), hint: t('legal.source.conditionsHint') },
    { key: 'exceptions_note', type: 'long', label: t('legal.source.exceptions'), hint: t('legal.source.exceptionsHint') },
    ...(mayCopy || wordsKept ? translationFields({ t, locale }) : []),
    { key: 'interpretation', type: 'long', label: t('legal.source.interpretation'), hint: t('legal.source.interpretationHint') },
].filter(Boolean);

/** The form in which somebody who held a text beside the original says how it came out. */
export const comparisonFields = ({ is_authoritative: authoritative }, { t }) => [
    { key: 'outcome', type: 'choice', wide: true, label: t('legal.source.cameOut'), required: true, options: ['same', 'differs'].map((value) => ({ value, label: t(`legal.source.outcomes.${value}`) })) },
    { key: 'note', type: 'long', label: t('legal.source.whatDiffers'), required: true, when: ({ outcome }) => outcome === 'differs' },
    ...comparedWith(authoritative, t),
];

/**
 * What stands beside the words of a text, a part each: where it is found when no copy is kept, what
 * it says of itself, a translation, and somebody's reading of it. None of them is the law itself.
 */
export const besideTheWords = (text, { t, locale }) => [
    { key: 'found', title: t('legal.source.whereFound'), words: text.original_text ? null : text.evidence_reference },
    { key: 'conditions', title: t('legal.source.conditions'), words: text.applicability_note },
    { key: 'exceptions', title: t('legal.source.exceptions'), words: text.exceptions_note },
    { key: 'translation', title: t('legal.source.translationIn', { language: languageName(text.translation_language, locale) }), note: t('legal.source.translationHint'), words: text.translation },
    { key: 'interpretation', title: t('legal.source.interpretation'), note: t('legal.source.interpretationHint'), words: text.interpretation },
].filter(({ words }) => words);

export const STEP_TONES = { accepted: 'positive', rejected: 'neutral' };

const NEEDS_A_RULE = ['review_rule', 'amend_rule', 'end_rule'];
const REWRITES = ['amend_rule', 'new_rule'];

/**
 * The form that proposes a step. The rules offered are the ones this change is known to touch.
 *
 * @param {Array} kinds what can be proposed
 * @param {Array} steps the steps the change has already, each with its rule
 */
export function stepFields(kinds, steps, { t, locale }) {
    const rules = [...new Map(steps.filter(({ rule }) => rule).map(({ rule }) => [String(rule.version_id), rule]))];
    const ratedOnes = rules.filter(([, rule]) => rule.rate).map(([id]) => id);
    const offered = rules.length > 0 ? kinds : kinds.filter(({ value }) => !NEEDS_A_RULE.includes(value));

    return [
        { key: 'kind', type: 'choice', wide: true, label: t('legal.change.whatToDo'), options: offered, required: true },
        { key: 'legal_rule_version_id', type: 'choice', wide: true, label: t('legal.change.rule'), options: rules.map(([value, rule]) => ({ value, label: inLocale(rule, 'title', locale) })), required: true, when: ({ kind }) => NEEDS_A_RULE.includes(kind) },
        { key: 'what', type: 'long', label: t('legal.change.whatShould'), required: true },
        { key: 'rate', type: 'percent', label: t('legal.change.newRate'), when: ({ kind, legal_rule_version_id: id }) => kind === 'amend_rule' && ratedOnes.includes(id) },
        { key: 'effective_from', type: 'date', label: t('legal.source.from'), when: ({ kind }) => REWRITES.includes(kind) },
        { key: 'effective_to', type: 'date', label: t('legal.source.until'), required: true, when: ({ kind }) => kind === 'end_rule' },
    ];
}

/** What that form sends: what the rule should say is kept apart from why. */
export function stepBody({ rate, effective_from: from, effective_to: to, legal_rule_version_id: rule, ...body }) {
    const proposed = { ...(rate ? { outcome: { rate } } : {}), ...(from ? { effective_from: from } : {}), ...(to ? { effective_to: to } : {}) };

    return {
        ...body,
        ...(rule ? { legal_rule_version_id: Number(rule) } : {}),
        ...(Object.keys(proposed).length > 0 ? { proposed } : {}),
    };
}
