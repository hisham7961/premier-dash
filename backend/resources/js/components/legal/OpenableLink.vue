<script setup>
/* The way to another page, for a reader who can open it. For anybody else there is no link and nothing in its place. */
import { computed } from 'vue';
import { useOpenable } from '../../composables/useOpenable.js';

const props = defineProps({ to: { type: [String, Object], required: true } });

const opens = useOpenable();
const address = computed(() => opens(props.to));
</script>

<template>
  <router-link v-if="address" :to="address"><slot /></router-link>
</template>
