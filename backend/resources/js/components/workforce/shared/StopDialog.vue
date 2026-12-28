<script setup>
/*
 * Asks once more before something is stopped or paused: what stops, what goes on, and why it is done. The
 * reason is kept with it. The page sends it, and shows the state only once the server has said it.
 */
import { computed, ref, useId } from 'vue';
import ActDialog from '../../legal/ActDialog.vue';
import UiField from '../../UiField.vue';
import UiTextArea from '../../UiTextArea.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { useAct } from '../../../composables/useAct.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `work`, `employee`, `department` or `office`. */
    kind: { type: String, required: true },
    /** What it is called. */
    name: { type: String, required: true },
    /** It is held for a while and goes on from where it was. */
    pause: { type: Boolean, default: false },
    /** `(reason) => Promise`: the request. */
    send: { type: Function, required: true },
    /** What changed about it while this is open. */
    note: { type: String, default: null },
});
const emit = defineEmits(['close', 'done']);

const { t } = useI18n();
const { busy, refusals, run } = useAct();
const id = useId();
const reason = ref('');
const missing = ref(null);

const way = computed(() => (props.pause ? 'pause' : 'stop'));
const word = (key, values) => t(`workforce.parts.stop.${key}`, values);

async function go() {
    const said = reason.value.trim();
    missing.value = said === '' ? word('reasonMissing') : null;
    if (said === '') return;
    let answer = null;
    if (await run(async () => { answer = await props.send(said); })) emit('done', answer);
}
</script>

<template>
  <ActDialog
    open danger :title="word(`${way}Title.${kind}`, { name: asWritten(name) })" :body="word(`${way}Body.${kind}`)" :action="word(way)"
    :busy="busy" :refusals="refusals" @close="$emit('close')" @done="go"
  >
    <p v-if="note" class="note" role="status">{{ note }}</p>
    <UiField required :label="word('reason')" :hint="word('reasonHint')" :error="missing" :for-id="id"><UiTextArea :id="id" v-model="reason" @input="missing = null" /></UiField>
  </ActDialog>
</template>

<style scoped>
.note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); font-weight: 500; color: var(--warning-text); }
</style>
