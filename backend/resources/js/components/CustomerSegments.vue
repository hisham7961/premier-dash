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
 * What leads is how many customers there are in each, and beside it the segments that want somebody: the ones who used to
 * buy and stopped. Pressing a segment puts its customers under the drawing, and until one is pressed they are the first
 * of those that want somebody.
 *
 * The thresholds and the full rule table are one disclosure away, not on a settings page.
 * A label like "At risk" with no visible rule is an opinion; the same label beside
 * "R 1–2 and F 3–5" is an argument the owner can disagree with.
 */
import { computed, ref } from 'vue';
import Bars from './charts/Bars.vue';
import LeadArea from './layout/LeadArea.vue';
import OpenableLink from './legal/OpenableLink.vue';
import NeedsYou from './layout/NeedsYou.vue';
import Sheet from './layout/Sheet.vue';
import SheetPart from './layout/SheetPart.vue';
import NoteLine from './ui/NoteLine.vue';
import UiButton from './UiButton.vue';
import DataTable from './DataTable.vue';
import StateBlock from './StateBlock.vue';
import FigureText from './ui/FigureText.vue';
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

function name(row) {
    return arabic.value ? row.label_ar : row.label;
}

function description(row) {
    return arabic.value ? row.description_ar : row.description;
}

/** In the order they should be taken: the best who went quiet, those who used to order often, those who are getting old. */
const WANTED = ['cannot_lose', 'at_risk', 'needs_attention'];
const wanted = computed(() => WANTED.map((id) => segments.value.find((row) => row.id === id)).filter((row) => row?.customers > 0));
const waiting = computed(() => wanted.value.map((row) => ({
    key: row.id,
    kind: name(row),
    figure: { metric: { state: 'ok', value: String(row.customers) }, kind: 'count' },
    title: description(row),
})));

/** Which segment's customers stand under the drawing: the one that was pressed, or the first that wants somebody. */
const pressed = ref(null);
const chosen = computed(() => pressed.value ?? wanted.value[0]?.id ?? segments.value.find((row) => row.customers > 0)?.id ?? null);
const over = ref(null);
/** The bar a finger is over. The one that was chosen is told by its word, and takes no colour from the others. */
const at = computed({ get: () => over.value, set: (key) => { over.value = key; } });

const bars = computed(() => segments.value.map((row) => ({ key: row.id, name: name(row), value: String(row.customers), row })));
const scored = computed(() => (coverage.value ? { state: 'ok', value: String(coverage.value.customers_scored) } : null));
const period = computed(() => (props.data?.window ? `${formatDate(props.data.window.start, locale.value)} \u2013 ${formatDate(props.data.window.end, locale.value)}` : null));
const notes = computed(() => [
    t('segments.notPeriod'),
    t('segments.caveat'),
    coverage.value ? t('segments.coverage', { scored: whole(coverage.value.customers_scored), withOrders: whole(coverage.value.customers_with_orders) }) : null,
    coverage.value?.excluded_no_convertible_revenue ? tn('segments.excludedRevenue', coverage.value.excluded_no_convertible_revenue, { count: whole(coverage.value.excluded_no_convertible_revenue) }) : null,
    coverage.value?.excluded_no_contact_record ? tn('segments.excludedContact', coverage.value.excluded_no_contact_record, { count: whole(coverage.value.excluded_no_contact_record) }) : null,
]);
const whole = (value) => formatNumber(value, { locale: locale.value, decimals: 0 });

const members = computed(() => {
    if (!chosen.value) return [];
    return (props.data?.customers ?? []).filter((row) => row.segment === chosen.value);
});

const quietest = (id) => (props.data?.customers ?? []).filter((row) => row.segment === id).sort((a, b) => b.days_since_order - a.days_since_order).slice(0, 3);

const chosenSegment = computed(() => segments.value.find((row) => row.id === chosen.value) ?? null);

const SCORES = ['recency', 'frequency', 'monetary'];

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
    // Each score stands with its own name, so that the order they are read in says nothing by itself.
    { key: 'scores', label: t('segments.scoresColumn'), numeric: true },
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

