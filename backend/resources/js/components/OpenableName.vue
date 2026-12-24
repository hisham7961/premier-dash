<script setup>
/* A record by its name: the way to its page for a reader who can open it, and the name alone for anybody else. */
import { computed } from 'vue';
import { useOpenable } from '../composables/useOpenable.js';

// What happens as a link is followed belongs to the link, and a line of text only looks as its place asks.
defineOptions({ inheritAttrs: false });
const props = defineProps({ to: { type: [String, Object], default: null } });

const opens = useOpenable();
const address = computed(() => opens(props.to));
</script>

<template>
    <router-link v-if="address" v-bind="$attrs" :to="address"><slot /></router-link>
    <span v-else :class="$attrs.class" class="as-text"><slot /></span>
</template>

<style scoped>
/* Whatever it looks like as a link, over it and beside it, is not promised where there is none. */
.as-text { color: inherit !important; text-decoration: none !important; }
</style>
