/*
 * What research takes besides money, in the words of a reader, and the form a budget is asked for with.
 */
import { asWritten } from '../bilingual.js';
import { formatFacts, formatNumber } from '../format.js';

export const UNITS = ['pages', 'searches', 'renders', 'bytes', 'seconds'];

/** Counted in thousands, as the limits are typed. */
function data(bytes, locale) {
    const [size, name] = bytes >= 1e9 ? [bytes / 1e9, 'GB'] : bytes >= 1e6 || bytes === 0 ? [bytes / 1e6, 'MB'] : [Math.max(1, Math.round(bytes / 1e3)), 'KB'];

    return `\u2066${formatNumber(size, { locale, decimals: Number.isInteger(size) ? 0 : 1 })} ${name}\u2069`;
}

/** An amount of one unit: bytes as megabytes, seconds as minutes, the rest as they are counted. */
export function amountIn(unit, amount, t, locale) {
    if (amount === null || amount === undefined) return null;
    if (unit === 'bytes') return data(amount, locale);
    if (unit === 'seconds') return t('strategy.spend.minutes', { count: formatNumber(Math.round(amount / 60), { locale }) });

    return formatNumber(amount, { locale });
}

/** What a box of the form counts in, so that nobody types bytes. */
const IN_A_BOX = { bytes: 1_000_000, seconds: 60 };
export const inABox = (unit, amount) => (amount === null || amount === undefined || amount === '' ? '' : String(Math.round(amount / (IN_A_BOX[unit] ?? 1))));
export const outOfABox = (unit, typed) => Math.round(Number(typed) * (IN_A_BOX[unit] ?? 1));

const WINDOWS = ['run', 'day', 'month'];
const BOUNDED = ['pages', 'searches', 'tokens'];

/** The fields of a budget. `choices` is what the page was told can be chosen. */
export function budgetFields(choices, t, nameOf) {
    const say = (key) => t(`strategy.spend.ask.${key}`);
    const paid = (values) => values.paid_sources?.length > 0;
    const ofLists = (values) => values.module === 'watchlists';

    return [
        { key: 'module', type: 'choice', label: say('module'), hint: say('moduleHint'), options: choices.modules.map((one) => ({ value: one.key, label: nameOf(one) })) },
        ...(choices.watchlists?.length > 0 ? [{ key: 'watchlist_id', type: 'choice', label: say('watchlist'), hint: say('watchlistHint'), when: ofLists, options: choices.watchlists.map((one) => ({ value: String(one.id), label: asWritten(nameOf(one)) })) }] : []),
        { key: 'paid_sources', type: 'several', label: say('sources'), hint: say('sourcesHint'), options: choices.sources.map((one) => ({ value: one.key, label: nameOf(one) })) },
        { key: 'month_money', type: 'number', label: say('monthMoney'), when: paid, required: true },
        { key: 'currency', type: 'choice', label: say('currency'), when: paid, required: true, start: choices.currencies[0], options: choices.currencies.map((one) => ({ value: one, label: one })) },
        { key: 'day_money', type: 'number', label: say('dayMoney'), when: paid },
        { key: 'run_money', type: 'number', label: say('runMoney'), when: paid },
        { key: 'provider', type: 'choice', label: say('provider'), hint: say('providerHint'), when: (values) => paid(values) && !(ofLists(values) && values.watchlist_id), options: (values) => choices.sources.filter(({ key }) => values.paid_sources?.includes(key)).map((one) => ({ value: one.key, label: nameOf(one) })) },
        ...BOUNDED.map((unit) => ({
            key: unit, type: 'number', label: say(`${unit}Month`), hint: unit === 'tokens' ? null : say('emptyIsFree'), ...(unit === 'tokens' ? { when: paid } : {}),
        })),
        { key: 'when_used_up', type: 'choice', label: say('whenUsedUp'), required: true, wide: true, start: 'free', options: ['free', 'pause', 'queue', 'ask'].map((value) => ({ value, label: t(`strategy.spend.whenUsedUp.${value}`) })) },
        { key: 'priority', type: 'choice', label: say('priority'), required: true, start: '5', options: ['2', '5', '8'].map((value) => ({ value, label: t(`strategy.spend.priorities.${value}`) })) },
        { key: 'max_age', type: 'number', label: say('maxAge'), hint: say('maxAgeHint') },
        { key: 'until', type: 'date', label: say('until') },
        { key: 'from_hour', type: 'choice', label: say('fromHour'), options: hours() },
        { key: 'until_hour', type: 'choice', label: say('untilHour'), options: hours(), when: (values) => values.from_hour !== '' && values.from_hour !== null },
        { key: 'because', type: 'long', label: say('because'), required: true, wide: true },
    ];
}

