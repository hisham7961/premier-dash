<script setup>
/* Something that is still going: how far it is, what else there is to say of it, and what can be done about it. */
import ProgressBar from '../../ProgressBar.vue';

defineProps({
    said: { type: String, required: true },
    percent: { type: Number, required: true },
    /** A quieter line beneath the bar. */
    note: { type: String, default: null },
});
</script>

<template>
  <div class="going" role="status">
    <p class="going__said">{{ said }}</p>
    <ProgressBar class="going__bar" :percent="percent" :height="6" :label="said" />
    <p v-if="note" class="going__note">{{ note }}</p>
    <div class="going__act"><slot /></div>
  </div>
</template>

<style scoped>
.going {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    align-items: center;
    gap: var(--space-2) var(--space-4);
    padding: var(--space-3) var(--space-4);
    background: var(--surface);
    border-radius: var(--radius-lg);
}
.going__said { grid-column: 1; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.going__bar { grid-column: 1; grid-row: 2; }
.going__note { grid-column: 1; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.going__act { grid-column: 2; grid-row: 1 / span 2; }
</style>
