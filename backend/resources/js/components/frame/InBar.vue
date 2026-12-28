<script setup>
/*
 * What a page puts into the command bar: its name, whose figures they are and over which days, and the state of them.
 *
 *     <InBar place="scope"><ScopePill /></InBar>
 *
 * The page goes on owning it. In a small window only the name goes up, and the rest stands where the page wrote it.
 */
import { computed } from 'vue';
import { useNarrow } from '../../composables/useNarrow.js';

const props = defineProps({
    place: { type: String, required: true }, // name | scope | state
});

const narrow = useNarrow();
const stays = computed(() => narrow.value && props.place !== 'name');
</script>

<template>
  <Teleport defer :to="`#bar-${place}`" :disabled="stays"><slot /></Teleport>
</template>
