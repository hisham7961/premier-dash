<script setup>
/* A region with nothing in it: what would fill it, in a line, and the button that does. The smallest depth of `StateBlock`. */
import StateBlock from '../StateBlock.vue';

defineProps({ text: { type: String, required: true } });
</script>

<template>
  <StateBlock state="empty" depth="line" :body="text"><slot /></StateBlock>
</template>
