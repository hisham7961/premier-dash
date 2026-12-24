<script setup>
/* What a version takes for granted, each with how it is known and what watches it, and what could go wrong with what is done then. */
import { computed, ref } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import EvidenceDialog from '../EvidenceDialog.vue';
import RowList from '../../legal/RowList.vue';
import StepMatrix from '../StepMatrix.vue';
import UiButton from '../../UiButton.vue';
import { amountOf, countedIn, LEVELS } from '../../../lib/strategy/plans.js';
import { asWritten } from '../../../lib/bilingual.js';
import { formatPercent } from '../../../lib/money.js';
import { quantityDecimals } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    plan: { type: Object, required: true },
    forms: { type: Object, default: null },
});

const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.plans.doubts.${key}`, values);
const version = computed(() => props.plan.version);
const opened = ref(null);
const BASIS_TONES = { verified: 'positive', quoted: 'info', observed: 'info', assumed: 'warning' };

/** What the figure stood at when the line was written: a sum in its currency, or a number. */
const stood = (metric) => (metric?.value?.money ? amountOf(metric.value.money, metric.value, locale.value) : amountOf(typeof metric?.value === 'object' ? null : metric?.value, {}, locale.value));

const assumptions = computed(() => version.value.assumptions.map((one) => ({
    key: one.key, one, name: one.text, state: sentenceOf(one.basis.label, locale.value), tone: BASIS_TONES[one.basis.value],
    about: [
        one.source ? word('source', { name: asWritten(one.source) }) : null,
        one.figure ? word(one.expected ? (one.tolerance ? 'watchedWithin' : 'watched') : 'watchedOnly', {
            figure: sentenceOf(one.figure, locale.value), expected: amountOf(one.expected, countedIn(one), locale.value), span: t(`strategy.plans.form.spans.${one.over}`),
            percent: one.tolerance ? formatPercent(one.tolerance, { locale: locale.value, decimals: Math.min(quantityDecimals(one.tolerance), 2) }) : null,
        }) : word('notWatched'),
        stood(one.was) ? word('was', { was: stood(one.was) }) : null,
    ].filter(Boolean),
})));

const level = (value) => (value ? t(`strategy.parts.severity.${value}`) : word('notSaid'));
const risks = computed(() => version.value.risks.map((one) => ({
    key: one.key, one, name: one.text,
    about: [word('riskIs', { likelihood: level(one.likelihood), effect: level(one.effect) }), one.answer ? word('answer', { answer: asWritten(one.answer) }) : { text: word('noAnswer'), tone: ['high', 'medium'].includes(one.effect) ? 'danger' : undefined }, one.person ? word('person', { name: asWritten(one.person.name) }) : null].filter(Boolean),
})));
const placed = computed(() => version.value.risks.filter((one) => one.likelihood && one.effect).map((one) => ({ key: one.key, name: one.text, across: LEVELS.indexOf(one.effect), up: LEVELS.indexOf(one.likelihood) })));
const steps = computed(() => LEVELS.map(level));
</script>

<template>
  <div class="doubts">
    <CenterRegion :title="word('assumptions')" :subtitle="word('assumptionsNote')" :is-empty="() => assumptions.length === 0" :empty="word('noAssumptions')">
      <template v-if="forms" #actions><UiButton size="sm" :loading="forms.dialog.opening.value === 'assumption'" @click="forms.assumption()">{{ t('strategy.plans.form.assumptionAdd') }}</UiButton></template>
      <RowList :rows="assumptions">
        <template #acts="{ row }">
          <UiButton v-if="row.one.evidence_ids?.length" size="sm" variant="ghost" :aria-label="t('strategy.parts.evidence.openOf', { what: row.name })" @click="opened = row.one">{{ t('strategy.parts.evidence.open') }}</UiButton>
          <template v-if="forms">
            <UiButton size="sm" variant="ghost" :aria-label="`${word('change')}: ${row.name}`" @click="forms.assumption(row.one)">{{ word('change') }}</UiButton>
            <UiButton size="sm" variant="ghost" :aria-label="`${word('drop')}: ${row.name}`" @click="forms.dropAssumption(row.one)">{{ word('drop') }}</UiButton>
          </template>
        </template>
      </RowList>
    </CenterRegion>
    <CenterRegion :title="word('risks')" :is-empty="() => risks.length === 0" :empty="word('noRisks')">
      <template v-if="forms" #actions><UiButton size="sm" :loading="forms.dialog.opening.value === 'risk'" @click="forms.risk()">{{ t('strategy.plans.form.riskAdd') }}</UiButton></template>
      <StepMatrix v-if="placed.length > 1" class="doubts__matrix" :entries="placed" :across="t('strategy.plans.form.effect')" :up="t('strategy.plans.form.likelihood')" :across-steps="steps" :up-steps="steps" />
      <RowList :rows="risks">
        <template v-if="forms" #acts="{ row }">
          <UiButton size="sm" variant="ghost" :aria-label="`${word('change')}: ${row.name}`" @click="forms.risk(row.one)">{{ word('change') }}</UiButton>
          <UiButton size="sm" variant="ghost" :aria-label="`${word('drop')}: ${row.name}`" @click="forms.dropRisk(row.one)">{{ word('drop') }}</UiButton>
        </template>
      </RowList>
    </CenterRegion>
    <EvidenceDialog :path="opened ? `/plans/${plan.id}/evidence?key=${opened.key}&version=${version.version}` : null" :what="opened?.text ?? null" @close="opened = null" />
  </div>
</template>

<style scoped>
.doubts { display: grid; grid-template-columns: minmax(0, 1fr); gap: 28px; }
.doubts__matrix { margin-block-end: 14px; padding: 16px; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); }
</style>
