/*
 * The current of the money seen from the side: the revenue comes in on its accounts; the cost, each kind of operating expense and what
 * has no kind yet fall out of it. `falls` is null unless the parts the server gave come to its own totals: a well that did not would be a
 * lie of the drawing. What the server calls an estimate falls hatched and is called one in words, as in the statement under it.
 *
 *     const falls = useFalls(() => ({ revenue, profit, share }));      <Falls v-if="falls" v-bind="falls" />
 */
import { computed } from 'vue';
import { useQuestion } from './useQuestion.js';
import { isEstimate } from '../lib/metric.js';
import { formatDecimal } from '../lib/money.js';
import { useI18n } from '../i18n/index.js';

const INCOME = ['violet', 'azure', 'orchid', 'aqua'];
const nameOf = (row) => String(row.labels.account ?? '—').replace(/^\d+\s+/, '');
const sumOf = (rows, metric) => rows.reduce((sum, row) => sum + Number(row.metrics[metric]?.value ?? 0), 0);

export function useFalls(figures) {
    const { t, locale } = useI18n();
    const incomes = useQuestion(() => ({ metrics: ['ledger_revenue'], dimensions: ['account'], limit: 12 }));
    const spendings = useQuestion(() => ({ metrics: ['operating_expenses'], dimensions: ['account'], limit: 40 }));
    const short = (value) => (value === null || value === undefined ? t('metric.unavailable') : formatDecimal(String(value), { compact: true, decimals: 0, locale: locale.value }));
    const comesTo = (rows, metric, whole) => rows.length > 0 && Math.abs(sumOf(rows, metric) - Number(whole)) < 0.5;

    return computed(() => {
        const { revenue, profit, share } = figures();
        const [income, cost, spent, net] = [revenue?.ledger_revenue, profit?.cost_of_sales, profit?.operating_expenses, profit?.net_profit].map((one) => one?.value ?? null);
        if ([income, cost, spent, net].includes(null) || !(Number(income) > 0) || Number(net) <= 0) return null;
        const unknown = Number(profit.unclassified_expenses?.value ?? 0);
        const paid = spendings.rows.value.filter((row) => Number(row.metrics.operating_expenses?.value) > 0);
        const came = incomes.rows.value.filter((row) => Number(row.metrics.ledger_revenue?.value) > 0);
        const isByKind = comesTo(paid, 'operating_expenses', spent);
        const rest = isByKind ? sumOf(paid.slice(4), 'operating_expenses') : 0;
        const guess = (metric) => (isEstimate(metric) ? { isUnsure: true, note: t('metric.estimate') } : {});
        const drops = [
            { key: 'cost_of_sales', name: t('current.cost'), value: cost, say: short(cost), hue: 'amber', ...guess(profit.cost_of_sales) },
            ...(isByKind
                ? paid.slice(0, 4).map((row, n) => ({ key: `spent-${n}`, name: nameOf(row), value: row.metrics.operating_expenses.value, say: short(row.metrics.operating_expenses.value), hue: 'coral', ...guess(profit.operating_expenses) }))
                : [{ key: 'operating_expenses', name: t('finance.operating_expenses'), value: spent, say: short(spent), hue: 'coral', ...guess(profit.operating_expenses) }]),
            ...(rest > 0 ? [{ key: 'spent-rest', name: t('current.others'), value: rest, say: short(rest), hue: 'coral', ...guess(profit.operating_expenses) }] : []),
            ...(unknown > 0 ? [{ key: 'unclassified_expenses', name: t('current.unclassified'), value: profit.unclassified_expenses.value, say: short(profit.unclassified_expenses.value), hue: 'orchid', isUnsure: true }] : []),
        ];

        return {
            total: income, drops,
            sources: comesTo(came, 'ledger_revenue', income) && came.length <= 4
                ? came.map((row, n) => ({ key: `came-${n}`, name: nameOf(row), value: row.metrics.ledger_revenue.value, say: short(row.metrics.ledger_revenue.value), hue: INCOME[n] }))
                : [{ key: 'came', name: t('finance.ledger_revenue'), value: income, say: short(income), hue: 'violet' }],
            marks: [
                { after: null, name: t('finance.ledger_revenue'), say: short(income) },
                { after: 'cost_of_sales', name: t('current.gross'), say: short(profit.gross_profit?.value), note: guess(profit.gross_profit).note },
                { after: drops.filter(({ key }) => key !== 'unclassified_expenses').at(-1).key, name: t('finance.operating_profit'), say: short(profit.operating_profit?.value), note: guess(profit.operating_profit).note },
            ],
            goal: { key: 'net', name: t('finance.net_profit'), value: net, say: short(net), share: share ?? short(net), of: share ? t('current.ofLedger') : null, hue: 'violet' },
        };
    });
}
