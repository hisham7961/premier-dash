<script setup>
/*
 * Money on screen. Always prints the currency code next to the figure — never a bare
 * number — because this business reports in KWD while trading in AED, SAR, OMR and USD,
 * and a number without its currency is a guess waiting to be made.
 *
 * An unavailable metric prints its reason, not a zero.
 */
import { computed } from 'vue';
import EstimateMark from './EstimateMark.vue';
import { decimalsOf, formatDecimal } from '../lib/money.js';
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
    /** `positive`, `danger` or `neutral` where somebody else has judged the amount: its own sign then colours nothing. */
    tone: { type: String, default: null },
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
const coloured = computed(() => props.tone ?? (String(amount.value ?? '').trim().startsWith('-') ? 'danger' : 'neutral'));
</script>

<template>
    <span v-if="available" class="money" :class="`money--${coloured}`">
        <span class="money__figure num">
            <span class="money__value">{{ text }}</span>
            <span v-if="showCurrency && code" class="money__code">{{ code }}</span>
        </span>
        <!-- An estimate is shown, never hidden, and never without saying so. -->
        <EstimateMark :metric="metric" />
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
.money--danger {
    color: var(--danger-text);
}
.money--positive {
    color: var(--positive-text);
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
