<script setup>
/*
 * A few choices unlike one another, each saying what it does before it is chosen. One that cannot be
 * chosen yet stays in the list and says what it is waiting for.
 */
import { useId } from 'vue';

defineProps({
    legend: { type: String, required: true },
    /** `{ value, label, body, disabled? }` */
    options: { type: Array, required: true },
});
const chosen = defineModel({ type: String, default: null });
const name = useId();
</script>

<template>
  <fieldset class="choices">
    <legend>{{ legend }}</legend>
    <label v-for="option in options" :key="option.value" class="choice" :class="{ 'choice--on': chosen === option.value, 'choice--off': option.disabled }">
      <input v-model="chosen" type="radio" :name="name" :value="option.value" :disabled="option.disabled" />
      <span>
        <span class="choice__name">{{ option.label }}</span>
        <span class="choice__does">{{ option.body }}</span>
      </span>
    </label>
  </fieldset>
</template>

<style scoped>
.choices { min-width: 0; margin: 0; padding: 0; border: 0; }
.choices legend { margin-block-end: var(--space-2); padding: 0; font-size: var(--type-1); font-weight: 500; color: var(--text-muted); }
.choice {
    display: grid;
    grid-template-columns: auto minmax(0, 1fr);
    align-items: start;
    gap: var(--space-2);
    padding: var(--space-3) var(--space-3);
    border: 1px solid var(--border);
    cursor: pointer;
}
.choice + .choice { border-block-start: 0; }
.choice:first-of-type { border-start-start-radius: var(--radius-md); border-start-end-radius: var(--radius-md); }
.choice:last-of-type { border-end-start-radius: var(--radius-md); border-end-end-radius: var(--radius-md); }
.choice--on { background: var(--brand-50); }
.choice--off { cursor: not-allowed; }
.choice:focus-within { outline: 2px solid var(--brand-600); outline-offset: -2px; }
.choice input { margin-block-start: var(--space-1); accent-color: var(--brand-600); }
.choice__name { display: block; font-size: var(--type-1); font-weight: 500; line-height: var(--leading-body); color: var(--text); }
.choice--off .choice__name { color: var(--text-muted); }
.choice__does { display: block; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
