<script setup>
/*
 * What a page puts into the command bar: its name, whose figures they are and over which days, the state of them, and at the end
 * of the row of its pages what it is there for.
 *
 *     <InBar place="scope"><ScopePill /></InBar>
 *
 * The page goes on owning it. In a small window whose figures they are and over which days stands in the row beneath the pages of the area.
 */
import { computed } from 'vue';
import { useNarrow } from '../../composables/useNarrow.js';

const props = defineProps({
    place: { type: String, required: true }, // name | scope | state | purpose
});

const narrow = useNarrow();
const to = computed(() => (narrow.value && props.place === 'scope' ? '#row-scope' : `#bar-${props.place}`));
</script>

<template>
  <Teleport defer :to="to"><slot /></Teleport>
</template>
