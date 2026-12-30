<script setup>
/* The things that can be written about several companies: each with the question it answers, and a press to begin it. */
import UiButton from '../../UiButton.vue';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    kinds: { type: Array, required: true },
    /** The one that is being opened. */
    opening: { type: String, default: null },
});
defineEmits(['begin']);
const { t } = useI18n();
</script>

<template>
  <ul class="down"><li v-for="kind in kinds" :key="kind"><p>{{ t(`strategy.group.records.answers.${kind}`) }}</p><UiButton size="sm" :loading="opening === kind" @click="$emit('begin', kind)">{{ t(`strategy.group.write.new.${kind}`) }}</UiButton></li></ul>
</template>

<style scoped>
.down { display: flex; flex-direction: column; justify-content: space-between; gap: var(--space-5); block-size: 100%; margin: 0; padding: 0; list-style: none; }
.down li { display: grid; justify-items: start; gap: var(--space-2); }
.down p { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-body); }
</style>
