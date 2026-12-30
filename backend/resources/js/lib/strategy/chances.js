/*
 * Opportunities and the papers on them: how a stage, a judgement, a sum and an outcome are written. Every
 * state has its name from the server, `{ value, label: { text, text_ar } }`; here is what stands around it.
 */
import { asWritten } from '../bilingual.js';
import { daysOf, pointsOf, sentenceOf, shareOf } from './words.js';
import { decimalsOf, formatDecimal, formatPercent } from '../money.js';
import { figure } from '../../components/figureText.js';
import { formatDate, formatNumber } from '../format.js';
import { theUsual } from '../sameForAll.js';

/** The way from the first sign to what was learned. Three others end it before that. */
export const JOURNEY = ['discover', 'qualify', 'research', 'evaluate', 'simulate', 'plan', 'awaiting_approval', 'approved', 'in_progress', 'completed', 'outcome_review', 'learned'];
export const ENDED = ['rejected', 'deferred', 'abandoned'];

export const STAGE_TONES = { awaiting_approval: 'warning', approved: 'positive', in_progress: 'info', completed: 'positive', learned: 'positive', rejected: 'neutral', deferred: 'neutral', abandoned: 'neutral' };
export const VERDICT_TONES = { go: 'positive', no_go: 'danger', open: 'warning', out_of_date: 'warning' };
export const REVIEW_TONES = { draft: 'neutral', waiting: 'info', approved: 'positive', older: 'neutral' };
export const READING_TONES = { within: 'positive', better: 'positive', worse: 'danger', not_known: 'neutral' };
export const ANSWER_TONES = { found: 'positive', nothing: 'neutral', does_not_apply: 'neutral', held: 'info', unavailable: 'warning', failed: 'danger', withheld: 'neutral' };
export const STRENGTH_TONES = { strong: 'positive', fair: 'info', faint: 'neutral' };
export const MOVE_TONES = { made: 'neutral', waiting: 'info', approved: 'positive', refused: 'danger', withdrawn: 'neutral' };
export const SAID_TONES = { known: 'positive', unknown: 'warning', nobody_said: 'neutral', withheld: 'neutral' };

/** What is only supposed is never drawn like what is known. */
export const saidTone = (its) => (its.state === 'known' && its.basis?.value === 'assumed' ? 'warning' : SAID_TONES[its.state]);

/** A coded value in the language of its reader. */
export const labelOf = (coded, locale) => sentenceOf(coded?.label, locale);
export const optionsOf = (coded, locale) => (coded ?? []).map((one) => ({ value: one.value, label: labelOf(one, locale) }));

/** Without the noughts nobody wrote: `9000.000` is nine thousand, `0.250` a quarter. */
const plainDecimals = (amount) => (/\.0+$/.test(amount) ? 0 : decimalsOf(amount, 0));
export const sumOf = (sum, locale) => (sum?.amount === null || sum?.amount === undefined ? null : figure(formatDecimal(String(sum.amount), { decimals: plainDecimals(String(sum.amount)), locale }), sum.currency));

/** What was measured, in money or in pieces. */
export const measuredOf = (value, currency, locale) => (value === null || value === undefined ? null
    : currency ? sumOf({ amount: value, currency }, locale) : figure(formatNumber(value, { locale, decimals: plainDecimals(String(value)) })));

/** The place in the order with how much is known, or why there is none. Never one without the other. */
export function priorityOf(score, { t, locale }) {
    if (score.value === null) return sentenceOf(score.why_none, locale) ?? t('strategy.chances.priority.none');

    return t('strategy.chances.priority.is', { value: pointsOf(score.value, locale), share: shareOf(score.coverage, locale) });
}

const spanOf = (one, { t, locale }) => {
    const [low, high] = [one.low, one.high].map((amount) => (amount ? sumOf({ amount, currency: one.currency }, locale) : null));

    return high && high !== low ? t('strategy.chances.says.between', { low, high }) : low;
};

const daysSaid = (one, { t, locale }) => (one.from && one.until ? daysOf({ start: one.from, end: one.until }, locale)
    : t(`strategy.chances.says.${one.from ? 'from' : 'until'}`, { day: formatDate(one.from ?? one.until, locale) }));

/** What somebody judged, in one line, or null where it is told in words or in a list. */
function judgementOf(one, tools) {
    if (one.level) return labelOf(one.level, tools.locale);
    if (one.low) return spanOf(one, tools);

    return one.from || one.until ? daysSaid(one, tools) : null;
}

