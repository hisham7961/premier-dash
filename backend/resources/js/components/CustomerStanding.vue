<script setup>
/*
 * Where one customer stands, and how they settle.
 *
 * Both halves show their working. The segment carries the rule that produced it and the three
 * measurements behind the scores, so "At risk" is an argument rather than a verdict. The
 * settlement history carries the caveat the server sends in both languages, because the one
 * thing this panel must never become is a credit rating.
 *
 * A delay is written as a word and a direction, never as a colour alone: "12 days late" with
 * an arrow reads the same to someone colour-blind and in a printed export.
 */
import { computed } from 'vue';
import UiCard from './UiCard.vue';
import SheetPart from './layout/SheetPart.vue';
import MoneyText from './MoneyText.vue';
import { moneyDecimals } from '../lib/money.js';
import { useI18n } from '../i18n/index.js';
import { formatDate, formatNumber } from '../lib/format.js';
import DirectionMark from './ui/DirectionMark.vue';

const props = defineProps({
    /*
     * Where this stands inside a record's sheet rather than on a page of its own: its two parts are then ruled off by
     * a hairline like every other part of the sheet, instead of being two boxes inside a box.
     */
    bare: { type: Boolean, default: false },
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
            label: t('segments.recency'),
            value: tn('payment.days', evidence.value.days_since_order, {
                count: formatNumber(evidence.value.days_since_order, { locale: locale.value, decimals: 0 }),
            }),
            score: props.segment.scores.recency,
            band: evidence.value.recency_band,
        },
        {
            key: 'frequency',
            label: t('segments.frequency'),
            value: formatNumber(evidence.value.orders, { locale: locale.value, decimals: 0 }),
            score: props.segment.scores.frequency,
            band: evidence.value.frequency_band,
        },
        {
            key: 'monetary',
            label: t('segments.monetary'),
            value: null,
            money: {
                value: evidence.value.revenue,
                currency: evidence.value.currency,
                // The evidence states the precision of the currency it folded into.
                currency_decimals: evidence.value.currency_decimals,
            },
            score: props.segment.scores.monetary,
            band: evidence.value.monetary_band,
        },
    ];
});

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

    if (value === 0) return { direction: null, text: t('payment.sameDay'), tone: 'neutral' };
    if (value < 0) return { direction: 'up', text: t('payment.daysEarly', { count: size }), tone: 'positive' };

    return { direction: 'down', text: t('payment.daysLate', { count: size }), tone: 'negative' };
}

