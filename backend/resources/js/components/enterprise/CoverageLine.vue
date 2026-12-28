<script setup>
/*
 * What this answer rests on, in one line that opens: whether everything is there, up to when, and what is not. Behind it
 * every source, what the answer does not know, whose it leaves out and how it was worked out.
 */
import { computed } from 'vue';
import SourcesCovered from './SourcesCovered.vue';
import StatusChip from '../StatusChip.vue';
import { isolateFigures } from '../figureText.js';
import { inLocale } from '../../lib/bilingual.js';
import { formatDateTime, formatNumber } from '../../lib/format.js';
import { CARRIES } from '../../lib/enterprise/tones.js';
import { daysOf, sentenceOf } from '../../lib/strategy/words.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** The whole answer, as the server sent it. */
    told: { type: Object, required: true },
});
const { t, tn, locale } = useI18n();

const STATES = { ready: 'positive', partial: 'warning', stale: 'warning', empty: 'neutral', withheld: 'neutral', unavailable: 'neutral' };
const n = (count) => ({ n: formatNumber(count, { locale: locale.value }) });
/** One that never told anything is not something this rests on. */
const there = computed(() => props.told.coverage.filter(({ state }) => state !== 'unavailable').length);
const weak = computed(() => props.told.coverage.filter(({ state }) => CARRIES[state] !== 'good').length + props.told.asked.left_out.length + props.told.gaps.length);
/** What was asked, because a figure without its days and its tax is not a figure. */
const asked = computed(() => {
    const { days, against, against_is: kind, tax_basis: tax, currency } = props.told.asked;

    return [
        props.told.view.is_of_days ? daysOf(days, locale.value) : null,
        against ? t(`enterprise.ground.against.${kind}Days`, { days: daysOf(against, locale.value) }) : null,
        t(`enterprise.ground.tax.${tax}`),
        currency ? t('enterprise.ground.inCurrency', { currency }) : t('enterprise.ground.eachItsOwn'),
    ].filter(Boolean);
});
const line = computed(() => [
    there.value > 0 ? tn('enterprise.ground.restsOn', there.value, n(there.value)) : null,
    props.told.as_of ? t('enterprise.ground.asOf', { at: formatDateTime(props.told.as_of, locale.value) }) : null,
    weak.value > 0 ? tn('enterprise.ground.toKnow', weak.value, n(weak.value)) : null,
].filter(Boolean));
</script>

<template>
  <details class="rests" :class="`rests--${told.state}`">
    <summary>
      <StatusChip :tone="STATES[told.state] ?? 'neutral'" :label="t(`enterprise.ground.state.${told.state}`)" />
      <span v-for="one in line" :key="one" class="figures">{{ isolateFigures(one) }}</span>
    </summary>
    <div class="rests__all">
      <p class="rests__asked"><span v-for="one in asked" :key="one" class="figures">{{ isolateFigures(one) }}</span></p>
      <SourcesCovered v-if="told.coverage.length > 0" :sources="told.coverage" :companies="told.asked.companies" />
      <template v-if="told.gaps.length > 0">
        <h3>{{ t('enterprise.ground.gaps') }}</h3>
        <ul><li v-for="gap in told.gaps" :key="gap.text">{{ isolateFigures(sentenceOf(gap, locale)) }}</li></ul>
      </template>
      <template v-if="told.asked.left_out.length > 0">
        <h3>{{ t('enterprise.ground.leftOut') }}</h3>
        <ul><li v-for="one in told.asked.left_out" :key="one.id"><bdi>{{ inLocale(one, 'name', locale) }}</bdi>: {{ isolateFigures(one.says?.[locale] ?? one.says?.en) }}</li></ul>
      </template>
      <template v-if="told.method">
        <h3>{{ t('enterprise.ground.method') }}</h3>
        <p>{{ isolateFigures(sentenceOf(told.method, locale)) }}</p>
      </template>
    </div>
  </details>
</template>

<style scoped>
.rests { font-size: 0.8125rem; line-height: 1.7; color: var(--text-muted); background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-md); }
.rests--partial, .rests--stale { border-color: var(--warning-text); }
.rests summary { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 14px; min-height: 44px; padding: 8px 14px; cursor: pointer; }
.rests summary::after { content: '⌄'; margin-inline-start: auto; font-size: 1rem; line-height: 1; }
.rests[open] summary::after { content: '⌃'; }
.rests summary:focus-visible { outline: 2px solid var(--brand-500); outline-offset: 2px; border-radius: var(--radius-md); }
.rests__all { padding: 4px 14px 14px; border-block-start: 1px solid var(--border); }
.rests__asked { display: flex; flex-wrap: wrap; gap: 2px 16px; margin: 8px 0; }
.rests h3 { margin: 14px 0 2px; font-size: 0.8125rem; font-weight: 600; color: var(--text); }
.rests ul { margin: 0; padding-inline-start: 1.1rem; }
.rests :deep(.sources) { padding: 0; }
.rests p { margin: 0; max-width: 68ch; }
</style>
