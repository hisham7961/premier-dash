<script setup>
/*
 * Recency, frequency and monetary segmentation, with the reasoning on the screen.
 *
 * Two decisions about how this reads.
 *
 * The segments keep the order of the rule table rather than being sorted by size. The table
 * runs from the best customers to the lost ones, which is a story; and rows that stay put
 * between reads are far easier to scan on a screen somebody opens every week than rows that
 * reshuffle whenever a customer crosses a threshold.
 *
 * The thresholds and the full rule table are one disclosure away, not on a settings page.
 * A label like "At risk" with no visible rule is an opinion; the same label beside
 * "R 1–2 and F 3–5" is an argument the owner can disagree with.
 */
import { computed, ref } from 'vue';
import UiCard from './UiCard.vue';
import DataTable from './DataTable.vue';
import StateBlock from './StateBlock.vue';
import MoneyText from './MoneyText.vue';
import { useTerminologyStore } from '../stores/terminology.js';
import { useI18n } from '../i18n/index.js';
import { moneyDecimals } from '../lib/money.js';
import { formatDate, formatNumber } from '../lib/format.js';

const props = defineProps({
    data: { type: Object, default: null },
    meta: { type: Object, default: null },
    loading: { type: Boolean, default: false },
    /** The resource's own state when it is one the page must render instead of content. */
    blockedState: { type: String, default: null },
});

defineEmits(['retry']);

const { t, tn, locale } = useI18n();
const arabic = computed(() => locale.value === 'ar');

/*
 * What this business calls one of these — V3 §15. The member list is the same table as the one
 * on the Customers page behind it, so it takes the same two words: the singular for the name
 * column, the registry's plural for the order count.
 */
const terminology = useTerminologyStore();
terminology.load();
const chosen = ref(null);

const segments = computed(() => props.data?.segments ?? []);
const rules = computed(() => props.data?.rules ?? []);
const coverage = computed(() => props.data?.coverage ?? null);
const currency = computed(() => props.meta?.currency ?? coverage.value?.currency ?? null);

/*
 * Segment revenue is folded into the currency the thresholds are declared in, so one precision
 * answers for the whole panel rather than one per row. Hard-coded three before, which is the
 * dinar's and not a dirham's.
 */
const places = computed(() => moneyDecimals(props.meta?.currency_decimals, coverage.value?.currency_decimals));
const thresholds = computed(() => props.meta?.thresholds ?? null);

/* The bar is scaled against the biggest segment, not the total: one dominant segment would
   otherwise flatten the rest into nothing. The count is printed either way. */
const widest = computed(() => segments.value.reduce((max, row) => Math.max(max, row.customers), 0));

function share(row) {
    if (widest.value <= 0 || row.customers <= 0) return 0;
    return Math.max(2, Math.round((row.customers / widest.value) * 100));
}

function name(row) {
    return arabic.value ? row.label_ar : row.label;
}

function description(row) {
    return arabic.value ? row.description_ar : row.description;
}

const members = computed(() => {
    if (!chosen.value) return [];
    return (props.data?.customers ?? []).filter((row) => row.segment === chosen.value);
});

const chosenSegment = computed(() => segments.value.find((row) => row.id === chosen.value) ?? null);

const columns = computed(() => [
    { key: 'name', label: terminology.term('customer', t('customers.name')), sortable: false },
    { key: 'days', label: t('segments.daysSince'), align: 'end', numeric: true },
    { key: 'orders', label: terminology.term('orders', t('customers.orders')), align: 'end', numeric: true },
    {
        key: 'revenue',
        label: currency.value ? t('segments.revenueIn', { currency: currency.value }) : t('segments.revenue'),
        align: 'end',
        numeric: true,
    },
    // The three chips are meaningless without saying which is which, and a legend under the
    // table would be read after the chips rather than before them.
    { key: 'scores', label: t('segments.scoresColumn'), align: 'end' },
]);