const average = computed(() => delay(props.behaviour?.average_days));
const median = computed(() => delay(props.behaviour?.median_days));
const best = computed(() => delay(props.behaviour?.best_days));
const worst = computed(() => delay(props.behaviour?.worst_days));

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
    <component :is="bare ? 'template' : 'div'" class="standing">
        <component :is="bare ? SheetPart : UiCard" v-if="segment" :title="t('segments.standing')">
            <template v-if="segment.state === 'ok'">
                <p class="standing__name">{{ arabic ? segment.segment_label_ar : segment.segment_label }}</p>
                <p class="standing__rule">
                    <code>{{ arabic ? segment.rule_ar : segment.rule }}</code>
                </p>

                <dl class="standing__facts">
                    <div v-for="fact in facts" :key="fact.key">
                        <dt>{{ fact.label }}</dt>
                        <dd>
                            <!-- The one figure on this card with no column to name its
                                 currency, so it carries its own. -->
                            <MoneyText
                                v-if="fact.money"
                                :value="fact.money.value"
                                :currency="fact.money.currency"
                                :decimals="moneyDecimals(fact.money.currency_decimals)"
                            />
                            <span v-else>{{ fact.value }}</span>
                            <small>{{ t('segments.band', { score: fact.score }) }}</small>
                            <small>{{ bandText(fact.band) }}</small>
                        </dd>
                    </div>
                </dl>

                <p class="standing__window">
                    {{ t('segments.windowNote', {
                        start: formatDate(segment.window.start, locale),
                        end: formatDate(segment.window.end, locale),
                    }) }}
                </p>
                <p class="standing__caveat">{{ t('segments.caveat') }}</p>
            </template>

            <p v-else-if="segment.state === 'no_orders_in_window'" class="standing__none">
                {{ t('segments.noOrders') }}
            </p>
            <p v-else-if="segment.state === 'revenue_unavailable'" class="standing__none">
                {{ t('segments.revenueUnavailable') }}
            </p>
        </component>

        <component :is="bare ? SheetPart : UiCard" v-if="behaviour" :title="t('payment.title')">
            <p v-if="behaviour.state === 'unavailable'" class="standing__none">
                {{ t('payment.notPermitted') }}
            </p>

            <template v-else-if="behaviour.invoices_measured > 0">
                <p v-if="behaviour.sufficient" class="standing__headline" :class="`standing__headline--${average.tone}`">
                    <DirectionMark v-if="average.direction" :direction="average.direction" /> {{ average.text }}
                </p>
                <p v-else class="standing__none">
                    {{ t('payment.insufficient', { minimum: behaviour.minimum_invoices }) }}
                </p>

                <p class="standing__from">
                    {{ tn('payment.measured', behaviour.invoices_measured, {
                        count: formatNumber(behaviour.invoices_measured, { locale, decimals: 0 }),
                    }) }}
                </p>

                <dl class="standing__facts">
                    <div v-if="behaviour.sufficient">
                        <dt>{{ t('payment.medianDays') }}</dt>
                        <dd><span>{{ median.text }}</span></dd>
                    </div>
                    <div>
                        <dt>{{ t('payment.bestDays') }}</dt>
                        <dd><span>{{ best.text }}</span></dd>
                    </div>
                    <div>
                        <dt>{{ t('payment.worstDays') }}</dt>
                        <dd><span>{{ worst.text }}</span></dd>
                    </div>
                    <div>
                        <dt>{{ t('payment.onTime') }}</dt>
                        <dd>
                            <span>{{ formatNumber(behaviour.on_time, { locale, decimals: 0 }) }}</span>
                            <small>{{ t('payment.late') }} {{ formatNumber(behaviour.late, { locale, decimals: 0 }) }}</small>
                        </dd>
                    </div>
                </dl>
            </template>

            <p v-else class="standing__none">{{ t('payment.nothingMeasured') }}</p>

            <ul v-if="unmeasured.length" class="standing__gaps">
                <li v-for="line in unmeasured" :key="line">{{ line }}</li>
            </ul>

            <p v-if="behaviour.state !== 'unavailable'" class="standing__caveat">
                {{ arabic ? behaviour.caveat_ar : behaviour.caveat }}
            </p>
            <p v-if="rangeNote" class="standing__caveat">{{ rangeNote }}</p>
        </component>
    </component>
</template>

<style scoped>
.standing {
    display: grid;
    gap: var(--space-4);
    grid-template-columns: repeat(auto-fit, minmax(19rem, 1fr));
}
.standing__name {
    margin: 0;
    font-size: var(--type-4);
    font-weight: 500;
}
.standing__rule { margin: var(--space-1) 0 0; }
.standing__rule code {
    font-size: var(--type-0);
    color: var(--text-muted);
}
.standing__headline {
    margin: 0;
    font-size: var(--type-4);
    font-weight: 500;
    font-variant-numeric: tabular-nums;
}
.standing__headline--negative { color: var(--danger-text); }
.standing__headline--positive { color: var(--positive-text); }
.standing__from {
    margin: var(--space-1) 0 0;
    font-size: var(--type-0);
    color: var(--text-muted);
}
.standing__facts {
    display: grid;
    gap: var(--space-2) var(--space-4);
    grid-template-columns: repeat(auto-fit, minmax(8rem, 1fr));
    margin: var(--space-3) 0 0;
}
.standing__facts dt {
    font-size: var(--type-0);
    color: var(--text-muted);
}
.standing__facts dd {
    margin: var(--space-1) 0 0;
    font-size: var(--type-2);
    font-weight: 500;
    font-variant-numeric: tabular-nums;
}
.standing__facts small {
    display: block;
    font-size: var(--type-0);
    font-weight: 400;
    color: var(--text-subtle);
}
.standing__window, .standing__none {
    margin: var(--space-3) 0 0;
    font-size: var(--type-0);
    color: var(--text-muted);
}
.standing__gaps {
    margin: var(--space-3) 0 0;
    padding-inline-start: var(--space-4);
    font-size: var(--type-0);
    color: var(--text-muted);
}
.standing__caveat {
    margin: var(--space-3) 0 0;
    padding-inline-start: var(--space-3);
    border-inline-start: 2px solid var(--border-strong);
    font-size: var(--type-0);
    color: var(--text-muted);
}
</style>
