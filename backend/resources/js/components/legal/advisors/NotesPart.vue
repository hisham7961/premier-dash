<script setup>
/*
 * What the business and its adviser wrote for one another, the newest first, and the box for the
 * next one. A note marked privileged is given only to readers who may read privileged papers, so
 * the mark is offered to nobody else.
 */
import { ref } from 'vue';
import NothingYet from '../NothingYet.vue';
import RefusalNote from '../RefusalNote.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiTextArea from '../../UiTextArea.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDateTime } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useAct } from '../../../composables/useAct.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    notes: { type: Array, required: true },
    /** This reader may read privileged papers, and so may mark a note as one. */
    mayMark: { type: Boolean, default: false },
    /** Who is shown a privileged note, in the server's own words. */
    about: { type: String, default: null },
    /** `(body) => Promise`, or null where nothing more can be written. */
    write: { type: Function, default: null },
    /** `(note, privileged) => Promise`, or null where a mark is not changed here. */
    mark: { type: Function, default: null },
});
const emit = defineEmits(['changed']);

const { t, locale } = useI18n();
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

async function change(note) {
    if (await run(() => props.mark(note.id, !note.privileged))) emit('changed');
}
</script>

<template>
  <div class="notes">
    <form v-if="write" class="notes__form" @submit.prevent="send">
      <UiField :label="t('legal.adviser.note.write')" for-id="advice-note">
        <UiTextArea id="advice-note" v-model="body" :rows="3" />
      </UiField>
      <div class="notes__send">
        <label v-if="mayMark" class="notes__mark">
          <input v-model="privileged" type="checkbox" />
          <span>{{ t('legal.adviser.note.privileged') }} <span class="quiet">{{ about }}</span></span>
        </label>
        <UiButton type="submit" variant="secondary" :loading="busy" :disabled="body.trim() === ''">{{ t('legal.adviser.note.add') }}</UiButton>
      </div>
      <RefusalNote :reasons="refusals" />
    </form>

    <NothingYet stays v-if="notes.length === 0" :text="t('legal.adviser.note.none')" />
    <ol v-else class="notes__all">
      <li v-for="note in notes" :key="note.id" :class="{ 'is-theirs': note.by_the_adviser }">
        <p class="notes__who">
          <span>{{ isolateFigures(t(note.by_the_adviser ? 'legal.adviser.note.byAdviser' : 'legal.adviser.note.by', { who: asWritten(note.written_by), at: formatDateTime(note.written_at, locale) })) }}</span>
          <StatusChip v-if="note.privileged" tone="info" :label="t('legal.document.privileged.chip')" />
          <button v-if="mark && note.mine && mayMark" type="button" class="notes__change" :disabled="busy" @click="change(note)">{{ t(note.privileged ? 'legal.adviser.note.unmark' : 'legal.adviser.note.mark') }}</button>
        </p>
        <p class="notes__body"><bdi>{{ note.body }}</bdi></p>
      </li>
    </ol>
  </div>
</template>

<style scoped>
.notes { display: grid; gap: var(--space-5); }
.notes__form { display: grid; gap: var(--space-2); }
.notes__send { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); }
.notes__send .btn { margin-inline-start: auto; }
.notes__mark { display: grid; grid-template-columns: auto minmax(0, 1fr); align-items: start; gap: var(--space-2); max-width: 40rem; font-size: var(--type-1); line-height: var(--leading-body); }
.notes__mark input { margin-block-start: var(--space-1); accent-color: var(--bone); }
.quiet { display: block; font-size: var(--type-1); color: var(--text-2); }
.notes__all {
    display: grid;
    gap: var(--space-4);
    margin: 0;
    padding: 0;
    list-style: none;
}
.notes__all li { padding-inline-start: var(--space-4); border-inline-start: 3px solid var(--graphite-hue); }
.notes__all .is-theirs { border-color: var(--orchid-hue); }
.notes__who { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.notes__body { margin: var(--space-1) 0 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text); white-space: pre-line; overflow-wrap: anywhere; }
.notes__change { padding: var(--space-1) 0; border: 0; background: none; font: inherit; font-weight: var(--weight-name); color: var(--text); cursor: pointer; }
.notes__change:hover { text-decoration: underline; }
</style>
