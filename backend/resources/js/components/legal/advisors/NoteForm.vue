<script setup>
/*
 * The box for the next note between a business and its adviser. The mark that keeps a note to readers of privileged papers is offered to those
 * readers alone. In the slot stands who will read it.
 */
import { ref } from 'vue';
import RefusalNote from '../RefusalNote.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiTextArea from '../../UiTextArea.vue';
import { useAct } from '../../../composables/useAct.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** This reader may read privileged papers, and so may mark a note as one. */
    mayMark: { type: Boolean, default: false },
    /** Who is shown a privileged note, in the server's own words. */
    about: { type: String, default: null },
    /** `(body) => Promise` */
    write: { type: Function, required: true },
    rows: { type: Number, default: 3 },
    /** It is the one act of the page. */
    leads: { type: Boolean, default: false },
});
const emit = defineEmits(['changed']);

const { t } = useI18n();
const { busy, refusals, run } = useAct();
const body = ref('');
const privileged = ref(false);

async function send() {
    if (body.value.trim() === '') return;
    if (!await run(() => props.write({ body: body.value.trim(), privileged: privileged.value }))) return;

    body.value = '';
    privileged.value = false;
    emit('changed');
}
</script>

<template>
  <form class="note" @submit.prevent="send">
    <UiField :label="t('legal.adviser.note.write')" for-id="advice-note">
      <UiTextArea id="advice-note" v-model="body" :rows="rows" />
    </UiField>
    <label v-if="mayMark" class="note__mark">
      <input v-model="privileged" type="checkbox" />
      <span>{{ t('legal.adviser.note.privileged') }} <span class="quiet">{{ about }}</span></span>
    </label>
    <div class="note__send">
      <UiButton type="submit" :variant="leads ? 'primary' : 'secondary'" :loading="busy" :disabled="body.trim() === ''">{{ t('legal.adviser.note.add') }}</UiButton>
      <p v-if="$slots.default"><slot /></p>
    </div>
    <RefusalNote :reasons="refusals" />
  </form>
</template>

<style scoped>
.note { display: grid; gap: var(--space-3); }
.note__send { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-3) var(--space-4); }
.note__send p { flex: 1 1 14rem; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.note__mark { display: grid; grid-template-columns: auto minmax(0, 1fr); align-items: start; gap: var(--space-2); max-width: 40rem; font-size: var(--type-1); line-height: var(--leading-body); }
.note__mark input { margin-block-start: var(--space-1); accent-color: var(--bone); }
.quiet { display: block; font-size: var(--type-1); color: var(--text-2); }
</style>
