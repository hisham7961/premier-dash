<script setup>
/*
 * What an approved rule would charge for this risk, worked out from the facts somebody gives.
 *
 * The rules offered are the ones that governed on the day it was due, so the day is asked first.
 */
import { computed, ref, watch } from 'vue';
import ActDialog from '../ActDialog.vue';
import FormFields from '../FormFields.vue';
import ResourceState from '../../ResourceState.vue';
import { risks as api } from '../../../api/endpoints.js';
import { useAct } from '../../../composables/useAct.js';
import { useResource } from '../../../composables/useResource.js';
import { openWith, sendable } from '../../../lib/formFields.js';
import { formatDate, formatList } from '../../../lib/format.js';
import { inLanguage, today } from '../../../lib/legalRisk.js';
import { termsInWords } from '../../../lib/penaltyTerms.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    open: { type: Boolean, default: false },
    risk: { type: Object, required: true },
});
const emit = defineEmits(['close', 'estimated']);

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const { busy, refusals, run, forget } = useAct();

const values = ref({});
const rules = useResource((signal) => api.penaltyRules(props.risk.legal_entity_id, props.risk.id, { late_from: values.value.late_from }, signal));
const answer = computed(() => rules.data.value?.data ?? { rules: [], contested: [] });

const chosen = computed(() => answer.value.rules.find((rule) => String(rule.rule_version_id) === String(values.value.legal_rule_version_id)) ?? null);
const nameOf = (rule) => inLanguage(locale.value, rule.title, rule.title_ar);

const fields = computed(() => {
    const needs = chosen.value?.needs ?? {};
    const base = inLanguage(locale.value, chosen.value?.terms?.charged_on_label, chosen.value?.terms?.charged_on_label_ar);

    return [
        { key: 'late_from', type: 'date', label: t('legal.risk.estimate.dueOn'), hint: t('legal.risk.estimate.dueOnHint') },
        {
            key: 'legal_rule_version_id', type: 'choice', label: t('legal.risk.estimate.rule'), wide: true, required: true,
            options: answer.value.rules.map((rule) => ({ value: rule.rule_version_id, label: nameOf(rule), disabled: rule.applies === 'no' })),
            when: () => answer.value.rules.length > 0,
        },
        { key: 'late_until', type: 'date', label: t('legal.risk.estimate.until'), start: today(), when: () => needs.dates },
        { key: 'times', type: 'number', label: t('legal.risk.estimate.times'), when: () => needs.times },
        { key: 'base_amount', type: 'money', label: base ? t('legal.risk.estimate.baseOf', { base }) : t('legal.risk.estimate.base'), currency: 'base_currency', startCurrency: auth.reportingCurrency, when: () => needs.base },
    ];
});

watch(() => props.open, (open) => {
    if (!open) return;
    forget();
    values.value = openWith(fields.value, { late_until: today(), base_currency: auth.reportingCurrency });
    rules.load();
});
// Another day may fall under another version of the rules.
watch(() => values.value.late_from, (day, before) => {
    if (!props.open || before === undefined || day === before) return;
    values.value.legal_rule_version_id = '';
    rules.load();
});

const governed = computed(() => (answer.value.governed_on
    ? t(`legal.risk.estimate.governedBy.${answer.value.governed_by}`, { date: formatDate(answer.value.governed_on, locale.value) })
    : null));

/** Why the chosen rule may not be the right one: what nobody has recorded that it turns on. */
const waiting = computed(() => (chosen.value?.waiting_for ?? []).map((one) => inLanguage(locale.value, one.label, one.label_ar)));

async function submit() {
    const done = await run(() => api.estimate(props.risk.legal_entity_id, props.risk.id, sendable(fields.value, values.value)));
    if (!done) return;

    emit('estimated');
    emit('close');
}
</script>

<template>
  <ActDialog
    :open="open"
    :title="t('legal.risk.estimate.title')"
    :action="t('legal.risk.estimate.action')"
    :body="t('legal.risk.estimate.intro')"
    :busy="busy"
    :refusals="refusals"
    :missing="!chosen"
    :disabled="answer.rules.length === 0"
    @close="emit('close')"
    @done="submit"
  >
    <FormFields v-if="open" v-model="values" :fields="fields" />
    <ResourceState :resource="rules" :rows="2">
      <p v-if="answer.rules.length === 0" class="note">{{ t(risk.jurisdiction_id === null ? 'legal.risk.estimate.noPlace' : 'legal.risk.estimate.noRules') }}</p>
      <template v-else-if="chosen">
        <p class="note note--terms">{{ termsInWords(chosen.terms, { t, tn, locale }) }}</p>
        <p v-if="waiting.length > 0" class="note">{{ t('legal.risk.estimate.unsettled', { inputs: formatList(waiting, locale) }) }}</p>
      </template>
      <p v-if="governed && answer.rules.length > 0" class="note">{{ governed }}</p>
      <p v-if="answer.contested.length > 0" class="note">{{ t('legal.risk.estimate.contested') }}</p>
    </ResourceState>
  </ActDialog>
</template>

<style scoped>
.note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.note--terms { font-size: var(--type-3); color: var(--text); }
</style>
