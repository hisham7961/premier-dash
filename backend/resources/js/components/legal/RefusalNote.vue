<script setup>
/* Why something was not done, beside the button that asked for it. */
defineProps({ reasons: { type: Array, default: () => [] } });
</script>

<template>
  <ul v-if="reasons.length > 0" class="refusals" role="alert">
    <li v-for="reason in reasons" :key="reason">{{ reason }}</li>
  </ul>
</template>

<style scoped>
.refusals {
    display: grid;
    gap: 4px;
    margin: 0;
    padding: 10px 14px;
    list-style: none;
    font-size: 13.5px;
    line-height: 1.7;
    color: var(--text);
    background: var(--danger-tint);
    border: 1px solid color-mix(in srgb, var(--danger) 28%, transparent);
    border-radius: var(--radius-md);
}
</style>
