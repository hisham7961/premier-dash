<script setup>
/*
 * Where one customer stands, and how they settle.
 *
 * Both halves show their working. The segment carries the rule that produced it and the three
 * measurements behind the scores, so "At risk" is an argument rather than a verdict. The
 * settlement history carries the caveat the server sends in both languages, because the one
 * thing this panel must never become is a credit rating.
 *
 * The days are drawn from the due date: what was settled before it runs one way and what was settled after it the other.
 * Each carries its words, "12 days after the due date", so nothing rests on a colour. A score is a bar out of five with
 * the measurement it was given for beside it.
 */
import { computed } from 'vue';
import Bars from './charts/Bars.vue';
import NoteLine from './ui/NoteLine.vue';
import Tile from './layout/Tile.vue';
import MoneyText from './MoneyText.vue';
import { moneyDecimals } from '../lib/money.js';
import { useI18n } from '../i18n/index.js';
import { formatDate, formatNumber } from '../lib/format.js';
import { inOneLine } from '../lib/bilingual.js';

const props = defineProps({
    segment: { type: Object, default: null },
    behaviour: { type: Object, default: null },
    /*
     * That these figures do not follow the period pill, in the reader's language.
     *
     * `PaymentBehaviour::settlements()` carries no date predicate: it measures every settled
     * invoice in the mirror, because a habit of paying late is not a fact about a month. The
     * panel immediately above this one prints its own window out loud, which invited a reader
     * to take this one as following the pill.
     */
    rangeNote: { type: String, default: null },
});

const { t, tn, locale } = useI18n();
const arabic = computed(() => locale.value === 'ar');

const evidence = computed(() => props.segment?.evidence ?? null);

const facts = computed(() => {
    if (!evidence.value) return [];

    return [
        {
            key: 'recency',
            name: t('segments.recency'),
            text: tn('payment.days', evidence.value.days_since_order, {
                count: formatNumber(evidence.value.days_since_order, { locale: locale.value, decimals: 0 }),
            }),
            value: props.segment.scores.recency,
            band: evidence.value.recency_band,
        },
        {
            key: 'frequency',
            name: t('segments.frequency'),
            text: formatNumber(evidence.value.orders, { locale: locale.value, decimals: 0 }),
            value: props.segment.scores.frequency,
            band: evidence.value.frequency_band,
        },
        {
            key: 'monetary',
            name: t('segments.monetary'),
            money: {
                value: evidence.value.revenue,
                currency: evidence.value.currency,
                // The evidence states the precision of the currency it folded into.
                currency_decimals: evidence.value.currency_decimals,
            },
            value: props.segment.scores.monetary,
            band: evidence.value.monetary_band,
        },
    ];
});

/** Why it was given that score: the band the measurement falls in. */
const noteOf = (fact) => inOneLine([t('segments.band', { score: fact.value }), bandText(fact.band)], locale.value);

const buyingNotes = computed(() => [
    t('segments.windowNote', { start: formatDate(props.segment.window?.start, locale.value), end: formatDate(props.segment.window?.end, locale.value) }),
    t('segments.caveat'),
]);
const payingNotes = computed(() => [props.rangeNote, arabic.value ? props.behaviour?.caveat_ar : props.behaviour?.caveat]);

function bandText(bounds) {
    if (!bounds) return '—';
    const from = bounds.from === null ? null : formatNumber(bounds.from, { locale: locale.value, decimals: 0 });
    const to = bounds.to === null ? null : formatNumber(bounds.to, { locale: locale.value, decimals: 0 });

    if (from === null || (bounds.from === '0' && !bounds.from_exclusive)) return t('segments.bandUpTo', { to });
    if (to === null) return bounds.from_exclusive ? t('segments.bandOver', { from }) : t('segments.bandFrom', { from });

    return t(bounds.from_exclusive ? 'segments.bandBetweenExclusive' : 'segments.bandBetween', { from, to });
}

/** A signed day count as a direction, a word and a figure. */
function delay(days) {
    if (days === null || days === undefined) return null;
    const value = Number(days);
    const size = formatNumber(Math.abs(value).toFixed(Number.isInteger(value) ? 0 : 1), {
        locale: locale.value,
        decimals: Number.isInteger(value) ? 0 : 1,
    });

    if (value === 0) return t('payment.sameDay');

    return t(value < 0 ? 'payment.daysEarly' : 'payment.daysLate', { count: size });
}

/** From the due date: the earliest, the middle and the latest of them. The middle is left out below the server's least. */
const days = computed(() => {
    const told = props.behaviour;
    if (!(told?.invoices_measured > 0)) return [];

    return [
        { key: 'best', name: t('payment.bestDays'), value: told.best_days },
        told.sufficient ? { key: 'median', name: t('payment.medianDays'), value: told.median_days } : null,
        { key: 'worst', name: t('payment.worstDays'), value: told.worst_days },
    ].filter((one) => one && one.value !== null && one.value !== undefined).map((one) => ({ ...one, value: String(one.value) }));
});
const whole = (value) => formatNumber(value, { locale: locale.value, decimals: 0 });

