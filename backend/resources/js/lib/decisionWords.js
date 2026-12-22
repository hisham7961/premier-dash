/*
 * A decision as a list and a page print it. What a body decided and what an authority did about it
 * are two things, and no word here lets the first stand for the second.
 */
import { formatDate } from './format.js';
import { inLanguage } from './legalRisk.js';
import { nameOf, valueText } from './entityWords.js';

/** The word that stands for how far a decision has come, and its colour. */
export function chipOf(act, { t, locale }) {
    if (act.record_state !== 'recorded') {
        return { label: nameOf(act.stage, locale), tone: ['proposed', 'agreed'].includes(act.stage.key) ? 'info' : 'neutral' };
    }

    switch (act.effect.state) {
        case 'registered': return { label: t('legal.decision.registered'), tone: 'positive' };
        case 'refused': return { label: t('legal.decision.refused'), tone: 'danger' };
        case 'awaiting_registration': return { label: t('legal.decision.notRegistered'), tone: 'warning' };
        default: return { label: nameOf(act.stage, locale), tone: 'neutral' };
    }
}

export const titleOfAct = (act, { t, locale }) => (act.masked
    ? t('legal.decision.titleWithheld')
    : inLanguage(locale, act.title, act.title_ar));

export function whenDecided(act, { t, locale }) {
    if (act.decided_on) return formatDate(act.decided_on, locale);

    return act.decided_on_is_unknown ? t('legal.governance.decisionDateUnknown') : null;
}

const sep = (locale) => (locale === 'ar' ? '، ' : ', ');

/** The currency an amount was written in, where a kind of decision holds more than one. */
const CURRENCY_OF = { limit_amount: 'limit_currency', consideration_amount: 'consideration_currency' };

/** One detail in words: a line, or a list of them. */
export function detailText(detail, words, holderName, currency = null) {
    const { t, locale } = words;
    const { type, value, named } = detail;
    if (value === null || value === undefined || value === '') return null;
    if (named) return nameOf(named, locale);
    if (!Array.isArray(value)) return valueText({ ...detail, type: type === 'long_text' ? 'text' : type }, value, { value: { currency }, locale, t });

    const lines = value.map((row) => {
        if (typeof row !== 'object') return String(row);
        if (type === 'changes') return `${nameOf(detail.choices.find(({ key }) => key === row.field), locale) ?? row.field}: ${row.to}`;

        const name = row.name ?? holderName(row.holding_id) ?? t('legal.record.nameWithheld');
        const more = row.capacity ?? (row.represented_by ? t('legal.decision.representedBy', { who: row.represented_by }) : null);

        return more ? `${name}${sep(locale)}${more}` : name;
    });

    return lines.length > 0 ? lines : null;
}

/** What has a section of its own on the page: who was present, when they were called, and the papers. */
const ELSEWHERE = { attendance: () => true, documents: () => true, date: (key) => key === 'notice_on' };

/** Everything a decision says, a line for each detail. An amount carries its currency, which then needs no line. */
export function detailRows({ details }, words, holderName) {
    const valueOf = (key) => details.find((detail) => detail.key === key)?.value ?? null;
    const currencyOf = ({ key }) => CURRENCY_OF[key] ?? 'currency';
    const beside = new Set(details.filter(({ type }) => type === 'amount').map(currencyOf));

    return details
        .filter(({ key, type }) => !ELSEWHERE[type]?.(key) && !beside.has(key))
        .map((detail) => ({ key: detail.key, label: nameOf(detail, words.locale), value: detailText(detail, words, holderName, valueOf(currencyOf(detail))) }))
        .filter(({ value }) => value !== null);
}
