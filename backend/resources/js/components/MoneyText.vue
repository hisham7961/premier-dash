<script setup>
/*
 * Money on screen. Always prints the currency code next to the figure — never a bare
 * number — because this business reports in KWD while trading in AED, SAR, OMR and USD,
 * and a number without its currency is a guess waiting to be made.
 *
 * An unavailable metric prints its reason, not a zero.
 */
import { computed } from 'vue';
import { decimalsOf, formatDecimal } from '../lib/money.js';
import { basisText, isAvailable, isEstimate, unavailableText } from '../lib/metric.js';
import { figuresAreSupposed } from '../composables/useEstimates.js';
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
/*
 * What the caller said, then what the metric said, then the figure's own scale. The last
 * step is what keeps a plain `value` honest: without it every amount passed outside a Metric
 * printed two decimals, so a KWD total lost its fils and read as a different figure.
 */
const places = computed(() => props.decimals ?? props.metric?.decimals ?? decimalsOf(amount.value));

const text = computed(() =>
    formatDecimal(amount.value, {
        decimals: places.value,
        locale: locale.value,
        compact: props.compact,
        signed: props.signed,
    }),
);

const reason = computed(() => unavailableText(props.metric, t, locale.value));

/*
 * A negative amount is coloured as well as signed. On a dense row a minus sign is one glyph
 * wide and easy to read past — a credit note sitting among debits looks like a debit — and
 * colour alone would fail a reader who cannot see it, so the sign stays and the colour is
 * added to it.
 */
const negative = computed(() => available.value && String(amount.value ?? '').trim().startsWith('-'));

/*
 * An estimate is shown, never hidden — and never without saying so. The basis the server
 * states is the title, so hovering says what the estimate was built from.
 */
const saidAlready = figuresAreSupposed();
const estimated = computed(() => !saidAlready && isEstimate(props.metric));
const basis = computed(() => basisText(props.metric, t, locale.value));
</script>

<template>
    <span v-if="available" class="money" :class="{ 'money--negative': negative }">
        <span class="money__figure num">
            <span class="money__value">{{ text }}</span>
            <span v-if="showCurrency && code" class="money__code">{{ code }}</span>
        </span>
        <abbr v-if="estimated" class="money__estimate" :title="basis">{{ t('metric.estimate') }}</abbr>
    </span>
    <span v-else class="money money--unavailable" :title="reason">{{ reason }}</span>
</template>

<style scoped>
/*
 * The figure is one left-to-right run whatever language is around it. The badge is a word of the
 * page's own language, so it follows the figure in the direction the page is read.
 *
 * The digits never break. The code and the badge may drop beneath them where there is no room for
 * all three: bound into one unbreakable run, the badge's width once pushed a whole page 54 px
 * sideways on a 390 px phone.
 */
.money,
.money__figure {
    display: inline-flex;
    flex-wrap: wrap;
    align-items: baseline;
    gap: 5px;
    white-space: nowrap;
}
.money--negative {
    color: var(--danger-text);
}
.money__code {
    font-size: 0.72em;
    font-weight: 600;
    color: var(--text-muted);
    letter-spacing: 0.02em;
}
.money__estimate {
    /* A label beside the figure and never part of it, however large the figure is set. */
    font-size: clamp(11px, 0.68em, 13px);
    font-weight: 600;
    text-transform: none;
    text-decoration: none;
    letter-spacing: 0.02em;
    color: var(--text-muted);
    border: 1px solid var(--border);
    border-radius: 999px;
    padding: 1px 6px;
    cursor: help;
}
.money--unavailable {
    color: var(--text-subtle);
    font-size: 0.78em;
    font-weight: 500;
    white-space: normal;
}
</style>