/* Only the reasons that actually occurred, so the panel does not list four zeroes. */
const unmeasured = computed(() => {
    const rows = props.behaviour?.unmeasured ?? {};

    return [
        ['still_open', 'payment.stillOpen'],
        ['no_due_date', 'payment.noDueDate'],
        ['settled_without_payment', 'payment.settledWithoutPayment'],
        ['no_reconciliation_in_mirror', 'payment.noReconciliation'],
    ]
        .filter(([key]) => Number(rows[key] ?? 0) > 0)
        .map(([key, dictionary]) => tn(dictionary, Number(rows[key]), {
            count: formatNumber(rows[key], { locale: locale.value, decimals: 0 }),
        }));
});
</script>

<template>
    <Tile v-if="behaviour" :title="t('payment.title')" :wide="7" class="standing">
        <p v-if="behaviour.state === 'unavailable'" class="standing__none">{{ t('payment.notPermitted') }}</p>

        <template v-else-if="behaviour.invoices_measured > 0">
            <p v-if="behaviour.sufficient" class="standing__says">{{ delay(behaviour.average_days) }}</p>
            <p v-else class="standing__none">{{ t('payment.insufficient', { minimum: behaviour.minimum_invoices }) }}</p>
            <p class="standing__from">{{ behaviour.sufficient ? `${t('payment.averageDays')} ` : '' }}{{ tn('payment.measured', behaviour.invoices_measured, { count: whole(behaviour.invoices_measured) }) }}</p>

            <Bars class="standing__drawn" :items="days" :label="t('payment.fromDue')" :write="delay" kind="number" plain bare />

            <dl class="standing__facts">
                <div><dt>{{ t('payment.onTime') }}</dt><dd class="figures">{{ whole(behaviour.on_time) }}</dd></div>
                <div><dt>{{ t('payment.late') }}</dt><dd class="figures">{{ whole(behaviour.late) }}</dd></div>
            </dl>
        </template>

        <p v-else class="standing__none">{{ t('payment.nothingMeasured') }}</p>

        <p v-if="unmeasured.length" class="standing__gaps">{{ unmeasured.join(locale === 'ar' ? '، ' : ', ') }}</p>
        <NoteLine v-if="behaviour.state !== 'unavailable'" class="standing__notes" :notes="payingNotes" />
    </Tile>

    <Tile v-if="segment" :title="t('segments.standing')" :wide="5" class="standing">
        <template v-if="segment.state === 'ok'">
            <p class="standing__says">{{ arabic ? segment.segment_label_ar : segment.segment_label }}</p>
            <p class="standing__from">{{ arabic ? segment.rule_ar : segment.rule }}</p>

            <Bars class="standing__drawn" :items="facts" :most="5" :label="t('segments.scores')" kind="number" bare>
                <template #figure="{ item }">
                    <!-- The one figure of the tile with no heading to name its currency, so it carries its own. -->
                    <MoneyText v-if="item.money" :value="item.money.value" :currency="item.money.currency" :decimals="moneyDecimals(item.money.currency_decimals)" />
                    <template v-else>{{ item.text }}</template>
                </template>
                <template #note="{ item }"><bdi>{{ noteOf(item) }}</bdi></template>
            </Bars>

            <NoteLine class="standing__notes" :notes="buyingNotes" />
        </template>

        <p v-else-if="segment.state === 'no_orders_in_window'" class="standing__none">{{ t('segments.noOrders') }}</p>
        <p v-else-if="segment.state === 'revenue_unavailable'" class="standing__none">{{ t('segments.revenueUnavailable') }}</p>
    </Tile>
</template>

<style scoped>
.standing__says { margin: 0; font-size: var(--type-4); font-weight: 400; line-height: var(--leading-head); }
.standing__from, .standing__gaps { margin: var(--space-1) 0 0; color: var(--text-3); font-size: var(--type-1); }
.standing__drawn { margin-block-start: var(--space-4); }
.standing__facts { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-6); margin: var(--space-3) 0 0; font-size: var(--type-1); }
.standing__facts > div { display: flex; align-items: baseline; gap: var(--space-2); }
.standing__facts dt { color: var(--text-3); }
.standing__facts dd { margin: 0; font-weight: var(--weight-word); }
.standing__none { margin: 0; color: var(--text-2); font-size: var(--type-1); line-height: var(--leading-body); }
.standing__notes { margin-block-start: var(--space-3); }
</style>
