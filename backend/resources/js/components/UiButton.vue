<script setup>
defineProps({
    variant: { type: String, default: 'secondary' }, // primary | secondary | ghost | danger
    size: { type: String, default: 'md' }, // sm | md
    type: { type: String, default: 'button' },
    disabled: { type: Boolean, default: false },
    loading: { type: Boolean, default: false },
    block: { type: Boolean, default: false },
});
</script>

<template>
    <button
        :type="type"
        class="btn"
        :class="[`btn--${variant}`, `btn--${size}`, { 'btn--block': block }]"
        :disabled="disabled || loading"
        :aria-busy="loading ? 'true' : 'false'"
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
.btn:disabled {
    opacity: 0.55;
    cursor: not-allowed;
}
.btn--primary {
    background: var(--brand-600);
    color: var(--text-on-brand);
}
.btn--primary:hover:not(:disabled) {
    background: var(--brand-500);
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
.btn--danger {
    background: var(--danger);
    color: var(--text-on-brand);
}
.btn--danger:hover:not(:disabled) {
    filter: brightness(1.08);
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
