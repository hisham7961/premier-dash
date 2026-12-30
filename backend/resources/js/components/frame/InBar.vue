<script setup>
/*
 * What a page puts into the command bar: its name, whose figures they are and over which days, the state of them, and at the end
 * of the row of its pages the views that were kept, what it is there for, and what can be done on it.
 *
 *     <InBar place="scope"><ScopePill /></InBar>
 *
 * The page goes on owning it. In a small window whose figures they are, over which days and the kept views stand in the row beneath the
 * pages of the area, and what can be done stands where the page has it.
 */
import { computed } from 'vue';
import { useNarrow } from '../../composables/useNarrow.js';

const props = defineProps({
    place: { type: String, required: true }, // name | scope | state | kept | purpose | acts
});

const narrow = useNarrow();
const to = computed(() => (narrow.value && ['scope', 'kept'].includes(props.place) ? '#row-scope' : `#bar-${props.place}`));
const stays = computed(() => narrow.value && props.place === 'acts');
</script>

<template>
  <Teleport defer :to="to" :disabled="stays"><slot /></Teleport>
</template>
