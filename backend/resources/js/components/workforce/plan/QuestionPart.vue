<script setup>
/* The one thing the Chief of Staff has to know before it can plan, and its answer. The next question comes with the next plan. */
import { computed } from 'vue';
import PlainForm from '../../legal/PlainForm.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { answerTo, questionFields } from '../../../lib/workforce/plans.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** As a plan has it. */
    question: { type: Object, required: true },
    may: { type: Boolean, default: false },
    /** `(known) => Promise` with what the answer adds. */
    send: { type: Function, required: true },
});
const emit = defineEmits(['done']);

const { t, locale } = useI18n();
const word = (key) => t(`workforce.chief.question.${key}`);
const fields = computed(() => questionFields(props.question, locale.value, { other: word('other') }));

function answer(body) {
    const known = answerTo(props.question, body);
    // Neither of two boxes was used. It is said under the first, as the server would.
    if (known === null) throw Object.assign(new Error(word('missing')), { status: 422, errors: { answer: [word('missing')] } });

    return props.send(known);
}
</script>

<template>
  <div class="ask">
    <PlainForm v-if="may" :key="`${question.key}-${question.step}-${question.field}`" :action="word('send')" :fields="fields" :send="async (body) => answer(body)" @done="emit('done')" />
    <p v-else>{{ inLocale(question, 'text', locale) }}</p>
  </div>
</template>

<style scoped>
.ask { padding: var(--space-4) var(--space-4); background: var(--warning-tint); border-radius: var(--radius-lg); }
.ask p { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); font-weight: 500; color: var(--text); }
</style>
