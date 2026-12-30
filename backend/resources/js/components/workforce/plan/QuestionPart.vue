<script setup>
/*
 * The one thing the Chief of Staff has to know before it can plan, and its answer. The next question comes with the next plan.
 * One of a few answers is a press; several of them, a number and words of one's own are a form.
 */
import { computed } from 'vue';
import PlainForm from '../../legal/PlainForm.vue';
import RefusalNote from '../../legal/RefusalNote.vue';
import UiButton from '../../UiButton.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { answerTo, questionFields } from '../../../lib/workforce/plans.js';
import { useForm } from '../../../composables/useForm.js';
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

const isPress = computed(() => props.question.type === 'choice' && !props.question.more && fields.value[0].options.length <= 6);
const { values, busy, refusals, submit } = useForm({ get fields() { return fields.value; }, held: {}, said: null, send: async (body) => answer(body) });
async function press(value) {
    values.value = { answer: value };
    if ((await submit()) !== null) emit('done');
}
</script>

<template>
  <div class="ask">
    <template v-if="may && isPress">
      <p>{{ inLocale(question, 'text', locale) }}</p>
      <div class="ask__answers" role="group" :aria-label="inLocale(question, 'text', locale)">
        <UiButton v-for="one in fields[0].options" :key="one.value" :disabled="busy" :loading="busy && values.answer === one.value" @click="press(one.value)">{{ one.label }}</UiButton>
      </div>
      <RefusalNote :reasons="refusals" />
    </template>
    <PlainForm v-else-if="may" :key="`${question.key}-${question.step}-${question.field}`" :action="word('send')" :fields="fields" :send="async (body) => answer(body)" @done="emit('done')" />
    <p v-else>{{ inLocale(question, 'text', locale) }}</p>
  </div>
</template>

<style scoped>
.ask { display: grid; gap: var(--space-4); }
.ask p { margin: 0; font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-name); color: inherit; }
.ask__answers { display: flex; flex-wrap: wrap; gap: var(--space-2); }
</style>
