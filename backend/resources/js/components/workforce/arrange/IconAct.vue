<script setup>
/* A tool as a square with its sign. Its name is read out and stands beside the pointer, with the key that does the same. */
import UiIcon from '../../UiIcon.vue';

defineProps({
    name: { type: String, required: true },
    label: { type: String, required: true },
    /** The key on the picture, as `Ctrl Z`. */
    shortcut: { type: String, default: null },
    disabled: { type: Boolean, default: false },
    /** For a tool that is on or off. */
    pressed: { type: Boolean, default: null },
    danger: { type: Boolean, default: false },
});
</script>

<template>
  <button type="button" class="tool" :class="{ 'tool--on': pressed, 'tool--danger': danger }" :aria-label="label" :title="shortcut ? `${label} (${shortcut})` : label" :aria-pressed="pressed === null ? null : String(pressed)" :disabled="disabled">
    <UiIcon :name="name" :size="18" />
  </button>
</template>

<style scoped>
.tool { display: inline-grid; place-items: center; flex: none; width: 36px; height: 36px; padding: 0; border: 1px solid transparent; border-radius: var(--radius-sm); background: transparent; color: var(--text); cursor: pointer; }
.tool:hover:not(:disabled) { background: var(--surface-sunken); }
.tool:focus-visible { outline: 2px solid var(--brand-ink); outline-offset: 1px; }
.tool:disabled { color: var(--text-subtle); opacity: 0.55; cursor: default; }
.tool--on { border-color: var(--brand-ink); color: var(--brand-ink); }
.tool--danger { color: var(--danger-text); }
@media (pointer: coarse) { .tool { width: 44px; height: 44px; } }
</style>
