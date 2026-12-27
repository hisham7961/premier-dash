<script setup>
/*
 * The approved rule a risk breaks, and whether each thing that rule turns on is met.
 *
 * What nobody has recorded is "not known", never "met", and is listed beneath with where to put it
 * right. A risk with something open here is not confirmed without an authority's own decision.
 */
import { computed, ref } from 'vue';
import ConditionTree from '../ConditionTree.vue';
import MissingPieces from '../duty/MissingPieces.vue';
import RefusalNote from '../RefusalNote.vue';
import RiskRule from './RiskRule.vue';
import UiButton from '../../UiButton.vue';
import { isolateFigures } from '../../figureText.js';
import { risks as api } from '../../../api/endpoints.js';
import { useAct } from '../../../composables/useAct.js';
import { formatDate } from '../../../lib/format.js';
import { inLanguage, nameIn } from '../../../lib/legalRisk.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    risk: { type: Object, required: true },
    mayWrite: { type: Boolean, default: false },
});
const emit = defineEmits(['changed']);

const { t, locale } = useI18n();
const { busy, refusals, run } = useAct();
const naming = ref(false);

const named = computed(() => props.risk.applicability);
const rule = computed(() => named.value.rule);
const mayChange = computed(() => props.mayWrite && named.value.may_change);

const verdict = computed(() => {
    if (!rule.value.is_approved) return t('legal.risk.rule.notApproved');

    return t(`legal.risk.rule.outcome.${named.value.answer ?? 'unchecked'}`);
});

/** The day whose record was read, and when somebody last looked. */
const read = computed(() => (named.value.answer === null ? null : [
    t(`legal.risk.rule.readOn.${named.value.on_because}`, { date: formatDate(named.value.on, locale.value) }),
    t('legal.risk.rule.checkedOn', { date: formatDate(named.value.checked_at, locale.value) }),
].join(' ')));

const text = computed(() => [
    t('legal.risk.rule.version', { version: rule.value.rule_version_label, date: formatDate(rule.value.effective_from, locale.value) }),
    props.risk.source_locator && t('legal.risk.rule.locator', { where: nameIn(props.risk.source_locator) }),
].filter(Boolean).join(' '));

/** Confirmed all the same, because an authority decided what could not be shown here. */
const wasDecided = computed(() => !named.value.may_change && named.value.answer !== 'matched' && props.risk.determination !== 'possible' && Boolean(props.risk.determining_document));

async function look() {
    if (await run(() => api.nameRule(props.risk.legal_entity_id, props.risk.id, {}))) emit('changed');
}
</script>

<template>
  <div class="rule">
    <template v-if="rule">
      <p class="rule__name">{{ nameIn(inLanguage(locale, rule.title, rule.title_ar)) }}</p>
      <p class="rule__quiet">{{ isolateFigures(text) }}</p>
      <p class="rule__verdict">{{ verdict }}</p>
      <p v-if="wasDecided" class="rule__quiet">{{ t('legal.risk.rule.decidedElsewhere') }}</p>
      <ConditionTree v-if="named.trace" :lines="[named.trace]" class="rule__conditions" />
      <p v-if="read" class="rule__quiet">{{ isolateFigures(read) }}</p>
    </template>
    <p v-else class="rule__quiet">{{ t('legal.risk.rule.none') }}</p>
    <div v-if="mayChange" class="rule__acts">
      <UiButton v-if="rule" variant="secondary" size="sm" :loading="busy" @click="look">{{ t('legal.risk.rule.again') }}</UiButton>
      <UiButton variant="secondary" size="sm" @click="naming = true">{{ t(rule ? 'legal.risk.rule.change' : 'legal.risk.rule.name') }}</UiButton>
    </div>
    <RefusalNote :reasons="refusals" />
  </div>
  <template v-if="named.missing.length > 0">
    <h3 class="missing">{{ t('legal.risk.rule.missing') }}</h3>
    <MissingPieces :pieces="named.missing" />
  </template>
  <RiskRule :open="naming" :risk="risk" @close="naming = false" @named="emit('changed')" />
</template>

<style scoped>
.rule {
    padding: var(--space-4) var(--space-4);
    background: var(--surface);
    border-radius: var(--radius-lg);
}
.rule p { margin: 0; }
.rule__name { font-size: var(--type-1); line-height: var(--leading-body); font-weight: 500; color: var(--text); overflow-wrap: anywhere; }
.rule__quiet { max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); overflow-wrap: anywhere; }
.rule .rule__verdict { margin-block-start: var(--space-2); font-size: var(--type-2); line-height: var(--leading-body); font-weight: 500; color: var(--text); }
.rule__conditions { margin-block: var(--space-1); }
.rule__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-3); }
.missing { margin: var(--space-3) 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); font-weight: 500; color: var(--text); }
</style>
