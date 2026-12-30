<script setup>
/* Who of the companies that were asked for is not on the page, and why, and what holds for every figure on it: that nothing is added up. */
import { computed } from 'vue';
import ListNotes from '../../legal/ListNotes.vue';
import { sentencesOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ companies, left_out, said }` of the answer, or null until there is one. */
    scope: { type: Object, default: null },
    /** What else holds for the figures over it, said before the rest. */
    also: { type: Array, default: () => [] },
});
const { locale } = useI18n();
const notes = computed(() => sentencesOf([...props.also, ...(props.scope?.left_out ?? []).map(({ said }) => said), ...(props.scope?.said ?? [])], locale.value));
</script>

<template><ListNotes v-if="notes.length > 0" :notes="notes" /></template>
