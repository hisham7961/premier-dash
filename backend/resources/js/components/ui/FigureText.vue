<script setup>
/*
 * The one way a figure is written: an amount with its currency, a count, a quantity or a percentage.
 *
 *     <FigureText :metric="cash" />                       money out of an answer of the server
 *     <FigureText value="1234.500" currency="KWD" />      the parts by themselves
 *     <FigureText :metric="margin" kind="percent" />
 *
 * Only the run of digits is isolated and left to right, never the block it stands in, so what follows it goes the way of the
 * page. In a table the decimal points of a column stand on one line in both languages, whatever the currencies: the places a
 * currency does not have are kept free, the code has a width of its own, and the mark of an estimate stands before the digits.
 *
 * Two bounds where that is all that is known, and words where nothing is: never nought.
 */
import { computed } from 'vue';
import EstimateMark from '../EstimateMark.vue';
import { isolate } from '../figureText.js';
import { formatNumber, quantityDecimals } from '../../lib/format.js';
import { decimalsOf, formatDecimal, formatPercent } from '../../lib/money.js';
import { isAvailable, isRange, rangeOf, unavailableText } from '../../lib/metric.js';
import { useRunningFigure } from '../../composables/useRunningFigure.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    metric: { type: Object, default: null },
    /** Or the parts themselves, for an amount that is no metric. */
    value: { type: [String, Number], default: null },
    currency: { type: String, default: null },
    decimals: { type: Number, default: null },
    /** money | count | percent | quantity | decimal */
    kind: { type: String, default: 'money' },
    signed: { type: Boolean, default: false },
    compact: { type: Boolean, default: false },
    showCurrency: { type: Boolean, default: true },
    /** `positive`, `danger` or `neutral` where somebody else has judged the figure: its own sign then colours nothing. */
    tone: { type: String, default: null },
    /** Say why there is nothing in the place of the figure, and not only that there is nothing. */
    reason: { type: Boolean, default: false },
});

const { t, locale } = useI18n();

const available = computed(() => (props.metric ? isAvailable(props.metric) : props.value !== null && props.value !== ''));
const amount = computed(() => props.metric?.value ?? props.value);
const code = computed(() => (props.kind === 'money' && props.showCurrency ? props.currency ?? props.metric?.currency ?? null : null));

/** What the caller said, then what the answer said, then the scale of the figure itself: a constant two loses the fils of a dinar. */
const places = computed(() => props.decimals ?? props.metric?.decimals ?? decimalsOf(amount.value));

function written(value, { decimals = places.value } = {}) {
    if (props.kind === 'percent') return formatPercent(value, { locale: locale.value, signed: props.signed, ...(props.decimals === null ? {} : { decimals: props.decimals }) });
    if (props.kind === 'count') return formatNumber(value, { locale: locale.value, decimals: 0 });
    if (props.kind === 'quantity' || props.kind === 'decimal') return formatNumber(value, { locale: locale.value, decimals: quantityDecimals(value) });

    return formatDecimal(value, { decimals, locale: locale.value, compact: props.compact, signed: props.signed });
}

const running = useRunningFigure(() => (available.value ? amount.value : null), () => `${props.kind} ${props.currency ?? props.metric?.currency ?? ''}`);

/** The digits before the point, those after it, and what is written against them: a per cent sign, or the letter of a shortened figure. */
const parts = computed(() => {
    const [, whole, after = '', unit] = /^([^.٫]*)([.٫]\d+)?(.*)$/.exec(written(running.value ?? amount.value));

    // Of less than one all that is known stands after the point, and nothing of it is quiet.
    return { whole, after, unit, isTold: props.compact || (/^\D*0$/.test(whole) && /[1-9]/.test(after)), free: props.kind === 'money' && !props.compact ? (after === '' ? '.000' : '0'.repeat(Math.max(0, 4 - after.length))) : '' };
});

