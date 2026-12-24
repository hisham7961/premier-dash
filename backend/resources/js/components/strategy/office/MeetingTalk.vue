<script setup>
/*
 * Asking on, typed or spoken, in a conversation of the reader's own about this company and the days of the brief.
 * The assistant is the one of the application: this keeps no conversation and no answer of its own, only which one
 * belongs to the meeting. Without the right, the setting up or a microphone it says which of them it is.
 */
import { computed, ref, useId, watch } from 'vue';
import AlertBanner from '../../AlertBanner.vue';
import AnswerTurn from '../../AnswerTurn.vue';
import CenterRegion from '../CenterRegion.vue';
import DictationNote from '../../DictationNote.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import StateBlock from '../../StateBlock.vue';
import UiButton from '../../UiButton.vue';
import UiIcon from '../../UiIcon.vue';
import UiTextArea from '../../UiTextArea.vue';
import { ai } from '../../../api/endpoints.js';
import { canRecord } from '../../../lib/voice.js';
import { capabilities } from '../../../lib/aiCapabilities.js';
import { useAsking } from '../../../composables/useAsking.js';
import { useDictation } from '../../../composables/useDictation.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';
import { useUiStore } from '../../../stores/ui.js';

const props = defineProps({ meeting: { type: Object, required: true } });
const { t } = useI18n();
const id = useId();
const center = useStrategyApi();
const word = (key) => t(`strategy.office.talk.${key}`);

const mayAsk = computed(() => props.meeting.asks.may_ask);
const subject = computed(() => (mayAsk.value ? {
    ...props.meeting.asks.context, range: { preset: 'custom', start: props.meeting.brief.from, end: props.meeting.brief.to },
} : null));

/** The conversation the meeting keeps. The first answer, or the first after one was deleted, brings another. */
const kept = ref(props.meeting.conversation_id);
async function keep({ id: now }) {
    if (now === kept.value) return;
    const before = kept.value;
    kept.value = now;

    try {
        await center.put(`/office/meetings/${props.meeting.id}/conversation`, { conversation_id: now });
    } catch {
        kept.value = before;
        useUiStore().toast(word('notKept'), 'warning');
    }
}
const { messages, question, sending, speaking, opening, thread, canReadAloud, offered, ask, goOn, startAgain, readAloud } = useAsking(subject, { answered: keep });
watch(() => props.meeting.id, () => {
    kept.value = props.meeting.conversation_id;
    startAgain();
    if (mayAsk.value && kept.value !== null) goOn(kept.value);
}, { immediate: true });

/** Whether the assistant can answer at all. Null until it has said so, and nothing is closed on a guess. */
const isReady = ref(null);
if (mayAsk.value) ai.status().then(({ data }) => { isReady.value = data.ready === true; }, () => {});
const closed = computed(() => isReady.value === false);

const noVoice = computed(() => {
    const { may_speak: maySpeak, hears } = props.meeting.voice;
    if (!hears) return word('noVoice');
    if (!maySpeak) return word('mayNotSpeak');

    return canRecord() ? null : word('noMicrophone');
});
const mayListen = computed(() => noVoice.value === null && !closed.value && !sending.value);
const dictation = useDictation(question, { mayListen, maxSeconds: () => capabilities.value?.voice?.max_seconds });
function send() {
    dictation.forget();
    ask();
}
</script>

<template>
  <CenterRegion :title="word('title')" :subtitle="mayAsk ? word('note') : null">
    <p v-if="!mayAsk" class="talk__note">{{ word('closed') }}</p>
    <div v-else class="talk">
      <AlertBanner v-if="closed" tone="warning" :body="word('notReady')" />
      <div ref="thread" class="talk__turns">
        <StateBlock v-if="opening === 'loading'" state="loading" :rows="3" />
        <StateBlock v-else-if="opening === 'missing'" state="empty" :title="word('gone')" :body="word('goneBody')" :retryable="false" />
        <StateBlock v-else-if="opening" :state="opening" @retry="goOn(kept)" />
        <p v-else-if="messages.length === 0 && !sending" class="talk__note">{{ word('start') }}</p>
        <AnswerTurn v-for="message in messages" :key="message.id" :message="message" :speaking="speaking" :can-read-aloud="canReadAloud" @speak="readAloud" />
        <div v-if="sending" class="busy-bar" role="progressbar" :aria-label="t('ask.thinking')" />
      </div>
      <div v-if="offered.length > 0" class="talk__offered">
        <UiButton v-for="one in offered" :key="one.intent" size="sm" :disabled="sending || closed" @click="ask({ intent: one.intent })">{{ one.label }}</UiButton>
      </div>
      <form class="talk__composer" @submit.prevent="send">
        <label class="sr-only" :for="id">{{ word('placeholder') }}</label>
        <UiTextArea :id="id" v-model="question" :rows="2" :placeholder="word('placeholder')" :disabled="sending || closed" @keydown.enter.exact.prevent="send" />
        <UiButton v-if="mayListen" type="button" variant="ghost" :loading="dictation.transcribing.value" :title="word('speak')" @click="dictation.listen()"><UiIcon name="microphone" :size="16" /><span class="sr-only">{{ word('speak') }}</span></UiButton>
        <UiButton type="submit" :loading="sending" :disabled="closed || question.trim().length < 2">{{ t('assistant.send') }}</UiButton>
      </form>
      <DictationNote :dictation="dictation" />
      <p v-if="noVoice" class="talk__note">{{ noVoice }}</p>
      <p class="talk__note">{{ t('assistant.caution') }}</p>
      <OpenableLink class="talk__way" to="/assistant">{{ t('ask.openFull') }}</OpenableLink>
    </div>
  </CenterRegion>
</template>

<style scoped>
.talk, .talk__turns { display: grid; grid-template-columns: minmax(0, 1fr); gap: 12px; }
.talk__offered { display: flex; flex-wrap: wrap; gap: 8px; }
.talk__composer { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: 8px; }
.talk__composer > :deep(textarea) { flex: 1 1 100%; }
.talk__note { margin: 0; font-size: 13.5px; line-height: 1.7; color: var(--text-muted); }
.talk__way { display: inline-flex; align-items: center; justify-self: start; min-height: 40px; font-size: 14px; font-weight: 600; color: var(--brand-ink); }
</style>