/** A band written the way it reads: "up to 30", "1,000 to 5,000", "over 50,000". */
function band(bounds) {
    if (!bounds) return '—';
    const from = bounds.from === null ? null : formatNumber(bounds.from, { locale: locale.value, decimals: 0 });
    const to = bounds.to === null ? null : formatNumber(bounds.to, { locale: locale.value, decimals: 0 });

    if (from === null || (bounds.from === '0' && !bounds.from_exclusive)) return t('segments.bandUpTo', { to });
    if (to === null) return bounds.from_exclusive ? t('segments.bandOver', { from }) : t('segments.bandFrom', { from });

    return t(bounds.from_exclusive ? 'segments.bandBetweenExclusive' : 'segments.bandBetween', { from, to });
}

const bandRows = computed(() => {
    const settings = thresholds.value;
    if (!settings) return [];

    const rows = [];
    for (let score = 5; score >= 1; score -= 1) {
        rows.push({
            score,
            recency: bandFor(settings.recency_days, score, true),
            frequency: bandFor(settings.frequency_orders, score, false),
            monetary: bandFor(settings.monetary_amounts, score, false),
        });
    }
    return rows;
});

/*
 * The boundaries are recomputed here from the same cut points the server sent, rather than
 * asking for five more band objects per dimension. Recency runs the other way round: fewer
 * days is a better score, so band 5 is the first cut point and band 1 is everything past the
 * last one.
 */
function bandFor(cuts, score, descending) {
    if (!Array.isArray(cuts) || cuts.length !== 4) return '—';

    if (descending) {
        const index = 5 - score;
        return band({
            from: index === 0 ? '0' : String(Number(cuts[index - 1]) + 1),
            to: index >= cuts.length ? null : String(cuts[index]),
            from_exclusive: false,
        });
    }

    return band({
        from: score === 1 ? null : String(cuts[score - 2]),
        to: score === 5 ? null : String(cuts[score - 1]),
        from_exclusive: true,
    });
}
</script>

