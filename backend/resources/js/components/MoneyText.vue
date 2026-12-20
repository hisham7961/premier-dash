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
import { isAvailable, isEstimate, unavailableText } from '../lib/metric.js';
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
const estimated = computed(() => isEstimate(props.metric));
const basis = computed(() => {
    const code = props.metric?.basis;
    if (!code) return t('metric.estimateNote');

    /*
     * The server sends either a short code the dictionary names, or the sentence itself in
     * both languages. A code has no spaces in it, which is the whole distinction.
     */
    if (/\s/.test(code)) {
        return (locale.value === 'ar' ? props.metric.basis_ar : code) || code;
    }

    return t(`metric.basis.${code}`, {}, t('metric.estimateNote'));
});
</script>

<template>
    <span v-if="available" class="money num" :class="{ 'money--negative': negative }">
        <span class="money__value">{{ text }}</span>
        <span v-if="showCurrency && code" class="money__code">{{ code }}</span>
        <abbr v-if="estimated" class="money__estimate" :title="basis">{{ t('metric.estimate') }}</abbr>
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
    /*
     * The numeral and its currency code stay together — breaking "1,234.567" from "KWD" is
     * how a figure becomes two — but the estimate badge is prose and may wrap.
     *
     * Bound into the same nowrap run it was, so the badge's width counted towards the
     * element's min-content width and no ancestor could shrink the track. /dashboards slid
     * 54 px sideways in English and 5 px in Arabic on a 390 px phone, and the page-level
     * scroll was the whole document, not the card.
     */
    flex-wrap: wrap;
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
    font-size: 0.68em;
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
