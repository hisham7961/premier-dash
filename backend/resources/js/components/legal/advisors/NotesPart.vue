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
  <div class="notes"><div class="notes__all" :class="{ 'notes__all--pair': write && notes.length > 0 }">
    <NoteForm v-if="write" :may-mark="mayMark" :about="about" :write="write" @changed="$emit('changed')" />
    <NothingYet v-if="notes.length === 0" stays :text="t('legal.adviser.note.none')" />
    <NoteTalk v-else :notes="notes" :may-mark="mayMark" :mark="mark" @changed="$emit('changed')" />
  </div></div>
</template>

<style scoped>
.notes { container-type: inline-size; }
.notes__all { display: grid; gap: var(--space-5); }
/* Across the page the field stands beside what was said, and keeps its place while that grows. */
@container (min-width: 900px) { .notes__all--pair { grid-template-columns: minmax(0, 2fr) minmax(0, 3fr); gap: var(--space-7); align-items: start; } }
</style>
