/*
 * The current of the money: what was invoiced comes in by country, the cost and the expenses leave it, and the net profit arrives.
 * All of it is the server's own: the cost, the expenses and what has no kind yet stand beside the profit they were taken from. Where the
 * invoices and the ledger differ the difference is hatched and named, and no figure is made up for it. `flow` is null where the parts do
 * not come to the whole, where a part is not known, and where nothing was left.
 *
 *     const { flow, isComing } = useRiver(() => ({ invoiced, gross, net }), { after });      <River v-if="flow" v-bind="flow" />
 *
 * `after`: the countries are asked for once that is true, where the current stands under the first window. `isComing` until they have
 * answered, where the figures are there: the page keeps the place of the current, so that nothing moves when it is drawn.
 */
import { computed } from 'vue';
import { useQuestion } from './useQuestion.js';
import { countryName } from '../lib/countries.js';
import { isEstimate } from '../lib/metric.js';
import { formatDecimal, formatPercent } from '../lib/money.js';
import { useI18n } from '../i18n/index.js';

const HUES = ['violet', 'azure', 'orchid', 'aqua', 'graphite'];

export function useRiver(figures, { after = null } = {}) {
    const { t, locale } = useI18n();
    const byCountry = useQuestion(() => ({ metrics: ['invoiced_total'], dimensions: ['country'], limit: 6 }), { after });
    const short = (value) => formatDecimal(String(value), { compact: true, decimals: 0, locale: locale.value });

    /** The figures the current is drawn from, where all of them are known and something was left. */
    const known = computed(() => {
        const { invoiced, gross, net } = figures();
        if (![invoiced, gross, net].every((one) => one?.value) || Number(net.value) <= 0) return null;
        const total = Number(invoiced.value);
        const [cost, spent, open] = [gross.meta?.cost_of_sales, net.meta?.operating_expenses, net.meta?.unclassified_expenses];
        const gap = total - Number(gross.meta?.revenue ?? total);

        return gap < -1 || cost == null || spent == null ? null : { invoiced, gross, net, total, cost, spent, open, gap };
    });

    const flow = computed(() => {
        if (known.value === null) return null;
        const { invoiced, gross, net, total, cost, spent, open, gap } = known.value;
        const sources = byCountry.rows.value.filter((row) => Number(row.metrics.invoiced_total?.value) > 0).map((row, n) => ({
            key: `from-${row.keys.country ?? 'none'}`, name: row.keys.country ? countryName(row.keys.country, locale.value) : t('current.noCountry'),
            value: row.metrics.invoiced_total.value, hue: HUES[Math.min(n, 4)], say: short(row.metrics.invoiced_total.value), isUnsure: !row.keys.country,
        }));
        // The gross profit is an estimate for the expenses nobody gave a kind: some may be a cost, some an operating expense, and both are drawn so.
        const guess = isEstimate(gross) ? { isUnsure: true, note: t('metric.estimate') } : {};
        const whole = sources.reduce((sum, { value }) => sum + Number(value), 0);
        if (Math.abs(whole - total) > 1) return null;

        return {
            sources, total,
            branches: [
                ...(gap > 1 ? [{ key: 'gap', name: t('current.gap'), value: gap, hue: 'graphite', say: t('current.gapSay'), isUnsure: true }] : []),
                { key: 'cost', name: t('current.cost'), value: cost, hue: 'amber', say: short(cost), ...guess },
                { key: 'spent', name: t('current.operating'), value: spent, hue: 'coral', say: short(spent), ...(Number(open) > 0 ? guess : {}) },
                ...(Number(open) > 0 ? [{ key: 'open', name: t('current.unclassified'), value: open, hue: 'orchid', say: short(open), isUnsure: true }] : []),
            ],
            goal: {
                key: 'net', name: t('dashboard.net_profit'), value: net.value, say: short(net.value), of: t('current.ofInvoiced'), hue: 'violet',
                share: formatPercent((Number(net.value) / total) * 100, { locale: locale.value, decimals: 1 }),
            },
            gates: [{ key: 'in', name: t('current.invoiced'), say: short(invoiced.value) }],
        };
    });

    return { flow, isComing: computed(() => known.value !== null && ['idle', 'loading'].includes(byCountry.resource.state.value)) };
}