<template>
    <div class="segments">
        <!-- Not "Segments" again: the tab above already names the view. -->
        <UiCard :title="t('segments.distribution')" padded>
            <template v-if="loading && !segments.length">
                <StateBlock state="loading" :rows="6" />
            </template>

            <StateBlock v-else-if="blockedState" :state="blockedState" @retry="$emit('retry')" />

            <StateBlock
                v-else-if="data?.state === 'unavailable'"
                state="empty"
                :title="t('segments.notPermitted')"
            />

            <StateBlock
                v-else-if="!coverage?.customers_with_orders"
                state="empty"
                :title="t('segments.empty')"
            />

            <template v-else>
                <p class="window">
                    {{ t('segments.windowNote', { start: formatDate(data.window.start, locale), end: formatDate(data.window.end, locale) }) }}
                </p>

                <div class="bars__head" aria-hidden="true">
                    <span>{{ t('segments.segment') }}</span>
                    <span />
                    <span>{{ t('customers.title') }}</span>
                    <span>{{ currency }}</span>
                </div>

                <ul class="bars">
                    <li v-for="row in segments" :key="row.id">
                        <button
                            type="button"
                            class="bar"
                            :class="{ 'bar--chosen': row.id === chosen, 'bar--empty': row.customers === 0 }"
                            :aria-pressed="row.id === chosen ? 'true' : 'false'"
                            :disabled="row.customers === 0"
                            :title="description(row)"
                            @click="chosen = row.id === chosen ? null : row.id"
                        >
                            <span class="bar__name">{{ name(row) }}</span>
                            <span class="bar__track"><span class="bar__fill" :style="{ width: `${share(row)}%` }" /></span>
                            <span class="bar__count">{{ formatNumber(row.customers, { locale, decimals: 0 }) }}</span>
                            <MoneyText
                                v-if="currency"
                                class="bar__money"
                                :value="row.revenue"
                                :currency="currency"
                                :decimals="places"
                                :show-currency="false"
                            />
                        </button>
                    </li>
                </ul>

                <p v-if="coverage" class="coverage">
                    {{ t('segments.coverage', {
                        scored: formatNumber(coverage.customers_scored, { locale, decimals: 0 }),
                        withOrders: formatNumber(coverage.customers_with_orders, { locale, decimals: 0 }),
                    }) }}
                    <span v-if="coverage.excluded_no_convertible_revenue">
                        {{ tn('segments.excludedRevenue', coverage.excluded_no_convertible_revenue, { count: coverage.excluded_no_convertible_revenue }) }}
                    </span>
                    <span v-if="coverage.excluded_no_contact_record">
                        {{ tn('segments.excludedContact', coverage.excluded_no_contact_record, { count: coverage.excluded_no_contact_record }) }}
                    </span>
                </p>

                <p class="caveat">{{ t('segments.caveat') }}</p>

                <details class="how">
                    <summary>{{ t('segments.howDecided') }}</summary>

                    <p class="how__intro">{{ t('segments.thresholdsIntro') }}</p>
                    <p class="how__state">
                        {{ meta?.thresholds_are_default
                            ? t('segments.thresholdsDefault')
                            : t('segments.thresholdsCustom', { date: formatDate(thresholds?.updated_at, locale) }) }}
                    </p>

                    <table class="how__table">
                        <thead>
                            <tr>
                                <th scope="col">{{ t('segments.band', { score: '' }).trim() }}</th>
                                <th scope="col">{{ t('segments.recency') }}<small>{{ t('segments.recencyMeaning') }}</small></th>
                                <th scope="col">{{ t('segments.frequency') }}<small>{{ t('segments.frequencyMeaning') }}</small></th>
                                <th scope="col">{{ t('segments.monetary') }}<small>{{ currency }}</small></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in bandRows" :key="row.score">
                                <th scope="row">{{ row.score }}</th>
                                <td>{{ row.recency }}</td>
                                <td>{{ row.frequency }}</td>
                                <td>{{ row.monetary }}</td>
                            </tr>
                        </tbody>
                    </table>

                    <table class="how__table how__table--rules">
                        <thead>
                            <tr>
                                <th scope="col">{{ t('segments.segment') }}</th>
                                <th scope="col">{{ t('segments.condition') }}</th>
                                <th scope="col">{{ t('segments.description') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="rule in rules" :key="rule.id">
                                <th scope="row">{{ arabic ? rule.label_ar : rule.label }}</th>
                                <td><code>{{ arabic ? rule.condition_ar : rule.condition }}</code></td>
                                <td>{{ arabic ? rule.description_ar : rule.description }}</td>
                            </tr>
                        </tbody>
                    </table>
                </details>
            </template>
        </UiCard>

        <UiCard
            v-if="chosenSegment"
            :title="t('segments.inSegment', { segment: name(chosenSegment) })"
            :padded="false"
        >
            <DataTable
                :columns="columns"
                :rows="members"
                row-key="id"
                :row-to="(row) => `/customers/${row.id}`"
                :empty-text="t('segments.empty')"
            >
                <template #cell-name="{ row }">
                    <span class="member" dir="auto">{{ row.name }}</span>
                </template>
                <template #cell-days="{ row }">
                    {{ formatNumber(row.days_since_order, { locale, decimals: 0 }) }}
                </template>
                <template #cell-orders="{ row }">
                    {{ formatNumber(row.orders, { locale, decimals: 0 }) }}
                </template>
                <template #cell-revenue="{ row }">
                    <MoneyText :value="row.revenue" :currency="row.currency" :decimals="moneyDecimals(row.currency_decimals, places)" :show-currency="false" />
                </template>
                <template #cell-scores="{ row }">
                    <span class="scores">
                        <span>{{ row.scores.recency }}</span>
                        <span>{{ row.scores.frequency }}</span>
                        <span>{{ row.scores.monetary }}</span>
                    </span>
                </template>
            </DataTable>
        </UiCard>
    </div>
</template>

<style scoped>
.segments { display: grid; gap: var(--space-4); }
.window {
    margin: 0 0 var(--space-3);
    font-size: var(--type-0);
    color: var(--text-muted);
}
.bars__head, .bar {
    display: grid;
    grid-template-columns: minmax(8rem, 1.3fr) minmax(4rem, 1fr) 4.5rem minmax(7rem, auto);
    align-items: center;
    column-gap: var(--space-3);
}
.bars__head {
    padding: 0 var(--space-3) var(--space-2);
    border-bottom: 1px solid var(--border);
    font-size: var(--type-0);
    color: var(--text-subtle);
}
.bars__head span:nth-child(3), .bars__head span:nth-child(4) { text-align: end; }
.bars {
    list-style: none;
    margin: 0;
    padding: 0;
}
.bars li + li { border-top: 1px solid var(--border); }
.bar {
    width: 100%;
    padding: var(--space-2) var(--space-3);
    border: 0;
    background: transparent;
    font: inherit;
    color: inherit;
    text-align: start;
    cursor: pointer;
}
.bar:hover:not(:disabled) { background: var(--surface-sunken); }
.bar--chosen { background: var(--surface-sunken); }
.bar--empty { cursor: default; color: var(--text-muted); }
.bar__name {
    font-weight: 500;
    font-size: var(--type-1);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.bar__count, .bar__money {
    text-align: end;
    font-size: var(--type-1);
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
}
.bar__money { color: var(--text-muted); }
.bar__track {
    display: block;
    height: 6px;
    border-radius: var(--corner-pill);
    background: var(--surface-sunken);
    overflow: hidden;
}
.bar--chosen .bar__track { background: var(--surface); }
/* On a phone the bar goes, and the figure it draws stays whole. */
@media (max-width: 639px) {
    .bars__head, .bar { grid-template-columns: minmax(0, 1fr) auto auto; }
    .bars__head span:nth-child(2), .bar__track { display: none; }
}
.bar__fill {
    display: block;
    height: 100%;
    border-radius: var(--corner-pill);
    background: var(--brand-600);
}
.coverage {
    margin: var(--space-3) 0 0;
    font-size: var(--type-0);
    color: var(--text-muted);
}
.coverage span { display: block; }
.caveat {
    margin: var(--space-2) 0 0;
    padding-inline-start: var(--space-3);
    border-inline-start: 2px solid var(--border-strong);
    font-size: var(--type-0);
    color: var(--text-muted);
}
.how { margin-top: var(--space-3); }
.how summary {
    cursor: pointer;
    font-size: var(--type-1);
    font-weight: 500;
    color: var(--text-muted);
}
.how__intro, .how__state {
    margin: var(--space-2) 0 0;
    font-size: var(--type-0);
    color: var(--text-muted);
}
.how__table {
    width: 100%;
    margin-top: var(--space-3);
    border-collapse: collapse;
    font-size: var(--type-0);
    font-variant-numeric: tabular-nums;
}
.how__table th, .how__table td {
    padding: var(--space-2) var(--space-2);
    text-align: start;
    border-bottom: 1px solid var(--border);
}
.how__table thead th { color: var(--text-muted); font-weight: 500; }
.how__table thead small {
    display: block;
    font-weight: 400;
    font-size: var(--type-0);
    color: var(--text-subtle);
}
.how__table tbody th { font-weight: 500; }
.how__table--rules code {
    font-size: var(--type-0);
    color: var(--text-muted);
}
.member { font-weight: 500; }
.scores {
    display: inline-flex;
    gap: var(--space-1);
    font-variant-numeric: tabular-nums;
}
.scores span {
    min-width: 20px;
    padding: var(--space-1) 0;
    text-align: center;
    border-radius: var(--corner-mark);
    background: var(--surface-sunken);
    font-size: var(--type-0);
    font-weight: 500;
}
</style>
