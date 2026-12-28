<script setup>
/*
 * The share of duties shown to be met, and what it was counted over.
 *
 * Where no approved rules reach, the answer is a word: a share of nothing would read as a clean one.
 */
import { computed } from 'vue';
import LeadFigure from '../../LeadFigure.vue';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { isAvailable, unavailableText } from '../../../lib/metric.js';

const props = defineProps({
    score: { type: Object, default: null },
    scope: { type: Object, default: null },
    asOf: { type: String, default: null },
});

const { t, tn, locale } = useI18n();
const count = (value) => formatNumber(value ?? 0, { locale: locale.value });

const known = computed(() => isAvailable(props.score));

const beside = computed(() => {
    const over = props.score?.meta ?? {};

    return [
        over.denominator !== undefined && t('legal.tower.scoreDenominator', { counted: count(over.numerator), total: count(over.denominator) }),
        over.excluded_applicability_unknown > 0 && t('legal.tower.excludedUnknown', { n: count(over.excluded_applicability_unknown) }),
        over.excluded_not_applicable > 0 && t('legal.tower.excludedNotApplicable', { n: count(over.excluded_not_applicable) }),
        over.uncovered > 0 && tn('legal.tower.onNoRule', over.uncovered),
        props.scope?.jurisdictions > 0 && t('legal.tower.placesWithRules', { covered: count(props.scope.jurisdictions_covered), total: count(props.scope.jurisdictions) }),
        props.asOf && t('legal.tower.asOfLine', { date: formatDate(props.asOf, locale.value) }),
    ].filter(Boolean);
});
</script>

<template>
  <LeadFigure :label="t('legal.tower.scoreLabel')" :metric="score" kind="percent" :statement="known ? null : t('legal.tower.scoreUnknown')">
    <template #answer>
      <p v-if="!known" class="why">{{ isolateFigures(unavailableText(score, t, locale)) }}</p>
      <router-link :to="{ name: 'legal.status' }" class="open">{{ t('legal.tower.everyDuty') }}</router-link>
    </template>
    <ul class="beside figures"><li v-for="line in beside" :key="line">{{ isolateFigures(line) }}</li></ul>
  </LeadFigure>
</template>

<style scoped>
.why { margin: var(--space-2) 0 0; max-width: 34rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.open { display: inline-block; margin-block-start: var(--space-2); font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.beside { margin: 0; padding: 0; list-style: none; }
</style>
