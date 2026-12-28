<script setup>
/* So many need somebody, in one row of lime that leads to who they are: on a phone above the house, and beside the table of all houses. */
import UiIcon from '../../UiIcon.vue';

defineProps({
    title: { type: String, required: true },
    count: { type: Number, required: true },
    /** What is said of all of them. */
    about: { type: String, default: null },
});
defineEmits(['open']);
</script>

<template>
  <button type="button" class="needs" @click="$emit('open')">
    <strong class="num">{{ count }}</strong>
    <span><bdi>{{ title }}</bdi><small v-if="about">{{ about }}</small></span>
    <UiIcon name="chevron" class="needs__on mirror" :size="18" />
  </button>
</template>

<style scoped>
.needs { display: flex; align-items: center; gap: var(--space-3); width: 100%; min-height: 56px; padding: var(--space-2) var(--space-5); font: inherit; text-align: start; color: var(--hq-on-need); background: var(--hq-need); border: 0; border-radius: var(--corner-tile); cursor: pointer; }
.needs strong { font-size: var(--type-5); line-height: var(--leading-tight); font-weight: var(--weight-lead); }
.needs span { flex: 1; min-width: 0; display: grid; font-size: var(--type-2); line-height: var(--leading-head); font-weight: var(--weight-lead); overflow-wrap: anywhere; }
.needs small { font-size: var(--type-0); line-height: var(--leading-body); font-weight: var(--weight-word); }
.needs__on { flex: none; }
.needs:focus-visible { outline: 3px solid var(--hq-ink); outline-offset: 2px; }
</style>
