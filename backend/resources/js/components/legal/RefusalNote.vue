<script setup>
/* Why something was not done, beside the button that asked for it. */
import UiIcon from '../UiIcon.vue';

defineProps({ reasons: { type: Array, default: () => [] } });
</script>

<template>
  <div v-if="reasons.length > 0" class="refusals" role="alert">
    <UiIcon name="alert" :size="18" class="refusals__sign" />
    <ul class="refusals__all"><li v-for="reason in reasons" :key="reason">{{ reason }}</li></ul>
  </div>
</template>

<style scoped>
.refusals { display: flex; align-items: flex-start; gap: var(--space-3); padding: var(--space-3) var(--space-4); border-radius: var(--corner-inner); background: color-mix(in srgb, var(--critical) 11%, transparent); box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--critical) 42%, transparent); color: var(--text); font-size: var(--type-1); line-height: var(--leading-body); }
.refusals__sign { flex: none; block-size: 1lh; color: var(--critical); }
.refusals__all { display: grid; gap: var(--space-1); margin: 0; padding: 0; list-style: none; }
</style>
