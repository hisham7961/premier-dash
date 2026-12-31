/*
 * What an office costs, as a reader reads it: how many digits an amount is told in, what a part of it is called
 * and where it is looked at, and the form a budget is asked for with. Nothing is added up here.
 */
import { asWritten, inLocale } from '../bilingual.js';
import { decimalSign, decimalsOf, formatDecimal } from '../money.js';
import { formatNumber } from '../format.js';

/** Several short words after one another, with the comma of the language. */
export const listed = (words, locale) => words.filter(Boolean).join(locale === 'ar' ? '، ' : ', ');

/** What the costs can be told apart by, in the order it is offered in. */
export const WAYS = ['department', 'deployment', 'role', 'project', 'order', 'run', 'model', 'provider', 'skill', 'source', 'purpose'];

/** Purposes of a call this client has a word for. */
const PURPOSES = ['chat', 'report', 'insight', 'classify', 'summarise', 'research_search', 'voice'];

/**
 * The fewest digits, from two on, at which none of these amounts loses more than a hundredth of itself. A call can cost less than a
 * cent, and that is not nothing; and rows of 0.045 and 0.0153 told in cents do not come to the sum beside them.
 */
export function digitsFor(...amounts) {
    const sizes = amounts.flat().filter((one) => one !== null && one !== undefined && decimalSign(one) !== 0).map((one) => Math.abs(Number(one)));

    return [2, 3, 4, 5].find((digits) => sizes.every((one) => Math.abs(Number(one.toFixed(digits)) - one) <= one / 100)) ?? 6;
}

/** What was spent and what it is made of, in the same digits. */
export const digitsOfSpent = ({ total, charged, estimated, held }) => digitsFor(total, charged, estimated, held);

/** The same beside a limit, which is told as it was set: 0.055 is no 0.06. */
export const digitsOfLimit = (limit, ...others) => Math.min(6, Math.max(digitsFor(limit, ...others), limit === null ? 0 : decimalsOf(withoutNoughts(limit))));

/** An amount as `FigureValue` takes it. */
export const inDollars = (value, decimals) => ({ state: 'ok', value, currency: 'USD', decimals });

/** An amount as it was given, with its currency, for the middle of a sentence. */
export const written = (amount, currency, locale, decimals = null) => `\u2066${formatDecimal(amount, { decimals: decimals ?? digitsAsSet(amount), locale })} ${currency}\u2069`;

const withoutNoughts = (amount) => String(amount).replace(/(\.\d*?)0+$/, '$1').replace(/\.$/, '');

/** How many digits an amount somebody set is told in: as many as it was given, two at least, and no noughts after them. */
export const digitsAsSet = (amount) => Math.max(2, decimalsOf(withoutNoughts(amount)));

/** What a part of the costs is called: by its name, or else by its number. Null of `of` is what belongs to none. */
export function calledIn({ of, ...names }, what, t, locale) {
    if (of === null) return t(`workforce.cost.none.${what}`);
    if (what === 'purpose') return PURPOSES.includes(of) ? t(`workforce.cost.purposes.${of}`) : t('workforce.cost.purposes.other');

    return asWritten(inLocale(names, 'name', locale)) || (typeof of === 'number' ? t(`workforce.cost.numbered.${what}`, { n: String(of) }) : t('workforce.cost.unnamed'));
}

export const pageOfOrder = (id) => `/workforce/work/${id}`;
export const pageOfEmployee = (id) => `/workforce/employees/${id}`;

/** A number of seconds as somebody would say it. */
export const asLength = (seconds, tn) => (seconds < 60 ? tn('workforce.cost.length.seconds', seconds) : seconds < 7200 ? tn('workforce.cost.length.minutes', Math.round(seconds / 60)) : tn('workforce.cost.length.hours', Math.round(seconds / 3600)));

/** The months that can be read, the latest first, out of `{ first, now }` of the server. */
export function monthsOf({ first, now }) {
    const months = [];
    let [year, month] = now.split('-').map(Number);

    for (; months.length < 120; month === 1 ? [year, month] = [year - 1, 12] : month -= 1) {
        const one = `${year}-${String(month).padStart(2, '0')}`;
        if (one < first) break;
        months.push(one);
    }

    return months.length > 0 ? months : [now];
}

