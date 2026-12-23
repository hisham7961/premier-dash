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
    gap: 8px;
    border-radius: var(--radius-md);
    border: 1px solid transparent;
    font: inherit;
    font-weight: 600;
    cursor: pointer;
    transition:
        background-color var(--motion-quick) var(--enter),
        border-color var(--motion-quick) var(--enter),
        opacity var(--motion-quick) var(--enter);
    min-height: 36px;
    padding: 0 14px;
    font-size: 14px;
}
.btn--sm {
    min-height: 32px;
    padding: 0 10px;
    font-size: 13px;
}
.btn--block {
    width: 100%;
}
.btn:disabled,
.btn[aria-disabled='true'] {
    opacity: 0.55;
    cursor: not-allowed;
}
/* The solid variants read the fill tokens, which are measured against the white label in
   `contrast.test.mjs`. `--brand-600` is 6.29:1 under white in the light theme and 4.47:1 in
   the dark one, where the ramp brightens, and `--brand-500` as the hover step is 4.47:1 light
   and 2.6:1 dark — a hover state is read, so it is measured. These two do not flip. */
.btn--primary {
    background: var(--brand-fill);
    color: var(--text-on-brand);
}
.btn--primary:hover:not(:disabled) {
    background: var(--brand-fill-hover);
}
.btn--secondary {
    background: var(--surface);
    border-color: var(--border-strong);
    color: var(--text);
}
.btn--secondary:hover:not(:disabled) {
    background: var(--surface-sunken);
}
.btn--ghost {
    background: transparent;
    color: var(--text-muted);
}
.btn--ghost:hover:not(:disabled) {
    background: var(--surface-sunken);
    color: var(--text);
}
/* `--danger` under white is 3.76:1 — the least readable label in the product, on 'Stop' and
   'Sign out of every device', the two actions that cannot be undone. `--danger-fill` is
   5.75:1. The hover step is a named darker fill rather than `brightness(1.08)`, which
   lightened the fill and so lowered the contrast under the label the moment it was hovered —
   and which no guard can measure. */
.btn--danger {
    background: var(--danger-fill);
    color: var(--text-on-brand);
}
.btn--danger:hover:not(:disabled) {
    background: var(--danger-fill-hover);
}
/* What cannot be undone, where it is not what the page is for. */
.btn--danger-quiet {
    background: transparent;
    color: var(--danger-text);
}
.btn--danger-quiet:hover:not(:disabled) {
    background: var(--danger-tint);
}
.btn__spinner {
    width: 14px;
    height: 14px;
    border: 2px solid currentColor;
    border-top-color: transparent;
    border-radius: 999px;
    animation: spin 700ms linear infinite;
}
@keyframes spin {
    to { transform: rotate(360deg); }
}
</style>
