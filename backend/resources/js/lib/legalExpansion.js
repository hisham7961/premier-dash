/*
 * How a place's answer to a study is put into words and colours.
 *
 * A place nobody has reviewed is named once and is never a column: an empty column beside a full one
 * reads as a place that asks for nothing.
 */
import { figure, isolateFigures } from '../components/figureText.js';
import { decimalsOf, formatPercent } from './money.js';
import { inLanguage } from './legalRisk.js';
import { chargeText } from './measuredOver.js';

/** What decides first whether a company can be there at all, then what it costs, then the rest. */
export const SUBJECT_GROUPS = ['eligibility', 'cost', 'tax', 'trade', 'operations', 'risk'];

const TONES = { permitted: 'positive', capped: 'warning', not_permitted: 'danger' };
/** An audit is owed or not. Nothing is refused by one. */
const AUDIT_TONES = { capped: 'warning', not_permitted: 'warning' };

export const outcomeTone = (subject, outcome) => (subject === 'audit_requirements' ? AUDIT_TONES : TONES)[outcome] ?? 'neutral';

/** Whether anybody, or any rule on file, says something in this cell. */
export const isAnswered = (cell) => Boolean(cell?.statement)
    || (cell?.rules?.groups ?? []).some(({ state }) => state !== 'silent');

/** The rows of a comparison under their headings, without the ones no covered place has an answer to. */
export function answeredGroups(dimensions, places) {
    const said = dimensions.filter(({ cells }) => places.some(({ id }) => isAnswered(cells[id])));

    return SUBJECT_GROUPS
        .map((key) => ({ key, rows: said.filter(({ group }) => group === key) }))
        .filter(({ rows }) => rows.length > 0);
}

export const unanswered = (dimensions, places) => dimensions
    .filter(({ cells }) => !places.some(({ id }) => isAnswered(cells[id])));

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
