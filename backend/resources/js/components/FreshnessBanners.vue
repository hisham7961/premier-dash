<script setup>
/*
 * What takes figures of this page away or leaves them incomplete, said over them. What only says how old they are, or that
 * they are invented, is a word in the command bar (`frame/DataState.vue`). `composables/useFreshnessNotes.js` tells the two apart.
 */
import { computed } from 'vue';
import AlertBanner from './AlertBanner.vue';
import { useFreshnessNotes } from '../composables/useFreshnessNotes.js';

const props = defineProps({
    freshness: { type: Object, default: null },
    demoMode: { type: Boolean, default: false },
});

const notes = useFreshnessNotes(() => props.freshness, () => props.demoMode);
const grave = computed(() => notes.value.filter((note) => note.grave));
</script>

<template>
    <div v-if="grave.length" class="banners">
        <AlertBanner v-for="note in grave" :key="note.key" tone="danger" :title="note.title" :body="note.body" />
    </div>
</template>

<style scoped>
.banners {
    display: flex;
    flex-direction: column;
    gap: var(--space-2);
}
</style>