const SCOPES = { department: 'departments', role: 'roles', deployment: 'deployments', project: 'projects' };
const WINDOWS = ['month', 'day', 'run'];
/** What of a budget is counted together and over no window. */
const TOGETHER = 'at_once';

/** A limit in units, in a sentence. */
export function limitSays(unit, window, most, t, tn, locale) {
    const amount = unit === 'seconds' ? asLength(most, tn) : formatNumber(most, { locale });

    return window === null ? t('workforce.cost.budgets.together', { most: amount }) : t('workforce.cost.budgets.limit', { unit: t(`workforce.cost.units.${unit}`), most: amount, window: t(`workforce.cost.windows.${window}`) });
}

/** Every limit of a budget that is not money, `[unit, window, most]`. */
export const limitsOf = (limits) => Object.entries(limits ?? {}).flatMap(([unit, its]) => (unit === TOGETHER ? [[unit, null, its]] : Object.entries(its).map(([window, most]) => [unit, window, most])));

/** The boxes of a budget: for what, how much, whom it pays and why; the rest waits behind its line. `choices` is what the server says can be chosen in this office. */
export function budgetFields(choices, t, locale) {
    const say = (key) => t(`workforce.cost.ask.${key}`);
    const named = (what) => (one) => ({ value: String(one.id), label: calledIn({ of: one.id, ...one }, what, t, locale) });
    const ofScope = ({ scope }) => (SCOPES[scope] ? choices[SCOPES[scope]].map(named(scope)) : []);
    const sources = choices.providers.map((one) => ({
        value: one.key, label: listed([inLocale(one, 'name', locale), one.is_on === false && say('isOff'), one.has_a_price === false && say('noPrice')], locale),
    }));
    const paid = (values) => sources.filter(({ value }) => values.paid_sources?.includes(value));

    return [
        { key: 'scope', type: 'choice', label: say('scope'), required: true, start: 'office', options: ['office', ...Object.keys(SCOPES).filter((one) => choices[SCOPES[one]].length > 0)].map((value) => ({ value, label: say(`scopes.${value}`) })) },
        { key: 'target', type: 'choice', label: say('target'), required: true, when: ({ scope }) => scope in SCOPES, options: ofScope },
        { key: 'month_money', type: 'number', label: say('month'), hint: say('monthHint'), required: true },
        { key: 'currency', type: 'choice', label: say('currency'), required: true, start: choices.currencies[0], options: choices.currencies.map((value) => ({ value, label: value })) },
        { key: 'paid_sources', type: 'several', label: say('sources'), hint: say('sourcesHint'), wide: true, options: sources },
        { key: 'because', type: 'long', label: say('because'), required: true, wide: true },
        // What a budget may say besides: the first of them always has its answer, the others may stay empty.
        { key: 'when_near', rest: true, type: 'choice', label: say('whenNear'), required: true, wide: true, start: 'go_on', options: choices.when_near.map((value) => ({ value, label: t(`workforce.cost.whenNear.${value}`) })) },
        { key: 'day_money', rest: true, type: 'number', label: say('day'), hint: say('mayBeEmpty') },
        { key: 'run_money', rest: true, type: 'number', label: say('run'), hint: say('mayBeEmpty') },
        { key: 'provider', rest: true, type: 'choice', label: say('provider'), hint: say('providerHint'), when: (values) => paid(values).length > 0, options: paid },
        {
            key: 'limits', rest: true, type: 'rows', label: say('limits'), hint: say('limitsHint'), add: say('addLimit'), startsEmpty: true, wide: true,
            of: [
                { key: 'unit', type: 'choice', label: say('unit'), required: true, options: [...Object.keys(choices.units), TOGETHER].map((value) => ({ value, label: value === 'seconds' ? say('minutes') : t(`workforce.cost.units.${value}`) })) },
                { key: 'window', type: 'choice', label: say('window'), required: true, when: ({ unit }) => Boolean(unit) && unit !== TOGETHER, options: ({ unit }) => (choices.units[unit] ? WINDOWS.filter((one) => choices.units[unit].includes(one)) : []).map((value) => ({ value, label: t(`workforce.cost.windows.${value}`) })) },
                { key: 'most', type: 'number', label: say('most'), required: true },
            ],
        },
        { key: 'until', rest: true, type: 'date', label: say('until'), hint: say('untilHint') },
    ];
}

