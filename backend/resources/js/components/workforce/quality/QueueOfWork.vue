<script setup>
/*
 * The results that wait, as the faces of those who did them, in the order they are taken: those that wait for the reader stand in the ring
 * of what is now, and a result the answer only counts is a plain place. It says nothing aloud: the rows under it name every one.
 */
import { computed } from 'vue';
import WhoFace from '../shared/WhoFace.vue';
import { useNarrow } from '../../../composables/useNarrow.js';

const props = defineProps({
    /** How many wait in all. */
    all: { type: Number, required: true },
    /** The first of them, each with `made_by`. */
    reviews: { type: Array, required: true },
    /** The numbers of those that wait for the reader. */
    mine: { type: Array, default: () => [] },
});
/** More places than these are said by the figure alone. */
const MOST = 24;
const isNarrow = useNarrow('row');
const size = computed(() => (isNarrow.value ? 40 : 56));
const places = computed(() => Math.max(0, Math.min(MOST, props.all) - props.reviews.length));
</script>

<template>
  <div class="queue" aria-hidden="true">
    <span v-for="one in reviews" :key="one.id" class="queue__one" :class="{ 'is-mine': mine.includes(one.id) }"><WhoFace v-if="one.made_by" :who="one.made_by" :size="size" /><i v-else /></span>
    <span v-for="n in places" :key="`p${n}`" class="queue__one"><i /></span>
  </div>
</template>

<style scoped>
.queue { display: flex; flex-wrap: wrap; gap: var(--space-4) var(--space-3); }
.queue__one { display: grid; border-radius: var(--corner-small); }
.queue__one i { inline-size: 56px; block-size: 56px; border: 2px dashed var(--text-3); border-radius: 28%; }
@media (max-width: 640px) { .queue { gap: var(--space-3); } .queue__one i { inline-size: 40px; block-size: 40px; } }
.is-mine > * { outline: 3px solid var(--signal); outline-offset: 2px; }
</style>