const hours = () => Array.from({ length: 24 }, (_, hour) => ({ value: String(hour), label: `${String(hour).padStart(2, '0')}:00` }));

/** What the form holds, as the server reads it. */
export function budgetSays({ pages, searches, tokens, paid_sources: sources, from_hour: from, until_hour: until, max_age: days, priority, watchlist_id: list, ...rest }) {
    const typed = { pages, searches, tokens };
    const limits = Object.fromEntries(BOUNDED.filter((unit) => typed[unit]).map((unit) => [unit, { month: outOfABox(unit, typed[unit]) }]));

    return { ...rest, ...(list ? { watchlist_id: Number(list) } : {}), paid_sources: sources ?? [], limits, priority: Number(priority ?? 5), ...(days ? { max_age_seconds: Math.round(Number(days) * 86_400) } : {}), ...(from ? { from_hour: Number(from), until_hour: until ? Number(until) : null } : {}) };
}

/** Every limit of free reading as one flat form, and back. */
export const limitsInBoxes = (limits) => Object.fromEntries(UNITS.flatMap((unit) => WINDOWS.map((window) => [`${unit}_${window}`, inABox(unit, limits[unit][window])])));
export const limitsFromBoxes = (values) => Object.fromEntries(UNITS.map((unit) => [unit, Object.fromEntries(WINDOWS.map((window) => [window, outOfABox(unit, values[`${unit}_${window}`])]))]));
export const limitFields = (t, locale = 'en') => UNITS.flatMap((unit) => WINDOWS.map((window) => ({
    key: `${unit}_${window}`, type: 'number', required: true, label: formatFacts([t(`strategy.spend.unitsTyped.${unit}`), t(`strategy.spend.windows.${window}`)], locale),
})));

/** What is to stand still, and why. */
export const pauseFields = (t) => [
    { key: 'what', type: 'choice', label: t('strategy.spend.still.what'), required: true, start: 'research', options: ['research', 'reading'].map((value) => ({ value, label: t(`strategy.spend.still.whats.${value}`) })) },
    { key: 'because', type: 'long', label: t('strategy.spend.still.because'), required: true, wide: true },
];

/** What several companies may take together. */
export const ceilingFields = (t, companies, mayReachAll) => {
    const say = (key) => t(`strategy.spend.everybody.${key}`);

    return [
        { key: 'name', type: 'text', label: say('name'), required: true, wide: true },
        ...(mayReachAll ? [{ key: 'reaches_all', type: 'yes_no', label: say('reachesAll'), required: true, wide: true }] : []),
        { key: 'companies', type: 'several', label: say('companies'), wide: true, options: companies, when: (values) => values.reaches_all !== 'yes' },
        { key: 'month_usd', type: 'number', label: say('monthUsd') },
        { key: 'month_pages', type: 'number', label: say('monthPages') },
        { key: 'is_on', type: 'yes_no', label: say('isOn'), required: true },
        { key: 'because', type: 'long', label: say('because'), wide: true },
    ];
};

/** What the form does not ask for stays as it was. */
export const ceilingSays = (body, before = {}) => ({
    module: before.module?.key ?? null, provider: before.provider ?? null, reaches_all: before.reaches_all ?? false, ...body, companies: (body.companies ?? []).map(Number),
});
