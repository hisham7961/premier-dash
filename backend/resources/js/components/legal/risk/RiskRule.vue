<script setup>
/*
 * Which approved rule a risk breaks, and the few things that rule asks which no record answers.
 *
 * The rules offered are those of the place on the day it happened, so both are asked first. What the
 * rule turns on is never typed here: it is the rule's own, and the company's record answers it.
 */
import { computed, ref, watch } from 'vue';
import ActDialog from '../ActDialog.vue';
import FormFields from '../FormFields.vue';
import ResourceState from '../../ResourceState.vue';
import { expansion, risks as api } from '../../../api/endpoints.js';
import { useAct } from '../../../composables/useAct.js';
import { useResource } from '../../../composables/useResource.js';
import { openWith, sendable } from '../../../lib/formFields.js';
import { formatDate } from '../../../lib/format.js';
import { placeOptions } from '../../../lib/legalPlaces.js';
import { inLanguage } from '../../../lib/legalRisk.js';
import { answerFields } from '../../../lib/legalScenario.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    open: { type: Boolean, default: false },
    risk: { type: Object, required: true },
});
const emit = defineEmits(['close', 'named']);

const { t, tn, locale } = useI18n();
const { busy, refusals, run, forget } = useAct();

const named = computed(() => props.risk.applicability);
const hasAPlace = computed(() => props.risk.jurisdiction_id !== null);

const about = ref({});
const rules = useResource((signal) => api.rules(props.risk.legal_entity_id, props.risk.id, {
    happened_on: about.value.happened_on || undefined,
    jurisdiction_id: about.value.jurisdiction_id || undefined,
}, signal));
const places = useResource((signal) => api.places(signal));
const choices = useResource((signal) => expansion.choices(signal));

const offered = computed(() => rules.data.value?.data ?? { rules: [], contested: [], on: null });
const chosen = computed(() => offered.value.rules.find((rule) => String(rule.rule_version_id) === String(about.value.legal_rule_version_id)) ?? null);

const aboutFields = computed(() => [
    { key: 'jurisdiction_id', type: 'choice', label: t('legal.risk.place'), options: placeOptions(places.data.value?.data, locale.value), required: true, when: () => !hasAPlace.value },
    { key: 'happened_on', type: 'date', label: t('legal.risk.rule.happenedOn'), hint: t('legal.risk.rule.happenedOnHint') },
    {
        key: 'legal_rule_version_id', type: 'choice', label: t('legal.risk.estimate.rule'), wide: true, required: true,
        options: offered.value.rules.map((rule) => ({ value: rule.rule_version_id, label: inLanguage(locale.value, rule.title, rule.title_ar) })),
        when: () => offered.value.rules.length > 0,
    },
]);

/* ── What only a person knows ──────────────────────────────────────────────────────────── */

const answers = ref({});
const isTheOneNamed = computed(() => chosen.value !== null && chosen.value.rule_version_id === named.value.rule?.rule_version_id);
const already = computed(() => (isTheOneNamed.value ? named.value.asks.filter((one) => one.is_answered) : []));
const heldAnswers = computed(() => Object.fromEntries(already.value.filter(({ value }) => value !== null).map(({ input, value }) => [input, value])));
/** Answered by somebody who may, and not shown to this reader. Left empty, it stays. */
const outOfSight = computed(() => already.value.filter(({ value }) => value === null).map(({ input }) => input));

const countries = computed(() => (choices.data.value?.data.countries ?? []).map((one) => ({ value: one.value, label: inLanguage(locale.value, one.label, one.label_ar) })));
const questions = computed(() => answerFields(chosen.value?.asks ?? [], { countries: countries.value, t, tn, locale: locale.value })
    .map((field) => (outOfSight.value.includes(field.key) ? { ...field, hint: t('legal.risk.rule.answeredOutOfSight') } : field)));

// Before the boxes are drawn, because each reads its own value.
watch(chosen, (rule, before) => {
    if (rule?.rule_version_id === before?.rule_version_id) return;
    answers.value = openWith(questions.value, heldAnswers.value);
    if (rule?.asks.some(({ type }) => type === 'country_code') && !choices.isReady.value) choices.load();
}, { flush: 'sync' });

/* ── The form ──────────────────────────────────────────────────────────────────────────── */

const dayNamed = computed(() => (named.value.on_because === 'the_day_it_happened' ? named.value.on : ''));

watch(() => props.open, (open) => {
    if (!open) return;
    forget();
    about.value = openWith(aboutFields.value, { happened_on: dayNamed.value, legal_rule_version_id: named.value.rule?.rule_version_id ?? '' });
    if (!hasAPlace.value && !places.isReady.value) places.load();
    rules.load();
});
// Another day or another country may have other rules. One that still governs stays chosen.
watch(() => [about.value.happened_on, about.value.jurisdiction_id], (now, before) => {
    if (props.open && before[0] !== undefined && String(now) !== String(before)) rules.load();
});

const governed = computed(() => (offered.value.on
    ? t(`legal.risk.estimate.governedBy.${offered.value.on_because}`, { date: formatDate(offered.value.on, locale.value) })
    : null));

async function submit() {
    const body = {
        ...sendable(aboutFields.value, about.value, { happened_on: dayNamed.value }),
        answers: sendable(questions.value, answers.value, heldAnswers.value),
    };
    if (!await run(() => api.nameRule(props.risk.legal_entity_id, props.risk.id, body))) return;

    emit('named');
    emit('close');
}
</script>

<template>
  <ActDialog
    :open="open"
    :title="t('legal.risk.rule.name')"
    :action="t('legal.risk.rule.check')"
    :body="t('legal.risk.rule.intro')"
    :busy="busy"
    :refusals="refusals"
    :missing="!chosen"
    :disabled="offered.on !== null && offered.rules.length === 0"
    @close="emit('close')"
    @done="submit"
  >
    <FormFields v-if="open" v-model="about" :fields="aboutFields" />
    <ResourceState :resource="rules" :rows="2">
      <p v-if="offered.rules.length === 0" class="note">{{ t(offered.on === null ? 'legal.risk.rule.sayWhere' : 'legal.risk.rule.noRules') }}</p>
      <template v-else-if="chosen">
        <p class="note">{{ t(questions.length > 0 ? 'legal.risk.rule.asksIntro' : 'legal.risk.rule.readFromRecord') }}</p>
        <FormFields v-if="questions.length > 0" :key="chosen.rule_version_id" v-model="answers" :fields="questions" />
      </template>
      <p v-if="governed && offered.rules.length > 0" class="note">{{ governed }}</p>
      <p v-if="offered.contested.length > 0" class="note">{{ t('legal.risk.estimate.contested') }}</p>
    </ResourceState>
  </ActDialog>
</template>

<style scoped>
.note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
