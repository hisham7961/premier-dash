<script setup>
/*
 * One conversation as it is drawn wherever something can be asked about: the turns, an earlier one being fetched
 * or gone, the questions offered, the box to write in and, where this device and the assistant allow it, to speak
 * into. What is asked and answered is kept by `useAsking`; what stands before the first question is the page's.
 */
import { computed, useId } from 'vue';
import AnswerTurn from './AnswerTurn.vue';
import DictationNote from './DictationNote.vue';
import StateBlock from './StateBlock.vue';
import UiButton from './UiButton.vue';
import UiIcon from './UiIcon.vue';
import UiTextArea from './UiTextArea.vue';
import WhoWorksOn from './workforce/shared/WhoWorksOn.vue';
import { useI18n } from '../i18n/index.js';

const props = defineProps({
    /** What `useAsking` gave. */
    asking: { type: Object, required: true },
    /** Nothing can be asked now. The page says why. */
    closed: { type: Boolean, default: false },
    placeholder: { type: String, required: true },
    /** What is said of an earlier conversation that is not there any more: `{ title, body }`. */
    gone: { type: Object, required: true },
    /** What `useDictation` gave, or null on a page that hears nobody. */
    dictation: { type: Object, default: null },
    /** Whether somebody can speak now. */
    hears: { type: Boolean, default: false },
    /** The box stands before what can be asked at once: on a page that is there for asking. */
    boxFirst: { type: Boolean, default: false },
});
/** An earlier conversation could not be fetched, and is wanted again. */
defineEmits(['again']);

const { t } = useI18n();
const id = useId();
const { messages, question, sending, speaking, opening, thread, canReadAloud, offered, ask, readAloud } = props.asking;

/** The specialist who gave the last answer, for the employees who work with what it knows. */
const answeredBy = computed(() => messages.value.findLast((message) => message.answered_by?.agent)?.answered_by.agent ?? null);

/** Before the first question what can be asked at once stands under the box. */
const startsUnder = computed(() => props.boxFirst && messages.value.length === 0 && !opening.value);

function send() {
    props.dictation?.forget();
    ask();
}
</script>

<template>
  <div class="asking">
    <div ref="thread" class="asking__turns">
      <StateBlock v-if="opening === 'loading'" state="loading" :rows="4" />
      <StateBlock v-else-if="opening === 'missing'" state="empty" :title="gone.title" :body="gone.body" :retryable="false" />
      <StateBlock v-else-if="opening" :state="opening" @retry="$emit('again')" />
      <slot v-else-if="messages.length === 0 && !boxFirst" name="start" />
      <AnswerTurn v-for="message in messages" :key="message.id" :message="message" :speaking="speaking" :can-read-aloud="canReadAloud" @speak="readAloud" />
      <WhoWorksOn kind="specialist" :which="answeredBy" />
      <div v-if="sending" class="busy-bar" role="progressbar" :aria-label="t('ask.thinking')" />
    </div>
    <div v-if="offered.length > 0 && !startsUnder" class="asking__offered">
      <UiButton v-for="one in offered" :key="one.intent" size="sm" variant="secondary" :disabled="sending || closed" @click="ask({ intent: one.intent })">{{ one.label }}</UiButton>
    </div>
    <form class="asking__composer" :class="{ 'asking__composer--first': startsUnder }" @submit.prevent="send">
      <label class="sr-only" :for="id">{{ placeholder }}</label>
      <UiTextArea :id="id" v-model="question" :rows="2" :placeholder="placeholder" :disabled="sending || closed" @keydown.enter.exact.prevent="send" />
      <div class="asking__send">
        <UiButton v-if="dictation && hears" type="button" variant="ghost" :loading="dictation.transcribing.value" :title="t('assistant.speakHint')" @click="dictation.listen()"><UiIcon name="microphone" :size="16" /><span class="sr-only">{{ t('assistant.speak') }}</span></UiButton>
        <UiButton type="submit" :loading="sending" :disabled="closed || question.trim().length < 2">{{ t('assistant.send') }}</UiButton>
      </div>
    </form>
    <DictationNote v-if="dictation" :dictation="dictation" />
    <slot v-if="startsUnder" name="start" />
    <slot v-if="startsUnder && offered.length > 0" name="offers" :offered="offered" :shut="sending || closed" :ask="ask">
      <div class="asking__offered">
        <UiButton v-for="one in offered" :key="one.intent" size="sm" variant="secondary" :disabled="sending || closed" @click="ask({ intent: one.intent })">{{ one.label }}</UiButton>
      </div>
    </slot>
  </div>
</template>

<style scoped>
.asking, .asking__turns { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); min-width: 0; }
.asking__turns { gap: var(--space-4); }
.asking__offered { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.asking__composer { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: end; gap: var(--space-2); padding-block-start: var(--space-4); border-block-start: 1px solid var(--border); }
.asking__composer--first { padding-block-start: 0; border-block-start: 0; }
.asking__send { display: flex; justify-content: flex-end; gap: var(--space-2); }
@media (max-width: 640px) {
    .asking__composer { grid-template-columns: minmax(0, 1fr); }
}
</style>
