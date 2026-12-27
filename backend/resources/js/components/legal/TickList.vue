<script setup>
/* Any number of a few choices, each able to say what it does before it is ticked. */
defineProps({
    legend: { type: String, required: true },
    /** `{ value, label, body?, disabled? }` */
    options: { type: Array, required: true },
    hint: { type: String, default: null },
});
const chosen = defineModel({ type: Array, required: true });

const tick = (value, on) => { chosen.value = on ? [...chosen.value, value] : chosen.value.filter((one) => one !== value); };
</script>

<template>
  <fieldset class="ticks">
    <legend>{{ legend }}</legend>
    <p v-if="hint" class="ticks__hint">{{ hint }}</p>
    <div :class="{ ticks__short: options.every(({ body }) => !body) }">
      <label v-for="option in options" :key="option.value" class="tick" :class="{ 'tick--closed': option.disabled }">
        <input type="checkbox" :disabled="option.disabled" :checked="chosen.includes(option.value)" @change="tick(option.value, $event.target.checked)" />
        <span>
          <span class="tick__name">{{ option.label }}</span>
          <span v-if="option.body" class="tick__does">{{ option.body }}</span>
        </span>
      </label>
    </div>
  </fieldset>
</template>

<style scoped>
.ticks { min-width: 0; margin: 0; padding: 0; border: 0; }
.ticks legend { padding: 0; font-size: var(--type-1); font-weight: 500; color: var(--text-muted); }
.ticks__hint { margin: var(--space-1) 0 var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.ticks__short { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 15rem), 1fr)); column-gap: var(--space-4); }
.tick { display: grid; grid-template-columns: auto minmax(0, 1fr); gap: var(--space-2); padding-block: var(--space-2); cursor: pointer; }
.tick input { width: 16px; height: 16px; margin-block-start: var(--space-1); accent-color: var(--brand-600); }
.tick__name { display: block; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.tick--closed { cursor: default; }
.tick--closed .tick__name { color: var(--text-muted); }
.tick__does { display: block; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
