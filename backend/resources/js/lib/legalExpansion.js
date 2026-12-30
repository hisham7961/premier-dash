/*
 * How a place's answer to a study is put into words and colours.
 *
 * A place nobody has reviewed is named once and is never a column: an empty column beside a full one
 * reads as a place that asks for nothing.
 */
import { figure, isolateFigures } from '../components/figureText.js';
import { asWritten, inLocale } from './bilingual.js';
import { formatNumber } from './format.js';
import { inOneLine } from './legalDuty.js';
import { decimalsOf, formatPercent } from './money.js';
import { inLanguage } from './legalRisk.js';
import { chargeText } from './measuredOver.js';
import { isRange, unavailableText } from './metric.js';
import { termsInWords } from './penaltyTerms.js';

/** What decides first whether a company can be there at all, then what it costs, then the rest. */
export const SUBJECT_GROUPS = ['eligibility', 'cost', 'tax', 'trade', 'operations', 'risk'];

const TONES = { permitted: 'positive', capped: 'warning', not_permitted: 'danger' };
/** An audit is owed or not. Nothing is refused by one. */
const AUDIT_TONES = { capped: 'warning', not_permitted: 'warning' };

export const outcomeTone = (subject, outcome) => (subject === 'audit_requirements' ? AUDIT_TONES : TONES)[outcome] ?? 'neutral';

/** Whether anybody, or any rule on file, says something in this cell. */
export const isAnswered = (cell) => Boolean(cell?.statement)
    || (cell?.rules?.groups ?? []).some(({ state }) => state !== 'silent')
    || Object.values(cell?.by_form ?? {}).some(({ length }) => length > 0);

/** What a rule asks of who owns a company. The rest of what it asks of a form is on the place's page. */
const ABOUT_OWNERS = ['most_held_from_abroad', 'needs_a_local_partner'];

/** Each form of company in a cell, the limits on who owns one, and what they come to for this study. */
export const formsInWords = (cell, { locale }) => (cell?.by_form?.forms ?? []).map((form) => ({
    id: form.rule.rule_version_id,
    name: inLanguage(locale, form.name, form.name_ar),
    limits: form.limits.filter(({ field }) => ABOUT_OWNERS.includes(field))
        .map(({ field, label, value }) => ({ key: field, text: isolateFigures(`${label[locale]}: ${value[locale]}`) })),
    answer: form.answer[locale],
}));

/** The rows of a comparison under their headings, without the ones no covered place has an answer to. */
export function answeredGroups(dimensions, places) {
    const said = dimensions.filter(({ cells }) => places.some(({ id }) => isAnswered(cells[id])));

    return SUBJECT_GROUPS
        .map((key) => ({ key, rows: said.filter(({ group }) => group === key) }))
        .filter(({ rows }) => rows.length > 0);
}

export const unanswered = (dimensions, places) => dimensions
    .filter(({ cells }) => !places.some(({ id }) => isAnswered(cells[id])));

/** The places without reviewed rules, with the studies that ask about each: the one most of them wait for first. */
export function placesWanted(studies) {
    const asked = studies.flatMap((study) => study.places.filter(({ is_covered: covered }) => !covered).map((place) => ({ study, place })));

    return [...Map.groupBy(asked, ({ place }) => place.id).values()]
        .map((held) => ({ place: held[0].place, studies: held.map(({ study }) => study) }))
        .sort((a, b) => b.studies.length - a.studies.length);
}

/** "5% on the declared value", or the rate alone where the rule does not say what it is charged on. */
export function rateInWords(line, { t, tn, locale }) {
    const [unit, currency] = String(line.unit ?? '').split(':');
    const rate = unit === 'percent'
        ? figure(formatPercent(line.rate, { locale, decimals: decimalsOf(line.rate, 0) }))
        : figure(line.rate, currency);
    const base = inLanguage(locale, line.charged_on?.label, line.charged_on?.label_ar);
    const charge = chargeText(rate, line.applies_per, { t, tn });

    return base ? isolateFigures(t('legal.expansion.rateOn', { rate: charge, base })) : charge;
}

/** "Takes 60 to 90 days", or that nobody has looked it up. Null for a subject that has no length. */
export function lengthInWords(takes, { t, tn, locale }) {
    if (!takes) return null;
    if (isRange(takes)) return isolateFigures(tn('legal.expansion.takesBetween', Number(takes.high), { low: formatNumber(takes.low, { locale }) }));

    return takes.value === null ? unavailableText(takes, t, locale) : isolateFigures(tn('legal.expansion.takes', Number(takes.value)));
}

/** What the rule named beside a risk charges, or why no amount is given. */
export function penaltyInWords(penalty, { t, locale }) {
    const says = penalty.unavailable?.reason === 'not_permitted'
        ? t('legal.risk.withheld')
        : termsInWords(penalty.terms, { t, locale }) ?? unavailableText(penalty.unavailable, t, locale);
    const title = inLanguage(locale, penalty.title, penalty.title_ar);

    return isolateFigures(title ? `${title}: ${says}` : says);
}

/** An official text on file as one line, and how it stands where the server says so: a rule's own texts are all accepted. */
export const textOnFile = (text, locale) => ({
    key: text.source_version_id,
    name: inOneLine([inLocale(text, 'name', locale), text.version, text.article].filter(Boolean).map(asWritten), locale),
    standing: text.standing?.[locale] ?? null,
});
