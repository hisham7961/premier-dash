<script setup>
/* What the business and its adviser wrote for one another, the newest first, and the box for the next one. */
import NoteForm from './NoteForm.vue';
import NoteTalk from './NoteTalk.vue';
import NothingYet from '../NothingYet.vue';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    notes: { type: Array, required: true },
    mayMark: { type: Boolean, default: false },
    about: { type: String, default: null },
    /** `(body) => Promise`, or null where nothing more can be written. */
    write: { type: Function, default: null },
    /** `(note, privileged) => Promise`, or null where a mark is not changed here. */
    mark: { type: Function, default: null },
});
defineEmits(['changed']);
const { t } = useI18n();
</script>

<template>
  <div class="notes">
    <NoteForm v-if="write" :may-mark="mayMark" :about="about" :write="write" @changed="$emit('changed')" />
    <NothingYet v-if="notes.length === 0" stays :text="t('legal.adviser.note.none')" />
    <NoteTalk v-else :notes="notes" :may-mark="mayMark" :mark="mark" @changed="$emit('changed')" />
  </div>
</template>

<style scoped>
.notes { display: grid; gap: var(--space-5); }
</style>