/** The sides that are told in money, and those told in one word on one scale. */
export const IN_SUMS = ['value', 'cost', 'financing'];
export const IN_LEVELS = ['demand', 'competition', 'capability', 'effort'];

/**
 * Every side of an opportunity as it is read: `{ sides, usual }`. What most of them stand on, and who judged most of them and when, is `usual`
 * and said once; a side says its own only where it differs (`says`).
 */
export function sidesOf(one, tools) {
    const { t, tn, locale } = tools;
    const word = (key, values) => t(`strategy.chances.says.${key}`, values);
    const isJudged = ({ state }) => ['known', 'unknown'].includes(state);
    const read = one.says.map((its) => ({
        key: its.field, its, name: sentenceOf(its.label, locale), isJudged: isJudged(its), isOpen: its.state === 'nobody_said', value: judgementOf(its, tools), over: its.over_months ? tn('strategy.chances.says.months', its.over_months) : null, quote: its.text ?? null, items: its.items ?? [],
        basis: its.state === 'known' ? labelOf(its.basis, locale) : null, state: its.state === 'known' || its.state === 'nobody_said' ? null : word(`states.${its.state}`),
        why: isJudged(its) ? null : sentenceOf(its.why, locale), rests: its.evidence_ids?.length > 0,
        who: isJudged(its) && its.on ? word(its.by ? 'by' : 'on', { name: its.by ? asWritten(its.by) : null, day: formatDate(its.on, locale) }) : null,
    }));
    const judged = read.filter((side) => side.isJudged);
    const usual = { basis: theUsual(judged.map(({ basis }) => basis).filter(Boolean)), who: theUsual(judged.map(({ who }) => who)) };

    return {
        usual, sides: read.map((side) => ({
            ...side, says: [[side.basis !== usual.basis ? side.basis : null, side.rests ? word('rests') : null].filter(Boolean).join(locale === 'ar' ? '، ' : '. '), side.who !== usual.who ? side.who : null].filter(Boolean),
        })),
    };
}

/** The steps for the bar, and where it stands: one that ended stands where it was left. */
export function journeyOf(one, stages, locale) {
    const at = one.stage.value;
    const left = ENDED.includes(at) ? one.moves?.find(({ to, state }) => to.value === at && ['made', 'refused'].includes(state.value))?.from?.value ?? 'discover' : at;
    const steps = JOURNEY.map((key) => ({ key, label: labelOf(stages.find(({ value }) => value === key), locale) ?? key }));

    return { steps, at: left, stopped: ENDED.includes(at) };
}

/** Which one is worth an hour now, and why: `{ one, as }`. What waits for an answer, else what is under way with the next step due first, else the first in the order of what was found. */
export function firstOf(stages) {
    const at = (stage) => stages.find((one) => one.stage.value === stage)?.rows ?? [];
    const [asked] = at('awaiting_approval');
    if (asked) return { one: asked, as: 'asked' };
    const [due] = JOURNEY.slice(1, -1).flatMap(at).filter(({ next_step_on: on }) => on).sort((one, other) => one.next_step_on.localeCompare(other.next_step_on));
    if (due) return { one: due, as: 'dueFirst' };
    const [found] = at('discover');

    return found ? { one: found, as: 'firstFound' } : null;
}

const IN_MONEY = ['npv', 'lowest_cash', 'net_cash', 'profit'];

/** A figure a condition is about, in its own measure: money, a share of what was put in, or months. */
export const comesTo = (measure, value, currency, locale) => (['irr', 'roi'].includes(measure)
    ? formatPercent(String(value), { locale, decimals: plainDecimals(String(value)) })
    : measuredOf(value, IN_MONEY.includes(measure) ? currency : null, locale));

/** What a condition of a paper asks, as somebody would say it: at least so much, at most so many. */
export function criterionOf(one, currency, { t, locale }) {
    const bound = (key) => (one[key] === null || one[key] === undefined ? null : t(`strategy.chances.paper.${key}`, { value: comesTo(one.measure, one[key], currency, locale) }));

    return [bound('at_least'), bound('at_most')].filter(Boolean).join(locale === 'ar' ? '، ' : ', ');
}

export const written = (text) => (text ? asWritten(text) : null);

export const nameOf = (list, id) => list?.find((one) => one.id === id)?.name ?? null;
