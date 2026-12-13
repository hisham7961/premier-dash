<script setup>
/*
 * Money on screen. Always prints the currency code next to the figure — never a bare
 * number — because this business reports in KWD while trading in AED, SAR, OMR and USD,
 * and a number without its currency is a guess waiting to be made.
 *
 * An unavailable metric prints its reason, not a zero.
 */
import { computed } from 'vue';
import { formatDecimal } from '../lib/money.js';
import { isAvailable, unavailableText } from '../lib/metric.js';
import { useI18n } from '../i18n/index.js';

const props = defineProps({
    metric: { type: Object, default: null },
    /** Or pass the parts directly, for amounts that are not Metric-shaped. */
    value: { type: [String, Number], default: null },
    currency: { type: String, default: null },
    decimals: { type: Number, default: null },
    compact: { type: Boolean, default: false },
    signed: { type: Boolean, default: false },
    showCurrency: { type: Boolean, default: true },
});

const { t, locale } = useI18n();

const available = computed(() => (props.metric ? isAvailable(props.metric) : props.value !== null && props.value !== ''));
const amount = computed(() => props.metric?.value ?? props.value);
const code = computed(() => props.currency ?? props.metric?.currency ?? null);
const places = computed(() => props.decimals ?? props.metric?.decimals ?? 2);

const text = computed(() =>
    formatDecimal(amount.value, {
        decimals: places.value,
        locale: locale.value,
        compact: props.compact,
        signed: props.signed,
    }),
);

const reason = computed(() => unavailableText(props.metric, t, locale.value));
</script>

<template>
    <span v-if="available" class="money num">
        <span class="money__value">{{ text }}</span>
        <span v-if="showCurrency && code" class="money__code">{{ code }}</span>
    </span>
    <span v-else class="money money--unavailable" :title="reason">{{ reason }}</span>
</template>

<style scoped>
.money {
    display: inline-flex;
    direction: ltr;
    unicode-bidi: isolate;
    align-items: baseline;
    gap: 5px;
    white-space: nowrap;
}
.money__code {
    font-size: 0.72em;
    font-weight: 600;
    color: var(--text-muted);
    letter-spacing: 0.02em;
}
.money--unavailable {
    color: var(--text-subtle);
    font-size: 0.78em;
    font-weight: 500;
    white-space: normal;
}
</style>
