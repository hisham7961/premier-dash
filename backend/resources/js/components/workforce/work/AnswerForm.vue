<script setup>
/* The question a piece of work waits with, and its answer: field by field where it asked for fields, in words where not. */
import { computed, ref, useId } from 'vue';
import PlainForm from '../../legal/PlainForm.vue';
import RefusalNote from '../../legal/RefusalNote.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiTextArea from '../../UiTextArea.vue';
import { answersIn, boxesOf } from '../../../lib/workforce/work.js';
import { useAct } from '../../../composables/useAct.js';
import { useI18n } from '../../../i18n/index.js';
import { useUiStore } from '../../../stores/ui.js';

const props = defineProps({
    question: { type: String, default: null },
    asks: { type: Object, default: null },
    /** Whether this reader may answer. Without it only the question is shown. */
    may: { type: Boolean, default: false },
    acts: { type: Object, required: true },
});
const emit = defineEmits(['answered']);

const { t, locale } = useI18n();
const word = (key) => t(`workforce.work.waits.${key}`);
const id = useId();
const words = ref('');
const missing = ref(null);
const { busy, refusals, run } = useAct();
/** Counts the answers that were taken, so that the next question begins with empty boxes. */
const turn = ref(0);
/** The answer is to the question as it stood when somebody began with it, and stays in its box where that changed. */
let hasBegun = false;
function begin() {
    if (!hasBegun) props.acts.reads();
    hasBegun = true;
}
const fields = computed(() => boxesOf(props.asks?.fields, locale.value));

function told() {
    hasBegun = false;
    words.value = '';
    turn.value += 1;
    useUiStore().toast(word('sent'), 'success');
    emit('answered');
}

async function send() {
    const said = words.value.trim();
    missing.value = said === '' ? word('wordsMissing') : null;
    if (said !== '' && await run(() => props.acts.answer(said))) told();
}
</script>

<template>
  <div class="answer" @focusin="begin" @input="begin">
    <blockquote v-if="question" class="answer__question" dir="auto" :aria-label="word('theQuestion')">{{ question }}</blockquote>
    <template v-if="may">
      <PlainForm v-if="fields.length > 0" :key="turn" :action="word('send')" :fields="fields" :send="(body) => acts.details(answersIn(asks.fields, body))" @done="told" />
      <form v-else class="answer__words" @submit.prevent="send">
        <UiField required :label="word('words')" :error="missing" :for-id="id"><UiTextArea :id="id" v-model="words" :rows="3" @input="missing = null" /></UiField>
        <RefusalNote :reasons="refusals" />
        <UiButton type="submit" variant="primary" :loading="busy">{{ word('send') }}</UiButton>
      </form>
    </template>
    <ul v-else-if="fields.length > 0" class="answer__fields"><li v-for="field in fields" :key="field.key">{{ field.label }}</li></ul>
  </div>
</template>

<style scoped>
.answer { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); padding: var(--space-4) var(--space-4); background: var(--warning-tint); border-radius: var(--radius-md); }
.answer__question { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); font-weight: 500; color: var(--text); white-space: pre-line; overflow-wrap: anywhere; }
.answer__words { display: grid; gap: var(--space-3); }
.answer__words > button { justify-self: start; }
.answer__fields { margin: 0; padding-inline-start: var(--space-5); font-size: var(--type-1); line-height: var(--leading-read); color: var(--text); }
</style>
