<script setup>
/* The question of `useAsk`, drawn: the act by its name, what follows from it, and the two ways out. */
import { ref, watch } from 'vue';
import ActDialog from './ActDialog.vue';

const props = defineProps({
    /** `{ title, body, action, danger? }`, or null where nothing is asked. */
    asked: { type: Object, default: null },
});
defineEmits(['answer']);

/** Kept while the dialog closes, so that it does not empty itself in front of whoever just answered. */
const last = ref({ title: '', body: null, action: '' });
watch(() => props.asked, (question) => { if (question) last.value = question; }, { immediate: true });
</script>

<template>
  <ActDialog
    :open="asked !== null"
    size="sm"
    :danger="last.danger === true"
    :title="last.title"
    :body="last.body"
    :action="last.action"
    @close="$emit('answer', false)"
    @done="$emit('answer', true)"
  />
</template>
