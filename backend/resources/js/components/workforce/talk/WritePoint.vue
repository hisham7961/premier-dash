<script setup>
/*
 * What somebody in the meeting lays before it: words, a question, a decision, something to be done. It stands in
 * the minutes under what they chose. It can be dictated; the words land in the box and go nowhere by themselves.
 */
import { computed, ref } from 'vue';
import DictationNote from '../../DictationNote.vue';
import FormFields from '../../legal/FormFields.vue';
import RefusalNote from '../../legal/RefusalNote.vue';
import SegmentedTabs from '../../SegmentedTabs.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiIcon from '../../UiIcon.vue';
import UiTextArea from '../../UiTextArea.vue';
import WhatIsHeard from './WhatIsHeard.vue';
import { canRecord } from '../../../lib/voice.js';
import { capabilities, loadCapabilities } from '../../../lib/aiCapabilities.js';
import { openWith, sendable } from '../../../lib/formFields.js';
import { POINT_KINDS, namesOf, refsOf } from '../../../lib/workforce/talk.js';
import { useAct } from '../../../composables/useAct.js';
import { useDictation } from '../../../composables/useDictation.js';
import { useI18n } from '../../../i18n/index.js';
import { useRecords } from '../../../composables/useTalk.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const props = defineProps({
    /** `(body) => Promise`: the request. */
    send: { type: Function, required: true },
    /** They may give work, so what is to be done can be named here. */
    mayGive: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.talk.meeting.say.${key}`, values);
const { busy, refusals, run, forget } = useAct();
const { records } = useRecords();
const everybody = useWorkforceResource((ask) => ask('/whom'));

const kind = ref('said');
const kinds = computed(() => POINT_KINDS.map((value) => ({ value, label: word(`kinds.${value}`) })));
const words = ref('');
const people = computed(() => (everybody.data.value?.data ?? []).filter(({ held }) => !held));
const fields = computed(() => [
    ...(kind.value === 'action' ? [
        { key: 'to', type: 'choice', label: word('to'), required: true, options: namesOf(people.value, t, locale.value) },
        { key: 'due_on', type: 'date', label: word('due') },
    ] : []),
    ...(kind.value === 'decision' ? [{ key: 'belongs_to', type: 'choice', label: word('belongs'), start: 'here', wide: true, options: ['here', 'strategy', 'legal'].map((value) => ({ value, label: word(`belongsTo.${value}`) })) }] : []),
    { key: 'refs', type: 'rows', label: word('refs'), add: word('refsAdd'), startsEmpty: true, of: [{ key: 'ref', type: 'pick', label: word('ref'), search: records }] },
]);
const values = ref(openWith(fields.value));
function choose(next) {
    kind.value = next;
    values.value = { ...openWith(fields.value), ...values.value };
    forget();
}

loadCapabilities();
const listens = computed(() => capabilities.value?.voice?.input === true && canRecord());
const mayListen = computed(() => listens.value && !busy.value);
const dictation = useDictation(words, { mayListen, maxSeconds: () => capabilities.value?.voice?.max_seconds });

async function lay() {
    const { refs, ...said } = sendable(fields.value, values.value);
    const body = { kind: kind.value, words: words.value.trim(), ...said, ...(refsOf(refs).length > 0 ? { refs: refsOf(refs) } : {}) };
    if (kind.value === 'action' && !body.to) {
        refusals.value = [word('toMissing')];

        return;
    }
    if (!await run(() => props.send(body))) return;
    words.value = '';
    dictation.forget();
    values.value = openWith(fields.value);
}
</script>

<template>
  <form class="say" @submit.prevent="lay">
    <SegmentedTabs :model-value="kind" :options="kinds" :aria-label="word('kind')" @update:model-value="choose" />
    <UiField :label="word(`asks.${kind}`)" for-id="meeting-say"><UiTextArea id="meeting-say" v-model="words" :rows="2" /></UiField>
    <DictationNote :dictation="dictation" />
    <WhatIsHeard :listens="listens" />
    <FormFields v-model="values" :fields="fields" />
    <p v-if="kind === 'action' && !mayGive" class="say__note">{{ word('actionNote') }}</p>
    <RefusalNote :reasons="refusals" />
    <div class="say__do">
      <UiButton v-if="mayListen" variant="ghost" :loading="dictation.transcribing.value" :title="t('assistant.speakHint')" @click="dictation.listen()"><UiIcon name="microphone" :size="16" /><span class="sr-only">{{ t('assistant.speak') }}</span></UiButton>
      <UiButton type="submit" variant="primary" :loading="busy" :disabled="words.trim() === ''">{{ word('send') }}</UiButton>
    </div>
  </form>
</template>

<style scoped>
.say { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); padding: var(--space-4) var(--space-4); background: var(--surface); border-radius: var(--radius-lg); }
.say__note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.say__do { display: flex; justify-content: flex-end; gap: var(--space-2); }
</style>
