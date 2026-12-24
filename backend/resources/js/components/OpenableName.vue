<script setup>
/* A record by its name: the way to its page for a reader who can open it, and the name alone for anybody else. */
import { computed } from 'vue';
import { useOpenable } from '../composables/useOpenable.js';

const props = defineProps({ to: { type: [String, Object], default: null } });

const opens = useOpenable();
const address = computed(() => opens(props.to));
</script>

<template>
    <router-link v-if="address" :to="address"><slot /></router-link>
    <span v-else><slot /></span>
</template>