/* How a segment is decided: five scores in three measures, and the rules read from the top. */
const scoreColumns = computed(() => [
    { key: 'score', label: t('segments.band', { score: '' }).trim(), primary: true },
    { key: 'recency', label: `${t('segments.recency')} (${t('segments.recencyMeaning')})` },
    { key: 'frequency', label: `${t('segments.frequency')} (${t('segments.frequencyMeaning')})` },
    { key: 'monetary', label: currency.value ? t('app.inCurrency', { label: t('segments.monetary'), currency: currency.value }) : t('segments.monetary') },
]);
const ruleColumns = computed(() => [
    { key: 'label', label: t('segments.segment'), primary: true },
    { key: 'condition', label: t('segments.condition') },
    { key: 'description', label: t('segments.description'), prose: true },
]);
const ruleRows = computed(() => rules.value.map((rule) => ({
    id: rule.id,
    label: arabic.value ? rule.label_ar : rule.label,
    condition: arabic.value ? rule.condition_ar : rule.condition,
    description: description(rule),
})));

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
        <StateBlock v-if="loading && !segments.length" state="loading" page :rows="6" />
        <StateBlock v-else-if="blockedState" :state="blockedState" page @retry="$emit('retry')" />
        <StateBlock v-else-if="data?.state === 'unavailable'" state="empty" page :title="t('segments.notPermitted')" />
        <StateBlock v-else-if="!coverage?.customers_with_orders" state="empty" page :title="t('segments.empty')" />

        <template v-else>
            <LeadArea :label="t('segments.scored')" :period="period" :metric="scored" kind="count">
                <Bars v-model:at="at" :items="bars" :label="t('segments.distribution')" kind="number" bare>
                    <template #name="{ item }">
                        <button v-if="item.row.customers > 0" type="button" class="pick" :aria-pressed="item.key === chosen ? 'true' : 'false'" :title="description(item.row)" @click="pressed = item.key" @focus="over = item.key" @blur="over = null">{{ item.name }}</button>
                        <span v-else class="pick--none" :title="description(item.row)">{{ item.name }}</span>
                    </template>
                    <template #figure="{ item }">
                        <span class="sized"><span class="num">{{ whole(item.row.customers) }}</span><FigureText v-if="currency" class="sized__money" :value="item.row.revenue" :currency="currency" :decimals="places" /></span>
                    </template>
                </Bars>
                <NoteLine :notes="notes" />
                <template #beside>
                    <NeedsYou :title="t('finance.needsYou')" :items="waiting" :nothing="t('segments.nothingWaits')">
                        <template #first="{ item }">
                            <!-- They are named here, the longest quiet first: with few of them nothing has to be opened to know who. -->
                            <ul class="quietest">
                                <li v-for="one in quietest(item.key)" :key="one.id"><OpenableLink :to="`/customers/${one.id}`" class="quietest__name"><bdi>{{ one.name }}</bdi></OpenableLink><span>{{ t('segments.daysSince') }} <b class="num">{{ whole(one.days_since_order) }}</b></span></li>
                            </ul>
                        </template>
                        <template #acts="{ item }"><UiButton variant="primary" size="sm" @click="pressed = item.key">{{ t('segments.showThem') }}</UiButton></template>
                    </NeedsYou>
                </template>
            </LeadArea>

            <Sheet v-if="chosenSegment" :title="t('segments.inSegment', { segment: name(chosenSegment) })" :notes="[description(chosenSegment)]">
                <SheetPart flush>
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
                    <FigureText :value="row.revenue" :currency="row.currency" :decimals="moneyDecimals(row.currency_decimals, places)" :show-currency="false" />
                </template>
                <template #cell-scores="{ row }">
                    <span class="scores"><span v-for="of in SCORES" :key="of"><small>{{ t(`segments.${of}`) }}</small>{{ ' ' }}<b class="num">{{ whole(row.scores[of]) }}</b></span></span>
                </template>
            </DataTable>
                </SheetPart>
                <SheetPart>
                    <details class="how">
                        <summary>{{ t('segments.howDecided') }}</summary>
                        <p class="how__intro">{{ t('segments.thresholdsIntro') }}
                            {{ meta?.thresholds_are_default ? t('segments.thresholdsDefault') : t('segments.thresholdsCustom', { date: formatDate(thresholds?.updated_at, locale) }) }}.</p>
                        <DataTable :columns="scoreColumns" :rows="bandRows" row-key="score" />
                        <DataTable :columns="ruleColumns" :rows="ruleRows" />
                    </details>
                </SheetPart>
            </Sheet>
        </template>
    </div>
</template>

<style scoped>
/* What is noted here is read whole. */
:deep(.note__lines) { white-space: normal; }
.segments { display: grid; gap: var(--space-4); min-width: 0; }
/* What wants somebody ends on the line of the drawing beside it, and its figure is as large as that room. */
.segments :deep(.gripping__beside > .needs) { flex: 1 1 auto; }
.segments :deep(.needs__rest) { flex: 0.7 1 auto; display: flex; flex-direction: column; padding-block: var(--space-3); }
.quietest { display: grid; gap: var(--space-2); margin: var(--space-4) 0; padding: var(--space-3) 0 0; border-block-start: 1px solid currentcolor; list-style: none; font-size: var(--type-1); }
.quietest li { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 0 var(--space-3); }
.quietest__name { color: inherit; font-weight: var(--weight-name); text-underline-offset: 4px; }
/* What waits after it has the same figure over the same kind of sentence, at the ends of its own piece. */
.segments :deep(.needs__others) { flex: 1; display: flex; flex-direction: column; }
.segments :deep(.needs__others li) { flex: 1; display: flex; flex-direction: column; justify-content: space-between; }
.segments :deep(.needs__rowFigure) { font-size: var(--figure-large); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.segments :deep(.needs__row) { align-items: flex-start; }
/* One of them is always chosen, so the others keep their words and only their bars step back. */
.segments :deep(.bars__row.is-away) { opacity: 1; }
.segments :deep(.bars__row.is-away .bars__bar) { opacity: 0.5; }
.segments :deep(.needs__figure) { font-size: var(--figure-great); line-height: var(--leading-tight); }
.pick { min-block-size: 32px; padding: 0; border: 0; background: none; color: var(--text); font: inherit; text-align: start; text-decoration: underline; text-decoration-color: var(--edge); text-underline-offset: 4px; cursor: pointer; }
.pick[aria-pressed='true'] { font-weight: var(--weight-word); text-decoration-color: currentColor; }
.pick:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: 2px; border-radius: var(--corner-mark); }
.pick--none { color: var(--text-3); }
/* How many, and beside it what they ordered: each read down by itself. */
.sized { display: grid; grid-template-columns: 3rem minmax(0, 1fr); align-items: baseline; column-gap: var(--space-4); }
.sized__money { justify-content: flex-start; color: var(--text-2); font-weight: 400; }
.member { font-weight: var(--weight-word); }
.scores { display: inline-flex; gap: var(--space-4); white-space: nowrap; }
.scores small { font-size: var(--type-0); color: var(--text-3); }
.how summary { min-block-size: 44px; align-content: center; color: var(--text-2); cursor: pointer; }
.how summary:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: 2px; border-radius: var(--corner-mark); }
.how__intro { margin: 0 0 var(--space-4); color: var(--text-2); font-size: var(--type-1); max-width: 44rem; }
</style>
