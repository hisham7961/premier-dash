/*
 * What a finding of the engine can be drawn as, out of the figures the server sent with it. Nothing is worked out here but the
 * length of a mark: the words of a figure are the server's own.
 */
import { known } from '../components/charts/scale.js';

/** Which matter each check belongs to. One that is not named here is a check of the data itself. */
export const GROUPS = [
    { key: 'sales', kinds: ['revenue_shift', 'margin_compression', 'anomalous_period', 'budget_variance'] },
    { key: 'money', kinds: ['forecast_cash_shortage', 'receivables_growth', 'unusual_expense', 'supplier_price_increase'] },
    { key: 'customers', kinds: ['customer_concentration', 'customer_inactivity', 'upcoming_renewals', 'recurring_revenue_shift', 'churn_rising'] },
    { key: 'goods', kinds: ['inventory_shortage', 'excess_inventory'] },
    { key: 'data', kinds: [] },
];
export const groupOf = (kind) => GROUPS.find(({ kinds }) => kinds.includes(kind))?.key ?? 'data';

/** The number in what the server wrote, "777,186.282 KWD" or "39.0%", or null where it wrote none. */
export function numberIn(said) {
    if (typeof said === 'number') return String(said);
    const found = /^([-\u2212]?[\d,]+(?:\.\d+)?)\s*([A-Z]{3}|%)?$/.exec(String(said ?? '').replace(/[\u2066-\u2069]/g, '').trim());

    return found ? found[1].replaceAll(',', '').replace('\u2212', '-') : null;
}

/* Two figures the engine set against each other: what is, and what it is measured by. */
const AGAINST = [['current', 'previous'], ['current_percent', 'previous_percent'], ['lowest_balance', 'opening'], ['observed', 'expected'], ['actual', 'budget'], ['days_since', 'average_gap_days'], ['closing_recurring', 'opening_recurring'], ['revenue_churn', 'revenue_churn_before']];
const SHARES = ['share_percent', 'consumption_percent', 'achievement_percent'];

/**
 * @returns {{ now: {key, said, value}, before: {key, said, value} } | { share: {key, said, value} } | null}
 */
export function drawnOf(figures) {
    const one = (key) => ({ key, said: figures?.[key], value: numberIn(figures?.[key]) });
    for (const [now, before] of AGAINST) {
        const [a, b] = [one(now), one(before)];
        if (known(a.value) !== null && known(b.value) !== null) return { now: a, before: b };
    }
    for (const key of SHARES) {
        const share = one(key);
        const of = known(share.value);
        if (of !== null && of >= 0 && of <= 100) return { share };
    }

    return null;
}

/** How long the mark of a figure is beside the other, in per cent of the longer. The least that is seen is for what there is of it. */
export function lengthOf(one, other) {
    const [a, b] = [Math.abs(Number(one)), Math.abs(Number(other))];

    return a === 0 ? 0 : Math.max(2, (a / Math.max(a, b)) * 100);
}
