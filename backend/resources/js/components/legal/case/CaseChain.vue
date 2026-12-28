<script setup>
/*
 * A matter from what was found to the last appeal, with the penalty it is about in its place.
 *
 * Every step opens its own record except the one already on screen, which says so.
 */
import OpenableName from '../../OpenableName.vue';
import PenaltyAmount from '../risk/PenaltyAmount.vue';
import StatusChip from '../../StatusChip.vue';
import { isolateFigures } from '../../figureText.js';
import { formatDate } from '../../../lib/format.js';
import { stageTone } from '../../../lib/legalCase.js';
import { nameIn, titleOf } from '../../../lib/legalRisk.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `chain.whole` of a case's answer, in the order it happened. */
    steps: { type: Array, required: true },
    /** `chain.risks`: how this very case is tied to each risk. */
    links: { type: Array, default: () => [] },
});

const { t, locale } = useI18n();

const linkOf = (step) => props.links.find(({ risk_id: id }) => id === step.id);
const priced = (step) => step.exposure_withheld || step.penalty?.figure?.currency != null;

function kind(step) {
    if (step.step === 'case') return t(`legal.risk.caseType.${step.type}`);

    return t(priced(step) ? 'legal.case.penaltyStep' : 'legal.case.riskStep');
}

/** The one day that says where a step stands: when it was decided, when to answer by, when it was filed. */
function day(step) {
    const on = (key, date) => isolateFigures(t(`legal.case.${key}`, { date: formatDate(date, locale.value) }));

    // The word beside it says that it was decided.
    if (step.decision_on) return formatDate(step.decision_on, locale.value);
    if (step.is_closed) return null;
    if (step.action_deadline) return on('answerBy', step.action_deadline);

    return step.filed_on ? on('filedOn', step.filed_on) : null;
}

/** A penalty as the register's own cell prints one. */
const asRisk = (step) => ({ exposure_withheld: step.exposure_withheld, penalty: step.penalty ? { ...step.penalty, currency: step.penalty.figure?.currency } : null });
</script>

<template>
  <ol class="chain">
    <li v-for="step in steps" :key="`${step.step}-${step.id}`" class="step" :class="{ 'step--here': step.is_this }" :aria-current="step.is_this ? 'step' : undefined">
      <p class="step__kind">{{ kind(step) }}</p>
      <div class="step__what">
        <p v-if="step.is_this" class="step__title">{{ nameIn(titleOf(step, locale) ?? t('legal.risk.titleWithheld')) }} <span class="step__here">{{ t('legal.case.here') }}</span></p>
        <OpenableName
          v-else
          class="step__title step__title--link"
          :to="step.step === 'case' ? { name: 'legal.case', params: { case: step.id } } : { name: 'legal.risk', params: { risk: step.id } }"
        >{{ nameIn(titleOf(step, locale) ?? t('legal.risk.titleWithheld')) }}</OpenableName>
        <template v-if="step.step === 'penalty' && linkOf(step)">
          <p class="step__quiet">{{ t(`legal.risk.caseRiskLink.${linkOf(step).link}`) }}</p>
          <p v-if="linkOf(step).note" class="step__quiet"><bdi>{{ linkOf(step).note }}</bdi></p>
        </template>
      </div>
      <div class="step__stands">
        <template v-if="step.step === 'case'">
          <StatusChip :tone="stageTone(step)" :label="t(`legal.risk.caseStage.${step.stage}`)" />
          <p v-if="day(step)" class="step__quiet" :class="{ 'step__quiet--late': step.is_overdue }">{{ day(step) }}</p>
        </template>
        <PenaltyAmount v-else :risk="asRisk(step)" />
      </div>
    </li>
  </ol>
</template>

<style scoped>
/* What each step is down one edge, where it stands and on which day down the other. The one being read has its ground. */
.chain { container-type: inline-size; display: grid; gap: var(--space-1); margin: 0 calc(-1 * var(--space-3)); padding: 0; list-style: none; }
.step { display: grid; gap: 0 var(--space-5); padding: var(--space-3); border-radius: var(--corner-inner); }
.step--here { background: var(--up); }
.step p { margin: 0; }
.step__kind { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.step__what { min-width: 0; }
.step__title { font-size: var(--type-2); line-height: var(--leading-body); font-weight: 500; color: var(--text); overflow-wrap: anywhere; }
.step__here { margin-inline-start: var(--space-2); font-size: var(--type-1); font-weight: 400; white-space: nowrap; color: var(--text-3); }
.step__quiet { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.step__quiet--late { font-weight: 500; color: var(--critical); }
.step__stands { font-size: var(--type-1); }
@container (min-width: 34rem) {
    .step { grid-template-columns: 7rem minmax(0, 1fr) auto; align-items: baseline; }
    .step__stands { text-align: end; }
    .step__stands :deep(.amount) { justify-items: end; }
}
</style>
