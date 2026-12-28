<script setup>
/*
 * What its reader thinks of a result, an answer or a contribution, in two touches: the word, then the reason and the
 * right answer. "Useful" needs no second one. It says what will come of it, and once something came of it, what.
 */
import { computed, ref, useId } from 'vue';
import RefusalNote from '../../legal/RefusalNote.vue';
import StateMark from './StateMark.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiIcon from '../../UiIcon.vue';
import UiTextArea from '../../UiTextArea.vue';
import { markOf } from '../../../lib/workforce/academy.js';
import { useAct } from '../../../composables/useAct.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceApi, useWorkforceResource } from '../../../composables/useWorkforceView.js';

const props = defineProps({
    /** The number of the work it is about. */
    order: { type: Number, required: true },
    /** The number of the result, or null for the last one. */
    result: { type: Number, default: null },
    /** The key of one step of it, where the remark is about that alone. */
    step: { type: String, default: null },
    /** The buttons alone, under an answer in a talk; what will come of it is then said once a word was chosen. */
    compact: { type: Boolean, default: false },
});
const emit = defineEmits(['done']);

const { t, locale } = useI18n();
const word = (key) => t(`workforce.academy.say.${key}`);
const office = useWorkforceApi();
const id = useId();
const VERDICTS = [['useful', 'check'], ['not_useful', 'free'], ['wrong', 'close'], ['incomplete', 'alert']];
const chosen = ref(null);
const isAnew = ref(false);
const reason = ref('');
const right = ref('');
const { busy, refusals, run, forget } = useAct();

const read = useWorkforceResource((ask) => ask('/academy/feedback', { order: props.order, per_page: 50 }), { also: () => [props.order] });
/** The last thing this reader said of this very result. Whoever teaches is told what everybody said, which is no answer of theirs. */
const said = computed(() => (read.data.value?.data ?? []).find((one) => one.is_mine && (props.result === null || one.result_id === props.result) && (props.step ?? null) === (one.step ?? null)) ?? null);
const isAsked = computed(() => said.value === null || isAnew.value);

function choose(verdict) {
    forget();
    if (verdict === 'useful') { chosen.value = null; send(verdict); return; }
    chosen.value = chosen.value === verdict ? null : verdict;
}

async function send(verdict) {
    const done = await run(() => office.post(`/orders/${props.order}/feedback`, {
        verdict, ...(verdict === 'useful' ? {} : { reason: reason.value.trim(), ...(right.value.trim() ? { right_answer: right.value.trim() } : {}) }),
        ...(props.result === null ? {} : { deliverable: props.result }), ...(props.step === null ? {} : { step: props.step }),
    }));
    if (!done) return;

    [chosen.value, reason.value, right.value, isAnew.value] = [null, '', '', false];
    await read.load();
    emit('done');
}
</script>

<template>
  <section class="say" :class="{ 'say--compact': compact }" :aria-label="word('group')">
    <div v-if="!isAsked" class="say__was">
      <p role="status"><span>{{ word('yours') }}</span> <StateMark :told="markOf('said', said.verdict)" /> <StateMark :told="markOf('feedback', said.state)" /></p>
      <p v-if="said.became"><span>{{ word('became') }}</span> {{ said.became[locale] }}</p>
      <p v-else-if="said.state.key === 'open'"><span>{{ word('doneNext') }}</span></p>
      <p v-if="said.review_note" dir="auto">{{ said.review_note }}</p>
      <UiButton size="sm" variant="ghost" @click="isAnew = true">{{ word('another') }}</UiButton>
    </div>
    <template v-else>
      <h3 v-if="!compact">{{ word('title') }}</h3>
      <div class="say__words" role="group" :aria-label="word('group')">
        <button v-for="[key, icon] in VERDICTS" :key="key" type="button" class="say__word" :aria-pressed="chosen === key" :disabled="busy" @click="choose(key)"><UiIcon :name="icon" :size="15" />{{ word(key) }}</button>
      </div>
      <form v-if="chosen" class="say__form" @submit.prevent="send(chosen)">
        <UiField :label="word(`why.${chosen}`)" :for-id="`${id}-why`"><UiTextArea :id="`${id}-why`" v-model="reason" :rows="2" /></UiField>
        <UiField :label="word('right')" :for-id="`${id}-right`"><UiTextArea :id="`${id}-right`" v-model="right" :rows="2" /></UiField>
        <p v-if="compact">{{ word('note') }}</p>
        <div class="say__acts"><UiButton type="submit" variant="primary" size="sm" :loading="busy">{{ word('send') }}</UiButton><UiButton size="sm" variant="ghost" @click="chosen = null">{{ word('cancel') }}</UiButton></div>
      </form>
      <RefusalNote :reasons="refusals" />
      <p v-if="!compact">{{ word('note') }}</p>
    </template>
  </section>
</template>

<style scoped>
.say { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); padding: var(--space-4) var(--space-4); background: var(--surface); border-radius: var(--radius-lg); }
.say--compact { padding: 0; background: none; border: 0; }
.say h3 { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); }
.say p { margin: 0; max-width: 72ch; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.say__words, .say__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.say__word { display: inline-flex; align-items: center; gap: var(--space-2); min-height: 40px; padding: var(--space-2) var(--space-4); font: inherit; font-size: var(--type-1); font-weight: 500; color: var(--text); background: var(--surface); border: 1px solid var(--border-control); border-radius: var(--radius-md); cursor: pointer; }
.say__word:hover { background: var(--surface-sunken); }
.say__word[aria-pressed='true'] { color: var(--brand-ink); border-color: currentcolor; background: var(--surface-sunken); }
.say__word:disabled { opacity: .6; cursor: default; }
.say__word:focus-visible { outline: 2px solid var(--brand-ink); outline-offset: 2px; }
.say__form { display: grid; gap: var(--space-3); max-width: 40rem; }
.say__was { display: grid; justify-items: start; gap: var(--space-2); }
.say__was p { color: var(--text); }
.say__was p > span:first-child { color: var(--text-muted); }
</style>
