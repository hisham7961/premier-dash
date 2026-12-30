<script setup>
/*
 * One person's answer to an operation a policy stopped.
 *
 * The choices are few and unlike one another: one lets a single file go, another lets a person
 * through for a week, a third says the platform was wrong. Each says what it does before it is
 * chosen, and nothing is chosen for the reader.
 */
import { computed, ref, watch } from 'vue';
import ActDialog from '../ActDialog.vue';
import ChoiceList from './ChoiceList.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import UiTextArea from '../../UiTextArea.vue';
import { answersTo, isAReason, lengthsUpTo } from '../../../lib/guardrails.js';
import { guardrails as api, legal } from '../../../api/endpoints.js';
import { isolateFigures } from '../../figureText.js';
import { formatDateTime } from '../../../lib/format.js';
import { useAct } from '../../../composables/useAct.js';
import { useGuardrailWords } from '../../../composables/useGuardrailWords.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The hold or the decision to answer, or null while the dialog is closed. */
    decision: { type: Object, default: null },
});
const emit = defineEmits(['close', 'answered']);

const { t, tn, locale } = useI18n();
const { pick, operation, longest } = useGuardrailWords();
const { busy, refusals, run, forget } = useAct();

const choice = ref(null);
const said = ref('');
const hours = ref('');
const openedAt = ref(Date.now());

watch(() => props.decision?.id, () => {
    choice.value = null;
    said.value = '';
    hours.value = '';
    openedAt.value = Date.now();
    forget();
});

const choices = computed(() => (props.decision ? answersTo(props.decision) : []).map((key) => ({
    value: key,
    label: t(`legal.guardrail.answers.${key}.name`),
    body: t(`legal.guardrail.answers.${key}.does`),
})));
const who = computed(() => props.decision?.actor?.name ?? null);
/** Two of them end by themselves and are answered for; the other two are over when they are done. */
const lasts = computed(() => ['override', 'correction', 'emergency'].includes(choice.value));

const lengths = computed(() => (lasts.value ? lengthsUpTo(longest(choice.value)) : []).map((length) => ({
    value: length,
    label: t('legal.guardrail.lasts', {
        length: length < 72 ? tn('legal.guardrail.hours', length) : tn('legal.guardrail.days', length / 24),
        at: formatDateTime(new Date(openedAt.value + length * 3_600_000).toISOString(), locale.value),
    }),
})));

watch(choice, () => {
    hours.value = '';
    forget();
});

const ready = computed(() => choice.value !== null && (!lasts.value || (isAReason(said.value) && hours.value !== '')));

const SENDS = {
    release: ({ asked }) => legal.approveRequest(asked.approval_id, { seen_digest: asked.seen_digest, note: said.value || undefined }),
    refuse: ({ asked }) => legal.rejectRequest(asked.approval_id, { seen_digest: asked.seen_digest, note: said.value || undefined }),
    override: ({ id }, body) => api.override(id, body),
    correction: ({ id }, body) => api.correct(id, body),
    emergency: ({ id }, body) => api.releaseInAnEmergency(id, body),
};

async function send() {
    if (!ready.value) return;
    const done = choice.value;
    if (await run(() => SENDS[done](props.decision, { reason: said.value, hours: Number(hours.value) }))) emit('answered', done);
}
</script>

<template>
  <ActDialog
    :open="decision !== null"
    :title="t('legal.guardrail.answerTitle')"
    :action="t(`legal.guardrail.answers.${choice ?? 'none'}.act`)"
    :danger="choice === 'refuse'"
    :disabled="!ready"
    :busy="busy"
    :refusals="refusals"
    @close="emit('close')"
    @done="send"
  >
    <template v-if="decision">
      <div class="about">
        <p class="about__what">{{ pick(decision.what) || operation(decision.operation) }}</p>
        <p v-if="who"><bdi>{{ who }}</bdi></p>
      </div>
      <p class="reason">{{ isolateFigures(pick({ en: decision.reason_en, ar: decision.reason_ar })) }}</p>

      <ChoiceList v-model="choice" :legend="t('legal.guardrail.answerAsk')" :options="choices" />

      <template v-if="choice">
        <UiField :label="t(lasts ? 'legal.guardrail.why' : 'legal.guardrail.note')" for-id="guardrail-said" :required="lasts" :hint="lasts ? t('legal.guardrail.whyHint') : null">
          <UiTextArea id="guardrail-said" v-model="said" :rows="3" />
        </UiField>
        <UiField v-if="lasts" :label="t('legal.guardrail.howLong')" for-id="guardrail-hours" required>
          <UiSelect id="guardrail-hours" v-model="hours" :options="lengths" :placeholder="t('legal.guardrail.choose')" />
        </UiField>
      </template>
    </template>
  </ActDialog>
</template>

<style scoped>
.about, .about p, .reason { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); overflow-wrap: anywhere; }
.about .about__what { font-size: var(--type-3); font-weight: var(--weight-name); color: var(--text); }
</style>