const MINUTE = 60;

/** What the boxes hold, as the server reads it. A limit that lacks a word is sent as it is and refused there. */
export function budgetSays({ limits = [], paid_sources: paid, target, scope, ...rest }) {
    const said = {};

    for (const { unit, window, most } of limits ?? []) {
        const amount = unit === 'seconds' ? Math.round(Number(most) * MINUTE) : Number(most);
        if (unit === TOGETHER) said[unit] = amount;
        else said[unit] = { ...said[unit], [window]: amount };
    }

    return { ...rest, scope, ...(scope === 'office' || !target ? {} : { target: scope === 'role' ? target : Number(target) }), paid_sources: paid ?? [], limits: said };
}

/** A budget that stands, in the boxes of a new one for the same work. Its reason is not the reason of the next. */
export const inBoxes = (budget) => ({
    scope: budget.scope, target: budget.target === null ? '' : String(budget.target), provider: budget.provider ?? '', currency: budget.currency,
    ...Object.fromEntries(['month', 'day', 'run'].map((window) => [`${window}_money`, budget.money[window] === null ? '' : withoutNoughts(budget.money[window])])),
    paid_sources: budget.paid_sources.map(({ key }) => key), when_near: budget.when_near, until: budget.until ?? '',
    limits: limitsOf(budget.limits).map(([unit, window, most]) => ({ unit, window: window ?? '', most: String(unit === 'seconds' ? most / MINUTE : most) })),
});

/** How a group divides its costs. */
export function divisionFields(companies, today, t) {
    const say = (key) => t(`workforce.cost.division.${key}`);

    return [
        { key: 'how', type: 'choice', label: say('how'), required: true, wide: true, start: 'equal', options: ['equal', 'by_parts', 'undivided'].map((value) => ({ value, label: say(`hows.${value}`) })) },
        ...companies.map(({ id, name }) => ({ key: `part_${id}`, type: 'number', label: t('workforce.cost.division.partOf', { name }), required: true, when: ({ how }) => how === 'by_parts' })),
        { key: 'from_on', type: 'date', label: say('from'), hint: say('fromHint'), required: true, start: today },
        { key: 'because', type: 'long', label: t('workforce.cost.ask.because'), required: true, wide: true },
    ];
}

export function divisionSays(body) {
    const parts = Object.entries(body).filter(([key]) => key.startsWith('part_')).map(([key, part]) => [key.slice(5), Number(part)]);
    const { how, from_on: from, because } = body;

    return { how, from_on: from, because, ...(how === 'by_parts' ? { parts: Object.fromEntries(parts) } : {}) };
}

/** How much of a limit is used, of a hundred, for the length of a bar. The words beside it are the server's own amounts. */
export const shareOf = (taken, limit) => (Number(limit) > 0 ? (Number(taken ?? 0) / Number(limit)) * 100 : 0);

/** How much of the month of the office is over, of a hundred: it ends where its limits open again. Null outside of it. */
export function monthGone(again, now = new Date()) {
    const end = new Date(again);
    const [year, next] = again.split('-').map(Number);
    const begin = end - new Date(Date.UTC(year, next - 1, 0)).getUTCDate() * 864e5;
    const share = ((now - begin) / (end - begin)) * 100;

    return share > 0 && share <= 100 ? share : null;
}

/** One limit is told from another by its budget, whom it holds for, what it counts and over which time. */
export const keyOfLimit = (one) => [one.budget, one.scope, one.target, one.window, one.unit].join(' ');

/** An amount of a limit in its own unit: dollars, a length of time or a count. */
export const writtenLimit = (one, value, locale, tn) => ((one.unit ?? 'money') === 'money' ? written(value, 'USD', locale, digitsOfLimit(one.limit, one.taken, one.left)) : one.unit === 'seconds' ? asLength(value, tn) : formatNumber(value, { locale }));