/** The words of a range in their order, its two bounds apart: each stays whole with its currency as long as a line has room for it. */
const span = computed(() => {
    const range = rangeOf(props.metric);
    const bound = (value) => isolate([written(value, range), range.currency].filter((one) => one && (props.kind === 'money' || one !== range.currency)).join(' '));

    return range && t('metric.rangeSpan', { low: '\u0001', high: '\u0002' }).split(/([\u0001\u0002])/).filter((part) => part !== '').map((part) => (
        part === '\u0001' ? { bound: bound(range.low) } : part === '\u0002' ? { bound: bound(range.high) } : { said: part }
    ));
});

/*
 * A minus sign says which way a figure points; it does not say that the news is bad. A balance that is negative because the
 * other side is short is not a loss, so a figure takes a colour only where its page says what the colour means, by `tone`
 * (`out` for money that left, `in` for money that came, `danger` for a figure that is itself bad news).
 */
const hue = computed(() => props.tone ?? 'neutral');
</script>

<template>
  <span v-if="available" class="fig" :class="`fig--${hue}`">
    <span class="fig__run num"><span v-if="running !== null" class="sr-only">{{ written(amount) }}</span><span class="fig__digits" :aria-hidden="running === null ? null : 'true'">{{ parts.whole }}<span v-if="parts.after" class="fig__after" :class="{ 'fig__after--told': parts.isTold }">{{ parts.after }}</span><span v-if="parts.unit" :class="{ fig__unit: kind === 'percent' }">{{ parts.unit }}</span><span v-if="parts.free" class="fig__free" :data-free="parts.free" aria-hidden="true" /></span><template v-if="code">{{ ' ' }}<span class="fig__code">{{ code }}</span></template></span>
    <EstimateMark :metric="metric" />
  </span>
  <span v-else-if="isRange(metric)" class="figures"><template v-for="(part, i) in span" :key="i"><span v-if="part.bound" class="fig__bound">{{ part.bound }}</span><template v-else>{{ part.said }}</template></template></span>
  <span v-else-if="reason" class="fig__none fig__none--why">{{ unavailableText(metric, t, locale) }}</span>
  <span v-else class="fig__none">{{ t('metric.unavailable') }}</span>
</template>

<style scoped>
.fig {
    display: inline-flex;
    flex-wrap: wrap;
    align-items: baseline;
    gap: 0 var(--space-2);
    max-inline-size: 100%;
}
/* The digits never break. The code and the mark may drop beneath them where there is no room for all three. */
.fig__digits { white-space: nowrap; }
.fig__bound { display: inline-block; max-inline-size: 100%; }
.fig--positive { color: var(--in); }
.fig--danger { color: var(--critical); }
.fig--out { color: var(--out); }
.fig--in { color: var(--in); }
.fig--neutral :is(.fig__after:not(.fig__after--told), .fig__unit) { color: var(--text-3); }
.fig__code, .fig__none--why {
    font-size: max(var(--type-0), 0.5em);
    font-weight: 400;
    color: var(--text-3);
}
.fig__free { display: none; }
.fig__none { color: var(--text-3); }
/* A sentence in the place of a figure is read and not looked at: it is never set in the size of the figure, and takes the lines it needs. */
.fig__none--why { display: block; font-size: clamp(var(--type-0), 0.5em, var(--type-2)); line-height: var(--leading-head); white-space: normal; overflow-wrap: anywhere; }
/*
 * In a column (a cell of a table, or whatever is named `figure-column`) the figure keeps to the right in both languages, and
 * what a row lacks is kept free, so that the points stand under each other.
 */
.fig__free::before {
    content: attr(data-free);
    visibility: hidden;
}
@media (min-width: 641px) {
    :is(td, .figure-column) .fig {
        direction: rtl;
        flex-wrap: nowrap;
    }
    :is(td, .figure-column) .fig__run { white-space: nowrap; }
    :is(td, .figure-column) .fig__free { display: inline; }
    :is(td, .figure-column) .fig__code {
        display: inline-block;
        min-inline-size: 2.6em;
        text-align: start;
    }
}
</style>
