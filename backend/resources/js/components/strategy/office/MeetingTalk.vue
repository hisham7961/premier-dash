<script setup>
/*
 * Asking on, typed or spoken, in a conversation of the reader's own about this company and the days of the brief.
 * The assistant is the one of the application: this keeps no conversation and no answer of its own, only which one
 * belongs to the meeting. Without the right, the setting up or a microphone it says which of them it is.
 */
import { computed, ref, watch } from 'vue';
import AlertBanner from '../../AlertBanner.vue';
import AskingTalk from '../../AskingTalk.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import Tile from '../../layout/Tile.vue';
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
const asking = useAsking(subject, { answered: keep });
const { question, sending, goOn, startAgain } = asking;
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
</script>

<template>
  <Tile :title="word('title')" :wide="7" :tall="3">
    <p v-if="mayAsk" class="talk__note">{{ word('note') }}</p>
    <p v-if="!mayAsk" class="talk__note">{{ word('closed') }}</p>
    <div v-else class="talk">
      <AlertBanner v-if="closed" tone="warning" :body="word('notReady')" />
      <AskingTalk :asking="asking" :closed="closed" :placeholder="word('placeholder')" :gone="{ title: word('gone'), body: word('goneBody') }" :dictation="dictation" :hears="mayListen" @again="goOn(kept)">
        <template #start><p v-if="!sending" class="talk__note">{{ word('start') }}</p></template>
      </AskingTalk>
      <p v-if="noVoice" class="talk__note">{{ noVoice }}</p>
      <p class="talk__note">{{ t('assistant.caution') }}</p>
      <OpenableLink class="talk__way" to="/assistant">{{ t('ask.openFull') }}</OpenableLink>
    </div>
  </Tile>
</template>

<style scoped>
.talk { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); }
.talk__note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.talk__way { display: inline-flex; align-items: center; justify-self: start; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--text); }
</style>
