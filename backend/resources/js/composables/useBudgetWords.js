/* A budget in the words of a reader: for which work, how much, under what terms, who asked and decided, and what the reader may do with it. */
import { amountIn } from '../lib/strategy/spend.js';
import { asWritten, inLocale } from '../lib/bilingual.js';
import { decimalsOf, formatDecimal } from '../lib/money.js';
import { formatDate, formatList, formatNumber } from '../lib/format.js';
import { useI18n } from '../i18n/index.js';

export function useBudgetWords() {
    const { t, locale } = useI18n();
    const say = (key, words) => t(`strategy.spend.budgets.${key}`, words);
    const written = (amount, currency) => `\u2066${formatDecimal(amount, { decimals: decimalsOf(amount), locale: locale.value })} ${currency}\u2069`;

    const nameOf = ({ module, watchlist_id: isOfAList, watchlist }) => {
        const work = module ? inLocale(module, 'name', locale.value) : say('all');

        return isOfAList ? say('ofOneList', { work, list: watchlist ? asWritten(inLocale(watchlist, 'name', locale.value)) : say('watchlist') }) : work;
    };
    const amountIs = (one) => (one.month_money === null ? say('noMoney') : say('month', { amount: written(one.month_money, one.currency) }));

    const linesOf = (one, sources) => {
        const sourceNamed = (key) => asWritten(inLocale(sources.find((source) => source.key === key), 'name', locale.value) ?? key);
        const named = one.paid_sources.map(sourceNamed);
        const inWindow = (window) => t(`strategy.spend.windows.${window}`);
        const inUnit = (unit) => (unit === 'tokens' ? say('tokens') : t(`strategy.spend.units.${unit}`));
        const most = (unit, limit) => (unit === 'tokens' ? formatNumber(limit, { locale: locale.value }) : amountIn(unit, limit, t, locale.value));

        return [
            one.currency !== 'USD' && one.month_usd ? say('inUsd', { amount: written(one.month_usd, 'USD'), date: formatDate(one.rate_on, locale.value) }) : null,
            ...['day', 'run'].map((window) => (one[`${window}_money`] ? `${written(one[`${window}_money`], one.currency)} ${inWindow(window)}` : null)),
            ...Object.entries(one.limits).flatMap(([unit, windows]) => Object.entries(windows).map(([window, limit]) => say('limit', { unit: inUnit(unit), most: most(unit, limit), window: inWindow(window) }))),
            named.length > 0 ? say('paid', { sources: formatList(named, locale.value) }) : null,
            one.provider ? say('onlyFor', { source: sourceNamed(one.provider) }) : null,
            one.priority !== 5 ? t(`strategy.spend.priorities.${one.priority < 5 ? 2 : 8}`) : null,
            one.max_age_seconds ? say('maxAge', { count: formatNumber(Math.round(one.max_age_seconds / 86_400), { locale: locale.value }) }) : null,
            one.from_hour !== null ? say('hours', { from: String(one.from_hour).padStart(2, '0'), to: String(one.until_hour).padStart(2, '0') }) : null,
            one.until ? say('until', { date: formatDate(one.until, locale.value) }) : null,
            t(`strategy.spend.whenUsedUp.${one.when_used_up}`),
        ].filter(Boolean);
    };
    const historyOf = (one) => [
        one.asked_by ? say('askedBy', { name: asWritten(one.asked_by), date: formatDate(one.asked_at, locale.value) }) : null,
        one.decided_by ? say('decidedBy', { name: asWritten(one.decided_by), date: formatDate(one.decided_at, locale.value) }) : null,
    ].filter(Boolean);
    const actsOf = ({ approval, state }, mayManage) => [
        approval?.may_answer ? ['approve', 'approve', 'primary'] : null, approval?.may_answer ? ['refuse', 'refuse', 'secondary'] : null,
        approval?.may_take_back ? ['withdraw', 'takeBack', 'secondary'] : null, state === 'in_force' && mayManage ? ['end', 'end', 'secondary'] : null,
    ].filter(Boolean);

    /** `linesOf(budget, sources)` are its terms, `actsOf(budget, mayManage)` triples of what is done, its words and its button. */
    return { say, written, nameOf, amountIs, linesOf, historyOf, actsOf };
}
