<script setup>
/* Our own side of a line: the price the profile states, what customers paid on average apart from it, and where we stand among those that compare. */
import { computed } from 'vue';
import FigureValue from '../../FigureValue.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import SaidLines from '../SaidLines.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { distanceOf, labelOf, moneyOf, wayOf } from '../../../lib/strategy/rivals.js';
import { daysOf, sentenceOf } from '../../../lib/strategy/words.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    row: { type: Object, required: true },
    /** The address of this one offer in full. */
    to: { type: Object, default: null },
    /** What is not known of any offer is said once under all of them, and where we stand among theirs under the pairs. */
    brief: { type: Boolean, default: false },
});
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.rivals.compare.${key}`, values);
const price = computed(() => props.row.offer.price);
const paid = computed(() => (props.brief ? props.row.realized.filter(({ figure }) => figure?.state !== 'unavailable') : props.row.realized));
const stands = computed(() => {
    const { among } = props.row;
    if (among.percent === null) return sentenceOf(among.why_none, locale.value);
    const values = { share: distanceOf(among.percent, locale.value), middle: moneyOf(among.middle, locale.value), basis: labelOf({ label: among.basis?.label }, locale.value), n: formatNumber(among.counted, { locale: locale.value }) };

    return word(`among.${wayOf(among.percent)}`, values);
});
</script>

<template>
  <div class="ours">
    <template v-if="price">
      <strong class="num">{{ moneyOf(price.amount, locale) }}</strong>
      <span class="ours__line">{{ word('stated', { day: formatDate(price.on, locale) }) }}</span>
    </template>
    <SaidLines v-else :said="row.why_no_price" />
    <div v-for="(one, at) in paid" :key="one.company_id ?? at" class="ours__paid">
      <span class="ours__line">{{ one.name ? word('paidAt', { name: asWritten(one.name) }) : word('paid') }}</span>
      <FigureValue :metric="one.figure" />
      <span v-if="row.realized_days && one.figure?.state !== 'unavailable'" class="ours__line">{{ daysOf(row.realized_days, locale) }}</span>
    </div>
    <p v-if="price && stands" class="ours__stands">{{ isolateFigures(stands) }}</p>
    <OpenableLink v-if="to" class="ours__way" :to="to" :aria-label="`${word('inFull')}: ${inLocale(row.offer, 'name', locale)}`">{{ word('inFull') }}</OpenableLink>
  </div>
</template>

<style scoped>
.ours { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); }
.ours > strong { font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); white-space: nowrap; }
.ours__line { color: var(--text-3); }
.ours__paid { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-2); }
.ours__stands { flex-basis: 100%; margin: 0; max-inline-size: 46rem; }
.ours__way { font-weight: var(--weight-name); color: var(--text); }
@media (min-width: 900px) { .ours__way { margin-inline: auto var(--space-4); } }
</style>
