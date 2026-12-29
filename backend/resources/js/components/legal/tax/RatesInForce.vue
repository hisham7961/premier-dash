<script setup>
/*
 * The rates that governed a period, each as large as it matters: the rate, the rule that states it, the days it held and the pack it was
 * published in. Where the server asked the rules whether they hold for this entity, what is not simply "yes" is said beside it.
 */
import StatusChip from '../../StatusChip.vue';
import { isolateFigures } from '../../figureText.js';
import { saidIn } from '../../../lib/bilingual.js';
import { formatDateRange } from '../../../lib/format.js';
import { decimalsOf, formatPercent } from '../../../lib/money.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** `{ key | rule_key, title, title_ar, rate, from, to, pack_version, rule_version_id, applies?, charged_on? }` */
    rates: { type: Array, required: true },
    /** They hold for the entity, and the rows need not say so: it is said once by the page. */
    saysApplies: { type: Boolean, default: true },
});

const { t, locale } = useI18n();
const titleOf = (rate) => (locale.value === 'ar' ? (rate.title_ar ?? rate.title) : rate.title);
const percent = (rate) => formatPercent(rate, { locale: locale.value, decimals: decimalsOf(rate, 0) });
</script>

<template>
  <ul class="rates">
    <li v-for="rate in rates" :key="rate.rule_version_id" class="rates__one" :class="{ 'rates__one--open': rate.applies === 'unknown', 'rates__one--off': rate.applies === 'no' }">
      <b class="rates__rate num">{{ percent(rate.rate) }}</b>
      <div class="rates__says">
        <p class="rates__name"><bdi>{{ titleOf(rate) }}</bdi></p>
        <p v-if="rate.charged_on">{{ isolateFigures(t('legal.tax.chargedOnPart', { part: saidIn(rate.charged_on, locale) })) }}</p>
        <p>{{ isolateFigures(formatDateRange(rate.from, rate.to, locale)) }}</p>
        <p><span>{{ t('legal.tax.packVersion') }}</span> <bdi>{{ rate.pack_version }}</bdi> <code dir="ltr">{{ rate.rule_key ?? rate.key }}</code></p>
        <template v-if="rate.applies && saysApplies">
          <StatusChip v-if="rate.applies === 'unknown'" tone="warning" :label="t('legal.tax.appliesTo.unknown')" />
          <p v-else class="rates__applies">{{ t(`legal.tax.appliesTo.${rate.applies}`) }}</p>
        </template>
      </div>
    </li>
  </ul>
</template>

<style scoped>
.rates { display: grid; gap: var(--space-5); margin: 0; padding: 0; list-style: none; container-type: inline-size; }
.rates__one { display: grid; grid-template-columns: 5.2rem minmax(0, 1fr); gap: var(--space-1) var(--space-4); align-items: start; min-width: 0; }
.rates__rate { justify-self: start; font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-tight); color: var(--text); }
.rates__one--open .rates__rate { color: var(--text-2); }
.rates__one--off .rates__rate { color: var(--text-3); font-weight: var(--weight-text); }
.rates__says { display: grid; justify-items: start; gap: var(--space-1); min-width: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.rates__says p { margin: 0; overflow-wrap: anywhere; }
.rates__name { font-weight: var(--weight-name); color: var(--text); font-size: var(--type-2); }
.rates__applies { color: var(--text-3); }
.rates code { font-family: var(--font-mono); font-size: var(--type-0); color: var(--text-3); }
@container (max-width: 300px) { .rates__one { grid-template-columns: minmax(0, 1fr); } }
</style>
