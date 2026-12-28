<script setup>
/*
 * A button that waits for its answer keeps the keyboard. One that is switched off meanwhile drops it,
 * and whoever pressed it by a key begins again at the top of the page, also after the form it opened.
 */
const props = defineProps({
    variant: { type: String, default: 'secondary' }, // primary | secondary | ghost | danger | danger-quiet
    size: { type: String, default: 'md' }, // sm | md
    type: { type: String, default: 'button' },
    disabled: { type: Boolean, default: false },
    loading: { type: Boolean, default: false },
    block: { type: Boolean, default: false },
});

/** A second press while the first is waiting is none. */
function whileItWaits(event) {
    if (!props.loading) return;
    event.preventDefault();
    event.stopImmediatePropagation();
}
</script>

<template>
    <button
        :type="type"
        class="btn"
        :class="[`btn--${variant}`, `btn--${size}`, { 'btn--block': block }]"
        :disabled="disabled"
        :aria-disabled="loading ? 'true' : null"
        :aria-busy="loading ? 'true' : 'false'"
        @click.capture="whileItWaits"
    >
        <span v-if="loading" class="btn__spinner" aria-hidden="true" />
        <slot />
    </button>
</template>

<style scoped>
.btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: var(--space-2);
    min-height: 40px;
    padding: 0 var(--space-4);
    border: 0;
    border-radius: var(--corner-pill);
    font: inherit;
    font-size: var(--type-1);
    font-weight: 500;
    line-height: var(--leading-head);
    cursor: pointer;
    transition:
        background-color var(--time-quick) var(--spring),
        opacity var(--time-quick) var(--spring),
        transform var(--time-quick) var(--spring);
}
.btn--sm {
    min-height: 32px;
    padding: 0 var(--space-3);
}
.btn--block { width: 100%; }
.btn:active:not(:disabled, [aria-disabled='true']) { transform: scale(0.97); }
.btn:disabled,
.btn[aria-disabled='true'] {
    opacity: 0.55;
    cursor: not-allowed;
}
/* The one act of a page takes the signal. Its label and the label of what cannot be undone are measured in
   `contrast.test.mjs`, resting and under the pointer. */
.btn--primary {
    background: var(--accent);
    color: var(--on-accent);
    font-weight: 600;
}
.btn--primary:hover:not(:disabled) { background: color-mix(in srgb, var(--accent) 84%, #fff); }
.btn--secondary {
    background: var(--control);
    color: var(--text);
}
.btn--secondary:hover:not(:disabled) { background: var(--control-lit); }
.btn--ghost {
    background: transparent;
    color: var(--text-2);
}
.btn--ghost:hover:not(:disabled) {
    background: var(--control);
    color: var(--text);
}
.btn--danger {
    background: var(--danger-fill);
    color: var(--text-on-brand);
}
.btn--danger:hover:not(:disabled) { background: var(--danger-fill-hover); }
/* What cannot be undone, where it is not what the page is for. */
.btn--danger-quiet {
    background: transparent;
    color: var(--critical);
}
.btn--danger-quiet:hover:not(:disabled) { background: var(--danger-tint); }
.btn__spinner {
    width: 14px;
    height: 14px;
    border: 2px solid currentColor;
    border-top-color: transparent;
    border-radius: var(--corner-pill);
    animation: spin 700ms linear infinite;
}
@keyframes spin {
    to { transform: rotate(360deg); }
}
</style>
