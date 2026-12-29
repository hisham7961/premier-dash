<script setup>
/*
 * A few choices unlike one another, each saying what it does before it is chosen. One that cannot be
 * chosen yet stays in the list and says what it is waiting for.
 */
import ChoiceCards from '../../ui/ChoiceCards.vue';

defineProps({
    legend: { type: String, required: true },
    /** `{ value, label, body, disabled? }` */
    options: { type: Array, required: true },
});
const chosen = defineModel({ type: String, default: null });
</script>

<template><ChoiceCards v-model="chosen" class="choices" :legend="legend" :options="options" /></template>

<style scoped>
/* What a choice does is a sentence, so a card is as wide as one. */
.choices { --card: 15rem; gap: var(--space-2); }
</style>
