<script setup>
/*
 * A region with nothing in it: what would fill it, in a line, and the acts that fill it.
 *
 * The slot is for what the reader can DO -- a register whose rows are all still to come must offer the way in, or its
 * first screen is a dead end. What the emptiness means goes in `means`, as a second sentence, not in the slot.
 */
import { computed } from 'vue';

import StateBlock from '../StateBlock.vue';

const props = defineProps({
    text: { type: String, required: true },
    /** What holds until something is said. A sentence, quieter than the first. */
    means: { type: String, default: null },
});

const body = computed(() => (props.means === null ? props.text : `${props.text} ${props.means}`));
</script>

<template>
  <StateBlock state="empty" depth="line" :body="body"><slot /></StateBlock>
</template>
